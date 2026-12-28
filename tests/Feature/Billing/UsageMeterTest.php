<?php
namespace Tests\Feature\Billing;

use App\Models\AiAgent;
use App\Models\ChannelConnection;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Billing\PackageService;
use App\Services\Billing\SubscriptionService;
use App\Services\Billing\UsageMeter;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class UsageMeterTest extends TestCase
{
    use RefreshDatabase;
    private Tenant $tenant;
    private Conversation $conversation;
    private UsageMeter $meter;

    protected function setUp(): void
    {
        parent::setUp();
        config(['billing.metering_enabled'=>true,'billing.usage_limits_enabled'=>true,'billing.enforcement_enabled'=>false,'billing.auto_assign_new_tenants'=>false]);
        $this->tenant=Tenant::create(['name'=>'Metering tenant']);
        $admin=User::factory()->create(['role'=>'super_admin','status'=>'active']);
        $this->artisan('billing:initialize',['--apply'=>true])->assertSuccessful();
        $package=app(PackageService::class)->save($admin,[
            'name'=>'Metered','code'=>'metered','is_private'=>1,'cycle_months'=>1,
            'included_ai_replies'=>1,'overage_enabled'=>1,'max_overage_replies'=>1,
            'prices'=>[['currency'=>'CAD','enabled'=>1,'base_fee'=>'20','unit_price'=>'0.05']],
            'entitlements'=>DB::table('billing_features')->get()->map(fn($f)=>['key'=>$f->key,'enabled'=>1,'limit'=>null])->all(),
            'intent'=>'publish'
        ]);
        $price=DB::table('billing_package_prices as p')->join('billing_package_versions as v','v.id','=','p.package_version_id')->where('v.package_id',$package)->value('p.id');
        $subs=app(SubscriptionService::class);
        $subs->assign($admin,$this->tenant->id,(int)$price,(int)$subs->current($this->tenant->id)->id,'Metering test');
        $agent=AiAgent::create(['tenant_id'=>$this->tenant->id,'name'=>'Test bot']);
        $connection=ChannelConnection::create(['tenant_id'=>$this->tenant->id,'ai_agent_id'=>$agent->id,'name'=>'Test channel','type'=>'whatsapp','provider'=>'meta','status'=>'active']);
        $this->conversation=new Conversation(['tenant_id'=>$this->tenant->id,'channel_connection_id'=>$connection->id,'mode'=>'ai']);
        $this->conversation->id=101;
        $this->meter=app(UsageMeter::class);
    }

    private function inbound(int $id): Message
    {
        $m=new Message(['conversation_id'=>$this->conversation->id,'channel_connection_id'=>$this->conversation->channel_connection_id,'direction'=>'inbound']);
        $m->id=$id; return $m;
    }

    private function bind(string $token,int $inbound,int $outbound): void
    {
        $m=new Message; $m->id=$outbound;
        DB::transaction(fn()=> $this->meter->bind($token,$this->conversation,$m,$inbound));
    }

    public function test_reservations_enforce_cap_and_confirm_once(): void
    {
        $a=$this->meter->reserve($this->inbound(1),$this->conversation);
        $this->assertNotEmpty($a);
        $this->assertSame('',$this->meter->reserve($this->inbound(1),$this->conversation));
        $b=$this->meter->reserve($this->inbound(2),$this->conversation);
        $this->assertNotEmpty($b);
        $this->assertSame('',$this->meter->reserve($this->inbound(3),$this->conversation));
        $this->bind($a,1,500);
        $this->meter->finish($a,'confirmed','Accepted');
        $this->meter->finish($a,'confirmed','Duplicate');
        $this->meter->finish($b,'release_held');
        $this->assertDatabaseCount('billing_ai_usage_events',1);
        $this->assertDatabaseHas('billing_usage_periods',['tenant_id'=>$this->tenant->id,'confirmed'=>1,'reserved'=>0,'currency_code'=>'CAD']);
        $this->assertNotEmpty($this->meter->reserve($this->inbound(3),$this->conversation));
    }

    public function test_uncertain_dispatch_is_not_charged_and_reversal_is_append_only(): void
    {
        $a=$this->meter->reserve($this->inbound(1),$this->conversation);
        $this->bind($a,1,500); $this->meter->finish($a,'uncertain');
        $this->assertDatabaseCount('billing_ai_usage_events',0);
        $r=DB::table('billing_ai_reservations')->where('token',$a)->first();
        $this->meter->reconcile($this->tenant->id,$r->id,'accepted','Verified provider record');
        $this->meter->reconcile($this->tenant->id,$r->id,'failed','Verified eventual non-delivery');
        $this->assertDatabaseCount('billing_ai_usage_events',2);
        $this->assertDatabaseHas('billing_usage_periods',['confirmed'=>0,'reserved'=>0]);
        $this->assertSame('',$this->meter->reserve($this->inbound(1),$this->conversation));
    }

    public function test_generation_expiry_releases_quota_and_old_token_cannot_confirm(): void
    {
        $a=$this->meter->reserve($this->inbound(1),$this->conversation);
        $this->travel(16)->minutes();
        $this->meter->sweep();
        $b=$this->meter->reserve($this->inbound(1),$this->conversation);
        $this->assertNotEmpty($b); $this->assertNotSame($a,$b);
        $this->meter->finish($a,'confirmed');
        $this->assertDatabaseCount('billing_ai_usage_events',0);
        $this->assertDatabaseHas('billing_usage_periods',['confirmed'=>0,'reserved'=>1]);
    }

    public function test_disabled_meter_does_not_create_usage(): void
    {
        config(['billing.metering_enabled'=>false]);
        $this->assertNull($this->meter->reserve($this->inbound(1),$this->conversation));
        $this->assertDatabaseCount('billing_usage_periods',0);
    }

    public function test_tenant_admin_cannot_access_global_report_or_override_tenant_scope(): void
    {
        $owner=User::factory()->create(['role'=>'tenant_admin','status'=>'active','tenant_id'=>$this->tenant->id]);
        $this->actingAs($owner)->get(route('admin.system.billing.usage.index'))->assertForbidden();
        $this->actingAs($owner)->get(route('admin.billing.usage.index',['tenant_id'=>999999]))->assertOk();
    }

    public function test_month_end_anchor_does_not_drift(): void
    {
        [$start,$end]=UsageMeter::window('2026-01-31 12:00:00',1,CarbonImmutable::parse('2026-03-30 12:00:00','UTC'));
        $this->assertSame('2026-02-28 12:00:00',$start->toDateTimeString());
        $this->assertSame('2026-03-31 12:00:00',$end->toDateTimeString());
    }
}
