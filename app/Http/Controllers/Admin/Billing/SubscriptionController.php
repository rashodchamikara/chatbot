<?php
namespace App\Http\Controllers\Admin\Billing;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Services\Billing\BillingAuthorization;
use App\Services\Billing\EntitlementService;
use App\Services\Billing\SubscriptionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class SubscriptionController extends Controller
{
    public function __construct(private BillingAuthorization $auth,private SubscriptionService $subscriptions,private EntitlementService $entitlements) {}
    public function index(Request $request)
    {
        $this->auth->assertManage($request->user());
        $filters=$request->validate(['q'=>'nullable|string|max:100','status'=>'nullable|in:unassigned,pending,migration,active,suspended']);
        $tenants=DB::table('tenants as t')->leftJoin('billing_current_subscriptions as c','c.tenant_id','=','t.id')->leftJoin('billing_subscriptions as s','s.id','=','c.subscription_id')->leftJoin('billing_package_prices as p','p.id','=','s.package_price_id')->leftJoin('billing_package_versions as v','v.id','=','p.package_version_id')->leftJoin('billing_packages as b','b.id','=','v.package_id')
            ->select('t.id','t.name','t.company_name','s.status','b.name as package_name','v.version','p.currency_code')
            ->when($filters['q']??null,fn($q,$search)=>$q->where(fn($w)=>$w->where('t.name','like','%'.$search.'%')->orWhere('t.company_name','like','%'.$search.'%')))
            ->when($filters['status']??null,fn($q,$status)=>$status==='unassigned'?$q->whereNull('s.id'):$q->where('s.status',$status))
            ->orderBy('t.name')->orderBy('t.id')->paginate(25)->withQueryString();
        return view('admin.billing.subscriptions.index',compact('tenants'));
    }
    private function data(Tenant $tenant): array
    {
        $sub=$this->subscriptions->current($tenant->id);
        $features=DB::table('billing_features')->orderBy('key')->get();
        $effective=$this->entitlements->effective($tenant->id,$sub);
        $usage=[];
        foreach ($features as $feature) if ($feature->kind==='limit') $usage[$feature->key]=$this->entitlements->usage($tenant->id,$feature->key);
        $history=DB::table('billing_subscriptions as s')->join('billing_package_prices as p','p.id','=','s.package_price_id')->join('billing_package_versions as v','v.id','=','p.package_version_id')->join('billing_packages as b','b.id','=','v.package_id')->where('s.tenant_id',$tenant->id)->select('s.id','s.status','s.starts_at','s.ends_at','p.currency_code','b.name as package_name','v.version')->orderByDesc('s.id')->paginate(15,['*'],'history');
        return compact('tenant','sub','features','effective','usage','history');
    }
    public function show(Request $request,Tenant $tenant)
    {
        $this->auth->assertManage($request->user());
        return view('admin.billing.subscriptions.show',$this->data($tenant)+['prices'=>$this->subscriptions->prices(),'manage'=>true]);
    }
    public function own(Request $request)
    {
        $id=(int)$request->user()->tenant_id;
        abort_unless($id>0,403,'Your account has no workspace. Contact support.');
        $this->auth->assertView($request->user(),$id);
        return view('admin.billing.subscriptions.show',$this->data(Tenant::findOrFail($id))+['manage'=>false]);
    }
    public function assign(Request $request,Tenant $tenant)
    {
        $this->auth->assertManage($request->user());
        $data=$request->validate(['price_id'=>'required|integer|min:1','expected_id'=>'required|integer|min:0','reason'=>'required|string|max:500']);
        $this->subscriptions->assign($request->user(),$tenant->id,(int)$data['price_id'],(int)$data['expected_id'],$data['reason']);
        return back()->with('success','Subscription assigned. Previous package history is preserved.');
    }
    public function status(Request $request,Tenant $tenant)
    {
        $this->auth->assertManage($request->user());
        $data=$request->validate(['expected_id'=>'required|integer|min:1','status'=>'required|in:active,suspended','reason'=>'required|string|max:500']);
        $this->subscriptions->changeStatus($request->user(),$tenant->id,(int)$data['expected_id'],$data['status'],$data['reason']);
        return back()->with('success','Subscription status updated.');
    }
    public function override(Request $request,Tenant $tenant)
    {
        $this->auth->assertManage($request->user());
        $data=$request->validate(['expected_id'=>'required|integer|min:1','feature_key'=>'required|string|max:100','mode'=>'required|in:inherit,enabled,disabled','limit'=>'nullable|integer|min:0|max:1000000000000000','reason'=>'required|string|max:500']);
        $this->subscriptions->override($request->user(),$tenant->id,(int)$data['expected_id'],$data['feature_key'],$data['mode']==='inherit'?null:$data['mode']==='enabled',isset($data['limit'])?(int)$data['limit']:null,$data['reason']);
        return back()->with('success','Entitlement updated.');
    }
}
