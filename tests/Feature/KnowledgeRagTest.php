<?php
namespace Tests\Feature;

use App\Models\{StudioKnowledgeBase,StudioDocument,StudioChunk,StudioAgent,User};
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{DB,Http};
use Tests\TestCase;
use ZipArchive;

class KnowledgeRagTest extends TestCase
{
    private function person(string $role='sales',string $status='active'): User
    {return User::factory()->create(['role'=>$role,'status'=>$status]);}
    private function base(User $owner,string $name='Private collection'): int
    {return $this->actingAs($owner)->postJson('/admin/knowledge',['name'=>$name])->assertCreated()->json('id');}
    private function upload(int $base,string $name,string $content): int
    {return $this->postJson('/admin/knowledge/'.$base.'/documents',['document'=>UploadedFile::fake()->createWithContent($name,$content)])->assertCreated()->json('id');}
    private function docx(string $xml): string
    {
        $path=tempnam(sys_get_temp_dir(),'docx');
        try {$zip=new ZipArchive();$zip->open($path,ZipArchive::OVERWRITE);$zip->addFromString('word/document.xml',$xml);$zip->close();return file_get_contents($path);}
        finally {@unlink($path);}
    }
    private function pdf(): string
    {
        $stream="BT /F1 16 Tf 40 700 Td (Solar warranty coverage) Tj ET";
        $objects=['<< /Type /Catalog /Pages 2 0 R >>','<< /Type /Pages /Kids [3 0 R] /Count 1 >>','<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>','<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',"<< /Length ".strlen($stream)." >>\nstream\n".$stream."\nendstream"];
        $pdf="%PDF-1.4\n";$offsets=[0];
        foreach($objects as $i=>$obj){$offsets[]=strlen($pdf);$pdf.=($i+1)." 0 obj\n".$obj."\nendobj\n";}
        $xref=strlen($pdf);$pdf.="xref\n0 6\n0000000000 65535 f \n";
        foreach(array_slice($offsets,1) as $offset)$pdf.=sprintf("%010d 00000 n \n",$offset);
        return $pdf."trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n".$xref."\n%%EOF\n";
    }
    private function agent(User $owner): int
    {return $this->actingAs($owner)->postJson('/admin/workflows/agents',['name'=>'RAG agent','instructions'=>'Research','provider'=>'auto'])->assertCreated()->json('id');}

    public function test_upload_chunk_encryption_and_mock_hybrid_source_citation(): void
    {
        Http::fake();$owner=$this->person();$base=$this->base($owner);
        $id=$this->upload($base,'solar.txt',str_repeat('Solar warranty coverage for equipment. ',70));
        $this->upload($base,'unrelated.md','# Banana recipe and apple dessert');
        $chunk=StudioChunk::where('studio_document_id',$id)->firstOrFail();
        $this->assertGreaterThan(1,StudioChunk::where('studio_document_id',$id)->count());
        $this->assertStringNotContainsString('Solar warranty',DB::table('studio_chunks')->where('id',$chunk->id)->value('content'));
        $this->assertCount(64,$chunk->embedding);
        $response=$this->postJson('/admin/knowledge/search',['base_id'=>$base,'question'=>'solar warranty'])->assertOk()->assertJsonPath('mode','mock');
        $this->assertSame($id,$response->json('citations.0.document_id'));
        $this->assertStringContainsString('Solar warranty',$response->json('answer'));
        $citation=$response->json('citations.0.chunk_id');
        $this->getJson('/admin/knowledge/citations/'.$citation)->assertOk()->assertJsonPath('source','solar.txt');
        $this->get('/admin/knowledge/citations/'.$citation)->assertOk();
        $this->assertDatabaseHas('studio_knowledge_queries',['owner_id'=>$owner->id,'mode'=>'search']);
        $this->assertStringNotContainsString('solar warranty',json_encode(DB::table('studio_knowledge_queries')->get()));
        $this->postJson('/admin/knowledge/search',['base_id'=>$base,'question'=>'zxylophoneunique'])->assertOk()->assertJsonCount(0,'citations');
        Http::assertNothingSent();
    }

