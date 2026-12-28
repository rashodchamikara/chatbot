<?php
namespace App\Services\Billing;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SubscriptionService
{
    public function __construct(private BillingAuthorization $auth) {}

    public function current(int $tenantId, bool $lock = false): ?object
    {
        $q = DB::table('billing_current_subscriptions as c')
            ->join('billing_subscriptions as s', function ($j) { $j->on('s.id','=','c.subscription_id')->on('s.tenant_id','=','c.tenant_id'); })
            ->join('billing_package_prices as p','p.id','=','s.package_price_id')
            ->join('billing_package_versions as v','v.id','=','p.package_version_id')
            ->join('billing_packages as b','b.id','=','v.package_id')
            ->join('billing_currencies as cur','cur.code','=','p.currency_code')
            ->where('c.tenant_id',$tenantId)
            ->select('s.*','p.currency_code','p.base_fee_minor','p.overage_unit_price','v.id as version_id','v.version','v.cycle_months','v.included_ai_replies','v.overage_enabled','v.max_overage_replies','b.name as package_name','b.code as package_code','cur.minor_units');
        return ($lock ? $q->lockForUpdate() : $q)->first();
    }

    public function prices()
    {
        return DB::table('billing_package_prices as p')->join('billing_package_versions as v','v.id','=','p.package_version_id')
            ->join('billing_packages as b','b.id','=','v.package_id')->join('billing_currencies as c','c.code','=','p.currency_code')
            ->where('b.status','active')->where('b.code','<>','legacy-migration')->where('c.enabled',true)->whereNotNull('v.published_at')
            ->whereNotExists(fn($q)=>$q->selectRaw('1')->from('billing_package_versions as newer')->whereColumn('newer.package_id','v.package_id')->whereColumn('newer.version','>','v.version')->whereNotNull('newer.published_at'))
            ->select('p.*','v.version','v.cycle_months','b.name as package_name','c.minor_units')->orderBy('b.name')->orderBy('p.currency_code')->get();
    }

    public function lockTenant(int $tenantId): void
    {
        if ($tenantId <= 0 || !DB::table('tenants')->where('id',$tenantId)->lockForUpdate()->first()) $this->reject('Tenant is missing.');
    }

    private function reject(string $message): never { throw ValidationException::withMessages(['subscription'=>$message]); }

    public function audit(int $tenantId, ?int $actorId, string $action, array $details): void
    {
        DB::table('billing_audit_logs')->insert(['tenant_id'=>$tenantId,'actor_id'=>$actorId,'action'=>$action,'details'=>json_encode($details,JSON_THROW_ON_ERROR),'created_at'=>now()]);
    }

    public function initializeNewTenant(int $tenantId): void
    {
        // Caller holds the tenant creation transaction. No free commercial access for new tenants.
        $this->lockTenant($tenantId);
        if ($this->current($tenantId,true)) return;
        $price = DB::table('billing_package_prices as p')->join('billing_package_versions as v','v.id','=','p.package_version_id')->join('billing_packages as b','b.id','=','v.package_id')
            ->where('b.code','legacy-migration')->where('v.version',1)->whereNotNull('v.published_at')->where('p.currency_code','LKR')->value('p.id');
        if (!$price) $this->reject('Billing has not been initialized. Contact the system administrator.');
        $id = $this->insertSubscription($tenantId,(int)$price,'pending');
        DB::table('billing_current_subscriptions')->insert(['tenant_id'=>$tenantId,'subscription_id'=>$id]);
        $this->audit($tenantId,null,'subscription.pending_assigned',['subscription_id'=>$id]);
    }

    private function insertSubscription(int $tenantId,int $priceId,string $status): int
    {
        $now=now();
        return DB::table('billing_subscriptions')->insertGetId(['tenant_id'=>$tenantId,'package_price_id'=>$priceId,'status'=>$status,'starts_at'=>$now,'created_at'=>$now,'updated_at'=>$now]);
    }

