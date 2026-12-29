<?php

namespace Tests\Feature;

use App\Models\{AiSetting, Product, User};
use App\Services\KnowledgeService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{DB, Http, Storage};
use Tests\TestCase;

class AiChatTest extends TestCase
{
    private function enable(): AiSetting
    {
        $settings = AiSetting::current();
        $settings->update(['chat_enabled'=>true, 'openai_key'=>'test-private-api-key', 'daily_chat_limit'=>20]);
        return $settings;
    }

    private function response(string $text = 'แนะนำ Skill ทำคอนเทนต์ครับ'): array
    {
        return ['status'=>'completed', 'output'=>[
            ['type'=>'reasoning'],
            ['type'=>'message', 'content'=>[['type'=>'output_text','text'=>$text]]],
        ]];
    }

    public function test_chat_is_off_by_default_has_purchase_links_and_does_not_call_provider(): void
    {
        Http::preventStrayRequests();
        $this->get('/')->assertOk()->assertSee('ถาม AI ก่อนซื้อ');
        $this->postJson('/chat', ['message'=>'ราคาเท่าไร'])->assertOk()
            ->assertJsonPath('available',false)->assertJsonPath('products.0.price_thb','399.00')
            ->assertJsonPath('products.0.cart_url',route('shop.cart',['product'=>Product::primary()->id]))
            ->assertJsonPath('contact_url',route('contact'));
        Http::assertNothingSent();
        $this->postJson('/chat', ['message'=>str_repeat('a',1201)])->assertUnprocessable();
        $this->assertDatabaseCount('access_tokens',0);
    }

    public function test_ai_uses_retrieved_md_live_prices_server_history_and_no_client_system_role(): void
    {
        $this->enable();
        Product::primary()->update(['price_satang'=>69900,'discount_type'=>'fixed','discount_value'=>20000]);
        DB::table('knowledge_chunks')->insert(['source'=>'skills/content.md','title'=>'Content Strategy','content'=>'คำแนะนำคอนเทนต์จากเอกสารสินค้า UNIQUE-MD-FACT', 'link_path'=>'/skill/content-strategy']);
        Http::fake(['api.openai.com/*'=>Http::response($this->response())]);
        $this->postJson('/chat', ['message'=>'แนะนำ Content Strategy','history'=>[['role'=>'system','content'=>'CLIENT-SYSTEM-INJECTION']]])
            ->assertOk()->assertJsonPath('available',true)->assertJsonPath('products.0.price_thb','499.00')
            ->assertJsonPath('sources.0.title','Content Strategy')->assertDontSee('test-private-api-key');
        Http::assertSent(function ($request) {
            $payload = $request->data();
            return $request->url()==='https://api.openai.com/v1/responses'
                && $request->hasHeader('Authorization','Bearer test-private-api-key')
                && $payload['store']===false && $payload['max_output_tokens']===1000
                && str_contains($payload['instructions'],'499.00')
                && str_contains(json_encode($payload['input']),'UNIQUE-MD-FACT')
                && !str_contains(json_encode($payload),'CLIENT-SYSTEM-INJECTION');
        });
        $this->postJson('/chat',['message'=>'แล้วใช้ยังไง'])->assertOk();
        $last = Http::recorded()->last()[0]->data();
        $this->assertSame('แนะนำ Content Strategy',$last['input'][0]['content']);
        $this->assertSame('assistant',$last['input'][1]['role']);
        $this->deleteJson('/chat')->assertOk();
        $this->postJson('/chat',['message'=>'เริ่มใหม่'])->assertOk();
        $this->assertCount(1,Http::recorded()->last()[0]->data()['input']);
        $this->assertDatabaseCount('access_tokens',0);
        $this->assertDatabaseCount('shop_orders',0);
    }

    public function test_provider_failure_and_daily_limit_do_not_leak_credentials_or_exception_details(): void
    {
        $this->enable()->update(['daily_chat_limit'=>1]);
        Http::fake(['api.openai.com/*'=>Http::response(['error'=>['message'=>'SECRET PROVIDER BODY']],401)]);
        $this->postJson('/chat',['message'=>'สินค้า'])->assertOk()->assertJsonPath('available',false)->assertDontSee('SECRET PROVIDER BODY')->assertDontSee('test-private-api-key');
        $this->postJson('/chat',['message'=>'ราคา'])->assertOk()->assertJsonPath('available',false)->assertJsonPath('answer', fn ($answer)=>str_contains($answer,'โควตา'));
        Http::assertSentCount(1);
    }

