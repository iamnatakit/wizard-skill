<?php
namespace App\Services\Saas;

use App\Models\{AuditLog,User};
use Illuminate\Support\Facades\DB;

class Context
{
    public function enabled(): bool
    {return (bool)config('saas.sandbox_enabled') && !app()->environment('production');}
    public function guard(User $user): void
    {abort_unless($this->enabled() && $user->status==='active',403,'Tenant sandbox unavailable.');}
    public function platform(User $user): void
    {$this->guard($user);abort_unless($user->isAdmin(),403);}
    // No platform administrator override. Each organization is an explicit membership boundary.
    // Mutations take the tenant row lock before reading membership and other tenant records.
    public function tenant(User $user,int $id,array $roles=[],bool $lock=false): array
    {
        $this->guard($user);
        $q=DB::table('saas_tenants')->where('id',$id);
        $tenant=($lock?$q->lockForUpdate():$q)->first();
        abort_unless($tenant,404);
        $member=DB::table('saas_members')->where('tenant_id',$id)->where('user_id',$user->id)->first();
        abort_unless($member,404);abort_if($tenant->suspended,403,'Organization suspended.');
        abort_if($roles&&!in_array($member->role,$roles,true),403);
        return [$tenant,$member];
    }
    public function subscription(int $tenant): ?object
    {
        return DB::table('saas_subscriptions as s')->join('saas_plans as p','p.id','=','s.plan_id')
            ->where('s.tenant_id',$tenant)->where('s.starts_at','<=',now())->where('s.expires_at','>',now())
            ->select('s.*','p.name as plan_name','p.max_seats','p.max_assets','p.max_runs','p.max_tokens','p.max_cost_microusd','p.allow_skill','p.allow_agent','p.allow_workflow')->orderByDesc('s.id')->first();
    }
    public function entitled(int $tenant,?string $kind=null): object
    {
        $sub=$this->subscription($tenant);abort_unless($sub,403,'Active sandbox subscription required.');
        if($kind!==null){abort_unless(in_array($kind,['skill','agent','workflow'],true)&&$sub->{'allow_'.$kind},403,'Feature not entitled.');}
        return $sub;
    }
    public function audit(User $user,int $tenant,string $action,string $type,int $id): void
    {
        DB::table('saas_audits')->insert(['tenant_id'=>$tenant,'actor_id'=>$user->id,'action'=>$action,'subject_type'=>$type,'subject_id'=>$id,'created_at'=>now(),'updated_at'=>now()]);
    }
    public function platformAudit(User $user,string $action,string $type,int $id): void
    {
        AuditLog::create(['user_id'=>$user->id,'action'=>'saas.'.$action,'subject_type'=>$type,'subject_id'=>$id,'metadata'=>['mode'=>'sandbox']]);
    }
}
