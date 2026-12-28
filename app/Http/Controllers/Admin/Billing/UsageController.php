<?php
namespace App\Http\Controllers\Admin\Billing;

use App\Http\Controllers\Controller;
use App\Services\Billing\BillingAuthorization;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class UsageController extends Controller
{
    public function index(Request $request, BillingAuthorization $auth)
    {
        $auth->assertManage($request->user());
        $tenant=$request->validate(['tenant_id'=>'nullable|integer|min:1'])['tenant_id']??null;
        return $this->report($tenant ? (int)$tenant : null,true);
    }

    public function own(Request $request, BillingAuthorization $auth)
    {
        $tenant=(int)$request->user()->tenant_id;
        abort_unless($tenant>0 && $request->user()->isTenantAdmin(),403);
        $auth->assertView($request->user(),$tenant);
        return $this->report($tenant,false);
    }

    private function report(?int $tenant,bool $global)
    {
        $periods=DB::table('billing_usage_periods as p')
            ->join('tenants as t','t.id','=','p.tenant_id')
            ->join('billing_subscriptions as s','s.id','=','p.subscription_id')
            ->join('billing_package_prices as price','price.id','=','s.package_price_id')
            ->join('billing_package_versions as v','v.id','=','price.package_version_id')
            ->join('billing_packages as b','b.id','=','v.package_id')
            ->when($tenant,fn($q)=>$q->where('p.tenant_id',$tenant))
            ->select('p.*','t.name as tenant_name','b.name as package_name','s.status as subscription_status')
            ->orderByDesc('p.period_start')->orderByDesc('p.id')->paginate(25)->withQueryString();
        $ids=$periods->pluck('id')->all();
        $channels=DB::table('billing_ai_usage_events as e')->join('billing_ai_reservations as r','r.id','=','e.reservation_id')
            ->whereIn('e.period_id',$ids)->selectRaw('e.period_id, r.channel_type, SUM(e.quantity) as replies')
            ->groupBy('e.period_id','r.channel_type')->get()->groupBy('period_id');
        $attempts=DB::table('billing_ai_attempts')->whereIn('period_id',$ids)
            ->selectRaw('period_id, COUNT(*) as attempts, COUNT(input_tokens) as measured, SUM(input_tokens) as input_tokens, SUM(output_tokens) as output_tokens')
            ->groupBy('period_id')->get()->keyBy('period_id');
        $issues=$global ? DB::table('billing_ai_reservations')->whereIn('period_id',$ids)
            ->whereIn('state',['sending','uncertain'])->orderByDesc('id')->limit(100)->get() : collect();
        return view('admin.billing.usage.index',compact('periods','channels','attempts','issues','global','tenant'));
    }
}
