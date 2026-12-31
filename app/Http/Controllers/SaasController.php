<?php
namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Saas\Context;
use App\Services\Studio\Gateway;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Crypt,DB};
use Illuminate\Support\Str;

class SaasController extends Controller
{
    private const EDIT=['owner','manager','editor'];
    private const TEAM=['owner','manager'];
    public function __construct(private Context $ctx) {}
    private function created(Request $r,int $id,string $route='saas.index',array $params=[])
    {return $r->expectsJson()?response()->json(['id'=>$id,'mode'=>'sandbox'],201):redirect()->route($route,$params);}
    private function done(Request $r,string $route='saas.index',array $params=[])
    {return $r->expectsJson()?response()->noContent():redirect()->route($route,$params);}
    public function index(Request $r)
    {
        abort_unless($r->user()->status==='active',403);
        if(!$this->ctx->enabled())return response()->view('saas.disabled');
        $tenants=DB::table('saas_members as m')->join('saas_tenants as t','t.id','=','m.tenant_id')->where('m.user_id',$r->user()->id)->select('t.id','t.name','t.suspended','m.role')->orderBy('t.name')->limit(100)->get();
        return response()->view('saas.index',compact('tenants'))->header('Cache-Control','no-store');
    }
    public function platform(Request $r)
    {
        $this->ctx->platform($r->user());
        // Platform dashboard exposes administration metadata, not workspace contents or tenant audit details.
        $tenants=DB::table('saas_tenants')->latest()->limit(100)->get();$plans=DB::table('saas_plans')->orderBy('id')->limit(100)->get();
        $stats=['tenants'=>DB::table('saas_tenants')->count(),'suspended'=>DB::table('saas_tenants')->where('suspended',true)->count(),'subscriptions'=>DB::table('saas_subscriptions')->where('expires_at','>',now())->count(),'simulated_satang'=>DB::table('saas_invoices')->sum('amount_satang')];
        return response()->view('saas.platform',compact('tenants','plans','stats'))->header('Cache-Control','no-store');
    }
    public function createTenant(Request $r)
    {
        $this->ctx->platform($r->user());
        $d=$r->validate(['name'=>'required|string|max:120','slug'=>'required|string|max:80|regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/D|unique:saas_tenants,slug','owner_id'=>'required|integer|min:1']);
        $id=DB::transaction(function()use($r,$d){
            $owner=User::where('status','active')->lockForUpdate()->findOrFail($d['owner_id']);
            $id=DB::table('saas_tenants')->insertGetId(['name'=>$d['name'],'slug'=>$d['slug'],'created_at'=>now(),'updated_at'=>now()]);
            DB::table('saas_members')->insert(['tenant_id'=>$id,'user_id'=>$owner->id,'role'=>'owner','created_at'=>now(),'updated_at'=>now()]);
            $this->ctx->audit($r->user(),$id,'tenant.created','tenant',$id);$this->ctx->platformAudit($r->user(),'tenant.created','SaasTenant',$id);return $id;
        });return $this->created($r,$id,'saas.platform');
    }
    public function suspend(Request $r,int $id)
    {
        $this->ctx->platform($r->user());$d=$r->validate(['suspended'=>'required|boolean']);
        DB::transaction(function()use($r,$id,$d){
            abort_unless(DB::table('saas_tenants')->where('id',$id)->lockForUpdate()->first(),404);
            DB::table('saas_tenants')->where('id',$id)->update(['suspended'=>$d['suspended'],'updated_at'=>now()]);
            $action=$d['suspended']?'tenant.suspended':'tenant.resumed';$this->ctx->audit($r->user(),$id,$action,'tenant',$id);$this->ctx->platformAudit($r->user(),$action,'SaasTenant',$id);
        });return $this->done($r,'saas.platform');
    }
    public function createPlan(Request $r)
    {
        $this->ctx->platform($r->user());
        $d=$r->validate(['code'=>'required|string|max:40|regex:/^[a-z0-9-]+$/D|unique:saas_plans,code','name'=>'required|string|max:100','price_satang'=>'required|integer|min:0|max:10000000','max_seats'=>'required|integer|min:1|max:100','max_assets'=>'required|integer|min:1|max:200','max_runs'=>'required|integer|min:1|max:10000','max_tokens'=>'required|integer|min:1|max:10000000','max_cost_microusd'=>'required|integer|min:1|max:100000000','allow_skill'=>'required|boolean','allow_agent'=>'required|boolean','allow_workflow'=>'required|boolean']);
        $id=DB::transaction(function()use($r,$d){$id=DB::table('saas_plans')->insertGetId($d+['active'=>true,'created_at'=>now(),'updated_at'=>now()]);$this->ctx->platformAudit($r->user(),'plan.created','SaasPlan',$id);return $id;});
        return $this->created($r,$id,'saas.platform');
    }
    public function planStatus(Request $r,int $id)
    {
        $this->ctx->platform($r->user());$d=$r->validate(['active'=>'required|boolean']);
        DB::transaction(function()use($r,$id,$d){
            abort_unless(DB::table('saas_plans')->where('id',$id)->lockForUpdate()->first(),404);
            DB::table('saas_plans')->where('id',$id)->update(['active'=>$d['active'],'updated_at'=>now()]);$this->ctx->platformAudit($r->user(),'plan.status','SaasPlan',$id);
        });return $this->done($r,'saas.platform');
    }
    public function workspace(Request $r,int $id)
    {
        [$tenant,$member]=$this->ctx->tenant($r->user(),$id);
        $sub=$this->ctx->subscription($id);
        $assets=DB::table('saas_assets')->where('tenant_id',$id)->where('archived',false)->select('id','kind','name','created_at')->orderByDesc('id')->limit(200)->get();
        // Tenant viewers can see workspace asset metadata, but not prompts, team identities, billing or audit.
        $members=in_array($member->role,self::TEAM,true)?DB::table('saas_members as m')->join('users as u','u.id','=','m.user_id')->where('m.tenant_id',$id)->select('m.user_id','m.role','u.name','u.status')->orderBy('m.id')->limit(100)->get():collect();
        $plans=$member->role==='owner'?DB::table('saas_plans')->where('active',true)->orderBy('id')->limit(100)->get():collect();
        $invoices=$member->role==='owner'?DB::table('saas_invoices')->where('tenant_id',$id)->latest()->limit(50)->get():collect();
        $audits=in_array($member->role,self::TEAM,true)?DB::table('saas_audits')->where('tenant_id',$id)->orderByDesc('id')->limit(100)->get():collect();
        $runs=in_array($member->role,self::TEAM,true)?DB::table('saas_runs')->where('tenant_id',$id)->orderByDesc('id')->limit(100)->get():collect();
        return response()->view('saas.workspace',compact('tenant','member','sub','assets','members','plans','invoices','audits','runs'))->header('Cache-Control','no-store');
    }
    public function rename(Request $r,int $id)
    {
        $d=$r->validate(['name'=>'required|string|max:120']);
        DB::transaction(function()use($r,$id,$d){$this->ctx->tenant($r->user(),$id,['owner'],true);DB::table('saas_tenants')->where('id',$id)->update($d+['updated_at'=>now()]);$this->ctx->audit($r->user(),$id,'tenant.renamed','tenant',$id);});
        return $this->done($r,'saas.workspace',[$id]);
    }
    public function subscribe(Request $r,int $id)
    {
        $d=$r->validate(['plan_id'=>'required|integer|min:1']);
        $sub=DB::transaction(function()use($r,$id,$d){
            $this->ctx->tenant($r->user(),$id,['owner'],true);
            if($current=$this->ctx->subscription($id)){abort_unless((int)$current->plan_id===(int)$d['plan_id'],409,'Plan changes at term expiry.');return $current->id;}
            $plan=DB::table('saas_plans')->where('id',$d['plan_id'])->where('active',true)->lockForUpdate()->first();abort_unless($plan,404);
            abort_if(DB::table('saas_members')->where('tenant_id',$id)->count()>$plan->max_seats||DB::table('saas_assets')->where('tenant_id',$id)->where('archived',false)->count()>$plan->max_assets,422,'Existing seats/assets exceed package.');
            $sub=DB::table('saas_subscriptions')->insertGetId(['tenant_id'=>$id,'plan_id'=>$plan->id,'starts_at'=>now(),'expires_at'=>now()->addDays(30),'created_at'=>now(),'updated_at'=>now()]);
            $invoice=DB::table('saas_invoices')->insertGetId(['tenant_id'=>$id,'subscription_id'=>$sub,'number'=>'SBX-'.Str::uuid(),'amount_satang'=>$plan->price_satang,'status'=>'sandbox_paid','created_at'=>now(),'updated_at'=>now()]);
            $this->ctx->audit($r->user(),$id,'subscription.started','subscription',$sub);$this->ctx->audit($r->user(),$id,'invoice.simulated','invoice',$invoice);return $sub;
        });return $this->created($r,$sub,'saas.workspace',[$id]);
    }
    public function putMember(Request $r,int $id)
    {
        $d=$r->validate(['user_id'=>'required|integer|min:1','role'=>'required|in:manager,editor,viewer']);$user=(int)$d['user_id'];
        DB::transaction(function()use($r,$id,$user,$d){
            $this->ctx->tenant($r->user(),$id,['owner'],true);
            abort_unless(User::where('status','active')->whereKey($user)->exists(),404);
            $m=DB::table('saas_members')->where('tenant_id',$id)->where('user_id',$user)->first();abort_if($m?->role==='owner',403,'Owner cannot be changed.');
            if(!$m){$sub=$this->ctx->entitled($id);abort_if(DB::table('saas_members')->where('tenant_id',$id)->count()>=$sub->max_seats,422,'Seat limit.');}
            DB::table('saas_members')->updateOrInsert(['tenant_id'=>$id,'user_id'=>$user],['role'=>$d['role'],'updated_at'=>now(),'created_at'=>now()]);
            $this->ctx->audit($r->user(),$id,'member.saved','user',$user);
        });return $this->done($r,'saas.workspace',[$id]);
    }
    public function removeMember(Request $r,int $id,int $user)
    {
        DB::transaction(function()use($r,$id,$user){
            $this->ctx->tenant($r->user(),$id,['owner'],true);$m=DB::table('saas_members')->where('tenant_id',$id)->where('user_id',$user)->first();abort_unless($m,404);abort_if($m->role==='owner',403);
            DB::table('saas_members')->where('tenant_id',$id)->where('user_id',$user)->delete();$this->ctx->audit($r->user(),$id,'member.removed','user',$user);
        });return $this->done($r,'saas.workspace',[$id]);
    }
    private function asset(int $tenant,int $asset): object
    {
        $a=DB::table('saas_assets')->where('tenant_id',$tenant)->where('id',$asset)->where('archived',false)->first();abort_unless($a,404);return $a;
    }
    public function createAsset(Request $r,int $id)
    {
        $d=$r->validate(['kind'=>'required|in:skill,agent,workflow','name'=>'required|string|max:120','instructions'=>'required|string|max:2000']);
        $asset=DB::transaction(function()use($r,$id,$d){
            $this->ctx->tenant($r->user(),$id,self::EDIT,true);$sub=$this->ctx->entitled($id,$d['kind']);
            abort_if(DB::table('saas_assets')->where('tenant_id',$id)->where('archived',false)->count()>=$sub->max_assets,422,'Workspace asset limit.');
            // Bound retained archived records too; no content from legacy Studio or Marketplace is copied.
            abort_if(DB::table('saas_assets')->where('tenant_id',$id)->count()>=1000,422,'Lifetime sandbox asset limit.');
            $a=DB::table('saas_assets')->insertGetId(['tenant_id'=>$id,'created_by'=>$r->user()->id,'kind'=>$d['kind'],'name'=>$d['name'],'instructions'=>Crypt::encryptString($d['instructions']),'created_at'=>now(),'updated_at'=>now()]);
            $this->ctx->audit($r->user(),$id,'asset.created','asset',$a);return $a;
        });return $this->created($r,$asset,'saas.workspace',[$id]);
    }
    public function editAsset(Request $r,int $id,int $asset)
    {
        [$tenant,$member]=$this->ctx->tenant($r->user(),$id,self::EDIT);$a=$this->asset($id,$asset);
        $a->instructions=Crypt::decryptString($a->instructions);
        return response()->view('saas.asset',compact('tenant','a'))->header('Cache-Control','no-store');
    }
    public function updateAsset(Request $r,int $id,int $asset)
    {
        $d=$r->validate(['name'=>'required|string|max:120','instructions'=>'required|string|max:2000']);
        DB::transaction(function()use($r,$id,$asset,$d){
            $this->ctx->tenant($r->user(),$id,self::EDIT,true);$a=$this->asset($id,$asset);$this->ctx->entitled($id,$a->kind);
            DB::table('saas_assets')->where('tenant_id',$id)->where('id',$asset)->update(['name'=>$d['name'],'instructions'=>Crypt::encryptString($d['instructions']),'updated_at'=>now()]);
            $this->ctx->audit($r->user(),$id,'asset.updated','asset',$asset);
        });return $this->done($r,'saas.workspace',[$id]);
    }
    public function archiveAsset(Request $r,int $id,int $asset)
    {
        DB::transaction(function()use($r,$id,$asset){
            $this->ctx->tenant($r->user(),$id,self::TEAM,true);$this->asset($id,$asset);
            DB::table('saas_assets')->where('tenant_id',$id)->where('id',$asset)->update(['archived'=>true,'updated_at'=>now()]);
            $this->ctx->audit($r->user(),$id,'asset.archived','asset',$asset);
        });return $this->done($r,'saas.workspace',[$id]);
    }
    public function run(Request $r,int $id,int $asset,Gateway $gateway)
    {
        $d=$r->validate(['input'=>'required|string|max:1000']);
        $result=DB::transaction(function()use($r,$id,$asset,$d,$gateway){
            $this->ctx->tenant($r->user(),$id,self::EDIT,true);$a=$this->asset($id,$asset);$sub=$this->ctx->entitled($id,$a->kind);
            abort_if($sub->runs_used>=$sub->max_runs,429,'Run quota reached.');
            // Only deterministic mock; no actual model, workflow tools or knowledge access.
            $out=$gateway->execute('openai',['mode'=>'mock','model'=>'mock-openai'],Crypt::decryptString($a->instructions),$d['input'],'playground');
            $tokens=$out['input_tokens']+$out['output_tokens'];$estimate=$out['input_tokens']*2+$out['output_tokens']*4;
            abort_if($sub->tokens_used+$tokens>$sub->max_tokens||$sub->estimated_cost_microusd+$estimate>$sub->max_cost_microusd,429,'Token or simulated cost quota reached.');
            $run=DB::table('saas_runs')->insertGetId(['tenant_id'=>$id,'asset_id'=>$asset,'subscription_id'=>$sub->id,'actor_id'=>$r->user()->id,'input_tokens'=>$out['input_tokens'],'output_tokens'=>$out['output_tokens'],'estimated_cost_microusd'=>$estimate,'actual_cost_microusd'=>0,'created_at'=>now(),'updated_at'=>now()]);
            DB::table('saas_subscriptions')->where('tenant_id',$id)->where('id',$sub->id)->update(['runs_used'=>$sub->runs_used+1,'tokens_used'=>$sub->tokens_used+$tokens,'estimated_cost_microusd'=>$sub->estimated_cost_microusd+$estimate,'updated_at'=>now()]);
            $this->ctx->audit($r->user(),$id,'asset.mock_run','run',$run);return $out+['mode'=>'mock','estimated_cost_microusd'=>$estimate,'run_id'=>$run,'tenant_id'=>$id];
        });
        return $r->expectsJson()?response()->json($result)->header('Cache-Control','no-store'):response()->view('saas.result',$result)->header('Cache-Control','no-store');
    }
    public function invoice(Request $r,int $id,int $invoice)
    {
        [$tenant]=$this->ctx->tenant($r->user(),$id,['owner']);
        $invoice=DB::table('saas_invoices')->where('tenant_id',$id)->where('id',$invoice)->first();abort_unless($invoice,404);
        return $r->expectsJson()?response()->json($invoice)->header('Cache-Control','no-store'):response()->view('saas.invoice',compact('tenant','invoice'))->header('Cache-Control','no-store');
    }
}
