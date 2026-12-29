<?php
namespace Tests\Feature;
use App\Models\{Lead,User};
use Tests\TestCase;
class ContactTest extends TestCase {
 private function data():array{return ['name'=>'Website visitor','email'=>'VISITOR@example.test','phone'=>'0812345678','topic'=>'download','message'=>'Cannot find my downloaded file','consent'=>1];}
 public function test_footer_contact_records_lead_and_activity_without_granting_token():void {
  $this->get('/')->assertOk()->assertSee(route('contact'),false)->assertSee('data-download-type="pack"',false);$this->get('/contact')->assertOk();
  $this->post('/contact',$this->data()+['owner_id'=>1,'stage'=>'won'])->assertRedirect(route('contact'))->assertSessionHas('success');
  $lead=Lead::firstOrFail();$this->assertSame('visitor@example.test',$lead->email);$this->assertSame('website_contact',$lead->source);$this->assertSame('new',$lead->stage);$this->assertNull($lead->owner_id);$this->assertStringContainsString('Cannot find',$lead->activities()->first()->body);$this->assertDatabaseCount('access_tokens',0);
 }
 public function test_guest_contact_does_not_overwrite_existing_customer_lead():void {
  $existing=Lead::create(['name'=>'Existing customer','email'=>'visitor@example.test','stage'=>'won','notes'=>'Preserve this']);$this->post('/contact',$this->data())->assertRedirect();$existing->refresh();$this->assertSame('Existing customer',$existing->name);$this->assertSame('won',$existing->stage);$this->assertSame('Preserve this',$existing->notes);$this->assertDatabaseCount('leads',2);
 }
 public function test_authenticated_contact_uses_own_email_and_validation_blocks_spam():void {
  $this->post('/contact',array_merge($this->data(),['consent'=>0]))->assertSessionHasErrors('consent');$this->post('/contact',$this->data()+['company_website'=>'spam'])->assertSessionHasErrors('company_website');$this->assertDatabaseCount('leads',0);
  $u=User::factory()->create(['status'=>'active']);$lead=Lead::create(['name'=>$u->name,'email'=>$u->email,'user_id'=>$u->id,'stage'=>'won']);$this->actingAs($u)->post('/contact',$this->data())->assertRedirect();$this->assertDatabaseCount('leads',1);$this->assertStringContainsString($u->email,$lead->activities()->first()->body);$this->assertSame('won',$lead->fresh()->stage);
 }
}
