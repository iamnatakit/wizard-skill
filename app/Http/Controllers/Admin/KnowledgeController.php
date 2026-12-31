<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\{StudioKnowledgeBase,StudioDocument,StudioChunk,StudioKnowledgeQuery,StudioAgent,AuditLog};
use App\Services\Knowledge\{Extractor,MockEmbedding,Rag};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class KnowledgeController extends Controller
{
    private function scope(Request $r,string $model)
    {return $model::query()->when(!$r->user()->isAdmin(),fn($q)=>$q->where('owner_id',$r->user()->id));}
    private function base(Request $r,int $id)
    {return $this->scope($r,StudioKnowledgeBase::class)->where('archived',false)->findOrFail($id);}
    private function agent(Request $r,int $id)
    {return $this->scope($r,StudioAgent::class)->where('archived',false)->findOrFail($id);}
    private function audit(Request $r,string $action,$model,array $meta=[]): void
    {AuditLog::create(['user_id'=>$r->user()->id,'action'=>$action,'subject_type'=>class_basename($model),'subject_id'=>$model->id,'metadata'=>$meta]);}
    public function index(Request $r)
    {
        $bases=$this->scope($r,StudioKnowledgeBase::class)->where('archived',false)->withCount('documents')->latest()->limit(100)->get();
        $agents=$this->scope($r,StudioAgent::class)->where('archived',false)->latest()->limit(100)->get();
        $queries=$this->scope($r,StudioKnowledgeQuery::class);
        $stats=(clone $queries)->selectRaw('COUNT(*) as total, SUM(CASE WHEN hits=0 THEN 1 ELSE 0 END) as no_hit, COALESCE(AVG(latency_ms),0) as avg_ms')->first();
        return view('admin.knowledge.index',['bases'=>$bases,'agents'=>$agents,'stats'=>$stats,'queries'=>$queries->latest()->limit(30)->get()]);
    }
    public function store(Request $r)
    {
        $data=$r->validate(['name'=>'required|string|max:120']);
        $base=DB::transaction(function()use($r,$data){
            \App\Models\User::lockForUpdate()->findOrFail($r->user()->id);
            abort_if(StudioKnowledgeBase::where('owner_id',$r->user()->id)->count()>=8,422,'Knowledge base limit reached (8 lifetime).');
            $base=StudioKnowledgeBase::create($data+['owner_id'=>$r->user()->id]);
            $this->audit($r,'knowledge.base_created',$base);
            return $base;
        });
        return $r->expectsJson()?response()->json(['id'=>$base->id],201):redirect()->route('admin.knowledge.show',$base->id);
    }
    public function show(Request $r,int $id)
    {
        $base=$this->base($r,$id);
        return response()->view('admin.knowledge.show',['base'=>$base,'documents'=>$base->documents()->withCount('chunks')->orderByDesc('id')->get()])->header('Cache-Control','no-store');
    }
    public function update(Request $r,int $id)
    {
        $base=$this->base($r,$id);$data=$r->validate(['name'=>'required|string|max:120']);
        $base->update($data);$this->audit($r,'knowledge.base_updated',$base);
        return $r->expectsJson()?response()->noContent():redirect()->route('admin.knowledge.show',$id);
    }
    public function archive(Request $r,int $id)
    {
        DB::transaction(function()use($r,$id){
            $base=$this->scope($r,StudioKnowledgeBase::class)->where('archived',false)->lockForUpdate()->findOrFail($id);
            $base->update(['archived'=>true]);
            DB::table('studio_agent_knowledge')->where('studio_knowledge_base_id',$id)->delete();
            $this->audit($r,'knowledge.base_archived',$base);
        });
        return $r->expectsJson()?response()->noContent():redirect()->route('admin.knowledge.index');
    }
    public function upload(Request $r,int $id,Extractor $extractor,MockEmbedding $embedding)
    {
        $this->base($r,$id);
        $data=$r->validate(['document'=>'required|file|max:2048']);
        $extracted=$extractor->extract($data['document']);
        $chunks=$embedding->chunks($extracted['text']);
        $doc=DB::transaction(function()use($r,$id,$extracted,$chunks,$embedding){
            $base=$this->scope($r,StudioKnowledgeBase::class)->where('archived',false)->lockForUpdate()->findOrFail($id);
            abort_if($base->documents()->count()>=12,422,'Document limit reached (12 lifetime per base).');
            abort_if($base->documents()->where('sha256',$extracted['sha256'])->exists(),422,'Duplicate document.');
            $doc=$base->documents()->create(['name'=>$extracted['name'],'format'=>$extracted['format'],'sha256'=>$extracted['sha256'],'characters'=>mb_strlen($extracted['text'])]);
            foreach($chunks as $i=>$text)$doc->chunks()->create(['ordinal'=>$i+1,'content'=>$text,'embedding'=>$embedding->vector($text)]);
            $this->audit($r,'knowledge.document_indexed',$doc,['chunks'=>count($chunks),'format'=>$doc->format]);
            return $doc;
        });
        return $r->expectsJson()?response()->json(['id'=>$doc->id,'chunks'=>count($chunks)],201):redirect()->route('admin.knowledge.show',$id);
    }
    public function visibility(Request $r,int $id,int $document)
    {
        $base=$this->base($r,$id);$doc=$base->documents()->where('archived',false)->findOrFail($document);
        $data=$r->validate(['retrievable'=>'required|boolean']);$doc->update($data);
        $this->audit($r,'knowledge.document_visibility',$doc,['retrievable'=>$doc->retrievable]);
        return $r->expectsJson()?response()->noContent():redirect()->route('admin.knowledge.show',$id);
    }
    public function archiveDocument(Request $r,int $id,int $document)
    {
        $base=$this->base($r,$id);$doc=$base->documents()->where('archived',false)->findOrFail($document);
        DB::transaction(function()use($r,$doc){
            $doc->update(['retrievable'=>false,'archived'=>true]);$doc->chunks()->delete();
            $this->audit($r,'knowledge.document_archived',$doc);
        });
        return $r->expectsJson()?response()->noContent():redirect()->route('admin.knowledge.show',$id);
    }
    public function assignment(Request $r,int $id)
    {
        $agent=$this->agent($r,$id);
        return view('admin.knowledge.assign',['agent'=>$agent,'bases'=>StudioKnowledgeBase::where('owner_id',$agent->owner_id)->where('archived',false)->get(),'assigned'=>DB::table('studio_agent_knowledge')->where('studio_agent_id',$id)->pluck('studio_knowledge_base_id')->all()]);
    }
    public function assign(Request $r,int $id)
    {
        $data=$r->validate(['base_ids'=>'nullable|array|max:3','base_ids.*'=>'integer|min:1|distinct']);
        $ids=array_values($data['base_ids']??[]);
        DB::transaction(function()use($r,$id,$ids){
            $agent=$this->scope($r,StudioAgent::class)->where('archived',false)->lockForUpdate()->findOrFail($id);
            abort_unless(StudioKnowledgeBase::where('owner_id',$agent->owner_id)->where('archived',false)->whereIn('id',$ids)->count()===count($ids),422,'Knowledge base not owned by agent owner.');
            DB::table('studio_agent_knowledge')->where('studio_agent_id',$id)->delete();
            foreach($ids as $baseId) DB::table('studio_agent_knowledge')->insert(['studio_agent_id'=>$id,'studio_knowledge_base_id'=>$baseId]);
            $this->audit($r,'knowledge.agent_assignment',$agent,['base_ids'=>$ids]);
        });
        return $r->expectsJson()?response()->noContent():redirect()->route('admin.knowledge.assignment',$id);
    }
    public function search(Request $r,Rag $rag)
    {
        $data=$r->validate(['question'=>'required|string|max:1000','base_id'=>'required_without:agent_id|nullable|integer|min:1','agent_id'=>'required_without:base_id|nullable|integer|min:1']);
        abort_if(!empty($data['base_id'])&&!empty($data['agent_id']),422,'Select exactly one knowledge base or agent.');
        if(!empty($data['agent_id'])){
            $agent=$this->agent($r,(int)$data['agent_id']);$owner=$agent->owner_id;$ids=$rag->baseIdsForAgent($agent->id,$owner);
            $result=$rag->query($owner,$ids,$data['question'],$r->user()->id,$agent->id,null,'agent');
            $this->audit($r,'knowledge.agent_query',$agent,['hits'=>count($result['citations'])]);
        }else{
            $base=$this->base($r,(int)$data['base_id']);$result=$rag->query($base->owner_id,[$base->id],$data['question'],$r->user()->id,null,$base->id);
            $this->audit($r,'knowledge.base_query',$base,['hits'=>count($result['citations'])]);
        }
        return $r->expectsJson()?response()->json($result)->header('Cache-Control','no-store'):response()->view('admin.knowledge.result',$result)->header('Cache-Control','no-store');
    }
    public function citation(Request $r,int $id)
    {
        $chunk=StudioChunk::with('document.base')->findOrFail($id);$doc=$chunk->document;
        abort_unless($doc&&!$doc->archived&&$doc->retrievable&&$doc->base&&!$doc->base->archived&&($r->user()->isAdmin()||$doc->base->owner_id===$r->user()->id),404);
        return $r->expectsJson()?response()->json(['source'=>$doc->name,'ordinal'=>$chunk->ordinal,'text'=>$chunk->content])->header('Cache-Control','no-store'):response()->view('admin.knowledge.citation',['chunk'=>$chunk,'document'=>$doc])->header('Cache-Control','no-store');
    }
}
