<?php
namespace Tests\Feature;

use App\Models\{StudioAgent,StudioSkill,StudioWorkflow,StudioWorkflowRun,User};
use App\Services\Studio\Gateway;
use Illuminate\Support\Facades\{DB,Http};
use Tests\TestCase;

class WorkflowTest extends TestCase
{
    private function user(string $role='sales',string $status='active'): User
    { return User::factory()->create(['role'=>$role,'status'=>$status]); }
    private function skill(User $owner): int
    {
        return $this->actingAs($owner)->postJson('/admin/studio/skills',['title'=>'Workflow fixture','instructions'=>'Original test instructions'])->assertCreated()->json('id');
    }
    private function agent(User $owner,?int $skill=null,string $provider='auto'): int
    {
        return $this->actingAs($owner)->postJson('/admin/workflows/agents',['name'=>'Workflow agent','instructions'=>'Analyze the user task','provider'=>$provider,'studio_skill_id'=>$skill,'owner_id'=>999])->assertCreated()->json('id');
    }
    private function node(string $id,string $type,int $ref): array
    { return ['id'=>$id,'type'=>$type,'ref'=>$ref,'x'=>100,'y'=>100]; }
    private function graph(array $nodes,array $edges=[]): string
    { return json_encode(['nodes'=>$nodes,'edges'=>$edges],JSON_THROW_ON_ERROR); }
    private function flow(User $owner,string $graph,array $extra=[]): int
    {
        return $this->actingAs($owner)->postJson('/admin/workflows',['name'=>'Fixture workflow','graph'=>$graph]+$extra)->assertCreated()->json('id');
    }

    public function test_workflow_ui_and_role_resource_boundaries(): void
    {
        $this->get('/admin/workflows')->assertRedirect(route('login'));
        $this->actingAs($this->user('user'))->get('/admin/workflows')->assertForbidden();
        $this->actingAs($this->user('sales','suspended'))->get('/admin/workflows')->assertForbidden();
        $owner=$this->user();$other=$this->user();
        $skill=$this->skill($owner);$agent=$this->agent($owner,$skill);
        $id=$this->flow($owner,$this->graph([$this->node('a','agent',$agent)]));
        $this->assertDatabaseHas('studio_agents',['id'=>$agent,'owner_id'=>$owner->id]);
        $this->assertNotSame('Analyze the user task',DB::table('studio_agents')->where('id',$agent)->value('instructions'));
        foreach(['/admin/workflows','/admin/workflows/create','/admin/workflows/'.$id,'/admin/workflows/agents/'.$agent] as $url) $this->get($url)->assertOk();
        $this->actingAs($other)->get('/admin/workflows/'.$id)->assertNotFound();
        $this->get('/admin/workflows/agents/'.$agent)->assertNotFound();
        $this->postJson('/admin/workflows/'.$id.'/run',['input'=>'test'])->assertNotFound();
        $this->postJson('/admin/workflows/agents',['name'=>'foreign','instructions'=>'test','provider'=>'auto','studio_skill_id'=>$skill])->assertStatus(422);
        $this->postJson('/admin/workflows',['name'=>'foreign','graph'=>$this->graph([$this->node('a','agent',$agent)])])->assertUnprocessable();
        $this->actingAs($this->user('admin'))->get('/admin/workflows/'.$id)->assertOk();
        $this->putJson('/admin/workflows/'.$id,['name'=>'same owner','graph'=>$this->graph([$this->node('a','agent',$agent)]),'base_revision'=>1])->assertOk()->assertJsonPath('revision',2);
        $this->assertDatabaseHas('studio_workflows',['id'=>$id,'owner_id'=>$owner->id]);
    }

    public function test_graph_rejects_cycles_invalid_edges_duplicate_ids_and_large_inputs(): void
    {
        $owner=$this->user();$a=$this->agent($owner);
        $nodes=[$this->node('a','agent',$a),$this->node('b','agent',$a)];
        foreach([
            $this->graph($nodes,[['from'=>'a','to'=>'b'],['from'=>'b','to'=>'a']]),
            $this->graph($nodes,[['from'=>'a','to'=>'z']]),
            $this->graph($nodes,[['from'=>'a','to'=>'a']]),
            $this->graph($nodes,[['from'=>'a','to'=>'b'],['from'=>'a','to'=>'b']]),
            $this->graph([$nodes[0],$nodes[0]]),
            $this->graph(array_map(fn($i)=>$this->node('n'.$i,'agent',$a),range(1,9))),
            '{"nodes":bad}',
        ] as $graph) $this->postJson('/admin/workflows',['name'=>'bad','graph'=>$graph])->assertUnprocessable();
        $this->assertDatabaseCount('studio_workflows',0);
    }

