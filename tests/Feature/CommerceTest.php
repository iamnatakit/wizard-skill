<?php
namespace Tests\Feature;
use App\Models\{ShopSetting,ShopOrder,PaymentSlip,OrderEmail,AccessToken,User,Lead};
use App\Services\{OrderService,OrderMailService};
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{Storage,Mail};
use Tests\TestCase;
class CommerceTest extends TestCase {
 private function customer():User{return User::factory()->create(['role'=>'user','status'=>'pending']);}
 private function admin():User{return User::factory()->create(['role'=>'admin','status'=>'active']);}
 private function shop():ShopSetting{$s=ShopSetting::current();$s->update(['enabled'=>true,'promptpay_id'=>'0812345678','recipient_name'=>'Test Merchant']);return $s;}
 private function order(User $u,string $status='pending_payment'):ShopOrder{return ShopOrder::create(['number'=>(string)\Illuminate\Support\Str::uuid(),'user_id'=>$u->id,'product_name'=>'Pack','total_satang'=>39900,'promptpay_id'=>'0812345678','recipient_name'=>'Test Merchant','customer_email'=>$u->email,'status'=>$status]);}
 private function slip(ShopOrder $order):void{$order->slips()->create(['path'=>'payment-slips/test.png','mime'=>'image/png','sha256'=>hash('sha256',$order->number),'claimed_satang'=>39900,'transferred_at'=>now()]);}
 public function test_checkout_uses_server_price_reuses_open_order_and_snapshots_payment_recipient():void {
  $this->get('/checkout')->assertRedirect(route('login'));
  $u=$this->customer();$this->actingAs($u)->get('/checkout')->assertOk()->assertSee('ยังไม่เปิดรับชำระเงิน');
  $this->post('/checkout',['confirm'=>1])->assertStatus(422);$s=$this->shop();
  $this->post('/checkout',['confirm'=>1,'total_satang'=>1,'status'=>'paid'])->assertRedirect();
  $o=ShopOrder::firstOrFail();$this->assertSame(39900,$o->total_satang);$this->assertSame('pending_payment',$o->status);
  $this->post('/checkout',['confirm'=>1]);$this->assertDatabaseCount('shop_orders',1);
  $s->update(['price_satang'=>49900,'promptpay_id'=>'0898765432']);
  $this->get('/orders/'.$o->number)->assertOk()->assertSee('0812345678')->assertSee('399.00');
  $this->get('/orders')->assertOk()->assertSee($o->number);
  $this->post('/checkout',['confirm'=>1]);$this->assertDatabaseCount('shop_orders',2);
  $this->get('/')->assertOk()->assertSee('499');
 }
 public function test_slip_upload_does_not_issue_token_and_files_are_owner_or_admin_only():void {
  Storage::fake('local');$u=$this->customer();$other=$this->customer();$o=$this->order($u);
  $this->actingAs($other)->get('/orders/'.$o->number)->assertNotFound();
  $this->post('/orders/'.$o->number.'/slips')->assertNotFound();
  $this->actingAs($u)->post('/orders/'.$o->number.'/slips',['slip'=>UploadedFile::fake()->image('slip.png'),'amount'=>1,'transferred_at'=>now()->subMinute()->toDateTimeString()])->assertSessionHasErrors('amount');
  $file=UploadedFile::fake()->image('slip.png');
  $data=['slip'=>$file,'amount'=>'399.00','transferred_at'=>now()->subMinute()->toDateTimeString()];
  $this->post('/orders/'.$o->number.'/slips',$data)->assertRedirect();
  $this->assertSame('awaiting_review',$o->fresh()->status);$this->assertDatabaseCount('access_tokens',0);$slip=PaymentSlip::first();
  $this->get('/payment-slips/'.$slip->id)->assertOk();$this->actingAs($other)->get('/payment-slips/'.$slip->id)->assertNotFound();
  $this->actingAs($this->admin())->get('/payment-slips/'.$slip->id)->assertOk();
  $this->actingAs($u)->post('/orders/'.$o->number.'/cancel')->assertStatus(422);
  $this->post('/orders/'.$o->number.'/slips',$data)->assertSessionHasErrors('slip');
 }
 public function test_approval_issues_exactly_one_token_and_creates_pending_email_when_smtp_not_configured():void {
  $u=$this->customer();$o=$this->order($u,'awaiting_review');$this->slip($o);Lead::create(['name'=>$u->name,'user_id'=>$u->id,'email'=>$u->email,'stage'=>'new']);$this->actingAs($this->admin());
  $this->post('/admin/orders/'.$o->number.'/approve',['verified'=>1,'bank_reference'=>'BANK-123'])->assertRedirect();
  $o->refresh();$this->assertSame('paid',$o->status);$this->assertSame('active',$u->fresh()->status);$this->assertNotNull($o->access_token_id);$this->assertSame('won',$u->lead->stage);
  $this->assertDatabaseHas('order_emails',['shop_order_id'=>$o->id,'status'=>'pending','attempts'=>0]);
  $this->post('/admin/orders/'.$o->number.'/approve',['verified'=>1,'bank_reference'=>'BANK-123'])->assertRedirect();$this->assertDatabaseCount('access_tokens',1);$this->assertDatabaseCount('order_emails',1);
  $this->actingAs($u)->get('/orders/'.$o->number)->assertOk()->assertSee($o->token->token_ciphertext);
  $this->get('/account')->assertOk()->assertSee($o->token->token_ciphertext);
  $this->getJson('/member/download/pack')->assertForbidden();
  $this->postJson('/member/unlock',['token'=>$o->token->token_ciphertext])->assertOk();
 }
 public function test_rejection_allows_resubmission_and_admin_access_is_required():void {
  $u=$this->customer();$o=$this->order($u,'awaiting_review');$this->slip($o);
  $this->actingAs($u)->post('/admin/orders/'.$o->number.'/approve',['verified'=>1,'bank_reference'=>'X'])->assertForbidden();
  $sales=User::factory()->create(['role'=>'sales','status'=>'active']);$this->actingAs($sales)->get('/admin/orders')->assertForbidden();$this->get('/admin/shop/settings')->assertForbidden();
  $this->actingAs($this->admin())->post('/admin/orders/'.$o->number.'/reject',['review_note'=>'ยอดไม่ตรง'])->assertRedirect();
  $this->assertSame('rejected',$o->fresh()->status);$this->assertDatabaseCount('access_tokens',0);
  Storage::fake('local');$this->actingAs($u)->post('/orders/'.$o->number.'/slips',['slip'=>UploadedFile::fake()->image('new.png'),'amount'=>399,'transferred_at'=>now()->subMinute()->toDateTimeString()])->assertRedirect();
  $this->assertSame('awaiting_review',$o->fresh()->status);
 }
 public function test_settings_encrypt_secrets_preserve_blank_password_and_validate_payment_id():void {
  $this->actingAs($this->admin());$s=$this->shop();
  $data=['product_name'=>'Pack','price'=>'499.50','enabled'=>1,'promptpay_id'=>'0812345678','recipient_name'=>'Shop','mail_enabled'=>0,'smtp_host'=>'smtp.example.test','smtp_port'=>587,'smtp_scheme'=>'smtp','smtp_username'=>'sender','smtp_password'=>'Secret123','mail_from_address'=>'shop@example.test','mail_from_name'=>'Wizard','store_url'=>'http://localhost:88/cashflow-skills/public'];
  $this->get('/admin/shop/settings')->assertOk();$this->patch('/admin/shop/settings',$data)->assertRedirect();$s->refresh();$this->assertSame(49950,$s->price_satang);$this->assertSame('Secret123',$s->smtp_password);$this->assertStringNotContainsString('Secret123',$s->getRawOriginal('smtp_password'));
  $data['smtp_password']='';$this->patch('/admin/shop/settings',$data)->assertRedirect();$this->assertSame('Secret123',$s->fresh()->smtp_password);
  $data['promptpay_id']='bad';$this->patch('/admin/shop/settings',$data)->assertSessionHasErrors('promptpay_id');
  $this->get('/admin/shop/settings')->assertDontSee('Secret123');
 }
 public function test_email_failure_is_retriable_without_rolling_back_paid_order_and_sent_email_is_not_repeated():void {
  $s=$this->shop();$s->update(['mail_enabled'=>true,'smtp_host'=>'smtp.example.test','mail_from_address'=>'shop@example.test','store_url'=>'https://shop.example.test']);$u=$this->customer();$o=$this->order($u,'awaiting_review');$this->slip($o);$this->actingAs($this->admin());app(OrderService::class)->approve($o,'MAIL-123',null);$delivery=$o->email;
  $mailer=\Mockery::mock();$mailer->shouldReceive('to')->with($u->email)->andReturnSelf();$mailer->shouldReceive('send')->once()->andThrow(new \RuntimeException('SMTP test failure'));
  Mail::shouldReceive('build')->once()->andReturn($mailer);
  $this->assertFalse(app(OrderMailService::class)->deliver($delivery->id));$this->assertSame('paid',$o->fresh()->status);$this->assertSame('failed',$delivery->fresh()->status);

  $ok=\Mockery::mock();$ok->shouldReceive('to')->with($u->email)->andReturnSelf();$ok->shouldReceive('send')->once()->with(\Mockery::on(fn($mail)=>$mail instanceof \App\Mail\OrderTokenMail && $mail->tokenCode===$o->fresh()->token->token_ciphertext && $mail->accountUrl==='https://shop.example.test/account'))->andReturnNull();Mail::shouldReceive('build')->once()->andReturn($ok);
  $this->assertTrue(app(OrderMailService::class)->deliver($delivery->id));$this->assertTrue(app(OrderMailService::class)->deliver($delivery->id));$this->assertSame('sent',$delivery->fresh()->status);
 }
 public function test_duplicate_bank_reference_cannot_approve_another_order():void {
  $u=$this->customer();$a=$this->order($u,'awaiting_review');$b=$this->order($u,'awaiting_review');$this->slip($a);$this->slip($b);$this->actingAs($this->admin());app(OrderService::class)->approve($a,'BANK-SAME',null);
  $this->post('/admin/orders/'.$b->number.'/approve',['verified'=>1,'bank_reference'=>'BANK-SAME'])->assertSessionHasErrors('bank_reference');$this->assertSame('awaiting_review',$b->fresh()->status);$this->assertDatabaseCount('access_tokens',1);
 }
}
