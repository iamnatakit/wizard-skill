<?php
namespace Tests\Feature;
use App\Models\{Product,ShopOrder};
use Tests\TestCase;
class CartTest extends TestCase {
 public function test_promo_links_to_cart_with_correct_discounted_product_and_guest_checkout_requires_login():void {
  $p=Product::primary();$p->update(['price_satang'=>49950,'discount_type'=>'percent','discount_value'=>2000]);
  $this->get('/')->assertOk()->assertSee(route('shop.cart',['product'=>$p->id]),false)->assertSee('399.60');
  $this->get('/cart?product='.$p->id.'&price=1')->assertOk()->assertSee('ตะกร้าสินค้า')->assertSee($p->name)->assertSee('399.60')->assertSee(route('shop.checkout',['product'=>$p->id]),false);
  $this->get('/checkout?product='.$p->id)->assertRedirect(route('login'));
  $this->assertDatabaseCount('shop_orders',0);
 }
 public function test_inactive_product_cannot_be_selected_from_cart_link():void {
  $p=Product::primary();$p->update(['active'=>false]);$this->get('/cart?product='.$p->id)->assertNotFound();$this->get('/cart')->assertOk()->assertSee('สินค้านี้ปิดขายแล้ว')->assertDontSee('ดำเนินการชำระเงิน');
 }
}