    public function assign(User $actor,int $tenantId,int $priceId,int $expectedId,string $reason): int
    {
        $this->auth->assertManage($actor);
        return DB::transaction(function() use($actor,$tenantId,$priceId,$expectedId,$reason) {
            $this->lockTenant($tenantId);
            $old=$this->current($tenantId,true);
            if ((int)($old->id??0)!==$expectedId) $this->reject('Subscription changed. Reload the page.');
            // Lock package identity first, matching PackageService's publish/archive serialization.
            $packageId=DB::table('billing_package_prices as p')->join('billing_package_versions as v','v.id','=','p.package_version_id')->where('p.id',$priceId)->value('v.package_id');
            $package=DB::table('billing_packages')->where('id',$packageId)->lockForUpdate()->first();
            if (!$package || $package->status!=='active' || $package->code==='legacy-migration') $this->reject('Select an active commercial package.');
            $price=DB::table('billing_package_prices as p')->join('billing_package_versions as v','v.id','=','p.package_version_id')->join('billing_currencies as c','c.code','=','p.currency_code')->where('p.id',$priceId)->where('v.package_id',$packageId)->whereNotNull('v.published_at')->where('c.enabled',true)->select('p.*','v.version')->lockForUpdate()->first();
            $latest=DB::table('billing_package_versions')->where('package_id',$packageId)->whereNotNull('published_at')->orderByDesc('version')->lockForUpdate()->first();
            if (!$price || !$latest || (int)$price->version!==(int)$latest->version) $this->reject('Select the latest published package price.');
            if ($old && (int)$old->package_price_id===$priceId && $old->status==='active') $this->reject('This package price is already assigned.');
            if ($old) DB::table('billing_subscriptions')->where('id',$old->id)->update(['status'=>'cancelled','ends_at'=>now(),'updated_at'=>now()]);
            $id=$this->insertSubscription($tenantId,$priceId,'active');
            DB::table('billing_current_subscriptions')->updateOrInsert(['tenant_id'=>$tenantId],['subscription_id'=>$id]);
            $this->audit($tenantId,$actor->id,'subscription.assigned',['previous_id'=>$old->id??null,'previous_status'=>$old->status??null,'subscription_id'=>$id,'price_id'=>$priceId,'reason'=>$reason]);
            return $id;
        },3);
    }

    public function changeStatus(User $actor,int $tenantId,int $expectedId,string $status,string $reason): void
    {
        $this->auth->assertManage($actor);
        DB::transaction(function() use($actor,$tenantId,$expectedId,$status,$reason) {
            $this->lockTenant($tenantId); $old=$this->current($tenantId,true);
            if (!$old || (int)$old->id!==$expectedId) $this->reject('Subscription changed. Reload the page.');
            if ($old->package_code==='legacy-migration' || !in_array($old->status,['active','suspended'],true) || !in_array($status,['active','suspended'],true) || $old->status===$status) $this->reject('Invalid status transition. Assign a commercial package first.');
            DB::table('billing_subscriptions')->where('id',$old->id)->update(['status'=>$status,'updated_at'=>now()]);
            $this->audit($tenantId,$actor->id,'subscription.status_changed',['subscription_id'=>$old->id,'from'=>$old->status,'to'=>$status,'reason'=>$reason]);
        },3);
    }

    public function override(User $actor,int $tenantId,int $expectedId,string $key,?bool $enabled,?int $limit,string $reason): void
    {
        $this->auth->assertManage($actor);
        DB::transaction(function() use($actor,$tenantId,$expectedId,$key,$enabled,$limit,$reason) {
            $this->lockTenant($tenantId); $sub=$this->current($tenantId,true);
            if (!$sub || (int)$sub->id!==$expectedId || $sub->package_code==='legacy-migration') $this->reject('Select a current commercial subscription.');
            $feature=DB::table('billing_features')->where('key',$key)->first();
            if (!$feature || !in_array($feature->kind,['limit','boolean'],true) || ($limit!==null && ($limit<0 || $limit>1000000000000000))) $this->reject('Invalid entitlement.');
            $query=DB::table('billing_entitlement_overrides')->where('subscription_id',$sub->id)->where('feature_key',$key);
            $old=$query->first();
            if ($enabled===null) $query->delete();
            else DB::table('billing_entitlement_overrides')->updateOrInsert(['subscription_id'=>$sub->id,'feature_key'=>$key],['tenant_id'=>$tenantId,'enabled'=>$enabled,'resource_limit'=>$feature->kind==='limit' ? ($enabled?$limit:0):null,'reason'=>$reason,'created_at'=>$old->created_at??now(),'updated_at'=>now()]);
            $this->audit($tenantId,$actor->id,'subscription.entitlement_override',['subscription_id'=>$sub->id,'key'=>$key,'previous'=>$old,'enabled'=>$enabled,'limit'=>$limit,'reason'=>$reason]);
        },3);
    }
}
