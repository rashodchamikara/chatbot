<?php
namespace App\Services\Billing;

use App\Models\Conversation;
use App\Models\Message;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/** All mutations serialize on the same tenant row as subscription changes. */
final class UsageMeter
{
    public function __construct(private SubscriptionService $subscriptions) {}

    public function enabled(): bool { return (bool) config('billing.metering_enabled'); }

    public static function window(string $anchor, int $months, CarbonImmutable $now): array
    {
        $start = CarbonImmutable::parse($anchor, 'UTC');
        if ($months < 1 || $now->lessThan($start)) throw new RuntimeException('Invalid billing period.');
        $elapsed = ($now->year - $start->year) * 12 + $now->month - $start->month;
        $n = max(0, intdiv($elapsed, $months));
        while ($n > 0 && $start->addMonthsNoOverflow($n * $months)->greaterThan($now)) $n--;
        return [$start->addMonthsNoOverflow($n * $months), $start->addMonthsNoOverflow(($n+1)*$months)];
    }

    /** null = disabled, '' = denied/duplicate, UUID = reservation. */
    public function reserve(Message $inbound, Conversation $conversation): ?string
    {
        if (!$this->enabled()) return null;
        $tenant = (int) $conversation->tenant_id;
        if ($tenant < 1 || (int)$inbound->conversation_id !== (int)$conversation->id ||
            (int)$inbound->channel_connection_id !== (int)$conversation->channel_connection_id ||
            $inbound->direction !== 'inbound') throw new RuntimeException('Invalid metering context.');
        return DB::transaction(function () use ($tenant,$inbound,$conversation) {
            $this->subscriptions->lockTenant($tenant);
            $sub = $this->subscriptions->current($tenant,true);
            if (!$sub || !in_array($sub->status,['active','migration','trialing'],true) || now()->lessThan($sub->starts_at) || ($sub->ends_at && now()->greaterThanOrEqualTo($sub->ends_at))) return '';
            $connection = DB::table('channel_connections')->where('tenant_id',$tenant)->where('id',$conversation->channel_connection_id)->first();
            if (!$connection) return '';
            $prior = DB::table('billing_ai_reservations')->where('tenant_id',$tenant)->where('inbound_message_id',$inbound->id)->lockForUpdate()->first();
            if ($prior && $prior->state === 'held' && now()->greaterThanOrEqualTo($prior->expires_at)) {
                $this->transition($prior,'released','Generation lease expired'); $prior->state='released';
            }
            if ($prior && ($prior->state !== 'released' || $prior->outbound_message_id !== null || (int)$prior->conversation_id!==(int)$conversation->id || (int)$prior->channel_connection_id!==(int)$conversation->channel_connection_id)) return '';
            [$start,$end] = self::window((string)$sub->starts_at,(int)$sub->cycle_months, CarbonImmutable::now('UTC'));
            $p = DB::table('billing_usage_periods')->where('subscription_id',$sub->id)->where('period_start',$start->toDateTimeString())->lockForUpdate()->first();
            if (!$p) {
                $id = DB::table('billing_usage_periods')->insertGetId([
                    'tenant_id'=>$tenant,'subscription_id'=>$sub->id,'period_start'=>$start->toDateTimeString(),'period_end'=>$end->toDateTimeString(),
                    'metered_from'=>now(),'currency_code'=>$sub->currency_code,'minor_units'=>$sub->minor_units,
                    'included_replies'=>$sub->included_ai_replies,'overage_enabled'=>$sub->overage_enabled,
                    'max_overage_replies'=>$sub->max_overage_replies,'overage_unit_price'=>$sub->overage_unit_price,
                    'created_at'=>now(),'updated_at'=>now()
                ]);
                $p = DB::table('billing_usage_periods')->find($id);
            }
            $used = (int)$p->confirmed + (int)$p->reserved;
            if (config('billing.usage_limits_enabled') && $sub->package_code !== 'legacy-migration' && $used >= (int)$p->included_replies &&
                (!$p->overage_enabled || ($p->max_overage_replies !== null && $used-(int)$p->included_replies >= (int)$p->max_overage_replies))) return '';
            $token = (string)Str::uuid();
            $values = ['period_id'=>$p->id,'token'=>$token,'state'=>'held','quota_enforced'=>(bool)config('billing.usage_limits_enabled'),'expires_at'=>now()->addMinutes(15),'updated_at'=>now()];
            if ($prior) { DB::table('billing_ai_reservations')->where('id',$prior->id)->update($values); $id=$prior->id; }
            else $id=DB::table('billing_ai_reservations')->insertGetId($values+[
                'tenant_id'=>$tenant,'inbound_message_id'=>$inbound->id,'conversation_id'=>$conversation->id,
                'channel_connection_id'=>$connection->id,'channel_type'=>$connection->type,'ai_agent_id'=>$connection->ai_agent_id,'created_at'=>now()
            ]);
            DB::table('billing_usage_periods')->where('id',$p->id)->increment('reserved',1,['updated_at'=>now()]);
            DB::table('billing_ai_attempts')->insert(['reservation_id'=>$id,'period_id'=>$p->id,'token'=>$token,'created_at'=>now(),'updated_at'=>now()]);
            return $token;
        },3);
    }