    public function test_docx_markdown_thai_and_pdf_processing_or_host_rejection(): void
    {
        $base=$this->base($this->person());
        $xml='<?xml version="1.0" encoding="UTF-8"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p><w:r><w:t>เอกสารภาษาไทยประกันภัย</w:t></w:r></w:p></w:body></w:document>';
        $doc=$this->upload($base,'thai.docx',$this->docx($xml));
        $this->postJson('/admin/knowledge/search',['base_id'=>$base,'question'=>'ประกันภัย'])->assertOk()->assertJsonPath('citations.0.document_id',$doc);
        config(['knowledge.pdf_enabled'=>false]);
        $this->postJson('/admin/knowledge/'.$base.'/documents',['document'=>UploadedFile::fake()->createWithContent('blocked.pdf',$this->pdf())])->assertUnprocessable();
        // CI provisions poppler-utils, verify actual text extraction, never silently skip.
        $this->assertTrue(is_executable('/usr/bin/pdftotext'),'PDF extraction executable required in CI');
        config(['knowledge.pdf_enabled'=>true]);
        $pdf=$this->upload($base,'solar.pdf',$this->pdf());
        $this->postJson('/admin/knowledge/search',['base_id'=>$base,'question'=>'solar warranty'])->assertOk()->assertJsonPath('citations.0.document_id',$pdf);
    }

    public function test_invalid_documents_duplicate_rejection_and_unsafe_xml(): void
    {
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        $base=$this->base($this->person());
        $this->upload($base,'safe.md','# Clean text');
        $bad=[['other.txt','# Clean text'],['raw.pdf','not pdf'],['script.php','<?php echo 1;'],['bad.docx','not zip'],['binary.txt',"a\0b"],['oversized.txt',str_repeat('a',18001)],['unsafe.docx',$this->docx('<!DOCTYPE document [<!ENTITY leak SYSTEM "file:///etc/passwd">]><document>&leak;</document>')]];
        foreach($bad as [$name,$content])$this->postJson('/admin/knowledge/'.$base.'/documents',['document'=>UploadedFile::fake()->createWithContent($name,$content)])->assertUnprocessable();
        $this->assertDatabaseCount('studio_documents',1);
    }

    public function test_upload_rate_limit_is_separate_from_search(): void
    {
        $base=$this->base($this->person());
        for($i=0;$i<5;$i++)$this->postJson('/admin/knowledge/'.$base.'/documents',['document'=>UploadedFile::fake()->createWithContent('bad.php','no')])->assertUnprocessable();
        $this->postJson('/admin/knowledge/'.$base.'/documents',['document'=>UploadedFile::fake()->createWithContent('too-many.txt','no')])->assertStatus(429);
        $this->postJson('/admin/knowledge/search',['base_id'=>$base,'question'=>'no'])->assertOk()->assertJsonCount(0,'citations');
    }