    public function test_multi_agent_dag_skill_chaining_history_and_mock_only_even_when_live_enabled(): void
    {
        config(['studio.live'=>true,'studio.providers.openai.model'=>'fake-model','studio.providers.openai.key'=>'fake-key']);
        Http::fake();
        $owner=$this->user();$skill=$this->skill($owner);
        $a=$this->agent($owner,$skill,'openai');$b=$this->agent($owner,null,'claude');
        // Deliberately reverse graph order; DAG executor must wait for predecessors.
        $graph=$this->graph([$this->node('final','skill',$skill),$this->node('rootb','agent',$b),$this->node('roota','agent',$a)],[['from'=>'roota','to'=>'final'],['from'=>'rootb','to'=>'final']]);
        $id=$this->flow($owner,$graph);
        $res=$this->postJson('/admin/workflows/'.$id.'/run',['input'=>'chain marker','allow_live'=>true])->assertOk()->assertJsonPath('run.status','completed')->assertJsonPath('run.mode','mock')->assertJsonPath('run.cost_microusd',0);
        $run=$res->json('run.id');
        $this->assertStringContainsString('chain marker',$res->json('answer'));
        $this->assertStringContainsString('roota',$res->json('answer'));
        $this->assertStringContainsString('rootb',$res->json('answer'));
        $this->assertDatabaseHas('studio_workflow_steps',['studio_workflow_run_id'=>$run,'node_key'=>'final','status'=>'completed']);
        $this->assertDatabaseCount('studio_workflow_steps',3);
        $this->assertDatabaseHas('studio_daily_usage',['user_id'=>$owner->id,'requests'=>3]);
        $this->assertDatabaseHas('audit_logs',['action'=>'workflow.run_completed','subject_id'=>$run]);
        $this->getJson('/admin/workflows/runs/'.$run)->assertOk()->assertDontSee('chain marker');
        $this->get('/admin/workflows/runs/'.$run)->assertOk();
        $this->actingAs($this->user())->getJson('/admin/workflows/runs/'.$run)->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_update_conflict_archive_and_stale_reference_are_safe(): void
    {
        $owner=$this->user();$a=$this->agent($owner);
        $graph=$this->graph([$this->node('a','agent',$a)]);
        $id=$this->flow($owner,$graph);
        $this->putJson('/admin/workflows/'.$id,['name'=>'edited','graph'=>$graph,'base_revision'=>1])->assertOk()->assertJsonPath('revision',2);
        $this->putJson('/admin/workflows/'.$id,['name'=>'stale','graph'=>$graph,'base_revision'=>1])->assertStatus(409);
        $this->putJson('/admin/workflows/agents/'.$a,['name'=>'edited','instructions'=>'Updated','provider'=>'auto'])->assertNoContent();
        $this->deleteJson('/admin/workflows/agents/'.$a)->assertNoContent();
        $this->postJson('/admin/workflows/'.$id.'/run',['input'=>'test'])->assertUnprocessable();
        $this->assertDatabaseCount('studio_workflow_runs',0);
        $this->deleteJson('/admin/workflows/'.$id)->assertNoContent();
        $this->postJson('/admin/workflows/'.$id.'/run',['input'=>'test'])->assertNotFound();
        $this->assertDatabaseHas('studio_workflows',['id'=>$id,'archived'=>true,'next_run_at'=>null]);
    }

    public function test_quota_reserves_all_nodes_and_failed_step_stops_graph(): void
    {
        $owner=$this->user();$agent=$this->agent($owner);
        $id=$this->flow($owner,$this->graph([$this->node('a','agent',$agent),$this->node('b','agent',$agent)],[['from'=>'a','to'=>'b']]));
        config(['studio.daily_limit'=>1]);
        $this->postJson('/admin/workflows/'.$id.'/run',['input'=>'test'])->assertStatus(429);
        $this->assertDatabaseCount('studio_workflow_runs',0);
        config(['studio.daily_limit'=>2]);
        $this->mock(Gateway::class,fn($mock)=>$mock->shouldReceive('execute')->once()->andThrow(new \RuntimeException('sensitive exception')));
        $this->postJson('/admin/workflows/'.$id.'/run',['input'=>'test'])->assertStatus(502)->assertJsonPath('run.status','failed')->assertDontSee('sensitive exception');
        $this->assertDatabaseCount('studio_workflow_steps',1);
        $this->assertDatabaseHas('studio_daily_usage',['user_id'=>$owner->id,'requests'=>2]);
        $this->assertDatabaseHas('audit_logs',['action'=>'workflow.run_failed']);
    }

    public function test_schedule_disabled_claim_once_encrypted_input_and_suspended_owner(): void
    {
        Http::fake();
        $owner=$this->user();$agent=$this->agent($owner);
        $id=$this->flow($owner,$this->graph([$this->node('a','agent',$agent)]),['interval_minutes'=>15,'schedule_input'=>'private scheduled marker']);
        $this->assertNotSame('private scheduled marker',DB::table('studio_workflows')->where('id',$id)->value('schedule_input'));
        StudioWorkflow::whereKey($id)->update(['next_run_at'=>now()->subMinute()]);
        config(['workflows.scheduling_enabled'=>false]);
        $this->artisan('workflow:tick')->assertExitCode(0);
        $this->assertDatabaseCount('studio_workflow_runs',0);
        config(['workflows.scheduling_enabled'=>true]);
        $this->artisan('workflow:tick')->assertExitCode(0);
        $this->artisan('workflow:tick')->assertExitCode(0);
        $this->assertDatabaseCount('studio_workflow_runs',1);
        $this->assertDatabaseHas('studio_workflow_runs',['studio_workflow_id'=>$id,'actor_id'=>null,'trigger'=>'schedule','mode'=>'mock','status'=>'completed']);
        $this->assertTrue(StudioWorkflow::find($id)->next_run_at->isFuture());
        $owner->forceFill(['status'=>'suspended'])->save();
        StudioWorkflow::whereKey($id)->update(['next_run_at'=>now()->subMinute()]);
        $this->artisan('workflow:tick')->assertExitCode(0);
        $this->assertDatabaseCount('studio_workflow_runs',1);
        $this->assertDatabaseHas('audit_logs',['action'=>'workflow.schedule_rejected']);
        Http::assertNothingSent();
    }
}