    public function recordTokens(?string $token, array $usage): void
    {
        if (!$token || !$usage) return;
        DB::table('billing_ai_attempts')->where('token',$token)->whereNull('recorded_at')->update([
            'model'=>substr((string)($usage['model']??''),0,100),
            'input_tokens'=>$usage['input_tokens']??null,'output_tokens'=>$usage['output_tokens']??null,
            'cached_input_tokens'=>$usage['cached_input_tokens']??null,'recorded_at'=>now(),'updated_at'=>now()
        ]);
    }

    private function row(string $token, bool $lock=false): ?object { $q=DB::table('billing_ai_reservations')->where('token',$token); return ($lock?$q->lockForUpdate():$q)->first(); }

    /** Called inside outbound persistence transaction, prior to any provider call. */
    public function bind(string $token, Conversation $conversation, Message $message, int $inboundId): void
    {
        $tenant=(int)$conversation->tenant_id;
        $this->subscriptions->lockTenant($tenant);
        $r=$this->row($token,true); $sub=$this->subscriptions->current($tenant,true);
        $p=$r ? DB::table('billing_usage_periods')->find($r->period_id) : null;
        if (!$r || (int)$r->tenant_id!==$tenant || (int)$r->conversation_id!==(int)$conversation->id ||
            (int)$r->channel_connection_id!==(int)$conversation->channel_connection_id || (int)$r->inbound_message_id!==$inboundId ||
            $r->state!=='held' || now()->greaterThanOrEqualTo($r->expires_at) || !$sub || !$p ||
            (int)$sub->id!==(int)$p->subscription_id || !in_array($sub->status,['active','migration','trialing'],true) || now()->lessThan($sub->starts_at) || ($sub->ends_at && now()->greaterThanOrEqualTo($sub->ends_at))) throw new RuntimeException('AI reservation is no longer valid.');
        DB::table('billing_ai_reservations')->where('id',$r->id)->update(['state'=>'sending','outbound_message_id'=>$message->id,'expires_at'=>now()->addMinutes(15),'updated_at'=>now()]);
    }

    private function transition(object $r,string $target,string $reason): void
    {
        $p=DB::table('billing_usage_periods')->where('id',$r->period_id);
        if (in_array($r->state,['held','sending','uncertain'],true) && in_array($target,['released','confirmed'],true)) {
            if (!$p->where('reserved','>',0)->decrement('reserved',1,['updated_at'=>now()])) throw new RuntimeException('Reservation counter inconsistent.');
        }
        if ($target==='confirmed' || $target==='reversed') {
            $quantity=$target==='confirmed'?1:-1;
            DB::table('billing_ai_usage_events')->insert(['reservation_id'=>$r->id,'period_id'=>$r->period_id,'tenant_id'=>$r->tenant_id,
                'kind'=>$target==='confirmed'?'charge':'reversal','quantity'=>$quantity,'reason'=>substr($reason,0,255),'created_at'=>now()]);
            $counter=DB::table('billing_usage_periods')->where('id',$r->period_id);
            if ($quantity===1) $counter->increment('confirmed',1,['updated_at'=>now()]);
            elseif (!$counter->where('confirmed','>',0)->decrement('confirmed',1,['updated_at'=>now()])) throw new RuntimeException('Usage counter inconsistent.');
        }
        DB::table('billing_ai_reservations')->where('id',$r->id)->update(['state'=>$target,'updated_at'=>now()]);
    }

    public function finish(?string $token,string $action,string $reason=''): void
    {
        if (!$token) return;
        $initial=$this->row($token); if (!$initial) return;
        DB::transaction(function() use($initial,$token,$action,$reason) {
            $this->subscriptions->lockTenant((int)$initial->tenant_id);
            $r=$this->row($token,true); if (!$r) return;
            $allowed=match($action) {
                'release_held'=>['held'], 'released'=>['sending'], 'uncertain'=>['sending'],
                'confirmed'=>['sending','uncertain'], default=>[]
            };
            if (in_array($r->state,$allowed,true)) $this->transition($r,$action==='release_held'?'released':$action,$reason);
        },3);
    }

    public function reconcile(int $tenant,int $id,string $outcome,string $reason): void
    {
        DB::transaction(function() use($tenant,$id,$outcome,$reason) {
            $this->subscriptions->lockTenant($tenant);
            $r=DB::table('billing_ai_reservations')->where('tenant_id',$tenant)->lockForUpdate()->find($id);
            if (!$r || !in_array($r->state,['sending','uncertain','confirmed'],true)) throw new RuntimeException('Reservation not eligible.');
            if ($r->state==='sending' && now()->lessThan($r->expires_at)) throw new RuntimeException('Dispatch lease still active.');
            $target=match($outcome) {
                'accepted'=>$r->state==='confirmed'?null:'confirmed',
                'failed'=>$r->state==='confirmed'?'reversed':'released',
                default=>throw new RuntimeException('Invalid outcome.')
            };
            if ($target) {
                $this->transition($r,$target,$reason);
                $this->subscriptions->audit($tenant,null,'usage.reconciled',['reservation_id'=>$id,'outcome'=>$outcome,'reason'=>$reason]);
            }
        },3);
    }

    public function sweep(): void
    {
        DB::table('billing_ai_reservations')->whereIn('state',['held','sending'])->where('expires_at','<=',now())
            ->orderBy('id')->chunkById(200,function($rows) {
                foreach ($rows as $r) {
                    if ($r->state==='held') $this->finish($r->token,'release_held','Generation lease expired');
                    else $this->finish($r->token,'uncertain','Dispatch outcome requires verification');
                }
            });
    }
}
