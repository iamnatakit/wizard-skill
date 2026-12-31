<?php

namespace Tests\Feature;

use App\Models\{StudioSkill, StudioRun, User};
use App\Services\Studio\Gateway;
use Illuminate\Support\Facades\{DB, Http};
use Tests\TestCase;

class StudioTest extends TestCase
{
    private function person(string $role='sales',string $status='active'): User
    {
        return User::factory()->create(['role'=>$role,'status'=>$status]);
    }

    private function createSkill(User $user,string $instructions='Original private instructions'): int
    {
        return $this->actingAs($user)->postJson('/admin/studio/skills',['title'=>'Original studio skill','description'=>'Test','instructions'=>$instructions,'owner_id'=>999])->assertCreated()->json('id');
    }

    public function test_studio_access_and_ownership_are_enforced(): void
    {
        $this->get('/admin/studio')->assertRedirect(route('login'));
        $member=$this->person('user');
        $this->actingAs($member)->get('/admin/studio')->assertForbidden();
        $this->actingAs($member)->postJson('/admin/studio/run',['purpose'=>'playground','input'=>'hello','provider'=>'auto'])->assertForbidden();
        $this->actingAs($this->person('sales','suspended'))->get('/admin/studio')->assertForbidden();
        $owner=$this->person();$other=$this->person();
        $id=$this->createSkill($owner);
        $this->assertDatabaseHas('studio_skills',['id'=>$id,'owner_id'=>$owner->id]);
        $this->get('/admin/studio')->assertOk()->assertSee('Original studio skill');
        $this->get('/admin/studio/skills/'.$id)->assertOk()->assertSee('Original private instructions');
        $this->actingAs($other)->get('/admin/studio')->assertOk()->assertDontSee('Original studio skill');
        $this->getJson('/admin/studio/skills/'.$id)->assertNotFound();
        $this->putJson('/admin/studio/skills/'.$id,['title'=>'stolen','instructions'=>'bad','base_version'=>1])->assertNotFound();
        $this->postJson('/admin/studio/run',['skill_id'=>$id,'purpose'=>'playground','input'=>'hello','provider'=>'auto'])->assertNotFound();
        $this->deleteJson('/admin/studio/skills/'.$id)->assertNotFound();
        $this->actingAs($this->person('admin'))->getJson('/admin/studio/skills/'.$id)->assertOk()->assertJsonPath('version',1);
    }

    public function test_versions_are_encrypted_append_only_and_restore_checks_version(): void
    {
        $id=$this->createSkill($this->person(),'v1 unique secret');
        $this->assertNotSame('v1 unique secret',DB::table('studio_versions')->where('studio_skill_id',$id)->value('instructions'));
        $this->putJson('/admin/studio/skills/'.$id,['title'=>'Updated','instructions'=>'v2 instructions','base_version'=>1])->assertOk()->assertJsonPath('version',2);
        $this->putJson('/admin/studio/skills/'.$id,['title'=>'Stale','instructions'=>'stale','base_version'=>1])->assertStatus(409);
        $this->postJson('/admin/studio/skills/'.$id.'/restore/1',['base_version'=>2])->assertOk()->assertJsonPath('version',3);
        $this->getJson('/admin/studio/skills/'.$id)->assertOk()->assertJsonPath('instructions','v1 unique secret');
        $this->assertDatabaseHas('studio_versions',['studio_skill_id'=>$id,'version'=>3,'restored_from'=>1]);
        $this->assertDatabaseCount('studio_versions',3);
        $this->assertDatabaseHas('audit_logs',['action'=>'studio.version_restored','subject_id'=>$id]);
        $this->deleteJson('/admin/studio/skills/'.$id)->assertNoContent();
        $this->getJson('/admin/studio/skills/'.$id)->assertNotFound();
        $this->assertDatabaseHas('studio_skills',['id'=>$id,'archived'=>true]);
        $this->assertDatabaseCount('studio_versions',3);
    }

