<?php
namespace App\Services\Workflow;

use App\Models\{AuditLog,StudioWorkflow,StudioWorkflowRun,User};
use App\Services\Studio\{Gateway,IntentRouter};
use Illuminate\Support\Facades\DB;
use App\Services\Knowledge\Rag;

class Engine
{
    public function __construct(private Graph $graph,private Gateway $gateway,private IntentRouter $router,private Rag $rag) {}

    public function audit(string $action,$subject,?int $actor,array $metadata=[]): void
    {
        AuditLog::create(['user_id'=>$actor,'action'=>$action,'subject_type'=>class_basename($subject),'subject_id'=>$subject->getKey(),'metadata'=>$metadata]);
    }

    public function run(int $id,?User $actor,string $input,string $trigger='manual',?int $expectedRevision=null): array
    {
        // Authorization, graph preflight and quota reservation are atomic; no provider call in transaction.
        [$run,$graph,$resolved]=DB::transaction(function () use($id,$actor,$trigger,$expectedRevision) {
            $workflow=StudioWorkflow::lockForUpdate()->findOrFail($id);
            abort_if($workflow->archived,404);
            $owner=User::find($workflow->owner_id);
            abort_unless($owner?->isStaff(),403);
            if($trigger==='manual') abort_unless($actor?->isStaff()&&($actor->isAdmin()||$actor->id===$owner->id),403);
            else abort_unless($trigger==='schedule'&&$actor===null&&config('workflows.scheduling_enabled')&&$workflow->interval_minutes&&$workflow->revision===$expectedRevision,409);
            $graph=$this->graph->normalize($workflow->graph);
            $resolved=$this->graph->resolve($graph,$owner->id);
            $count=count($graph['nodes']); $day=now()->toDateString();
            DB::table('studio_daily_usage')->insertOrIgnore(['user_id'=>$owner->id,'day'=>$day,'requests'=>0]);
            $limit=max(1,min(1000,(int)config('studio.daily_limit')));
            abort_if($count>$limit,429,'Daily Studio quota reached.');
            $ok=DB::table('studio_daily_usage')->where('user_id',$owner->id)->where('day',$day)->where('requests','<=',$limit-$count)->increment('requests',$count);
            abort_unless($ok===1,429,'Daily Studio quota reached.');
            $run=$workflow->runs()->create(['owner_id'=>$owner->id,'actor_id'=>$actor?->id,'revision'=>$workflow->revision,'graph_snapshot'=>$graph,'trigger'=>$trigger,'status'=>'running','mode'=>'mock']);
            $this->audit('workflow.run_started',$run,$actor?->id,['owner_id'=>$owner->id,'nodes'=>$count]);
            return [$run,$graph,$resolved];
        });
        $outputs=[]; $in=0; $out=0; $failure=null; $citations=[];
        $pending=array_column($graph['nodes'],'id');
        while ($pending) {
            $progress=false;
            foreach($pending as $idx=>$key) {
                $parents=array_column(array_filter($graph['edges'],fn($e)=>$e['to']===$key),'from');
                if(array_diff($parents,array_keys($outputs))) continue;
                $progress=true; unset($pending[$idx]);
                $context=$parents?implode("\n",array_map(fn($p)=>$p.": ".$outputs[$p],$parents)):$input;
                $context=mb_substr($context,0,4000);
                $node=$resolved[$key];
                $route=$this->router->route($node['instructions']."\n".$context,$node['provider'],'playground');
                // Phase 3 is mock-only, even when Phase 2 live mode is enabled.
                $step=$run->steps()->create(['node_key'=>$key,'studio_version_id'=>$node['version'],'provider'=>$route['provider'],'intent'=>$route['intent'],'status'=>'running']);
                $start=microtime(true);
                try {
                    $bases=$node['agent_id'] ? $this->rag->baseIdsForAgent($node['agent_id'],$run->owner_id) : [];
                    if($bases) {
                        $evidence=$this->rag->query($run->owner_id,$bases,mb_substr($context,0,1000),$run->actor_id,$node['agent_id'],null,'workflow');
                        $result=['answer'=>$evidence['answer'],'input_tokens'=>(int)ceil(mb_strlen($context)/4),'output_tokens'=>(int)ceil(mb_strlen($evidence['answer'])/4)];
                        foreach($evidence['citations'] as $citation) $citations[]=$citation+['node_key'=>$key];
                    } else {
                        $result=$this->gateway->execute($route['provider'],['mode'=>'mock','model'=>'mock-'.$route['provider']],$node['instructions'],$context,'playground');
                    }
                    $outputs[$key]=$result['answer']; $in+=$result['input_tokens'];$out+=$result['output_tokens'];
                    $step->update(['status'=>'completed','input_tokens'=>$result['input_tokens'],'output_tokens'=>$result['output_tokens'],'cost_microusd'=>0,'latency_ms'=>(int)((microtime(true)-$start)*1000)]);
                } catch(\Throwable) {
                    $step->update(['status'=>'failed','latency_ms'=>(int)((microtime(true)-$start)*1000)]);
                    $failure='step_failed'; break 2;
                }
            }
            if(!$progress) { $failure='invalid_graph';break; }
        }
        $run->update(['status'=>$failure?'failed':'completed','input_tokens'=>$in,'output_tokens'=>$out,'cost_microusd'=>0,'error_code'=>$failure,'finished_at'=>now()]);
        $this->audit($failure?'workflow.run_failed':'workflow.run_completed',$run,$actor?->id,['owner_id'=>$run->owner_id,'completed_nodes'=>count($outputs)]);
        $sinks=array_diff(array_keys($outputs),array_column($graph['edges'],'from'));
        $answer=$failure?'Workflow failed; no retry or external fallback.':implode("\n",array_map(fn($k)=>$k.": ".$outputs[$k],$sinks));
        return ['run'=>$run->fresh()->load('steps'),'answer'=>$answer,'citations'=>$citations];
    }

    public function tick(): int
    {
        if(!config('workflows.scheduling_enabled')) return 0;
        $due=StudioWorkflow::where('archived',false)->whereNotNull('interval_minutes')->where('next_run_at','<=',now())->orderBy('next_run_at')->limit(5)->get();
        $claimed=0;
        foreach($due as $workflow) {
            $minutes=(int)$workflow->interval_minutes;
            if(!in_array($minutes,[15,60,1440],true)) continue;
            // Atomic compare-and-set prevents concurrent ticks from executing the same slot.
            $won=StudioWorkflow::whereKey($workflow->id)->where('revision',$workflow->revision)->where('archived',false)->where('next_run_at',$workflow->next_run_at)->update(['next_run_at'=>now()->addMinutes($minutes)]);
            if($won!==1) continue;
            $claimed++;
            try { $this->run($workflow->id,null,$workflow->schedule_input??'', 'schedule',$workflow->revision); }
            catch(\Throwable) {
                $this->audit('workflow.schedule_rejected',$workflow,null,['owner_id'=>$workflow->owner_id,'revision'=>$workflow->revision]);
            }
        }
        return $claimed;
    }
}
