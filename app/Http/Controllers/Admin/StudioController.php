<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\{AuditLog, StudioRun, StudioSkill};
use App\Services\Studio\{Gateway, IntentRouter};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class StudioController extends Controller
{
    private function scope(Request $r)
    {
        return StudioSkill::query()->when(!$r->user()->isAdmin(), fn($q)=>$q->where('owner_id', $r->user()->id));
    }

    private function skill(Request $r, int $id): StudioSkill
    {
        return $this->scope($r)->findOrFail($id);
    }

    private function rules(): array
    {
        return ['title'=>'required|string|max:120','description'=>'nullable|string|max:500','instructions'=>'required|string|max:6000'];
    }

    public function index(Request $r)
    {
        $skills = $this->scope($r)->where('archived',false)->with('latestVersion')->latest()->paginate(20);
        $runs = StudioRun::query()->when(!$r->user()->isAdmin(), fn($q)=>$q->where('user_id',$r->user()->id));
        $stats = (clone $runs)->selectRaw('COUNT(*) AS total, COALESCE(SUM(input_tokens),0) AS tokens_in, COALESCE(SUM(output_tokens),0) AS tokens_out, COALESCE(SUM(cost_microusd),0) AS known_cost, SUM(CASE WHEN cost_microusd IS NULL THEN 1 ELSE 0 END) AS unknown_cost')->first();
        return view('admin.studio.index', ['skills'=>$skills,'stats'=>$stats,'runs'=>$runs->latest()->limit(20)->get()]);
    }

    public function store(Request $r)
    {
        $data = $r->validate($this->rules());
        $skill = DB::transaction(function () use ($r,$data) {
            $skill = StudioSkill::create(['owner_id'=>$r->user()->id,'title'=>$data['title'],'description'=>$data['description']??null]);
            $skill->versions()->create(['created_by'=>$r->user()->id,'version'=>1,'instructions'=>$data['instructions']]);
            AuditLog::record('studio.skill_created',$skill,['version'=>1]);
            return $skill;
        });
        return $r->expectsJson() ? response()->json(['id'=>$skill->id,'version'=>1],201) : redirect()->route('admin.studio.show',$skill->id);
    }

    public function show(Request $r, int $id)
    {
        $skill=$this->skill($r,$id);
        abort_if($skill->archived,404);
        $version=$skill->latestVersion()->firstOrFail();
        if ($r->expectsJson()) return response()->json(['skill'=>$skill,'version'=>$version->version,'instructions'=>$version->instructions,'versions'=>$skill->versions()->orderByDesc('version')->paginate(30)]);
        return response()->view('admin.studio.show',['skill'=>$skill,'version'=>$version,'versions'=>$skill->versions()->orderByDesc('version')->limit(30)->get()])->header('Cache-Control','no-store');
    }

    public function update(Request $r, int $id)
    {
        $data=$r->validate($this->rules()+['base_version'=>'required|integer|min:1']);
        $number=DB::transaction(function () use ($r,$id,$data) {
            $skill=$this->scope($r)->lockForUpdate()->findOrFail($id);
            abort_if($skill->archived,404);
            $latest=(int)$skill->versions()->max('version');
            abort_unless($latest===(int)$data['base_version'],409,'Version changed; reload before saving.');
            $skill->update(['title'=>$data['title'],'description'=>$data['description']??null]);
            $skill->versions()->create(['created_by'=>$r->user()->id,'version'=>$latest+1,'instructions'=>$data['instructions']]);
            AuditLog::record('studio.skill_updated',$skill,['version'=>$latest+1]);
            return $latest+1;
        });
        return $r->expectsJson() ? response()->json(['version'=>$number]) : redirect()->route('admin.studio.show',$id);
    }

    public function restore(Request $r, int $id, int $version)
    {
        $data=$r->validate(['base_version'=>'required|integer|min:1']);
        $number=DB::transaction(function () use ($r,$id,$version,$data) {
            $skill=$this->scope($r)->lockForUpdate()->findOrFail($id);
            abort_if($skill->archived,404);
            $latest=(int)$skill->versions()->max('version');
            abort_unless($latest===(int)$data['base_version'],409,'Version changed; reload before restoring.');
            $old=$skill->versions()->where('version',$version)->firstOrFail();
            $skill->versions()->create(['created_by'=>$r->user()->id,'version'=>$latest+1,'instructions'=>$old->instructions,'restored_from'=>$version]);
            AuditLog::record('studio.version_restored',$skill,['version'=>$latest+1,'restored_from'=>$version]);
            return $latest+1;
        });
        return $r->expectsJson() ? response()->json(['version'=>$number]) : redirect()->route('admin.studio.show',$id);
    }

    public function destroy(Request $r, int $id)
    {
        DB::transaction(function () use ($r,$id) {
            $skill=$this->scope($r)->lockForUpdate()->findOrFail($id);
            abort_if($skill->archived,404);
            $skill->update(['archived'=>true]);
            AuditLog::record('studio.skill_archived',$skill);
        });
        return $r->expectsJson() ? response()->noContent() : redirect()->route('admin.studio.index');
    }

    public function run(Request $r, Gateway $gateway, IntentRouter $router)
    {
        $data=$r->validate([
            'purpose'=>['required',Rule::in(['build','playground'])],
            'provider'=>['required',Rule::in(['auto','openai','gemini','claude','ollama'])],
            'input'=>'required|string|max:4000',
            'instructions'=>'nullable|string|max:6000',
            'skill_id'=>'nullable|integer|min:1',
            'allow_live'=>'nullable|boolean',
        ]);
        $version=null;
        if (!empty($data['skill_id'])) {
            $skill=$this->skill($r,(int)$data['skill_id']);
            abort_if($skill->archived,404);
            $version=$skill->latestVersion()->firstOrFail();
        }
        $instructions=$data['purpose']==='build'
            ? 'Draft original reusable AI skill instructions for the user brief; include role, goal, steps, output and safety. Do not copy third-party material or claim facts not supplied.'
            : ($version?->instructions ?? $data['instructions'] ?? 'Give useful, accurate text. Do not invent facts.');
        $route=$router->route($instructions."\n".$data['input'],$data['provider'],$data['purpose']);
        $selected=$gateway->selection($route['provider']);
        if (!$r->boolean('allow_live')) $selected=['model'=>'mock-'.$route['provider'],'mode'=>'mock'];
        // Quota counts attempted requests (including failures); no network call inside transaction.
        $run=DB::transaction(function () use ($r,$data,$version,$route,$selected) {
            $day=now()->toDateString();
            DB::table('studio_daily_usage')->insertOrIgnore(['user_id'=>$r->user()->id,'day'=>$day,'requests'=>0]);
            $limit=max(1,min(1000,(int)config('studio.daily_limit')));
            $allowed=DB::table('studio_daily_usage')->where('user_id',$r->user()->id)->where('day',$day)->where('requests','<',$limit)->increment('requests');
            abort_unless($allowed===1,429,'Daily Studio quota reached.');
            $run=StudioRun::create(['user_id'=>$r->user()->id,'studio_version_id'=>$version?->id,'purpose'=>$data['purpose'],'intent'=>$route['intent'],'provider'=>$route['provider'],'model'=>$selected['model'],'mode'=>$selected['mode'],'status'=>'started']);
            AuditLog::record('studio.run_started',$run,['provider'=>$run->provider,'mode'=>$run->mode]);
            return $run;
        });
        $start=microtime(true);
        try {
            $result=$gateway->execute($route['provider'],$selected,$instructions,$data['input'],$data['purpose']);
        } catch (\Throwable $e) {
            $result=null;
        }
        $elapsed=(int)round((microtime(true)-$start)*1000);
        DB::transaction(function () use ($run,$result,$elapsed) {
            $run->update(['status'=>$result ? 'completed':'failed','input_tokens'=>$result['input_tokens']??null,'output_tokens'=>$result['output_tokens']??null,'cost_microusd'=>$result['cost_microusd']??null,'latency_ms'=>$elapsed]);
            AuditLog::record($result?'studio.run_completed':'studio.run_failed',$run,['provider'=>$run->provider,'mode'=>$run->mode]);
        });
        // No input/output or provider error body stored in run history or audit.
        $payload=['run'=>$run->fresh(),'answer'=>$result['answer']??'AI provider unavailable. No automatic external fallback.'];
        if ($r->expectsJson()) return response()->json($payload,$result?200:502)->header('Cache-Control','no-store');
        return response()->view('admin.studio.result',$payload,$result?200:502)->header('Cache-Control','no-store');
    }
}
