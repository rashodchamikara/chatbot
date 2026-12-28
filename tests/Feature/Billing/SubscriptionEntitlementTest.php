<?php
namespace Tests\Feature\Billing;

use App\Models\AiAgent;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Billing\EntitlementService;
use App\Services\Billing\PackageService;
use App\Services\Billing\SubscriptionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class SubscriptionEntitlementTest extends TestCase
{
    use RefreshDatabase;
    private User $admin;
    private Tenant $tenant;
    private SubscriptionService $subscriptions;
    protected function setUp(): void
    {
        parent::setUp();
        config(['billing.enforcement_enabled'=>false,'billing.auto_assign_new_tenants'=>false]);
        $this->admin=User::factory()->create(['role'=>'super_admin','status'=>'active']);
        $this->tenant=Tenant::create(['name'=>'Billing test workspace']);
        $this->artisan('billing:initialize',['--apply'=>true])->assertSuccessful();
        $this->subscriptions=app(SubscriptionService::class);
    }
    private function price(string $code='limited',int $agents=1,bool $messenger=false): int
    {
        $id=app(PackageService::class)->save($this->admin,[
            'name'=>$code,'code'=>$code,'is_private'=>1,'cycle_months'=>1,'included_ai_replies'=>100,'overage_enabled'=>1,'max_overage_replies'=>100,
            'prices'=>[['currency'=>'LKR','enabled'=>1,'base_fee'=>'1000.00','unit_price'=>'8']],
            'entitlements'=>DB::table('billing_features')->get()->map(fn($f)=>['key'=>$f->key,'enabled'=>!$messenger && in_array($f->key,['channel.messenger','channels.messenger'],true)?0:1,'limit'=>$f->key==='ai_agents'?$agents:null])->all(),
            'intent'=>'publish',
        ]);
        return (int)DB::table('billing_package_prices as p')->join('billing_package_versions as v','v.id','=','p.package_version_id')->where('v.package_id',$id)->value('p.id');
    }
    private function assign(int $price): int
    {
        return $this->subscriptions->assign($this->admin,$this->tenant->id,$price,(int)$this->subscriptions->current($this->tenant->id)->id,'Test assignment');
    }
    public function test_assignment_preserves_history_and_rejects_stale_changes(): void
    {
        $old=$this->subscriptions->current($this->tenant->id);
        $id=$this->assign($this->price());
        $this->assertNotEquals($old->id,$id);
        $this->assertDatabaseHas('billing_subscriptions',['id'=>$old->id,'status'=>'cancelled']);
        $this->assertEquals($id,$this->subscriptions->current($this->tenant->id)->id);
        $this->assertDatabaseHas('billing_audit_logs',['tenant_id'=>$this->tenant->id,'action'=>'subscription.assigned']);
        $this->expectException(ValidationException::class);
        $this->subscriptions->assign($this->admin,$this->tenant->id,$this->price('second'),(int)$old->id,'Stale assignment');
    }
    public function test_model_creation_enforces_quota_and_override_is_scoped_to_subscription(): void
    {
        $id=$this->assign($this->price());
        config(['billing.enforcement_enabled'=>true]);
        AiAgent::create(['tenant_id'=>$this->tenant->id,'name'=>'First']);
        try { AiAgent::create(['tenant_id'=>$this->tenant->id,'name'=>'Second']); $this->fail('Quota was not enforced'); }
        catch (ValidationException $e) { $this->assertArrayHasKey('subscription',$e->errors()); }
        $this->subscriptions->override($this->admin,$this->tenant->id,$id,'ai_agents',true,2,'Extra assistant');
        AiAgent::create(['tenant_id'=>$this->tenant->id,'name'=>'Second']);
        $this->assertEquals(2,app(EntitlementService::class)->usage($this->tenant->id,'ai_agents'));
        $new=$this->assign($this->price('next',1));
        $this->assertNotEquals($id,$new);
        $this->assertEquals(1,app(EntitlementService::class)->effective($this->tenant->id)->get('ai_agents')->resource_limit);
        $this->assertEquals(2,AiAgent::where('tenant_id',$this->tenant->id)->count());
    }
    public function test_messenger_alias_and_suspension_gate(): void
    {
        $id=$this->assign($this->price('limited',1,false));
        config(['billing.enforcement_enabled'=>true]);
        $engine=app(EntitlementService::class);
        $this->assertFalse($engine->channelAllowed($this->tenant->id,'facebook'));
        $this->assertTrue($engine->channelAllowed($this->tenant->id,'whatsapp'));
        $this->subscriptions->changeStatus($this->admin,$this->tenant->id,$id,'suspended','Test');
        $this->assertFalse($engine->channelAllowed($this->tenant->id,'whatsapp'));
        $this->subscriptions->changeStatus($this->admin,$this->tenant->id,$id,'active','Test');
        $this->assertTrue($engine->channelAllowed($this->tenant->id,'whatsapp'));
    }
    public function test_pending_new_tenant_does_not_get_commercial_access(): void
    {
        config(['billing.auto_assign_new_tenants'=>true,'billing.enforcement_enabled'=>true]);
        $tenant=Tenant::create(['name'=>'New workspace']);
        $this->assertEquals('pending',$this->subscriptions->current($tenant->id)->status);
        $this->assertFalse(app(EntitlementService::class)->channelAllowed($tenant->id,'website'));
        User::factory()->create(['tenant_id'=>$tenant->id,'role'=>'tenant_admin','status'=>'active']);
        $this->expectException(ValidationException::class);
        AiAgent::create(['tenant_id'=>$tenant->id,'name'=>'Not yet allowed']);
    }
    public function test_tenant_admin_cannot_assign_another_workspace(): void
    {
        $owner=User::factory()->create(['tenant_id'=>$this->tenant->id,'role'=>'tenant_admin','status'=>'active']);
        $other=Tenant::create(['name'=>'Other workspace']);
        $this->actingAs($owner)->post(route('admin.system.billing.subscriptions.assign',$other->id),['price_id'=>$this->price(),'expected_id'=>0,'reason'=>'Forbidden'])->assertForbidden();
    }
}