    public function test_role_owner_document_exclusion_archive_and_citation_denial(): void
    {
        $this->get('/admin/knowledge')->assertRedirect(route('login'));
        $this->actingAs($this->person('user'))->get('/admin/knowledge')->assertForbidden();
        $this->actingAs($this->person('sales','suspended'))->get('/admin/knowledge')->assertForbidden();
        $owner=$this->person();$other=$this->person();$base=$this->base($owner);$doc=$this->upload($base,'private.txt','private document secret marker');
        $chunk=StudioChunk::where('studio_document_id',$doc)->firstOrFail()->id;
        $this->get('/admin/knowledge')->assertOk();$this->get('/admin/knowledge/'.$base)->assertOk();
        $this->actingAs($other)->get('/admin/knowledge/'.$base)->assertNotFound();
        $this->postJson('/admin/knowledge/search',['base_id'=>$base,'question'=>'secret'])->assertNotFound();
        $this->getJson('/admin/knowledge/citations/'.$chunk)->assertNotFound();
        $this->patchJson('/admin/knowledge/'.$base.'/documents/'.$doc,['retrievable'=>false])->assertNotFound();
        $this->actingAs($owner)->patchJson('/admin/knowledge/'.$base.'/documents/'.$doc,['retrievable'=>false])->assertNoContent();
        $this->postJson('/admin/knowledge/search',['base_id'=>$base,'question'=>'secret'])->assertOk()->assertJsonCount(0,'citations');
        $this->getJson('/admin/knowledge/citations/'.$chunk)->assertNotFound();
        $this->patchJson('/admin/knowledge/'.$base.'/documents/'.$doc,['retrievable'=>true])->assertNoContent();
        $this->deleteJson('/admin/knowledge/'.$base.'/documents/'.$doc)->assertNoContent();
        $this->assertDatabaseMissing('studio_chunks',['id'=>$chunk]);
        $this->assertDatabaseHas('studio_documents',['id'=>$doc,'archived'=>true]);
        $this->deleteJson('/admin/knowledge/'.$base)->assertNoContent();
        $this->postJson('/admin/knowledge/search',['base_id'=>$base,'question'=>'secret'])->assertNotFound();
    }

    public function test_agent_assignment_same_owner_and_workflow_rag_no_live_calls(): void
    {
        config(['studio.live'=>true,'studio.providers.openai.model'=>'fake','studio.providers.openai.key'=>'fake']);Http::fake();
        $owner=$this->person();$foreign=$this->base($this->person(),'Foreign');
        $base=$this->base($owner);$this->upload($base,'evidence.txt','Mortgage policy reference for borrower eligibility.');
        $agent=$this->agent($owner);
        $this->putJson('/admin/knowledge/agents/'.$agent.'/assignment',['base_ids'=>[$foreign]])->assertStatus(422);
        $this->actingAs($this->person('admin'))->putJson('/admin/knowledge/agents/'.$agent.'/assignment',['base_ids'=>[$foreign]])->assertStatus(422);
        $this->actingAs($owner)->putJson('/admin/knowledge/agents/'.$agent.'/assignment',['base_ids'=>[$base]])->assertNoContent();
        $this->get('/admin/knowledge/agents/'.$agent.'/assignment')->assertOk();
        $this->postJson('/admin/knowledge/search',['base_id'=>$base,'agent_id'=>$agent,'question'=>'mortgage'])->assertUnprocessable();
        $this->postJson('/admin/knowledge/search',['agent_id'=>$agent,'question'=>'mortgage'])->assertOk()->assertJsonPath('citations.0.source','evidence.txt');
        $graph=json_encode(['nodes'=>[['id'=>'a','type'=>'agent','ref'=>$agent,'x'=>40,'y'=>40]],'edges'=>[]]);
        $flow=$this->postJson('/admin/workflows',['name'=>'RAG flow','graph'=>$graph])->assertCreated()->json('id');
        $this->postJson('/admin/workflows/'.$flow.'/run',['input'=>'mortgage'])->assertOk()->assertJsonPath('run.status','completed')->assertJsonPath('citations.0.source','evidence.txt')->assertJsonPath('citations.0.node_key','a');
        $this->assertDatabaseHas('studio_knowledge_queries',['studio_agent_id'=>$agent,'mode'=>'workflow']);
        $this->assertDatabaseHas('audit_logs',['action'=>'knowledge.agent_assignment']);
        $this->deleteJson('/admin/knowledge/'.$base)->assertNoContent();
        $this->postJson('/admin/knowledge/search',['agent_id'=>$agent,'question'=>'mortgage'])->assertOk()->assertJsonCount(0,'citations');
        Http::assertNothingSent();
    }
}
