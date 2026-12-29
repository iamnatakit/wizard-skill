<?php
namespace App\Http\Controllers;
use App\Models\{ShopOrder,ShopSetting,PaymentSlip,AuditLog};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Storage};
use Illuminate\Support\Str;
class ShopController extends Controller {
 private function owner(Request $r,ShopOrder $order):void{abort_unless($order->user_id===$r->user()->id,404);}
 public function cart(Request $r){
  $data=$r->validate(['product'=>'nullable|integer']);
  $product=isset($data['product'])?\App\Models\Product::where('active',true)->findOrFail($data['product']):\App\Models\Product::primary();
  return view('shop.cart',['product'=>$product]);
 }
 public function catalog(){return view('shop.catalog',['products'=>\App\Models\Product::where('active',true)->orderByDesc('is_default')->orderBy('name')->get()]);}
 public function checkout(Request $r){
  $data=$r->validate(['product'=>'nullable|integer','coupon'=>'nullable|string|max:50','channel'=>'nullable|integer']);
  $product=isset($data['product'])?\App\Models\Product::where('active',true)->findOrFail($data['product']):\App\Models\Product::primary();
    $code=strtoupper(trim($data['coupon']??''));$promo=$code!==''?\App\Models\Promotion::where('code',$code)->first():null;
  if($code!==''&&!$promo)throw \Illuminate\Validation\ValidationException::withMessages(['coupon'=>'ไม่พบโค้ดส่วนลดนี้']);
  $amounts=app(\App\Services\PromotionService::class)->quote($product,$promo,$r->user());
  $channels=\App\Models\PaymentChannel::available()->orderBy('sort_order')->orderBy('id')->get();
  return view('shop.checkout',['settings'=>ShopSetting::current(),'product'=>$product,'coupon'=>$code,'amounts'=>$amounts,'channels'=>$channels,'selectedChannel'=>$data['channel']??$channels->first()?->id]);
 }
 public function store(Request $r){
  $data=$r->validate(['confirm'=>'accepted','product_id'=>'nullable|integer','coupon'=>'nullable|string|max:50','payment_channel_id'=>'nullable|integer']);
  $code=strtoupper(trim($data['coupon']??''));
  $order=DB::transaction(function()use($r,$data,$code){
   $settings=ShopSetting::lockForUpdate()->find(1);abort_unless($settings?->ready(),422,'ร้านค้ายังไม่เปิดรับชำระเงิน');
   $channelQuery=\App\Models\PaymentChannel::available()->lockForUpdate();
   $channel=isset($data['payment_channel_id'])?$channelQuery->find($data['payment_channel_id']):$channelQuery->orderBy('sort_order')->orderBy('id')->first();
   if(!$channel)throw \Illuminate\Validation\ValidationException::withMessages(['payment_channel_id'=>'ช่องทางนี้ปิดใช้งานหรือยังไม่พร้อมรับชำระ กรุณาเลือกช่องทางใหม่']);
   $details=$channel->snapshot();
   $product=\App\Models\Product::lockForUpdate()->findOrFail($data['product_id']??\App\Models\Product::primary()->id);
   abort_unless($product->active,422,'สินค้านี้ปิดขายแล้ว');
   \App\Models\User::lockForUpdate()->findOrFail($r->user()->id);
   $promo=$code!==''?\App\Models\Promotion::where('code',$code)->lockForUpdate()->first():null;
   if($code!==''&&!$promo)throw \Illuminate\Validation\ValidationException::withMessages(['coupon'=>'ไม่พบโค้ดส่วนลดนี้']);
   // Repeated submissions reuse the same price and coupon reservation.
   $existing=ShopOrder::where('user_id',$r->user()->id)->where('product_id',$product->id)->where('subtotal_satang',$product->price_satang)->where('product_discount_satang',$product->discount_satang)->where('promotion_id',$promo?->id)->where('payment_channel_id',$channel->id)->whereIn('status',['pending_payment','awaiting_review','rejected'])->latest()->first();
   if($existing&&$existing->payment_type===$channel->type&&$existing->payment_name===$channel->name&&$existing->payment_details===$details&&$existing->token_days===$product->token_days&&$existing->token_max_uses===$product->token_max_uses)return $existing;
   $amounts=app(\App\Services\PromotionService::class)->quote($product,$promo,$r->user());
   $order=ShopOrder::create($amounts+['number'=>(string)Str::uuid(),'user_id'=>$r->user()->id,'product_id'=>$product->id,'product_sku'=>$product->sku,'product_name'=>$product->name,'promotion_id'=>$promo?->id,'promotion_code'=>$promo?->code,'token_days'=>$product->token_days,'token_max_uses'=>$product->token_max_uses,'payment_channel_id'=>$channel->id,'payment_type'=>$channel->type,'payment_name'=>$channel->name,'payment_details'=>$details,'promptpay_id'=>$channel->type==='promptpay'?$channel->promptpay_id:'','recipient_name'=>$channel->recipient_name,'customer_email'=>$r->user()->email]);
   AuditLog::record('order.created',$order,['product_id'=>$product->id,'promotion_code'=>$promo?->code,'discount_satang'=>$amounts['discount_satang']]);return $order;
  });
  return redirect()->route('shop.orders.show',$order->number);
 } public function index(Request $r){return view('shop.orders',['orders'=>ShopOrder::where('user_id',$r->user()->id)->latest()->paginate(15)]);}
 public function show(Request $r,ShopOrder $order){$this->owner($r,$order);return view('shop.order',['order'=>$order->load('slips','token','email')]);}
 public function slip(Request $r,ShopOrder $order){
  $this->owner($r,$order);
  $data=$r->validate(['slip'=>'required|image|mimes:jpg,jpeg,png,webp|max:5120|dimensions:max_width=8000,max_height=8000','amount'=>'required|decimal:0,2|min:0.01|max:100000','transferred_at'=>'required|date|before_or_equal:now']);
  $amount=(int)round((float)$data['amount']*100);
  if($amount!==$order->total_satang) throw \Illuminate\Validation\ValidationException::withMessages(['amount'=>'ยอดโอนต้องตรงกับยอดคำสั่งซื้อ']);
  $image=$r->file('slip');$hash=hash_file('sha256',$image->getRealPath());
  if(PaymentSlip::where('sha256',$hash)->exists()) throw \Illuminate\Validation\ValidationException::withMessages(['slip'=>'รูปสลิปนี้ถูกแนบในระบบแล้ว']);
  $path=$image->store('payment-slips','local');
  try {DB::transaction(function()use($order,$data,$amount,$hash,$path,$image){
   $order=ShopOrder::lockForUpdate()->findOrFail($order->id);
   if(!in_array($order->status,['pending_payment','rejected'],true)) throw \Illuminate\Validation\ValidationException::withMessages(['slip'=>'คำสั่งซื้อนี้ส่งตรวจแล้วหรือปิดรายการแล้ว']);
   $order->slips()->create(['path'=>$path,'mime'=>$image->getMimeType(),'sha256'=>$hash,'claimed_satang'=>$amount,'transferred_at'=>$data['transferred_at']]);
   $order->update(['status'=>'awaiting_review','review_note'=>null]);AuditLog::record('order.slip_submitted',$order);
  });}catch(\Throwable $e){Storage::disk('local')->delete($path);throw $e;}
  return back()->with('success','แนบสลิปแล้ว รอแอดมินตรวจสอบยอดเงิน เมื่ออนุมัติ Token จะแสดงในบัญชี');
 }
 public function image(Request $r,PaymentSlip $slip){
  abort_unless($r->user()->isAdmin()||$slip->order->user_id===$r->user()->id,404);
  abort_unless(Storage::disk('local')->exists($slip->path),404);
  return response()->file(Storage::disk('local')->path($slip->path),['Content-Type'=>$slip->mime,'Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);
 }
 public function cancel(Request $r,ShopOrder $order){
  $this->owner($r,$order);DB::transaction(function()use($order){$order=ShopOrder::lockForUpdate()->findOrFail($order->id);abort_unless(in_array($order->status,['pending_payment','rejected']),422);$order->update(['status'=>'cancelled']);AuditLog::record('order.cancelled',$order);});return back()->with('success','ยกเลิกคำสั่งซื้อแล้ว');
 }
 public function paymentQr(Request $r,ShopOrder $order){
  abort_unless($r->user()->isAdmin()||$order->user_id===$r->user()->id,404);
  $path=$order->payment_details['qr_path']??null;
  abort_unless($order->payment_type==='qr_image'&&$path&&Storage::disk('local')->exists($path),404);
  if($r->boolean('download'))return response()->download(Storage::disk('local')->path($path),'payment-qr.'.pathinfo($path,PATHINFO_EXTENSION),['Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);
  return response()->file(Storage::disk('local')->path($path),['Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);
 }}
