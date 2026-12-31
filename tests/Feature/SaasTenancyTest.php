<?php
namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\{DB,Http};
use Illuminate\Database\QueryException;
use Tests\TestCase;

class SaasTenancyTest extends TestCase
{
    private function user(string $role='user',string $status='active'): User
    {return User::factory()->create(['role'=>$role,'status'=>$status]);}
    private function enable(): void {config(['saas.sandbox_enabled'=>true]);}
    private function tenant(User $admin,User $owner,string $slug): int
    {return $this->actingAs($admin)->postJson('/saas/platform/tenants',['name'=>'Tenant '.$slug,'slug'=>$slug,'owner_id'=>$owner->id])->assertCreated()->json('id');}
    private function plan(string $code='sandbox-team'): int
    {return DB::table('saas_plans')->where('code',$code)->value('id');}
    private function subscribe(User $owner,int $tenant,?int $plan=null): int
    {return $this->actingAs($owner)->postJson('/saas/tenants/'.$tenant.'/subscribe',['plan_id'=>$plan??$this->plan()])->assertCreated()->json('id');}
    private function asset(int $tenant,string $kind='skill',string $name='Synthetic asset'): int
    {return $this->postJson('/saas/tenants/'.$tenant.'/assets',['kind'=>$kind,'name'=>$name,'instructions'=>'PRIVATE TENANT INSTRUCTIONS'])->assertCreated()->json('id');}
    private function add(int $tenant,User $user,string $role): void
    {$this->postJson('/saas/tenants/'.$tenant.'/members',['user_id'=>$user->id,'role'=>$role])->assertNoContent();}
    private function customPlan(User $admin,array $overrides=[]): int
    {
        $data=$overrides+['code'=>'tiny','name'=>'Tiny Sandbox','price_satang'=>1000,'max_seats'=>2,'max_assets'=>1,'max_runs'=>1,'max_tokens'=>2000,'max_cost_microusd'=>20000,'allow_skill'=>true,'allow_agent'=>false,'allow_workflow'=>false];
        return $this->actingAs($admin)->postJson('/saas/platform/plans',$data)->assertCreated()->json('id');
    }
    public function test_sandbox_gate_platform_authorization_and_production_block(): void
    {
        $admin=$this->user('admin');$regular=$this->user();
        $this->get('/saas')->assertRedirect(route('login'));
        $this->actingAs($regular)->get('/saas')->assertOk()->assertSee('SaaS sandbox is disabled');
        $this->actingAs($admin)->get('/saas/platform')->assertForbidden();
        $this->enable();
        $this->actingAs($regular)->get('/saas/platform')->assertForbidden();
        $this->get('/saas')->assertOk()->assertSee('My Organizations');
        $this->get('/account')->assertOk()->assertSee('Organizations');
        $this->actingAs($this->user('user','pending'))->get('/saas')->assertForbidden();
        $this->actingAs($admin)->get('/saas/platform')->assertOk()->assertSee('Super Admin');
        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);
        $this->app->instance('env','production');
        try {
            $this->get('/saas')->assertOk()->assertSee('SaaS sandbox is disabled');
            $this->postJson('/saas/platform/tenants',['name'=>'Blocked','slug'=>'blocked','owner_id'=>$regular->id])->assertForbidden();
        }finally{$this->app->instance('env','testing');}
    }
    public function test_two_tenants_isolation_and_no_platform_bypass(): void
    {
        $this->enable();$admin=$this->user('admin');$alice=$this->user();$bob=$this->user();
        $a=$this->tenant($admin,$alice,'alpha');$b=$this->tenant($admin,$bob,'beta');
        $this->subscribe($alice,$a);$assetA=$this->asset($a,'skill','ALPHA WORKSPACE SECRET');
        $this->subscribe($bob,$b);$assetB=$this->asset($b,'agent','BETA WORKSPACE SECRET');
        $invoiceB=DB::table('saas_invoices')->where('tenant_id',$b)->value('id');
        $this->actingAs($alice)->get('/saas')->assertOk()->assertSee('Tenant alpha')->assertDontSee('Tenant beta');
        $this->get('/saas/tenants/'.$a)->assertOk()->assertSee('ALPHA WORKSPACE SECRET')->assertDontSee('BETA WORKSPACE SECRET')->assertDontSee('PRIVATE TENANT INSTRUCTIONS');
        $this->get('/saas/tenants/'.$b)->assertNotFound();
        $this->get('/saas/tenants/'.$a.'/assets/'.$assetB)->assertNotFound();
        $this->putJson('/saas/tenants/'.$a.'/assets/'.$assetB,['name'=>'bad','instructions'=>'bad'])->assertNotFound();
        $this->deleteJson('/saas/tenants/'.$a.'/assets/'.$assetB)->assertNotFound();
        $this->postJson('/saas/tenants/'.$a.'/assets/'.$assetB.'/run',['input'=>'bad'])->assertNotFound();
        $this->getJson('/saas/tenants/'.$a.'/invoices/'.$invoiceB)->assertNotFound();
        $this->get('/saas/tenants/'.$a.'/assets/'.$assetA)->assertOk()->assertSee('PRIVATE TENANT INSTRUCTIONS');
        $this->assertStringNotContainsString('PRIVATE TENANT INSTRUCTIONS',DB::table('saas_assets')->find($assetA)->instructions);
        $this->actingAs($admin)->get('/saas/tenants/'.$a)->assertNotFound();
        $this->get('/saas/platform')->assertOk()->assertDontSee('ALPHA WORKSPACE SECRET')->assertDontSee('BETA WORKSPACE SECRET');
        $this->patchJson('/saas/platform/tenants/'.$a,['suspended'=>true])->assertNoContent();
        $this->actingAs($alice)->get('/saas/tenants/'.$a)->assertForbidden();
        $this->actingAs($admin)->patchJson('/saas/platform/tenants/'.$a,['suspended'=>false])->assertNoContent();
        $this->actingAs($alice)->get('/saas/tenants/'.$a)->assertOk();
        $this->assertDatabaseHas('saas_audits',['tenant_id'=>$a,'action'=>'tenant.suspended']);
    }
    public function test_team_roles_seats_revocation_and_owner_protection(): void
    {
        $this->enable();$admin=$this->user('admin');$owner=$this->user();$viewer=$this->user();$editor=$this->user();$other=$this->user();
        $id=$this->tenant($admin,$owner,'roles');$this->subscribe($owner,$id,$this->plan('sandbox-starter'));$asset=$this->asset($id);
        $this->add($id,$viewer,'viewer');$this->add($id,$editor,'editor');
        $this->postJson('/saas/tenants/'.$id.'/members',['user_id'=>$other->id,'role'=>'viewer'])->assertUnprocessable();
        $this->postJson('/saas/tenants/'.$id.'/members',['user_id'=>$owner->id,'role'=>'viewer'])->assertForbidden();
        $this->deleteJson('/saas/tenants/'.$id.'/members/'.$owner->id)->assertForbidden();
        $this->actingAs($viewer)->get('/saas/tenants/'.$id)->assertOk()->assertDontSee('Tenant Audit Log')->assertDontSee('PRIVATE TENANT INSTRUCTIONS')->assertDontSee('Billing &amp; Invoices',false);
        $this->get('/saas/tenants/'.$id.'/assets/'.$asset)->assertForbidden();
        $this->postJson('/saas/tenants/'.$id.'/assets/'.$asset.'/run',['input'=>'x'])->assertForbidden();
        $this->postJson('/saas/tenants/'.$id.'/members',['user_id'=>$other->id,'role'=>'manager'])->assertForbidden();
        $this->actingAs($editor)->putJson('/saas/tenants/'.$id.'/assets/'.$asset,['name'=>'Edited','instructions'=>'New synthetic'])->assertNoContent();
        $this->deleteJson('/saas/tenants/'.$id.'/assets/'.$asset)->assertForbidden();
        $this->postJson('/saas/tenants/'.$id.'/assets/'.$asset.'/run',['input'=>'demo'])->assertOk();
        $this->actingAs($owner)->postJson('/saas/tenants/'.$id.'/members',['user_id'=>$editor->id,'role'=>'manager'])->assertNoContent();
        $this->actingAs($editor)->get('/saas/tenants/'.$id)->assertOk()->assertSee('Tenant Audit Log');
        $this->deleteJson('/saas/tenants/'.$id.'/assets/'.$asset)->assertNoContent();
        $this->actingAs($owner)->deleteJson('/saas/tenants/'.$id.'/members/'.$editor->id)->assertNoContent();
        $this->actingAs($editor)->get('/saas/tenants/'.$id)->assertNotFound();
    }
    public function test_packages_billing_idempotency_quota_and_expiration(): void
    {
        $this->enable();Http::fake();config(['studio.live'=>true,'studio.providers.openai.key'=>'fake','studio.providers.openai.model'=>'fake']);
        $admin=$this->user('admin');$owner=$this->user();$id=$this->tenant($admin,$owner,'quota');$plan=$this->customPlan($admin);
        $sub=$this->subscribe($owner,$id,$plan);
        $this->postJson('/saas/tenants/'.$id.'/subscribe',['plan_id'=>$plan,'price_satang'=>1])->assertCreated()->assertJsonPath('id',$sub);
        $this->assertDatabaseCount('saas_invoices',1);
        $inv=DB::table('saas_invoices')->where('tenant_id',$id)->first();
        $this->getJson('/saas/tenants/'.$id.'/invoices/'.$inv->id)->assertOk()->assertJsonPath('amount_satang',1000)->assertJsonPath('status','sandbox_paid');
        $this->get('/saas/tenants/'.$id.'/invoices/'.$inv->id)->assertOk()->assertSee('not a tax invoice');
        $this->postJson('/saas/tenants/'.$id.'/subscribe',['plan_id'=>$this->plan()])->assertStatus(409);
        $this->postJson('/saas/tenants/'.$id.'/assets',['kind'=>'agent','name'=>'Denied','instructions'=>'mock'])->assertForbidden();
        $asset=$this->asset($id);
        $this->postJson('/saas/tenants/'.$id.'/assets',['kind'=>'skill','name'=>'Over limit','instructions'=>'mock'])->assertUnprocessable();
        $this->postJson('/saas/tenants/'.$id.'/assets/'.$asset.'/run',['input'=>'tenant confidential test'])->assertOk()->assertJsonPath('mode','mock')->assertJsonPath('cost_microusd',0);
        $this->postJson('/saas/tenants/'.$id.'/assets/'.$asset.'/run',['input'=>'quota'])->assertStatus(429);
        $this->assertDatabaseHas('saas_subscriptions',['id'=>$sub,'runs_used'=>1]);
        $this->assertDatabaseCount('saas_runs',1);
        $this->assertStringNotContainsString('tenant confidential test',json_encode(DB::table('saas_runs')->get()));
        $this->assertStringNotContainsString('tenant confidential test',json_encode(DB::table('saas_audits')->get()));
        DB::table('saas_subscriptions')->where('id',$sub)->update(['expires_at'=>now()->subDay()]);
        $this->postJson('/saas/tenants/'.$id.'/assets/'.$asset.'/run',['input'=>'expired'])->assertForbidden();
        $renew=$this->subscribe($owner,$id,$this->plan());
        $this->assertNotSame($sub,$renew);$this->assertDatabaseCount('saas_invoices',2);
        $this->assertDatabaseHas('saas_subscriptions',['id'=>$renew,'runs_used'=>0]);
        $this->asset($id,'workflow');
        Http::assertNothingSent();
    }
    public function test_token_and_cost_budget_atomic_and_plan_status(): void
    {
        $this->enable();$admin=$this->user('admin');$owner=$this->user();$id=$this->tenant($admin,$owner,'token');
        $plan=$this->customPlan($admin,['code'=>'tokens','max_runs'=>10,'max_tokens'=>1]);
        $sub=$this->subscribe($owner,$id,$plan);$asset=$this->asset($id);
        $this->postJson('/saas/tenants/'.$id.'/assets/'.$asset.'/run',['input'=>'denied'])->assertStatus(429);
        $this->assertDatabaseHas('saas_subscriptions',['id'=>$sub,'runs_used'=>0,'tokens_used'=>0,'estimated_cost_microusd'=>0]);
        $this->assertDatabaseCount('saas_runs',0);
        $this->actingAs($admin)->patchJson('/saas/platform/plans/'.$plan,['active'=>false])->assertNoContent();
        $this->actingAs($owner)->postJson('/saas/tenants/'.$id.'/subscribe',['plan_id'=>$plan])->assertCreated()->assertJsonPath('id',$sub);
        DB::table('saas_subscriptions')->where('id',$sub)->update(['expires_at'=>now()->subDay()]);
        $this->postJson('/saas/tenants/'.$id.'/subscribe',['plan_id'=>$plan])->assertNotFound();
        $costPlan=$this->customPlan($admin,['code'=>'cost','max_cost_microusd'=>1,'max_runs'=>10]);
        $costSub=$this->subscribe($owner,$id,$costPlan);
        $this->postJson('/saas/tenants/'.$id.'/assets/'.$asset.'/run',['input'=>'denied'])->assertStatus(429);
        $this->assertDatabaseHas('saas_subscriptions',['id'=>$costSub,'runs_used'=>0,'tokens_used'=>0,'estimated_cost_microusd'=>0]);
        $this->assertDatabaseCount('saas_runs',0);
    }
    public function test_database_composite_foreign_keys_reject_cross_tenant_reference(): void
    {
        $this->enable();$admin=$this->user('admin');$aUser=$this->user();$bUser=$this->user();
        $a=$this->tenant($admin,$aUser,'fk-a');$b=$this->tenant($admin,$bUser,'fk-b');
        $subA=$this->subscribe($aUser,$a);$this->asset($a);$this->subscribe($bUser,$b);$assetB=$this->asset($b);
        try {
            DB::table('saas_runs')->insert(['tenant_id'=>$a,'subscription_id'=>$subA,'asset_id'=>$assetB,'actor_id'=>$aUser->id,'input_tokens'=>1,'output_tokens'=>1,'estimated_cost_microusd'=>1,'actual_cost_microusd'=>0,'created_at'=>now(),'updated_at'=>now()]);
            $this->fail('Cross-tenant composite FK should reject row.');
        }catch(QueryException $e){$this->assertDatabaseCount('saas_runs',0);}
    }
}
