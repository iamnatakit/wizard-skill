<?php
namespace Tests\Feature;
use App\Models\{PaymentChannel,ShopSetting,ShopOrder,User};
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;
class PaymentChannelTest extends TestCase {
 public function test_channel_preview_is_admin_only_and_does_not_create_orders():void {
  $channel=$this->bank();
  $this->actingAs($this->buyer())->get('/admin/payment-channels/'.$channel->id.'/preview')->assertForbidden();
  $this->actingAs($this->admin())->get('/admin/payment-channels/'.$channel->id.'/preview?amount=123.45')->assertOk()->assertSee('123.45')->assertSee('1234567890')->assertSee('ไม่สร้างคำสั่งซื้อ');
  $this->get('/admin/payment-channels/'.$channel->id.'/preview?amount=0')->assertSessionHasErrors('amount');
  $this->assertDatabaseCount('shop_orders',0);
  $this->assertDatabaseCount('access_tokens',0);
 }
 private function admin():User{return User::factory()->create(['role'=>'admin','status'=>'active']);}
 private function buyer():User{return User::factory()->create(['role'=>'user','status'=>'pending']);}
 private function bank(array $extra=[]):PaymentChannel{return PaymentChannel::create(array_merge(['name'=>'Bank transfer','type'=>'bank_transfer','active'=>true,'sort_order'=>1,'recipient_name'=>'Merchant','bank_name'=>'Test Bank','account_number'=>'1234567890'],$extra));}
 private function ready():void{ShopSetting::current()->update(['enabled'=>true]);}
 public function test_admin_manage_channels_validate_required_details_and_sales_cannot_edit():void {
  $this->actingAs($this->admin());$this->get('/admin/payment-channels')->assertOk();$this->get('/admin/payment-channels/create')->assertOk();
  $data=['name'=>'Bank','type'=>'bank_transfer','active'=>1,'sort_order'=>2,'recipient_name'=>'Shop','bank_name'=>'Test Bank','account_number'=>'123-456-7890'];
  $this->post('/admin/payment-channels',$data)->assertRedirect();$c=PaymentChannel::where('name','Bank')->firstOrFail();$this->assertSame('1234567890',$c->account_number);$this->assertStringNotContainsString('1234567890',$c->getRawOriginal('account_number'));
  $this->get('/admin/payment-channels/'.$c->id.'/edit')->assertOk()->assertDontSee('1234567890');
  $data['account_number']='';$data['active']=0;$this->put('/admin/payment-channels/'.$c->id,$data)->assertRedirect();$this->assertFalse($c->fresh()->active);$this->assertSame('1234567890',$c->fresh()->account_number);
  $data['name']='Missing';$data['active']=1;$this->post('/admin/payment-channels',$data)->assertSessionHasErrors('account_number');
  $data['type']='promptpay';$this->post('/admin/payment-channels',$data)->assertSessionHasErrors('promptpay_id');
  $data['type']='qr_image';$this->post('/admin/payment-channels',$data)->assertSessionHasErrors('qr_image');
  $this->actingAs(User::factory()->create(['role'=>'sales','status'=>'active']))->get('/admin/payment-channels')->assertForbidden();$this->post('/admin/payment-channels',$data)->assertForbidden();
 }
 public function test_bank_only_checkout_selects_channel_and_snapshots_details_even_after_channel_changes():void {
  $bank=$this->bank();$this->ready();$u=$this->buyer();$this->actingAs($u)->get('/checkout')->assertOk()->assertSee('Bank transfer')->assertSee('เลือกช่องทางชำระเงิน');
  $data=['confirm'=>1,'payment_channel_id'=>$bank->id];$this->post('/checkout',$data)->assertRedirect();$o=ShopOrder::firstOrFail();$this->assertSame('bank_transfer',$o->payment_type);$this->assertSame('1234567890',$o->payment_details['account_number']);$this->assertStringNotContainsString('1234567890',$o->getRawOriginal('payment_details'));
  $this->post('/checkout',$data)->assertRedirect();$this->assertDatabaseCount('shop_orders',1);
  $bank->update(['account_number'=>'9999999999','recipient_name'=>'New merchant','active'=>false]);
  $this->get('/orders/'.$o->number)->assertOk()->assertSee('1234567890')->assertSee('Merchant')->assertDontSee('9999999999')->assertDontSee('data-promptpay',false);
  $this->post('/checkout',$data)->assertStatus(422);$this->assertDatabaseCount('shop_orders',1);
  $this->actingAs($this->buyer())->get('/orders/'.$o->number)->assertNotFound();
 }
 public function test_only_available_methods_are_shown_and_selecting_a_disabled_method_is_rejected():void {
  $active=$this->bank(['sort_order'=>20]);$inactive=$this->bank(['name'=>'Hidden Bank','active'=>false,'sort_order'=>0]);$first=$this->bank(['name'=>'First Bank','sort_order'=>1]);$this->ready();$this->actingAs($this->buyer());
  $this->get('/checkout')->assertOk()->assertSeeInOrder(['First Bank','Bank transfer'])->assertDontSee('Hidden Bank');
  $this->post('/checkout',['confirm'=>1,'payment_channel_id'=>$inactive->id])->assertSessionHasErrors('payment_channel_id');
  $this->post('/checkout',['confirm'=>1,'payment_channel_id'=>999999])->assertSessionHasErrors('payment_channel_id');
  $this->post('/checkout',['confirm'=>1,'payment_channel_id'=>$active->id])->assertRedirect();$this->assertSame($active->id,ShopOrder::first()->payment_channel_id);
 }
 public function test_uploaded_qr_is_private_and_existing_order_keeps_original_file_after_replacement():void {
  Storage::fake('local');$this->actingAs($this->admin());$data=['name'=>'Store QR','type'=>'qr_image','active'=>1,'sort_order'=>0,'recipient_name'=>'QR Merchant','qr_image'=>UploadedFile::fake()->image('qr.png')];
  $this->post('/admin/payment-channels',$data)->assertRedirect();$c=PaymentChannel::where('name','Store QR')->firstOrFail();$old=$c->qr_path;
  $this->ready();$u=$this->buyer();$this->actingAs($u)->post('/checkout',['confirm'=>1,'payment_channel_id'=>$c->id])->assertRedirect();$o=ShopOrder::firstOrFail();
  $this->get('/orders/'.$o->number.'/payment-qr')->assertOk();$this->get('/orders/'.$o->number)->assertOk()->assertSee('payment-qr')->assertDontSee('data-promptpay',false);
  $this->actingAs($this->admin());$data['qr_image']=UploadedFile::fake()->image('new-qr.jpg');$this->put('/admin/payment-channels/'.$c->id,$data)->assertRedirect();$this->assertNotSame($old,$c->fresh()->qr_path);Storage::disk('local')->assertExists($old);$this->assertSame($old,$o->fresh()->payment_details['qr_path']);
  $this->get('/orders/'.$o->number.'/payment-qr')->assertOk();$this->get('/admin/payment-channels/'.$c->id.'/qr')->assertOk();
  $this->actingAs($this->buyer())->get('/orders/'.$o->number.'/payment-qr')->assertNotFound();$this->get('/admin/payment-channels/'.$c->id.'/qr')->assertForbidden();
 }
 public function test_legacy_promptpay_settings_and_channel_stay_compatible_and_bank_can_enable_store_without_promptpay():void {
  $s=ShopSetting::current();$s->update(['promptpay_id'=>'0812345678','recipient_name'=>'Legacy','enabled'=>true]);$legacy=PaymentChannel::where('is_legacy',true)->first();$this->assertTrue($legacy->active);$this->assertSame('0812345678',$legacy->promptpay_id);
  $legacy->update(['promptpay_id'=>'0898765432','recipient_name'=>'Changed']);$this->assertSame('0898765432',$s->fresh()->promptpay_id);
  $legacy->update(['active'=>false]);$this->assertFalse($s->fresh()->ready());$this->bank();$this->assertTrue($s->fresh()->ready());
  $this->actingAs($this->admin())->patch('/admin/shop/settings',['product_name'=>'Pack','price'=>399,'enabled'=>1,'recipient_name'=>'','mail_enabled'=>0,'smtp_port'=>587,'smtp_scheme'=>'smtp','mail_from_name'=>'Wizard','store_url'=>'http://localhost:88/cashflow-skills/public'])->assertRedirect();
  $this->assertTrue($s->fresh()->ready());
 }
}
