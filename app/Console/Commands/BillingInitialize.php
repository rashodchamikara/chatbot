<?php
namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class BillingInitialize extends Command
{
    protected $signature = 'billing:initialize {--apply : Write reference data and migration subscriptions}';
    protected $description = 'Initialize billing reference data and unassigned tenant migration subscriptions';

    public function handle(): int
    {
        $missing = fn () => DB::table('tenants')->whereNotExists(fn ($q) => $q->selectRaw('1')->from('billing_current_subscriptions')->whereColumn('billing_current_subscriptions.tenant_id','tenants.id'));
        $this->info('Unassigned tenants: '.$missing()->count());
        if (!$this->option('apply')) { $this->info('Dry run; use --apply to write.'); return self::SUCCESS; }
        $priceId = DB::transaction(function () {
            foreach (['LKR'=>['Sri Lankan Rupee',2],'USD'=>['US Dollar',2],'CAD'=>['Canadian Dollar',2],'EUR'=>['Euro',2],'GBP'=>['Pound Sterling',2],'AUD'=>['Australian Dollar',2],'JPY'=>['Japanese Yen',0],'KWD'=>['Kuwaiti Dinar',3]] as $code=>[$name,$scale]) {
                DB::table('billing_currencies')->insertOrIgnore(['code'=>$code,'name'=>$name,'minor_units'=>$scale,'enabled'=>true]);
            }
            $features = ['ai_agents'=>'limit','human_agents'=>'limit','websites'=>'limit','channels.total'=>'limit','users'=>'limit','knowledge.documents'=>'limit','knowledge.storage_bytes'=>'limit','human_takeover'=>'boolean','api_access'=>'boolean'];
            foreach (['website','whatsapp','messenger','instagram','email','sms','telegram'] as $channel) { $features['channel.'.$channel]='boolean'; $features['channels.'.$channel]='limit'; }
            foreach ($features as $key=>$kind) DB::table('billing_features')->insertOrIgnore(['key'=>$key,'name'=>$key,'kind'=>$kind]);
            $now=now();
            DB::table('billing_packages')->insertOrIgnore(['code'=>'legacy-migration','name'=>'Legacy migration','status'=>'active','is_private'=>true,'created_at'=>$now,'updated_at'=>$now]);
            $package=DB::table('billing_packages')->where('code','legacy-migration')->lockForUpdate()->first();
            $version=DB::table('billing_package_versions')->where('package_id',$package->id)->where('version',1)->first();
            if (!$version) {
                $id=DB::table('billing_package_versions')->insertGetId(['package_id'=>$package->id,'version'=>1,'included_ai_replies'=>0,'overage_enabled'=>true,'cycle_months'=>1,'created_at'=>$now,'updated_at'=>$now]);
                foreach ($features as $key=>$kind) DB::table('billing_package_entitlements')->insert(['package_version_id'=>$id,'feature_key'=>$key,'enabled'=>true,'resource_limit'=>null]);
                DB::table('billing_package_prices')->insert(['package_version_id'=>$id,'currency_code'=>'LKR','base_fee_minor'=>0,'overage_unit_price'=>'0','created_at'=>$now,'updated_at'=>$now]);
                DB::table('billing_package_versions')->where('id',$id)->update(['published_at'=>$now]);
            } else { $id=$version->id; }
            $price=DB::table('billing_package_prices')->where('package_version_id',$id)->where('currency_code','LKR')->first();
            if (!$price || (string)$price->base_fee_minor !== '0' || !\Brick\Math\BigDecimal::of((string)$price->overage_unit_price)->isZero()) throw new \RuntimeException('Migration package must have zero pricing.');
            return $price->id;
        }, 3);
        $count=0;
        $missing()->select('id')->chunkById(200,function ($tenants) use ($priceId,&$count) {
            foreach ($tenants as $tenant) {
                $created=DB::transaction(function () use ($tenant,$priceId) {
                    if (!DB::table('tenants')->where('id',$tenant->id)->lockForUpdate()->first()) return false;
                    if (DB::table('billing_current_subscriptions')->where('tenant_id',$tenant->id)->exists()) return false;
                    $now=now();
                    $id=DB::table('billing_subscriptions')->insertGetId(['tenant_id'=>$tenant->id,'package_price_id'=>$priceId,'status'=>'migration','starts_at'=>$now,'created_at'=>$now,'updated_at'=>$now]);
                    DB::table('billing_current_subscriptions')->insert(['tenant_id'=>$tenant->id,'subscription_id'=>$id]);
                    DB::table('billing_audit_logs')->insert(['tenant_id'=>$tenant->id,'action'=>'subscription.migration_assigned','details'=>json_encode(['subscription_id'=>$id],JSON_THROW_ON_ERROR),'created_at'=>$now]);
                    return true;
                },3);
                if ($created) $count++;
            }
        });
        $this->info('Migration subscriptions created: '.$count);
        return self::SUCCESS;
    }
}