    public function test_mock_routes_metrics_quota_and_audit_without_http(): void
    {
        config(['studio.live'=>false,'studio.daily_limit'=>4]);
        Http::fake();
        $user=$this->person();
        $this->actingAs($user);
        $base=['purpose'=>'playground','provider'=>'auto'];
        $this->postJson('/admin/studio/run',$base+['input'=>'วิเคราะห์ข้อมูล'])->assertOk()->assertJsonPath('run.provider','claude')->assertJsonPath('run.mode','mock')->assertJsonPath('run.cost_microusd',0);
        $this->postJson('/admin/studio/run',$base+['input'=>'เขียนบทความ'])->assertOk()->assertJsonPath('run.provider','openai');
        $this->postJson('/admin/studio/run',['purpose'=>'build','provider'=>'auto','input'=>'business skill'])->assertOk()->assertJsonPath('run.intent','skill_builder')->assertJsonPath('run.provider','openai');
        $this->postJson('/admin/studio/run',['purpose'=>'playground','provider'=>'openai','input'=>'confidential memo'])->assertOk()->assertJsonPath('run.provider','ollama');
        $this->postJson('/admin/studio/run',$base+['input'=>'quota'])->assertStatus(429);
        $this->assertDatabaseCount('studio_runs',4);
        $this->assertDatabaseHas('studio_daily_usage',['user_id'=>$user->id,'requests'=>4]);
        $this->assertDatabaseHas('audit_logs',['action'=>'studio.run_completed']);
        $this->assertStringNotContainsString('confidential memo',json_encode(DB::table('audit_logs')->get()));
        Http::assertNothingSent();
    }

    public function test_live_opt_in_missing_credentials_and_provider_failure_are_distinct(): void
    {
        config(['studio.live'=>true,'studio.providers.openai.model'=>'test-model','studio.providers.openai.key'=>'fake-key','studio.providers.gemini.model'=>'test-model','studio.providers.gemini.key'=>null]);
        Http::fake(['https://api.openai.com/v1/chat/completions'=>Http::response(['error'=>'sensitive-provider-body'],500)]);
        $this->actingAs($this->person());
        $base=['purpose'=>'playground','provider'=>'openai','input'=>'hello'];
        $this->postJson('/admin/studio/run',$base)->assertOk()->assertJsonPath('run.mode','mock');
        $this->postJson('/admin/studio/run',['purpose'=>'playground','provider'=>'gemini','input'=>'hello','allow_live'=>true])->assertOk()->assertJsonPath('run.mode','mock');
        Http::assertNothingSent();
        $this->postJson('/admin/studio/run',$base+['allow_live'=>true])->assertStatus(502)->assertJsonPath('run.status','failed')->assertJsonPath('run.mode','live')->assertDontSee('sensitive-provider-body');
        Http::assertSentCount(1);
        $this->assertDatabaseHas('audit_logs',['action'=>'studio.run_failed']);
    }

    public function test_all_provider_adapters_parse_fake_usage_and_cost(): void
    {
        config(['studio.live'=>true]);
        foreach(['openai','gemini','claude','ollama'] as $p) config(["studio.providers.$p.model"=>'demo-model',"studio.providers.$p.key"=>'fake-key',"studio.providers.$p.enabled"=>true,"studio.providers.$p.input_rate"=>2,"studio.providers.$p.output_rate"=>4]);
        Http::fake([
            'https://api.openai.com/v1/chat/completions'=>Http::response(['choices'=>[['message'=>['content'=>'OK']]],'usage'=>['prompt_tokens'=>10,'completion_tokens'=>20]]),
            'https://generativelanguage.googleapis.com/v1beta/models/demo-model:generateContent'=>Http::response(['candidates'=>[['content'=>['parts'=>[['text'=>'OK']]]]],'usageMetadata'=>['promptTokenCount'=>10,'candidatesTokenCount'=>20]]),
            'https://api.anthropic.com/v1/messages'=>Http::response(['content'=>[['type'=>'text','text'=>'OK']],'usage'=>['input_tokens'=>10,'output_tokens'=>20]]),
            'http://127.0.0.1:11434/api/chat'=>Http::response(['message'=>['content'=>'OK'],'prompt_eval_count'=>10,'eval_count'=>20]),
        ]);
        $this->actingAs($this->person());
        foreach(['openai','gemini','claude','ollama'] as $p) {
            // Explicitly opt-in to live adapter with fake transport; no network.
            $this->postJson('/admin/studio/run',['purpose'=>'playground','provider'=>$p,'input'=>'hello','allow_live'=>true])->assertOk()->assertJsonPath('answer','OK')->assertJsonPath('run.mode','live')->assertJsonPath('run.cost_microusd',100);
        }
        Http::assertSentCount(4);
    }

    public function test_bad_input_rejected_and_builder_result_escapes_html(): void
    {
        $this->actingAs($this->person());
        $this->postJson('/admin/studio/run',['purpose'=>'playground','provider'=>'https://evil.test','input'=>'hello'])->assertUnprocessable();
        $this->post('/admin/studio/run',['purpose'=>'build','provider'=>'auto','input'=>'<script>alert(1)</script>'])->assertOk()->assertSee('&lt;script&gt;',false)->assertDontSee('<script>alert(1)</script>',false);
        $this->assertDatabaseCount('studio_skills',0);
        $this->assertDatabaseCount('studio_runs',1);
    }
}
