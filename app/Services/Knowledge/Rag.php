<?php
namespace App\Services\Knowledge;

use App\Models\{StudioKnowledgeBase,StudioKnowledgeQuery,StudioChunk,StudioDocument,StudioAgent,User};
use Illuminate\Support\Facades\DB;

class Rag
{
    public function __construct(private MockEmbedding $embedding) {}

    public function baseIdsForAgent(int $agent,int $owner): array
    {
        if(!StudioAgent::where('owner_id',$owner)->where('archived',false)->whereKey($agent)->exists())return [];
        return DB::table('studio_agent_knowledge as p')
            ->join('studio_knowledge_bases as b','b.id','=','p.studio_knowledge_base_id')
            ->where('p.studio_agent_id',$agent)->where('b.owner_id',$owner)->where('b.archived',false)
            ->orderBy('b.id')->limit(3)->pluck('b.id')->map(fn($id)=>(int)$id)->all();
    }

    public function query(int $owner,array $bases,string $question,?int $actor,?int $agent=null,?int $base=null,string $mode='search'): array
    {
        $start=microtime(true);
        abort_unless(User::find($owner)?->isStaff(),403);
        // Scope again at retrieval boundary, not just on controller or assignment.
        $bases=StudioKnowledgeBase::where('owner_id',$owner)->where('archived',false)->whereIn('id',array_slice($bases,0,3))->pluck('id');
        $docIds=StudioDocument::whereIn('studio_knowledge_base_id',$bases)->where('archived',false)->where('retrievable',true)->pluck('id');
        $terms=$this->embedding->terms($question);$vector=$this->embedding->vector($question);
        $matches=[];
        // Bounded by lifetime 12 documents/base, <=24 chunks/document and <=3 bases.
        foreach(StudioChunk::with('document')->whereIn('studio_document_id',$docIds)->orderBy('id')->lazy(100) as $chunk) {
            $doc=$chunk->document;
            if(!$doc||$doc->archived||!$doc->retrievable||!$bases->contains($doc->studio_knowledge_base_id)) continue;
            $content=$chunk->content;
            $common=array_intersect($terms,$this->embedding->terms($content));
            if(!$common)continue; // deterministic mock vectors alone do not justify a source.
            $lex=count($common)/max(1,count($terms));$cos=0;
            foreach($chunk->embedding as $i=>$n) $cos+=$n*($vector[$i]??0);
            $score=.7*$lex+.3*max(0,$cos);
            $pos=mb_stripos($content,reset($common));
            $excerpt=mb_substr($content,max(0,($pos===false?0:$pos)-60),300);
            $matches[]=['chunk_id'=>$chunk->id,'document_id'=>$doc->id,'source'=>$doc->name,'ordinal'=>$chunk->ordinal,'excerpt'=>$excerpt,'score'=>round($score,6)];
        }
        usort($matches,fn($a,$b)=>($b['score']<=>$a['score'])?:($a['chunk_id']<=>$b['chunk_id']));
        $hits=array_slice($matches,0,4);
        StudioKnowledgeQuery::create(['owner_id'=>$owner,'actor_id'=>$actor,'studio_knowledge_base_id'=>$base,'studio_agent_id'=>$agent,'mode'=>$mode,'hits'=>count($hits),'latency_ms'=>(int)((microtime(true)-$start)*1000)]);
        // Extractive MOCK: no LLM, no claim that a source proves a generated answer.
        $answer=$hits?"[MOCK RAG] Authorized source excerpts:\n".implode("\n",array_map(fn($h)=>'[C'.$h['chunk_id'].'] '.$h['excerpt'],$hits)):'[MOCK RAG] No matching authorized evidence.';
        return ['answer'=>$answer,'citations'=>$hits,'mode'=>'mock'];
    }
}
