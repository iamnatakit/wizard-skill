<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\{StudioAgent,StudioSkill,StudioWorkflow,StudioWorkflowRun};
use App\Services\Workflow\{Engine,Graph};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class WorkflowController extends Controller
{
    private function scope(Request $r,string $model) { return $model::query()->when(!$r->user()->isAdmin(),fn($q)=>$q->where('owner_id',$r->user()->id)); }
    private function agentData(Request $r,int $owner): array
    {
        $data=$r->validate(['name'=>'required|string|max:120','instructions'=>'required|string|max:6000','provider'=>['required',Rule::in(['auto','openai','gemini','claude','ollama'])],'studio_skill_id'=>'nullable|integer|min:1']);
        $data['studio_skill_id']=$data['studio_skill_id']??null;
        if($data['studio_skill_id']) abort_unless(StudioSkill::where('owner_id',$owner)->where('archived',false)->whereKey($data['studio_skill_id'])->exists(),422,'Skill unavailable for agent owner.');
        return $data;
    }
    private function workflowData(Request $r,int $owner,Graph $graph): array
    {
        $data=$r->validate(['name'=>'required|string|max:120','graph'=>'required|string|max:18000','interval_minutes'=>'nullable|integer|in:15,60,1440','schedule_input'=>'required_with:interval_minutes|nullable|string|max:4000']);
        $data['graph']=$graph->parse($data['graph']);
        $graph->resolve($data['graph'],$owner);
        $data['interval_minutes']=$data['interval_minutes']??null;
        $data['schedule_input']=$data['interval_minutes']?($data['schedule_input']??null):null;
        $data['next_run_at']=$data['interval_minutes']?now()->addMinutes((int)$data['interval_minutes']):null;
        return $data;
    }
    private function library(int $owner): array
    {
        return ['agents'=>StudioAgent::where('owner_id',$owner)->where('archived',false)->orderBy('name')->limit(100)->get(['id','name']),'skills'=>StudioSkill::where('owner_id',$owner)->where('archived',false)->orderBy('title')->limit(100)->get(['id','title'])];
    }
    public function index(Request $r)
    {
        return view('admin.workflows.index',[
            'agents'=>$this->scope($r,StudioAgent::class)->where('archived',false)->latest()->limit(100)->get(),
            'workflows'=>$this->scope($r,StudioWorkflow::class)->where('archived',false)->latest()->limit(100)->get(),
            'runs'=>$this->scope($r,StudioWorkflowRun::class)->latest()->limit(30)->get(),
            'skills'=>$this->library($r->user()->id)['skills'],
        ]);
    }
    public function storeAgent(Request $r,Engine $engine)
    {
        $agent=DB::transaction(function() use($r,$engine) {
            $agent=StudioAgent::create($this->agentData($r,$r->user()->id)+['owner_id'=>$r->user()->id]);
            $engine->audit('agent.created',$agent,$r->user()->id);
            return $agent;
        });
        return $r->expectsJson()?response()->json(['id'=>$agent->id],201):redirect()->route('admin.workflows.index');
    }
    public function editAgent(Request $r,int $id)
    {
        $agent=$this->scope($r,StudioAgent::class)->where('archived',false)->findOrFail($id);
        return response()->view('admin.workflows.agent',['agent'=>$agent,'skills'=>$this->library($agent->owner_id)['skills']])->header('Cache-Control','no-store');
    }
    public function updateAgent(Request $r,int $id,Engine $engine)
    {
        DB::transaction(function() use($r,$id,$engine) {
            $agent=$this->scope($r,StudioAgent::class)->where('archived',false)->lockForUpdate()->findOrFail($id);
            $agent->update($this->agentData($r,$agent->owner_id));
            $engine->audit('agent.updated',$agent,$r->user()->id);
        });
        return $r->expectsJson()?response()->noContent():redirect()->route('admin.workflows.index');
    }
    public function archiveAgent(Request $r,int $id,Engine $engine)
    {
        DB::transaction(function() use($r,$id,$engine) {
            $agent=$this->scope($r,StudioAgent::class)->where('archived',false)->lockForUpdate()->findOrFail($id);
            $agent->update(['archived'=>true]);
            $engine->audit('agent.archived',$agent,$r->user()->id);
        });
        return $r->expectsJson()?response()->noContent():redirect()->route('admin.workflows.index');
    }
    public function create(Request $r)
    {
        return view('admin.workflows.editor',$this->library($r->user()->id)+['workflow'=>null]);
    }
    public function store(Request $r,Graph $graph,Engine $engine)
    {
        $workflow=DB::transaction(function() use($r,$graph,$engine) {
            $workflow=StudioWorkflow::create($this->workflowData($r,$r->user()->id,$graph)+['owner_id'=>$r->user()->id]);
            $engine->audit('workflow.created',$workflow,$r->user()->id,['revision'=>1]);
            return $workflow;
        });
        return $r->expectsJson()?response()->json(['id'=>$workflow->id,'revision'=>1],201):redirect()->route('admin.workflows.edit',$workflow->id);
    }
    public function edit(Request $r,int $id)
    {
        $workflow=$this->scope($r,StudioWorkflow::class)->where('archived',false)->findOrFail($id);
        return response()->view('admin.workflows.editor',$this->library($workflow->owner_id)+['workflow'=>$workflow])->header('Cache-Control','no-store');
    }
    public function update(Request $r,int $id,Graph $graph,Engine $engine)
    {
        $base=$r->validate(['base_revision'=>'required|integer|min:1']);
        $revision=DB::transaction(function() use($r,$id,$graph,$engine,$base) {
            $workflow=$this->scope($r,StudioWorkflow::class)->where('archived',false)->lockForUpdate()->findOrFail($id);
            abort_unless($workflow->revision===(int)$base['base_revision'],409,'Workflow changed. Reload.');
            $workflow->update($this->workflowData($r,$workflow->owner_id,$graph)+['revision'=>$workflow->revision+1]);
            $engine->audit('workflow.updated',$workflow,$r->user()->id,['revision'=>$workflow->revision]);
            return $workflow->revision;
        });
        return $r->expectsJson()?response()->json(['revision'=>$revision]):redirect()->route('admin.workflows.edit',$id);
    }
    public function archive(Request $r,int $id,Engine $engine)
    {
        DB::transaction(function() use($r,$id,$engine) {
            $workflow=$this->scope($r,StudioWorkflow::class)->where('archived',false)->lockForUpdate()->findOrFail($id);
            $workflow->update(['archived'=>true,'interval_minutes'=>null,'schedule_input'=>null,'next_run_at'=>null,'revision'=>$workflow->revision+1]);
            $engine->audit('workflow.archived',$workflow,$r->user()->id);
        });
        return $r->expectsJson()?response()->noContent():redirect()->route('admin.workflows.index');
    }
    public function run(Request $r,int $id,Engine $engine)
    {
        $this->scope($r,StudioWorkflow::class)->where('archived',false)->findOrFail($id);
        $data=$r->validate(['input'=>'required|string|max:4000']);
        $result=$engine->run($id,$r->user(),$data['input']);
        $status=$result['run']->status==='completed'?200:502;
        return $r->expectsJson()?response()->json($result,$status)->header('Cache-Control','no-store'):response()->view('admin.workflows.run',$result,$status)->header('Cache-Control','no-store');
    }
    public function history(Request $r,int $id)
    {
        $run=$this->scope($r,StudioWorkflowRun::class)->with('steps')->findOrFail($id);
        return $r->expectsJson()?response()->json(['run'=>$run]):view('admin.workflows.run',['run'=>$run,'answer'=>null]);
    }
}
