<?php
namespace Tests\Feature\Billing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Billing\BillingAuthorization;
use Tests\TestCase;

final class BillingFoundationTest extends TestCase
{
    use RefreshDatabase;
    public function test_initialize_is_idempotent_and_dry_run_is_read_only(): void
    {
        $tenant=Tenant::create(['name'=>'Billing test']);
        $this->artisan('billing:initialize')->assertExitCode(0);
        $this->assertDatabaseCount('billing_subscriptions',0);
        $this->artisan('billing:initialize',['--apply'=>true])->assertExitCode(0);
        $this->artisan('billing:initialize',['--apply'=>true])->assertExitCode(0);
        $this->assertDatabaseCount('billing_subscriptions',1);
        $this->assertDatabaseHas('billing_subscriptions',['tenant_id'=>$tenant->id,'status'=>'migration']);
        $this->assertDatabaseCount('billing_current_subscriptions',1);
        $this->assertDatabaseCount('billing_audit_logs',1);
    }
    public function test_cross_tenant_access_denied(): void
    {
        $actor=new User(); $actor->forceFill(['role'=>'tenant_admin','status'=>'active','tenant_id'=>1]);
        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);
        (new BillingAuthorization())->assertView($actor,2);
    }
    public function test_current_subscription_cannot_point_to_another_tenant(): void
    {
        $a=Tenant::create(['name'=>'A']); $b=Tenant::create(['name'=>'B']);
        $this->artisan('billing:initialize',['--apply'=>true])->assertExitCode(0);
        $subscription=DB::table('billing_subscriptions')->where('tenant_id',$b->id)->value('id');
        DB::table('billing_current_subscriptions')->where('tenant_id',$b->id)->delete();
        $this->expectException(\Illuminate\Database\QueryException::class);
        DB::table('billing_current_subscriptions')->where('tenant_id',$a->id)->update(['subscription_id'=>$subscription]);
    }
}
