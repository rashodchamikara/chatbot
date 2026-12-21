<?php

namespace App\Services\Billing;

use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class PackageService
{
    public function __construct(private BillingAuthorization $auth, private MoneyCalculator $money) {}

    private function reject(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    private function editable(object $package): void
    {
        if ($package->code === 'legacy-migration' || $package->status === 'archived') {
            $this->reject('package', 'Migration and archived packages are read-only.');
        }
    }

    private function audit(User $actor, string $action, array $details): void
    {
        DB::table('billing_audit_logs')->insert([
            'actor_id' => $actor->id, 'action' => $action,
            'details' => json_encode($details, JSON_THROW_ON_ERROR), 'created_at' => now(),
        ]);
    }

    public function save(User $actor, array $input, ?int $packageId = null): int
    {
        $this->auth->assertManage($actor);
        $data = Validator::make($input, [
            'name' => ['required','string','max:255'],
            'code' => [$packageId ? 'nullable' : 'required','string','max:80','regex:/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/'],
            'description' => ['nullable','string','max:10000'],
            'is_private' => ['required','boolean'],
            'expected_version' => [$packageId ? 'required' : 'nullable','integer','min:0'],
            'included_ai_replies' => ['required','integer','min:0','max:1000000000'],
            'cycle_months' => ['required','integer','in:1,3,12'],
            'overage_enabled' => ['required','boolean'],
            'max_overage_replies' => ['nullable','integer','min:0','max:1000000000'],
            'prices' => ['required','array','max:100'],
            'prices.*' => ['required','array:currency,enabled,base_fee,unit_price'],
            'prices.*.currency' => ['required','string','size:3','distinct'],
            'prices.*.enabled' => ['required','boolean'],
            'prices.*.base_fee' => ['nullable','string','regex:/\A[0-9]{1,12}(?:\.[0-9]{1,8})?\z/'],
            'prices.*.unit_price' => ['nullable','string','regex:/\A[0-9]{1,12}(?:\.[0-9]{1,8})?\z/'],
            'entitlements' => ['required','array','max:500'],
            'entitlements.*' => ['required','array:key,enabled,limit'],
            'entitlements.*.key' => ['required','string','max:100','distinct'],
            'entitlements.*.enabled' => ['required','boolean'],
            'entitlements.*.limit' => ['nullable','integer','min:0','max:1000000000000000'],
            'intent' => ['required','in:draft,publish'],
        ])->validate();

        return DB::transaction(function () use ($actor, $data, $packageId) {
            $now = now();
            $currencies = DB::table('billing_currencies')->where('enabled', true)->get()->keyBy('code');
            $features = DB::table('billing_features')->get()->keyBy('key');
            if ($features->isEmpty() || $currencies->isEmpty()) $this->reject('package', 'Run billing:initialize --apply first.');
            $prices = [];
            foreach ($data['prices'] as $row) {
                $currency = $currencies->get($row['currency']);
                if (!$currency) $this->reject('prices', 'Unsupported or disabled currency.');
                if (!$row['enabled']) continue;
                if (!isset($row['base_fee'], $row['unit_price'])) $this->reject('prices', 'Enter both prices for every enabled currency.');
                $scale = (int) $currency->minor_units;
                $amount = BigDecimal::of($row['base_fee']);
                if (!$amount->isEqualTo($amount->toScale($scale, \Brick\Math\RoundingMode::HALF_UP))) $this->reject('prices', 'Base fee exceeds currency precision: '.$currency->code);
                if (!$data['overage_enabled'] && !BigDecimal::of($row['unit_price'])->isZero()) $this->reject('prices', 'Set overage prices to zero when overage is disabled.');
                $prices[] = ['currency_code'=>$currency->code, 'base_fee_minor'=>$this->money->toMinor($row['base_fee'], $scale), 'overage_unit_price'=>$row['unit_price']];
            }
            if (!$prices) $this->reject('prices', 'Enable at least one currency.');
            $entitlements = [];
            foreach ($data['entitlements'] as $row) {
                $feature = $features->get($row['key']);
                if (!$feature || !in_array($feature->kind, ['limit','boolean'], true)) $this->reject('entitlements', 'Unknown feature.');
                $entitlements[$feature->key] = ['feature_key'=>$feature->key, 'enabled'=>(bool)$row['enabled'], 'resource_limit'=>$feature->kind === 'limit' ? ($row['enabled'] ? ($row['limit'] ?? null) : 0) : null];
            }
            if (count($entitlements) !== $features->count()) $this->reject('entitlements', 'Submit every registered feature. Reload the form.');
            foreach (['website','whatsapp','messenger','instagram','email','sms','telegram'] as $channel) {
                $flag = $entitlements['channel.'.$channel] ?? null;
                $limit = $entitlements['channels.'.$channel] ?? null;
                if ($flag && $limit && !$flag['enabled'] && $limit['enabled']) $this->reject('entitlements', 'Disable the '.$channel.' connection quota when its channel is disabled.');
            }
            $meta = ['name'=>$data['name'], 'description'=>$data['description'] ?? null, 'is_private'=>(bool)$data['is_private'], 'updated_at'=>$now];
            if ($packageId === null) {
                if ($data['code'] === 'legacy-migration' || DB::table('billing_packages')->where('code',$data['code'])->exists()) $this->reject('code','Package code is reserved or already in use.');
                try {
                    $packageId = DB::table('billing_packages')->insertGetId($meta + ['code'=>$data['code'],'status'=>'draft','created_at'=>$now]);
                } catch (\Illuminate\Database\UniqueConstraintViolationException $e) {
                    $this->reject('code','Package code is already in use.');
                }
                $latest = 0;
                $previousMeta = null;
            } else {
                $package = DB::table('billing_packages')->where('id',$packageId)->lockForUpdate()->first();
                abort_unless($package,404);
                $this->editable($package);
                $latest = (int) DB::table('billing_package_versions')->where('package_id',$packageId)->max('version');
                if ($latest !== (int)$data['expected_version']) $this->reject('package','Another administrator saved a revision. Reload before saving.');
                $previousMeta = ['name'=>$package->name,'description'=>$package->description,'is_private'=>(bool)$package->is_private];
                DB::table('billing_packages')->where('id',$packageId)->update($meta);
            }
            $versionId = DB::table('billing_package_versions')->insertGetId([
                'package_id'=>$packageId,'version'=>$latest+1,'included_ai_replies'=>(int)$data['included_ai_replies'],
                'cycle_months'=>(int)$data['cycle_months'],'overage_enabled'=>(bool)$data['overage_enabled'],
                'max_overage_replies'=>$data['overage_enabled'] ? ($data['max_overage_replies'] ?? null) : 0,
                'created_at'=>$now,'updated_at'=>$now,
            ]);
            foreach ($prices as $row) DB::table('billing_package_prices')->insert($row+['package_version_id'=>$versionId,'created_at'=>$now,'updated_at'=>$now]);
            foreach ($entitlements as $row) DB::table('billing_package_entitlements')->insert($row+['package_version_id'=>$versionId]);
            if ($data['intent'] === 'publish') $this->publishLocked($packageId,$versionId);
            $this->audit($actor,'package.revision_created',['package_id'=>$packageId,'version_id'=>$versionId,'version'=>$latest+1,'intent'=>$data['intent'],'previous_metadata'=>$previousMeta,'metadata'=>array_intersect_key($meta,array_flip(['name','description','is_private']))]);
            return $packageId;
        },3);
    }

    private function publishLocked(int $packageId, int $versionId): void
    {
        DB::table('billing_package_versions')->where('id',$versionId)->where('package_id',$packageId)->whereNull('published_at')->update(['published_at'=>now(),'updated_at'=>now()]);
        DB::table('billing_packages')->where('id',$packageId)->update(['status'=>'active','updated_at'=>now()]);
    }

    public function publish(User $actor, int $packageId, int $versionId): void
    {
        $this->auth->assertManage($actor);
        DB::transaction(function () use ($actor,$packageId,$versionId) {
            $package = DB::table('billing_packages')->where('id',$packageId)->lockForUpdate()->first();
            abort_unless($package,404); $this->editable($package);
            $version = DB::table('billing_package_versions')->where('package_id',$packageId)->orderByDesc('version')->first();
            if (!$version || (int)$version->id !== $versionId || $version->published_at) $this->reject('package','Only the latest unpublished revision can be published.');
            $prices = DB::table('billing_package_prices')->where('package_version_id',$versionId)->get();
            if ($prices->isEmpty() || DB::table('billing_currencies')->whereIn('code',$prices->pluck('currency_code'))->where('enabled',false)->exists()) $this->reject('package','Revise pricing before publishing.');
            if (DB::table('billing_package_entitlements')->where('package_version_id',$versionId)->count() !== DB::table('billing_features')->count()) $this->reject('package','Feature registry changed. Save a new revision first.');
            $this->publishLocked($packageId,$versionId);
            $this->audit($actor,'package.published',['package_id'=>$packageId,'version_id'=>$versionId]);
        },3);
    }

    public function archive(User $actor,int $packageId): void
    {
        $this->auth->assertManage($actor);
        DB::transaction(function () use ($actor,$packageId) {
            $package = DB::table('billing_packages')->where('id',$packageId)->lockForUpdate()->first();
            abort_unless($package,404); $this->editable($package);
            DB::table('billing_packages')->where('id',$packageId)->update(['status'=>'archived','updated_at'=>now()]);
            $this->audit($actor,'package.archived',['package_id'=>$packageId,'previous_status'=>$package->status]);
        },3);
    }
}
