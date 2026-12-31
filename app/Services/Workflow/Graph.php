<?php
namespace App\Services\Workflow;

use App\Models\{StudioAgent,StudioSkill};
use Illuminate\Validation\ValidationException;

class Graph
{
    private function fail(string $message): never { throw ValidationException::withMessages(['graph'=>$message]); }

    public function parse(string $json): array
    {
        try { $graph=json_decode($json,true,32,JSON_THROW_ON_ERROR); }
        catch (\JsonException) { $this->fail('Invalid workflow JSON.'); }
        if (!is_array($graph)) $this->fail('Invalid workflow.');
        return $this->normalize($graph);
    }

    public function normalize(array $graph): array
    {
        $raw=$graph['nodes']??null; $edges=$graph['edges']??null;
        if (!is_array($raw)||!array_is_list($raw)||count($raw)<1||count($raw)>8||!is_array($edges)||!array_is_list($edges)||count($edges)>28) $this->fail('Workflow requires 1–8 nodes and at most 28 edges.');
        $nodes=[];
        foreach ($raw as $node) {
            if (!is_array($node)) $this->fail('Invalid node.');
            $key=$node['id']??null; $type=$node['type']??null; $ref=$node['ref']??null;
            if (!is_string($key)||!preg_match('/^[a-zA-Z][a-zA-Z0-9_-]{0,39}$/D',$key)||isset($nodes[$key])||!in_array($type,['agent','skill'],true)||!is_int($ref)||$ref<1) $this->fail('Invalid or duplicate node.');
            $x=$node['x']??40; $y=$node['y']??40;
            if (!is_int($x)||!is_int($y)||$x<0||$x>760||$y<0||$y>540) $this->fail('Node outside canvas.');
            $nodes[$key]=['id'=>$key,'type'=>$type,'ref'=>$ref,'x'=>$x,'y'=>$y];
        }
        $clean=[]; $seen=[]; $degree=array_fill_keys(array_keys($nodes),0);
        foreach($edges as $edge) {
            if (!is_array($edge)) $this->fail('Invalid edge.');
            $from=$edge['from']??null;$to=$edge['to']??null;
            if (!is_string($from)||!is_string($to)||!isset($nodes[$from],$nodes[$to])||$from===$to||isset($seen[$from.'/'.$to])) $this->fail('Invalid or duplicate edge.');
            $seen[$from.'/'.$to]=true; $degree[$to]++;
            $clean[]=['from'=>$from,'to'=>$to];
        }
        $ready=array_keys(array_filter($degree,fn($v)=>$v===0));
        $order=[];
        while ($ready) {
            $key=array_shift($ready); $order[]=$key;
            foreach($clean as $edge) if($edge['from']===$key && --$degree[$edge['to']]===0) $ready[]=$edge['to'];
        }
        if(count($order)!==count($nodes)) $this->fail('Cycles are not allowed.');
        return ['nodes'=>array_values($nodes),'edges'=>$clean];
    }

    // Every referenced resource must belong to the workflow owner, regardless of actor's admin role.
    public function resolve(array $graph,int $owner): array
    {
        $graph=$this->normalize($graph);
        $resolved=[];
        foreach($graph['nodes'] as $node) {
            $skillId=null; $instructions=''; $provider='auto'; $agentId=null;
            if($node['type']==='agent') {
                $agent=StudioAgent::where('owner_id',$owner)->where('archived',false)->find($node['ref']);
                if(!$agent) $this->fail('Agent unavailable for workflow owner.');
                $agentId=$agent->id; $skillId=$agent->studio_skill_id; $instructions=$agent->instructions; $provider=$agent->provider;
                if(!in_array($provider,['auto','openai','gemini','claude','ollama'],true)) $this->fail('Invalid provider.');
            } else $skillId=$node['ref'];
            $version=null;
            if($skillId!==null) {
                $skill=StudioSkill::where('owner_id',$owner)->where('archived',false)->find($skillId);
                if(!$skill||!($version=$skill->latestVersion()->first())) $this->fail('Skill unavailable for workflow owner.');
                $instructions=mb_substr($instructions."\n".$version->instructions,0,6000);
            }
            $resolved[$node['id']]=['instructions'=>$instructions,'provider'=>$provider,'version'=>$version?->id,'agent_id'=>$agentId];
        }
        return $resolved;
    }
}
