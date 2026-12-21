<?php

namespace Tests\Feature\Billing;

use App\Models\User;
use App\Models\Tenant;
use App\Services\Billing\PackageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class PackageManagementTest extends TestCase
{
    use RefreshDatabase;
    private User $admin;
    protected function setUp(): void
    {
        parent::setUp();
        $this->admin=User::factory()->create(['role'=>'super_admin','status'=>'active']);
        $this->artisan('billing:initialize',['--apply'=>true])->assertSuccessful();
    }
    private function payload(array $overrides=[]): array
    {
        return array_replace([
            'name'=>'Professional','code'=>'professional-test','description'=>'Test package','is_private'=>1,
            'included_ai_replies'=>2000,'cycle_months'=>1,'overage_enabled'=>1,'max_overage_replies'=>null,
            'prices'=>[
                ['currency'=>'LKR','enabled'=>1,'base_fee'=>'15000.00','unit_price'=>'8.12345678'],
                ['currency'=>'USD','enabled'=>1,'base_fee'=>'49.99','unit_price'=>'0.02'],
            ],
            'entitlements'=>DB::table('billing_features')->get()->map(fn($f)=>['key'=>$f->key,'enabled'=>1,'limit'=>$f->key==='ai_agents'?3:null])->all(),
            'intent'=>'publish',
        ],$overrides);
    }
    public function test_admin_can_publish_and_save_a_new_revision_without_changing_existing_price(): void
    {
        $this->actingAs($this->admin)->post(route('admin.system.billing.packages.store'),$this->payload())->assertRedirect()->assertSessionHasNoErrors();
        $id=DB::table('billing_packages')->where('code','professional-test')->value('id');
        $v1=DB::table('billing_package_versions')->where('package_id',$id)->first();
        $this->assertNotNull($v1->published_at);
        $price=DB::table('billing_package_prices')->where('package_version_id',$v1->id)->where('currency_code','LKR')->first();
        $this->assertEquals(1500000,$price->base_fee_minor);
        $tenant=Tenant::create(['name'=>'Existing client']);
        $subscription=DB::table('billing_subscriptions')->insertGetId(['tenant_id'=>$tenant->id,'package_price_id'=>$price->id,'status'=>'active','starts_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
        $this->actingAs($this->admin)->patch(route('admin.system.billing.packages.update',$id),$this->payload(['expected_version'=>1,'included_ai_replies'=>4000,'intent'=>'draft','prices'=>[['currency'=>'LKR','enabled'=>1,'base_fee'=>'22000','unit_price'=>'9']]]))->assertRedirect()->assertSessionHasNoErrors();
        $v2=DB::table('billing_package_versions')->where('package_id',$id)->where('version',2)->first();
        $this->assertNull($v2->published_at);
        $this->post(route('admin.system.billing.packages.publish',[$id,$v2->id]))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertNotNull(DB::table('billing_package_versions')->where('id',$v2->id)->value('published_at'));
        $this->assertDatabaseHas('billing_package_prices',['id'=>$price->id,'base_fee_minor'=>1500000]);
        $this->assertDatabaseHas('billing_subscriptions',['id'=>$subscription,'package_price_id'=>$price->id]);
        $this->post(route('admin.system.billing.packages.archive',$id))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('billing_packages',['id'=>$id,'status'=>'archived']);
        $this->assertDatabaseHas('billing_subscriptions',['id'=>$subscription,'package_price_id'=>$price->id]);
    }
    public function test_tenant_admin_cannot_manage_packages(): void
    {
        $tenant=Tenant::create(['name'=>'Restricted']);
        $actor=User::factory()->create(['role'=>'tenant_admin','status'=>'active','tenant_id'=>$tenant->id]);
        $this->actingAs($actor)->get(route('admin.system.billing.packages.index'))->assertForbidden();
        $this->post(route('admin.system.billing.packages.store'),$this->payload())->assertForbidden();
    }
    public function test_invalid_currency_precision_is_rejected_without_creating_package(): void
    {
        $this->actingAs($this->admin)->post(route('admin.system.billing.packages.store'),$this->payload(['prices'=>[['currency'=>'JPY','enabled'=>1,'base_fee'=>'1.25','unit_price'=>'0']]]))->assertSessionHasErrors('prices');
        $this->assertDatabaseMissing('billing_packages',['code'=>'professional-test']);
    }
    public function test_stale_revision_and_legacy_changes_are_rejected(): void
    {
        $service=app(PackageService::class);
        $id=$service->save($this->admin,$this->payload());
        try { $service->save($this->admin,$this->payload(['expected_version'=>0]),$id); $this->fail('Stale revision accepted.'); } catch (ValidationException $e) { $this->assertArrayHasKey('package',$e->errors()); }
        $this->assertSame(1,DB::table('billing_package_versions')->where('package_id',$id)->count());
        $legacy=DB::table('billing_packages')->where('code','legacy-migration')->value('id');
        $this->expectException(ValidationException::class);
        $service->archive($this->admin,$legacy);
    }
    public function test_incomplete_entitlements_are_rejected(): void
    {
        $payload=$this->payload(); array_pop($payload['entitlements']);
        $this->actingAs($this->admin)->post(route('admin.system.billing.packages.store'),$payload)->assertSessionHasErrors('entitlements');
        $this->assertDatabaseMissing('billing_packages',['code'=>'professional-test']);
    }
    public function test_publish_cannot_use_revision_from_another_package(): void
    {
        $service=app(PackageService::class);
        $a=$service->save($this->admin,$this->payload(['intent'=>'draft']));
        $b=$service->save($this->admin,$this->payload(['code'=>'another-test','intent'=>'draft']));
        $version=DB::table('billing_package_versions')->where('package_id',$b)->value('id');
        $this->actingAs($this->admin)->post(route('admin.system.billing.packages.publish',[$a,$version]))->assertSessionHasErrors('package');
        $this->assertNull(DB::table('billing_package_versions')->where('id',$version)->value('published_at'));
    }
    public function test_admin_can_render_package_pages(): void
    {
        $this->withoutVite();
        $id=app(PackageService::class)->save($this->admin,$this->payload());
        foreach (['index','create','compare'] as $page) $this->actingAs($this->admin)->get(route('admin.system.billing.packages.'.$page))->assertOk();
        foreach (['show','edit','duplicate'] as $page) $this->get(route('admin.system.billing.packages.'.$page,$id))->assertOk();
    }
}