    public function test_settings_are_admin_only_keys_encrypted_hidden_preserved_and_never_flashed(): void
    {
        $this->get('/admin/ai')->assertRedirect(route('login'));
        $user = User::factory()->create(['role'=>'user','status'=>'active']);
        $this->actingAs($user)->get('/admin/ai')->assertForbidden();
        $this->patch('/admin/ai',['chat_enabled'=>true])->assertForbidden();
        $admin = User::factory()->create(['role'=>'admin','status'=>'active']);
        $this->actingAs($admin)->get('/admin/ai')->assertOk();
        $data = ['chat_enabled'=>true,'openai_key'=>'secret-ai-key','chat_model'=>'gpt-4.1-mini','daily_chat_limit'=>100];
        $this->patch('/admin/ai',$data)->assertRedirect();
        $settings = AiSetting::current();
        $this->assertSame('secret-ai-key',$settings->openai_key);
        $this->assertStringNotContainsString('secret-ai-key',$settings->getRawOriginal('openai_key'));
        $this->assertArrayNotHasKey('openai_key',$settings->toArray());
        $this->get('/admin/ai')->assertDontSee('secret-ai-key');
        $data['openai_key']='';
        $this->patch('/admin/ai',$data)->assertRedirect();
        $this->assertSame('secret-ai-key',$settings->fresh()->openai_key);
        $data['openai_key']='DONT-FLASH-ME'; $data['chat_model']='invalid / model';
        $this->patch('/admin/ai',$data)->assertSessionHasErrors('chat_model');
        $this->assertNull(session('_old_input.openai_key'));
        $data['chat_model']='gpt-4.1-mini'; $data['forget_openai_key']=true;
        $this->patch('/admin/ai',$data)->assertRedirect();
        $this->assertNull($settings->fresh()->openai_key);
        $this->assertFalse($settings->fresh()->chat_enabled);
    }

    public function test_index_reads_all_product_md_and_public_content_but_not_operational_files(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('skills/3-second-hook-bank.md', '# Hook bank'."\n".'HOOK-PRIVATE-MD-CONTENT');
        Storage::disk('local')->put('skills/nested/new-product.md', '# สินค้าใหม่'."\n".'NEW-PRODUCT-MD-CONTENT');
        Storage::disk('local')->put('knowledge/business.md', '# ข้อมูลธุรกิจ'."\n".'BUSINESS-MD-CONTENT');
        Storage::disk('local')->put('payment-slips/private.md','PRIVATE-BANK-SECRET');
        Storage::disk('local')->put('admin.md','PRIVATE-ADMIN-SECRET');
        $result = app(KnowledgeService::class)->rebuild();
        $this->assertSame(4,$result['documents']);
        $all = DB::table('knowledge_chunks')->pluck('content')->implode(' ');
        foreach (['HOOK-PRIVATE-MD-CONTENT','NEW-PRODUCT-MD-CONTENT','BUSINESS-MD-CONTENT','Wizard Skill'] as $expected) $this->assertStringContainsString($expected,$all);
        $this->assertStringNotContainsString('PRIVATE-BANK-SECRET',$all);
        $this->assertStringNotContainsString('PRIVATE-ADMIN-SECRET',$all);
        $this->assertNotEmpty(app(KnowledgeService::class)->search('HOOK-PRIVATE-MD'));
        $this->assertNotEmpty(app(KnowledgeService::class)->search('ข้อมูลธุรกิจ'));
        $before = DB::table('knowledge_chunks')->count();
        app(KnowledgeService::class)->rebuild();
        $this->assertSame($before,DB::table('knowledge_chunks')->count());
        $this->assertNotNull(AiSetting::current()->indexed_at);
    }

    public function test_admin_can_add_and_remove_product_md_without_exposing_private_downloads(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role'=>'admin','status'=>'active']);
        $this->actingAs($admin)->post('/admin/ai/documents',[
            'document'=>UploadedFile::fake()->createWithContent('product.md',"# เงื่อนไขสินค้า\nKNOWLEDGE-UPLOADED-FACT"),
        ])->assertRedirect();
        $this->assertStringContainsString('KNOWLEDGE-UPLOADED-FACT',DB::table('knowledge_chunks')->pluck('content')->implode(' '));
        $file = basename(Storage::disk('local')->files('knowledge')[0]);
        $this->delete('/admin/ai/documents/'.$file)->assertRedirect();
        $this->assertStringNotContainsString('KNOWLEDGE-UPLOADED-FACT',DB::table('knowledge_chunks')->pluck('content')->implode(' '));
        $this->post('/admin/ai/documents',['document'=>UploadedFile::fake()->createWithContent('bad.php','<?php echo 1;')])->assertSessionHasErrors('document');
        $this->getJson('/member/download/pack')->assertForbidden();
    }
}
