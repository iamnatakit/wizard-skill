<?php
namespace Tests\Feature;
use App\Models\{Product,Promotion,ShopOrder,ShopSetting,User};
use App\Services\{PromotionService,OrderService};
use Tests\TestCase;
class ProductPromotionTest extends TestCase {
 private function admin():User{return User::factory()->create(['role'=>'admin','status'=>'active']);}
 private function customer():User{return User::factory()->create(['role'=>'user','status'=>'pending']);}
 private function shop():void{ShopSetting::current()->update(['enabled'=>true,'promptpay_id'=>'0812345678','recipient_name'=>'Test merchant']);}
 private function product(array $extra=[]):Product{return Product::create(array_merge(['sku'=>'PLAN-'.\Illuminate\Support\Str::random(6),'name'=>'30-day Pack','price_satang'=>100000,'active'=>true,'token_days'=>30,'token_max_uses'=>5],$extra));}
 private function promo(array $extra=[]):Promotion{return Promotion::create(array_merge(['code'=>'SAVE10','name'=>'Ten percent','type'=>'percent','value'=>1000,'minimum_satang'=>0,'active'=>true],$extra));}
 public function test_admin_manages_products_promotions_and_sales_cannot_change_them():void {
  $this->actingAs($this->admin());
  foreach(['/admin/products','/admin/products/create','/admin/promotions','/admin/promotions/create'] as $url)$this->get($url)->assertOk();
  $data=['sku'=>'month','name'=>'Monthly','description'=>'Full library','price'=>'299.50','compare_price'=>'399','active'=>1,'token_days'=>30,'token_max_uses'=>10];
  $this->post('/admin/products',$data)->assertRedirect();$p=Product::where('sku','MONTH')->firstOrFail();$this->assertSame(29950,$p->price_satang);
  $this->get('/admin/products/'.$p->id.'/edit')->assertOk();$data['price']='199.25';$this->put('/admin/products/'.$p->id,$data)->assertRedirect();$this->assertSame(19925,$p->fresh()->price_satang);
  $promo=['code'=>'launch10','name'=>'Launch','type'=>'percent','amount'=>'10.5','minimum'=>100,'cap'=>50,'product_id'=>$p->id,'usage_limit'=>10,'per_user_limit'=>1,'active'=>1,'ends_at'=>now()->addDay()->toDateTimeString()];
  $this->post('/admin/promotions',$promo)->assertRedirect();$pr=Promotion::where('code','LAUNCH10')->firstOrFail();$this->assertSame(1050,$pr->value);$this->get('/admin/promotions/'.$pr->id.'/edit')->assertOk();
  $promo['active']=0;$this->put('/admin/promotions/'.$pr->id,$promo)->assertRedirect();$this->assertFalse($pr->fresh()->active);
  $promo['amount']=101;$this->put('/admin/promotions/'.$pr->id,$promo)->assertSessionHasErrors('amount');
  $this->actingAs(User::factory()->create(['role'=>'sales','status'=>'active']));$this->get('/admin/products')->assertForbidden();$this->post('/admin/promotions',$promo)->assertForbidden();
 }
 public function test_coupon_preview_and_order_use_server_price_and_preserve_snapshots_for_token_fulfillment():void {
  $this->shop();$p=$this->product();$promo=$this->promo(['product_id'=>$p->id,'cap_satang'=>5000]);$u=$this->customer();$this->actingAs($u);
  $this->get('/checkout?product='.$p->id.'&coupon=save10')->assertOk()->assertSee('950.00')->assertSee('SAVE10');
  $this->post('/checkout',['confirm'=>1,'product_id'=>$p->id,'coupon'=>'save10','total_satang'=>1,'discount_satang'=>99999])->assertRedirect();
  $o=ShopOrder::firstOrFail();$this->assertSame(100000,$o->subtotal_satang);$this->assertSame(5000,$o->discount_satang);$this->assertSame(95000,$o->total_satang);$this->assertSame('SAVE10',$o->promotion_code);
  $p->update(['price_satang'=>120000,'name'=>'New name','token_days'=>7]);$promo->update(['value'=>5000]);
  $this->get('/orders/'.$o->number)->assertOk()->assertSee('950.00')->assertSee('30-day Pack');
  $o->slips()->create(['path'=>'fake.png','mime'=>'image/png','sha256'=>hash('sha256',$o->number),'claimed_satang'=>95000,'transferred_at'=>now()]);$o->update(['status'=>'awaiting_review']);$this->actingAs($this->admin());$this->travelTo(now()->startOfSecond());
  app(OrderService::class)->approve($o,'PROMO-REFERENCE',null);$o->refresh();$this->assertSame(5,$o->token->max_uses);$this->assertEquals(now()->addDays(30)->timestamp,$o->token->expires_at->timestamp);
 }
 public function test_coupon_reservations_enforce_global_and_per_user_limits_and_release_on_cancellation():void {
  $this->shop();$p=$this->product();$promo=$this->promo(['usage_limit'=>1,'per_user_limit'=>1]);$a=$this->customer();$b=$this->customer();$data=['confirm'=>1,'product_id'=>$p->id,'coupon'=>'SAVE10'];
  $this->actingAs($a)->post('/checkout',$data)->assertRedirect();$o=ShopOrder::firstOrFail();$this->post('/checkout',$data)->assertRedirect();$this->assertDatabaseCount('shop_orders',1);
  $this->actingAs($b)->post('/checkout',$data)->assertSessionHasErrors('coupon');
  $this->actingAs($a)->post('/orders/'.$o->number.'/cancel')->assertRedirect();
  $this->actingAs($b)->post('/checkout',$data)->assertRedirect();$this->assertDatabaseCount('shop_orders',2);
  $promo->update(['usage_limit'=>null]);$p2=$this->product();$data['product_id']=$p2->id;$this->post('/checkout',$data)->assertSessionHasErrors('coupon');
 }
 public function test_invalid_disabled_expired_future_and_wrong_product_coupons_do_not_create_orders():void {
  $this->shop();$p=$this->product();$pr=$this->promo();$this->actingAs($this->customer());$data=['confirm'=>1,'product_id'=>$p->id,'coupon'=>'SAVE10'];
  $this->post('/checkout',array_merge($data,['coupon'=>'MISSING']))->assertSessionHasErrors('coupon');
  foreach([['active'=>false],['active'=>true,'starts_at'=>now()->addDay()],['starts_at'=>null,'ends_at'=>now()->subMinute()],['ends_at'=>null,'minimum_satang'=>100001],['minimum_satang'=>0,'product_id'=>Product::primary()->id]] as $change){$pr->update($change);$this->post('/checkout',$data)->assertSessionHasErrors('coupon');}
  $this->assertDatabaseCount('shop_orders',0);$p->update(['active'=>false]);$this->post('/checkout',array_merge($data,['coupon'=>'']))->assertStatus(422);$this->get('/shop')->assertOk()->assertDontSee($p->name);
 }
 public function test_fixed_discounts_are_capped_to_one_baht_minimum_and_percentage_rounds_down_to_satang():void {
  $u=$this->customer();$p=$this->product(['price_satang'=>39900]);$pr=$this->promo(['type'=>'fixed','value'=>50000]);$quote=app(PromotionService::class)->quote($p,$pr,$u);$this->assertSame(100,$quote['total_satang']);
  $pr->update(['type'=>'percent','value'=>1050]);$quote=app(PromotionService::class)->quote($p,$pr,$u);$this->assertSame(4189,$quote['discount_satang']);$this->assertSame(35711,$quote['total_satang']);
 }
}
