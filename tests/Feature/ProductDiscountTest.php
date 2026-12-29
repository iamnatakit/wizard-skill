<?php
namespace Tests\Feature;
use App\Models\{Product,Promotion,ShopOrder,ShopSetting,User};
use App\Services\PromotionService;
use Tests\TestCase;
class ProductDiscountTest extends TestCase {
 private function person(string $role='user'):User{return User::factory()->create(['role'=>$role,'status'=>'active']);}
 public function test_admin_can_set_discount_inline_and_invalid_values_are_rejected():void {
  $p=Product::primary();$p->update(['price_satang'=>100000]);$this->actingAs($this->person('admin'));
  $this->get('/admin/products')->assertOk()->assertSee('name="discount_amount"',false);
  $this->patch('/admin/products/'.$p->id.'/discount',['discount_type'=>'percent','discount_amount'=>'10.50'])->assertRedirect();$p->refresh();$this->assertSame(1050,$p->discount_value);$this->assertSame(89500,$p->sale_price_satang);
  $this->get('/admin/products/'.$p->id.'/edit')->assertOk()->assertSee('name="discount_type"',false);
  $this->patch('/admin/products/'.$p->id.'/discount',['discount_type'=>'percent','discount_amount'=>101])->assertSessionHasErrors('discount_amount');$this->assertSame(1050,$p->fresh()->discount_value);
  $this->patch('/admin/products/'.$p->id.'/discount',['discount_type'=>'fixed','discount_amount'=>'50.25'])->assertRedirect();$this->assertSame(94975,$p->fresh()->sale_price_satang);
  $this->patch('/admin/products/'.$p->id.'/discount',['discount_type'=>'none'])->assertRedirect();$this->assertSame(100000,$p->fresh()->sale_price_satang);
  $this->actingAs($this->person('sales'))->patch('/admin/products/'.$p->id.'/discount',['discount_type'=>'fixed','discount_amount'=>1])->assertForbidden();
 }
 public function test_product_discount_then_coupon_are_computed_in_satang_and_match_order_snapshot():void {
  $p=Product::primary();$p->update(['price_satang'=>100000,'discount_type'=>'percent','discount_value'=>1000]);
  $promo=Promotion::create(['code'=>'TEN','name'=>'Ten','type'=>'percent','value'=>1000,'active'=>true,'minimum_satang'=>0]);$u=$this->person();$quote=app(PromotionService::class)->quote($p,$promo,$u);
  $this->assertSame(['subtotal_satang'=>100000,'product_discount_satang'=>10000,'coupon_discount_satang'=>9000,'discount_satang'=>19000,'total_satang'=>81000],$quote);
  ShopSetting::current()->update(['enabled'=>true,'promptpay_id'=>'0812345678','recipient_name'=>'Test']);$this->actingAs($u)->post('/checkout',['confirm'=>1,'product_id'=>$p->id,'coupon'=>'TEN','product_discount_satang'=>99999])->assertRedirect();
  $o=ShopOrder::firstOrFail();$this->assertSame(81000,$o->total_satang);$this->assertSame(10000,$o->product_discount_satang);$this->assertSame(9000,$o->coupon_discount_satang);
  $p->update(['discount_type'=>'fixed','discount_value'=>20000]);$this->get('/orders/'.$o->number)->assertOk()->assertSee('810.00')->assertSee('100.00')->assertSee('90.00');
  $this->post('/checkout',['confirm'=>1,'product_id'=>$p->id])->assertRedirect();$this->assertSame(80000,ShopOrder::latest('id')->first()->total_satang);
  $this->get('/shop')->assertOk()->assertSee('800.00');$this->get('/')->assertOk()->assertSee('800');
 }
 public function test_product_discount_and_coupon_never_make_total_less_than_one_baht():void {
  $p=Product::primary();$p->update(['price_satang'=>39900,'discount_type'=>'fixed','discount_value'=>99999]);$promo=Promotion::create(['code'=>'MORE','name'=>'More','type'=>'fixed','value'=>50000,'active'=>true,'minimum_satang'=>0]);$quote=app(PromotionService::class)->quote($p,$promo,$this->person());
  $this->assertSame(39800,$quote['product_discount_satang']);$this->assertSame(0,$quote['coupon_discount_satang']);$this->assertSame(100,$quote['total_satang']);
 }
}
