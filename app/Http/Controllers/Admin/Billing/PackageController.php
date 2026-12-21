<?php

namespace App\Http\Controllers\Admin\Billing;

use App\Http\Controllers\Controller;
use App\Services\Billing\BillingAuthorization;
use App\Services\Billing\PackageService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class PackageController extends Controller
{
    private const VIEW = 'admin.billing.packages.';
    private const ROUTE = 'admin.system.billing.packages.';
    public function __construct(private BillingAuthorization $auth,private PackageService $service) {}
    private function authorizeActor(Request $request): void { $this->auth->assertManage($request->user()); }
    private function package(int $id): object { $p=DB::table('billing_packages')->where('id',$id)->first(); abort_unless($p,404); return $p; }
    private function latest(int $id): ?object { return DB::table('billing_package_versions')->where('package_id',$id)->orderByDesc('version')->first(); }
    private function snapshot(?object $version): array
    {
        if (!$version) return ['prices'=>collect(),'entitlements'=>collect()];
        $prices=DB::table('billing_package_prices as p')->join('billing_currencies as c','c.code','=','p.currency_code')->where('p.package_version_id',$version->id)->select('p.*','c.minor_units')->get();
        foreach ($prices as $p) {
            $scale=(int)$p->minor_units;
            $digits=str_pad((string)$p->base_fee_minor,$scale+1,'0',STR_PAD_LEFT);
            $p->base_fee=$scale ? substr($digits,0,-$scale).'.'.substr($digits,-$scale) : $digits;
        }
        return ['prices'=>$prices->keyBy('currency_code'),'entitlements'=>DB::table('billing_package_entitlements')->where('package_version_id',$version->id)->get()->keyBy('feature_key')];
    }
    public function index(Request $request)
    {
        $this->authorizeActor($request);
        $filters=$request->validate(['q'=>'nullable|string|max:100','status'=>'nullable|in:draft,active,archived']);
        $packages=DB::table('billing_packages as p')->select('p.*')->selectSub(fn($q)=>$q->from('billing_package_versions as v')->whereColumn('v.package_id','p.id')->selectRaw('MAX(v.version)'),'latest_version')->selectSub(fn($q)=>$q->from('billing_package_versions as v')->whereColumn('v.package_id','p.id')->whereNotNull('v.published_at')->selectRaw('MAX(v.version)'),'published_version')
            ->when($filters['q']??null,fn($q,$s)=>$q->where(fn($w)=>$w->where('p.name','like','%'.$s.'%')->orWhere('p.code','like','%'.$s.'%')))
            ->when($filters['status']??null,fn($q,$s)=>$q->where('p.status',$s))->orderByDesc('p.id')->paginate(25)->withQueryString();
        return view(self::VIEW.'index',compact('packages'));
    }
    private function form(?object $package=null,bool $duplicate=false)
    {
        $version=$package?$this->latest($package->id):null;
        return view(self::VIEW.'form',compact('package','version','duplicate')+$this->snapshot($version)+['currencies'=>DB::table('billing_currencies')->where('enabled',true)->orderBy('code')->get(),'features'=>DB::table('billing_features')->orderBy('key')->get()]);
    }
    public function create(Request $request) { $this->authorizeActor($request); return $this->form(); }
    public function edit(Request $request,int $package) { $this->authorizeActor($request); $p=$this->package($package); abort_if($p->status==='archived'||$p->code==='legacy-migration',403); return $this->form($p); }
    public function duplicate(Request $request,int $package) { $this->authorizeActor($request); return $this->form($this->package($package),true); }
    public function store(Request $request) { $id=$this->service->save($request->user(),$request->all()); return redirect()->route(self::ROUTE.'show',$id)->with('success','Package revision saved.'); }
    public function update(Request $request,int $package) { $this->service->save($request->user(),$request->all(),$package); return redirect()->route(self::ROUTE.'show',$package)->with('success','New revision saved. Previous pricing is unchanged.'); }
    public function show(Request $request,int $package)
    {
        $this->authorizeActor($request); $p=$this->package($package);
        $data=$request->validate(['version'=>'nullable|integer|min:1']);
        $versions=DB::table('billing_package_versions')->where('package_id',$package)->orderByDesc('version')->get();
        $version=isset($data['version'])?$versions->firstWhere('id',(int)$data['version']):$versions->first();
        if (isset($data['version'])) abort_unless($version,404);
        return view(self::VIEW.'show',['package'=>$p,'versions'=>$versions,'version'=>$version,'features'=>DB::table('billing_features')->orderBy('key')->get()]+$this->snapshot($version));
    }
    public function publish(Request $request,int $package,int $version) { $this->service->publish($request->user(),$package,$version); return back()->with('success','Revision published. Existing subscriptions are unchanged.'); }
    public function archive(Request $request,int $package) { $this->service->archive($request->user(),$package); return redirect()->route(self::ROUTE.'show',$package)->with('success','Package archived. Existing subscriptions are unchanged.'); }
    public function compare(Request $request)
    {
        $this->authorizeActor($request); $data=$request->validate(['versions'=>'nullable|array|min:2|max:4','versions.*'=>'required|integer|distinct|exists:billing_package_versions,id']);
        $choices=DB::table('billing_package_versions as v')->join('billing_packages as p','p.id','=','v.package_id')->select('v.*','p.name as package_name','p.code as package_code')->orderBy('p.name')->orderByDesc('v.version')->get();
        $selected=collect($data['versions']??[])->map(fn($id)=>$choices->firstWhere('id',(int)$id))->filter()->map(fn($v)=>['version'=>$v]+$this->snapshot($v));
        return view(self::VIEW.'compare',compact('choices','selected')+['features'=>DB::table('billing_features')->orderBy('key')->get()]);
    }
}
