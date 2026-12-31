<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\{AuditLog,StudioSkill,StudioAgent,StudioWorkflow,User};
use App\Services\Studio\Gateway;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MarketplaceController extends Controller
{
    private function guard(): void
    {
        abort_unless(config('marketplace.sandbox_enabled') && !app()->environment('production'),403,'Internal sandbox is disabled.');
    }
    private function audit(Request $r,string $action,int $id,array $metadata=[]): void
    {
        AuditLog::create(['user_id'=>$r->user()->id,'action'=>'marketplace.'.$action,'subject_type'=>'MarketplaceSandbox','subject_id'=>$id,'metadata'=>$metadata]);
    }
    private function source(string $kind,int $source,int $owner): bool
    {
        $model=match($kind){'skill'=>StudioSkill::class,'agent'=>StudioAgent::class,'workflow'=>StudioWorkflow::class,default=>null};
        return $model && User::find($owner)?->isStaff() && $model::where('owner_id',$owner)->where('archived',false)->whereKey($source)->exists();
    }
    private function versionData(Request $r): array
    {
        $data=$r->validate(['title'=>'required|string|max:120','description'=>'required|string|max:500','price_satang'=>'required|integer|min:0|max:1000000','synthetic'=>'accepted']);
        unset($data['synthetic']);return $data;
    }
    private function listing(int $id,int $owner)
    {
        $listing=DB::table('marketplace_listings')->where('creator_id',$owner)->where('id',$id)->lockForUpdate()->first();
        abort_unless($listing,404);return $listing;
    }
    private function available(int $id)
    {
        $version=DB::table('marketplace_versions as v')->join('marketplace_listings as l','l.id','=','v.listing_id')
            ->where('v.id',$id)->where('v.status','sandbox_approved')->where('l.withdrawn',false)
            ->select('v.*','l.creator_id','l.kind','l.source_id')->lockForUpdate()->first();
        abort_unless($version && $this->source($version->kind,$version->source_id,$version->creator_id),404);
        return $version;
    }
    public function index(Request $r)
    {
        if(!config('marketplace.sandbox_enabled')||app()->environment('production'))return response()->view('admin.marketplace.disabled');
        $owner=$r->user()->id;
        $listings=DB::table('marketplace_listings')->where('creator_id',$owner)->latest()->limit(20)->get();
        $versions=DB::table('marketplace_versions')->whereIn('listing_id',$listings->pluck('id'))->orderByDesc('id')->limit(400)->get()->groupBy('listing_id');
        $catalog=DB::table('marketplace_versions as v')->join('marketplace_listings as l','l.id','=','v.listing_id')
            ->where('v.status','sandbox_approved')->where('l.withdrawn',false)->select('v.id','v.title','v.description','v.price_satang','v.revision','l.kind','l.creator_id','l.source_id')->orderByDesc('v.id')->limit(100)->get()
            ->filter(fn($v)=>$this->source($v->kind,$v->source_id,$v->creator_id));
        $pending=$r->user()->isAdmin()?DB::table('marketplace_versions as v')->join('marketplace_listings as l','l.id','=','v.listing_id')->where('v.status','pending')->where('l.withdrawn',false)->select('v.*','l.creator_id','l.kind')->limit(100)->get():collect();
        $orders=DB::table('marketplace_orders as o')->join('marketplace_versions as v','v.id','=','o.version_id')->where('o.buyer_id',$owner)->select('o.*','v.title','v.revision')->latest('o.id')->limit(100)->get();
        $revenue=DB::table('marketplace_orders as o')->join('marketplace_versions as v','v.id','=','o.version_id')->join('marketplace_listings as l','l.id','=','v.listing_id')->where('l.creator_id',$owner)->selectRaw('COALESCE(SUM(o.creator_share_satang),0) as creator_total, COUNT(*) as sales')->first();
        $membership=DB::table('marketplace_memberships')->where('user_id',$owner)->first();
        $reviews=DB::table('marketplace_reviews as r')->join('marketplace_orders as o','o.id','=','r.order_id')->whereIn('o.version_id',$catalog->pluck('id'))->groupBy('o.version_id')->selectRaw('o.version_id, AVG(r.rating) as average, COUNT(*) as total')->get()->keyBy('version_id');
        $sources=['skill'=>StudioSkill::where('owner_id',$owner)->where('archived',false)->select('id','title as name')->limit(100)->get(),'agent'=>StudioAgent::where('owner_id',$owner)->where('archived',false)->select('id','name')->limit(100)->get(),'workflow'=>StudioWorkflow::where('owner_id',$owner)->where('archived',false)->select('id','name')->limit(100)->get()];
        return response()->view('admin.marketplace.index',compact('listings','versions','catalog','pending','orders','revenue','membership','reviews','sources'))->header('Cache-Control','no-store');
    }
    private function created(Request $r,int $id)
    {return $r->expectsJson()?response()->json(['id'=>$id,'mode'=>'sandbox'],201):redirect()->route('admin.marketplace.index');}
    private function done(Request $r)
    {return $r->expectsJson()?response()->noContent():redirect()->route('admin.marketplace.index');}
    private function addVersion(int $listing,int $revision,array $data): int
    {return DB::table('marketplace_versions')->insertGetId($data+['listing_id'=>$listing,'revision'=>$revision,'status'=>'pending','created_at'=>now(),'updated_at'=>now()]);}
    public function store(Request $r)
    {
        $this->guard();$data=$this->versionData($r);
        $ref=$r->validate(['kind'=>'required|in:skill,agent,workflow','source_id'=>'required|integer|min:1']);
        $owner=$r->user()->id;
        $id=DB::transaction(function()use($r,$data,$ref,$owner){
            User::lockForUpdate()->findOrFail($owner);
            abort_unless($this->source($ref['kind'],$ref['source_id'],$owner),404);
            abort_if(DB::table('marketplace_listings')->where('creator_id',$owner)->count()>=20,422,'Listing limit.');
            abort_if(DB::table('marketplace_listings')->where('creator_id',$owner)->where($ref)->exists(),422,'Already listed.');
            $listing=DB::table('marketplace_listings')->insertGetId($ref+['creator_id'=>$owner,'created_at'=>now(),'updated_at'=>now()]);
            $version=$this->addVersion($listing,1,$data);$this->audit($r,'submitted',$version,['listing_id'=>$listing]);return $version;
        });return $this->created($r,$id);
    }
    public function revise(Request $r,int $id)
    {
        $this->guard();$data=$this->versionData($r);
        $version=DB::transaction(function()use($r,$id,$data){
            $listing=$this->listing($id,$r->user()->id);
            abort_if($listing->withdrawn,409);abort_unless($this->source($listing->kind,$listing->source_id,$listing->creator_id),404);
            $revision=(int)DB::table('marketplace_versions')->where('listing_id',$id)->max('revision')+1;
            abort_if($revision>20,422,'Version limit.');$version=$this->addVersion($id,$revision,$data);$this->audit($r,'submitted',$version,['listing_id'=>$id]);return $version;
        });return $this->created($r,$version);
    }
    public function withdraw(Request $r,int $id)
    {
        $this->guard();DB::transaction(function()use($r,$id){
            $listing=$this->listing($id,$r->user()->id);
            DB::table('marketplace_listings')->where('id',$id)->update(['withdrawn'=>true,'updated_at'=>now()]);
            $this->audit($r,'withdrawn',$id);
        });return $this->done($r);
    }
    public function moderate(Request $r,int $id)
    {
        $this->guard();abort_unless($r->user()->isAdmin(),403);
        $data=$r->validate(['decision'=>'required|in:sandbox_approved,rejected']);
        DB::transaction(function()use($r,$id,$data){
            $v=DB::table('marketplace_versions as v')->join('marketplace_listings as l','l.id','=','v.listing_id')->where('v.id',$id)->where('l.withdrawn',false)->select('v.*','l.creator_id','l.kind','l.source_id')->lockForUpdate()->first();
            abort_unless($v,404);abort_if($v->creator_id===$r->user()->id,403,'Independent reviewer required.');abort_unless($v->status==='pending',409);
            if($data['decision']==='sandbox_approved')abort_unless($this->source($v->kind,$v->source_id,$v->creator_id),404);
            DB::table('marketplace_versions')->where('id',$id)->update(['status'=>$data['decision'],'reviewer_id'=>$r->user()->id,'reviewed_at'=>now(),'updated_at'=>now()]);
            $this->audit($r,'moderated',$id,['decision'=>$data['decision'],'content_release'=>false]);
        });return $this->done($r);
    }
    public function purchase(Request $r,int $id)
    {
        $this->guard();$buyer=$r->user()->id;
        $order=DB::transaction(function()use($r,$buyer,$id){
            User::lockForUpdate()->findOrFail($buyer);
            $v=$this->available($id);abort_if($v->creator_id===$buyer,422,'Cannot purchase own product.');
            $existing=DB::table('marketplace_orders')->where('buyer_id',$buyer)->where('version_id',$id)->first();
            if($existing)return $existing->id;
            abort_if(DB::table('marketplace_orders')->where('buyer_id',$buyer)->count()>=100,422,'Sandbox order limit.');
            $price=(int)$v->price_satang;$share=intdiv($price*80,100);
            $order=DB::table('marketplace_orders')->insertGetId(['version_id'=>$id,'buyer_id'=>$buyer,'price_satang'=>$price,'creator_share_satang'=>$share,'platform_share_satang'=>$price-$share,'payment_mode'=>'sandbox','created_at'=>now(),'updated_at'=>now()]);
            $this->audit($r,'sandbox_purchase',$order,['version_id'=>$id,'price_satang'=>$price]);return $order;
        });return $this->created($r,$order);
    }
    public function join(Request $r)
    {
        $this->guard();$owner=$r->user()->id;
        $id=DB::transaction(function()use($r,$owner){
            User::lockForUpdate()->findOrFail($owner);
            $membership=DB::table('marketplace_memberships')->where('user_id',$owner)->lockForUpdate()->first();
            if($membership && now()->lt(\Illuminate\Support\Carbon::parse($membership->expires_at)))return $membership->id;
            $data=['expires_at'=>now()->addDays(30),'credits_remaining'=>10,'price_satang'=>9900,'updated_at'=>now()];
            if($membership){DB::table('marketplace_memberships')->where('id',$membership->id)->update($data);$id=$membership->id;}
            else $id=DB::table('marketplace_memberships')->insertGetId($data+['user_id'=>$owner,'created_at'=>now()]);
            $this->audit($r,'sandbox_membership',$id);return $id;
        });return $this->created($r,$id);
    }
    public function run(Request $r,int $id,Gateway $gateway)
    {
        $this->guard();$data=$r->validate(['input'=>'required|string|max:1000']);$owner=$r->user()->id;
        $result=DB::transaction(function()use($r,$id,$owner,$data,$gateway){
            User::lockForUpdate()->findOrFail($owner);
            $order=DB::table('marketplace_orders')->where('buyer_id',$owner)->where('id',$id)->first();abort_unless($order,404);
            $v=$this->available($order->version_id);
            $m=DB::table('marketplace_memberships')->where('user_id',$owner)->lockForUpdate()->first();
            abort_unless($m && now()->lt(\Illuminate\Support\Carbon::parse($m->expires_at)) && $m->credits_remaining>0,429,'Active sandbox membership and credits required.');
            // Generic synthetic demo ONLY. Never read creator prompts, graphs, knowledge or credentials.
            $result=$gateway->execute('openai',['mode'=>'mock','model'=>'mock-openai'],'Synthetic marketplace '.$v->kind.' demonstration',$data['input'],'playground');
            DB::table('marketplace_memberships')->where('id',$m->id)->decrement('credits_remaining');
            $run=DB::table('marketplace_runs')->insertGetId(['order_id'=>$id,'input_tokens'=>$result['input_tokens'],'output_tokens'=>$result['output_tokens'],'created_at'=>now(),'updated_at'=>now()]);
            $this->audit($r,'sandbox_run',$run,['order_id'=>$id]);return $result+['mode'=>'mock','kind'=>$v->kind,'credits_remaining'=>$m->credits_remaining-1];
        });return $r->expectsJson()?response()->json($result)->header('Cache-Control','no-store'):response()->view('admin.marketplace.result',$result)->header('Cache-Control','no-store');
    }
    public function review(Request $r,int $id)
    {
        $this->guard();$data=$r->validate(['rating'=>'required|integer|min:1|max:5','comment'=>'nullable|string|max:500']);$owner=$r->user()->id;
        DB::transaction(function()use($r,$id,$data,$owner){
            User::lockForUpdate()->findOrFail($owner);
            $order=DB::table('marketplace_orders')->where('buyer_id',$owner)->where('id',$id)->first();abort_unless($order,404);
            $this->available($order->version_id);abort_unless(DB::table('marketplace_runs')->where('order_id',$id)->exists(),422,'Run demo before rating.');
            DB::table('marketplace_reviews')->updateOrInsert(['order_id'=>$id],$data+['updated_at'=>now(),'created_at'=>now()]);
            $this->audit($r,'reviewed',$id,['rating'=>$data['rating']]);
        });return $this->done($r);
    }
}
