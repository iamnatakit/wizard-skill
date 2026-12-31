<?php
namespace Tests\Feature;

use App\Models\{User,StudioSkill,StudioAgent,StudioWorkflow};
use Illuminate\Support\Facades\{DB,Http};
use Tests\TestCase;

class MarketplaceTest extends TestCase
{
    private function user(string $role='sales',string $status='active'): User
    {return User::factory()->create(['role'=>$role,'status'=>$status]);}
    private function enabled(): void {config(['marketplace.sandbox_enabled'=>true]);}
    private function item(User $creator,string $kind='skill'): int
    {
        return match($kind){
            'skill'=>StudioSkill::create(['owner_id'=>$creator->id,'title'=>'Private original','description'=>'Private description'])->id,
            'agent'=>StudioAgent::create(['owner_id'=>$creator->id,'name'=>'Private agent','provider'=>'auto','instructions'=>'PRIVATE PROMPT'])->id,
            'workflow'=>StudioWorkflow::create(['owner_id'=>$creator->id,'name'=>'Private flow','graph'=>['nodes'=>[],'edges'=>[]]])->id,
        };
    }
    private function payload(array $extra=[]): array
    {return $extra+['title'=>'Synthetic listing','description'=>'Synthetic sandbox example','price_satang'=>12345,'synthetic'=>true];}
    private function submit(User $creator,string $kind='skill'): int
    {
        $source=$this->item($creator,$kind);
        return $this->actingAs($creator)->postJson('/admin/marketplace/listings',$this->payload(['kind'=>$kind,'source_id'=>$source]))->assertCreated()->json('id');
    }
    private function approve(int $id,?User $admin=null): void
    {$this->actingAs($admin??$this->user('admin'))->postJson('/admin/marketplace/versions/'.$id.'/moderation',['decision'=>'sandbox_approved'])->assertNoContent();}
    public function test_feature_gate_and_staff_only_access(): void
    {
        $this->get('/admin/marketplace')->assertRedirect(route('login'));
        $staff=$this->user();$this->actingAs($staff)->get('/admin/marketplace')->assertOk()->assertSee('Internal Sandbox is disabled');
        $this->postJson('/admin/marketplace/membership',[])->assertForbidden();
        $this->enabled();$this->actingAs($this->user('user'))->get('/admin/marketplace')->assertForbidden();
        $this->actingAs($this->user('sales','suspended'))->get('/admin/marketplace')->assertForbidden();
        $this->actingAs($staff)->get('/admin/marketplace')->assertOk()->assertSee('Creator Studio');
        // Simulate production while bypassing CSRF middleware only for this test;
        // the production gate must reject a valid authenticated mutation.
        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);
        $this->app->instance('env','production');
        try {
            $this->get('/admin/marketplace')->assertOk()->assertSee('Internal Sandbox is disabled');
            $this->postJson('/admin/marketplace/membership',[])->assertForbidden();
        } finally {$this->app->instance('env','testing');}
    }
    public function test_ownership_independent_approval_and_immutable_versions(): void
    {
        $this->enabled();$creator=$this->user('admin');$other=$this->user();
        $foreign=$this->item($other);
        $this->actingAs($creator)->postJson('/admin/marketplace/listings',$this->payload(['kind'=>'skill','source_id'=>$foreign]))->assertNotFound();
        $v=$this->submit($creator);$listing=DB::table('marketplace_versions')->find($v)->listing_id;
        $this->postJson('/admin/marketplace/versions/'.$v.'/moderation',['decision'=>'sandbox_approved'])->assertForbidden();
        $this->actingAs($other)->postJson('/admin/marketplace/versions/'.$v.'/moderation',['decision'=>'sandbox_approved'])->assertForbidden();
        $this->postJson('/admin/marketplace/versions/'.$v.'/purchase',[])->assertNotFound();
        $this->postJson('/admin/marketplace/listings/'.$listing.'/versions',$this->payload())->assertNotFound();
        $this->approve($v);
        $this->postJson('/admin/marketplace/versions/'.$v.'/moderation',['decision'=>'rejected'])->assertStatus(409);
        $new=$this->actingAs($creator)->postJson('/admin/marketplace/listings/'.$listing.'/versions',$this->payload(['price_satang'=>2000]))->assertCreated()->json('id');
        $this->assertDatabaseHas('marketplace_versions',['id'=>$v,'revision'=>1,'status'=>'sandbox_approved','price_satang'=>12345]);
        $this->assertDatabaseHas('marketplace_versions',['id'=>$new,'revision'=>2,'status'=>'pending','price_satang'=>2000]);
        $this->assertDatabaseHas('audit_logs',['action'=>'marketplace.moderated']);
    }
    public function test_sandbox_orders_idempotency_revenue_credit_and_review(): void
    {
        $this->enabled();Http::fake();config(['studio.live'=>true,'studio.providers.openai.key'=>'fake','studio.providers.openai.model'=>'fake']);
        $creator=$this->user();$buyer=$this->user();$v=$this->submit($creator,'agent');$this->approve($v);
        $this->actingAs($creator)->postJson('/admin/marketplace/versions/'.$v.'/purchase',[])->assertUnprocessable();
        $this->actingAs($buyer)->get('/admin/marketplace')->assertOk()->assertSee('Synthetic listing')->assertDontSee('PRIVATE PROMPT')->assertDontSee('Private agent');
        $order=$this->postJson('/admin/marketplace/versions/'.$v.'/purchase',[])->assertCreated()->json('id');
        $this->postJson('/admin/marketplace/versions/'.$v.'/purchase',['price_satang'=>1])->assertCreated()->assertJsonPath('id',$order);
        $this->assertDatabaseCount('marketplace_orders',1);
        $this->assertDatabaseHas('marketplace_orders',['id'=>$order,'price_satang'=>12345,'creator_share_satang'=>9876,'platform_share_satang'=>2469,'payment_mode'=>'sandbox']);
        $this->putJson('/admin/marketplace/orders/'.$order.'/review',['rating'=>5])->assertUnprocessable();
        $this->postJson('/admin/marketplace/orders/'.$order.'/run',['input'=>'test'])->assertStatus(429);
        $this->postJson('/admin/marketplace/membership',[])->assertCreated();
        $this->postJson('/admin/marketplace/orders/'.$order.'/run',['input'=>'unique private buyer query'])->assertOk()->assertJsonPath('mode','mock')->assertJsonPath('credits_remaining',9);
        $this->postJson('/admin/marketplace/membership',[])->assertCreated();
        $this->assertDatabaseHas('marketplace_memberships',['user_id'=>$buyer->id,'credits_remaining'=>9]);
        $this->putJson('/admin/marketplace/orders/'.$order.'/review',['rating'=>5,'comment'=>'Demo only'])->assertNoContent();
        $this->putJson('/admin/marketplace/orders/'.$order.'/review',['rating'=>4])->assertNoContent();
        $this->assertDatabaseCount('marketplace_reviews',1);
        $this->assertDatabaseHas('marketplace_reviews',['order_id'=>$order,'rating'=>4]);
        $this->assertStringNotContainsString('unique private buyer query',json_encode(DB::table('marketplace_runs')->get()));
        $this->actingAs($creator)->get('/admin/marketplace')->assertOk()->assertSee('98.76');
        $this->postJson('/admin/marketplace/orders/'.$order.'/run',['input'=>'test'])->assertNotFound();
        Http::assertNothingSent();
    }
    public function test_withdrawal_rejection_expiry_and_exhausted_credits(): void
    {
        $this->enabled();$creator=$this->user();$buyer=$this->user();$v=$this->submit($creator,'workflow');$this->approve($v);
        $listing=DB::table('marketplace_versions')->find($v)->listing_id;
        $this->actingAs($buyer);$order=$this->postJson('/admin/marketplace/versions/'.$v.'/purchase',[])->assertCreated()->json('id');
        $this->postJson('/admin/marketplace/membership',[])->assertCreated();
        DB::table('marketplace_memberships')->where('user_id',$buyer->id)->update(['credits_remaining'=>0]);
        $this->postJson('/admin/marketplace/orders/'.$order.'/run',['input'=>'test'])->assertStatus(429);
        $this->postJson('/admin/marketplace/membership',[])->assertCreated();
        $this->assertDatabaseHas('marketplace_memberships',['user_id'=>$buyer->id,'credits_remaining'=>0]);
        DB::table('marketplace_memberships')->where('user_id',$buyer->id)->update(['expires_at'=>now()->subDay()]);
        $this->postJson('/admin/marketplace/orders/'.$order.'/run',['input'=>'test'])->assertStatus(429);
        $this->postJson('/admin/marketplace/membership',[])->assertCreated();
        $this->assertDatabaseHas('marketplace_memberships',['user_id'=>$buyer->id,'credits_remaining'=>10]);
        $this->postJson('/admin/marketplace/orders/'.$order.'/run',['input'=>'test'])->assertOk()->assertJsonPath('kind','workflow');
        $new=$this->actingAs($creator)->postJson('/admin/marketplace/listings/'.$listing.'/versions',$this->payload())->assertCreated()->json('id');
        $this->actingAs($this->user('admin'))->postJson('/admin/marketplace/versions/'.$new.'/moderation',['decision'=>'rejected'])->assertNoContent();
        $this->actingAs($buyer)->postJson('/admin/marketplace/versions/'.$new.'/purchase',[])->assertNotFound();
        $this->actingAs($creator)->deleteJson('/admin/marketplace/listings/'.$listing)->assertNoContent();
        $this->actingAs($buyer)->postJson('/admin/marketplace/orders/'.$order.'/run',['input'=>'test'])->assertNotFound();
    }
    public function test_validation_and_source_archival_block_access(): void
    {
        $this->enabled();$creator=$this->user();$buyer=$this->user();$source=$this->item($creator);
        $this->actingAs($creator)->postJson('/admin/marketplace/listings',$this->payload(['kind'=>'skill','source_id'=>$source,'synthetic'=>false]))->assertUnprocessable();
        $v=$this->postJson('/admin/marketplace/listings',$this->payload(['kind'=>'skill','source_id'=>$source]))->assertCreated()->json('id');
        $this->postJson('/admin/marketplace/listings',$this->payload(['kind'=>'skill','source_id'=>$source]))->assertUnprocessable();
        $this->approve($v);
        $this->actingAs($buyer)->postJson('/admin/marketplace/versions/'.$v.'/purchase',[])->assertCreated();
        StudioSkill::whereKey($source)->update(['archived'=>true]);
        $this->postJson('/admin/marketplace/versions/'.$v.'/purchase',[])->assertNotFound();
        $this->get('/admin/marketplace')->assertOk();
    }
}
