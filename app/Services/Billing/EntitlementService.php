<?php
namespace App\Services\Billing;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class EntitlementService
{
    public function __construct(private SubscriptionService $subscriptions) {}
    public function enforcing(): bool { return (bool)config('billing.enforcement_enabled',false); }
    public static function channelKey(string $type): string { return $type==='facebook'?'messenger':$type; }
    private function available(?object $sub): bool
    {
        return $sub && in_array($sub->status,['active','migration','trialing'],true)
            && \Illuminate\Support\Carbon::parse($sub->starts_at)->lte(now())
            && (!$sub->ends_at || \Illuminate\Support\Carbon::parse($sub->ends_at)->gt(now()));
    }
    public function effective(int $tenantId, ?object $sub=null, bool $lock=false): Collection
    {
        $sub ??= $this->subscriptions->current($tenantId,$lock);
        if (!$sub) return collect();
        $q=DB::table('billing_package_entitlements')->where('package_version_id',$sub->version_id);
        $base=($lock?$q->lockForUpdate():$q)->get()->keyBy('feature_key');
        $q=DB::table('billing_entitlement_overrides')->where('tenant_id',$tenantId)->where('subscription_id',$sub->id);
        foreach (($lock?$q->lockForUpdate():$q)->get() as $override) $base->put($override->feature_key,$override);
        return $base;
    }
    public function allows(int $tenantId,string $feature): bool
    {
        if (!$this->enforcing()) return true;
        $sub=$this->subscriptions->current($tenantId);
        if (!$this->available($sub)) return false;
        return (bool)($this->effective($tenantId,$sub)->get($feature)->enabled??false);
    }
    public function channelAllowed(int $tenantId,string $type): bool
    {
        if (!$this->enforcing()) return true;
        $sub=$this->subscriptions->current($tenantId);
        if (!$this->available($sub)) return false;
        $features=$this->effective($tenantId,$sub);
        $channel=self::channelKey($type);
        foreach (['channel.'.$channel,'channels.'.$channel,'channels.total'] as $key) {
            $row=$features->get($key);
            if (!$row || !$row->enabled || ($row->resource_limit!==null && (string)$row->resource_limit==='0')) return false;
        }
        return true;
    }
    public function assertChannel(int $tenantId,string $type): void
    {
        if (!$this->channelAllowed($tenantId,$type)) $this->deny('This channel is not available on the current subscription.');
    }
    public function assertFeature(int $tenantId,string $key): void
    {
        if (!$this->allows($tenantId,$key)) $this->deny('The current subscription does not allow '.$key.'.');
    }
    private function deny(string $message): never { throw ValidationException::withMessages(['subscription'=>$message]); }

    /** Count allocated records (not only active resources). Disconnected channels and soft-deleted rows do not occupy a slot. */
    public function usage(int $tenantId,string $key,bool $lock=false,?int $excludeId=null,?string $excludeTable=null): int
    {
        $query=match(true) {
            $key==='ai_agents'=>DB::table('ai_agents'),
            $key==='websites'=>DB::table('websites')->whereNull('deleted_at'),
            $key==='users'=>DB::table('users')->whereNull('deleted_at')->where('role','<>','super_admin'),
            $key==='human_agents'=>DB::table('users')->whereNull('deleted_at')->where('role','agent'),
            $key==='channels.total'=>DB::table('channel_connections')->where('status','<>','disconnected'),
            str_starts_with($key,'channels.')=>DB::table('channel_connections')->where('status','<>','disconnected')->whereIn('type', $key==='channels.messenger'?['facebook','messenger']:[substr($key,9)]),
            $key==='knowledge.documents'||$key==='knowledge.storage_bytes'=>DB::table('knowledge_sources')->whereNull('deleted_at'),
            default=>null,
        };
        if (!$query) return 0;
        $query->where('tenant_id',$tenantId);
        if ($excludeId!==null && $query->from===$excludeTable) $query->where('id','<>',$excludeId);
        if ($key==='knowledge.documents') {
            // Manual/crawled knowledge pages and uploaded source files each occupy one document slot.
            $pages=DB::table('knowledge_pages')->where('tenant_id',$tenantId);
            if ($excludeId!==null && $excludeTable==='knowledge_pages') $pages->where('id','<>',$excludeId);
            return ($lock?$query->lockForUpdate()->pluck('id')->count():$query->count()) + ($lock?$pages->lockForUpdate()->pluck('id')->count():$pages->count());
        }
        if ($key==='knowledge.storage_bytes') {
            // Meter original file sizes only; extracted text, embeddings and object-store overhead are excluded.
            return $lock?(int)$query->lockForUpdate()->pluck('size_bytes')->sum():(int)$query->sum('size_bytes');
        }
        return $lock?$query->lockForUpdate()->pluck('id')->count():$query->count();
    }
    /** Caller must hold tenant row lock in the same transaction as the resource write. */
    public function assertAllocation(int $tenantId,array $requirements,?int $excludeId=null,?string $excludeTable=null,bool $initialOwner=false): void
    {
        if (!$this->enforcing()) return;
        $sub=$this->subscriptions->current($tenantId,true);
        if ($initialOwner && $sub && $sub->status==='pending' && $this->usage($tenantId,'users',true)===0) return;
        if (!$this->available($sub)) $this->deny('This workspace needs an active subscription. Contact your administrator.');
        $features=$this->effective($tenantId,$sub,true);
        foreach ($requirements as $key=>$quantity) {
            $row=$features->get($key);
            if (!$row || !$row->enabled) $this->deny('Package does not allow '.$key.'.');
            if ($quantity!==null && $row->resource_limit!==null) {
                $used=$this->usage($tenantId,$key,true,$excludeId,$excludeTable);
                if (\Brick\Math\BigInteger::of($used)->plus($quantity)->isGreaterThan((string)$row->resource_limit)) $this->deny('Package limit reached for '.$key.'.');
            }
        }
    }
}
