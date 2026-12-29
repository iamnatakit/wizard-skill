<?php
namespace App\Http\Controllers\Admin;
use App\Http\Controllers\Controller;
use App\Models\{ShopOrder,ShopSetting,AuditLog};
use App\Services\{OrderService,OrderMailService};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
class ShopAdminController extends Controller {
 public function index(Request $r){$f=$r->validate(['status'=>'nullable|in:pending_payment,awaiting_review,paid,rejected,cancelled','q'=>'nullable|string|max:100']);$q=ShopOrder::with('user','email')->when($f['status']??null,fn($q,$v)=>$q->where('status',$v))->when($f['q']??null,fn($q,$v)=>$q->where(fn($q)=>$q->where('number','like','%'.$v.'%')->orWhere('customer_email','like','%'.$v.'%')));return view('admin.shop-orders',['orders'=>$q->latest()->paginate(20)->withQueryString(),'pending'=>ShopOrder::where('status','awaiting_review')->count(),'revenue'=>ShopOrder::where('status','paid')->sum('total_satang')]);}
 public function show(ShopOrder $order){return view('admin.shop-order',['order'=>$order->load('user','slips','token','email')]);}
 public function approve(Request $r,ShopOrder $order,OrderService $service,OrderMailService $mail){
  $d=$r->validate(['bank_reference'=>'required|string|max:100|regex:/^[A-Za-z0-9_-]+$/','review_note'=>'nullable|string|max:2000','verified'=>'accepted']);
  $order=$service->approve($order,$d['bank_reference'],$d['review_note']??null);
  $delivery=$order->email;$sent=$delivery ? $mail->deliver($delivery->id) : false;
  return back()->with('success',$sent?'อนุมัติแล้ว ออก Token และส่งอีเมลให้ลูกค้าแล้ว':'อนุมัติและออก Token แล้ว ลูกค้าดูในบัญชีได้ อีเมลยังไม่ส่ง กรุณาตรวจการตั้งค่าอีเมล');
 }
 public function reject(Request $r,ShopOrder $order){$d=$r->validate(['review_note'=>'required|string|max:2000']);DB::transaction(function()use($order,$d){$order=ShopOrder::lockForUpdate()->findOrFail($order->id);abort_unless($order->status==='awaiting_review',422);$order->update(['status'=>'rejected','reviewed_by'=>auth()->id(),'review_note'=>$d['review_note']]);AuditLog::record('order.slip_rejected',$order);});return back()->with('success','แจ้งให้ลูกค้าแนบสลิปใหม่แล้ว');}
 public function resend(ShopOrder $order,OrderMailService $mail){abort_unless($order->status==='paid'&&$order->email,422);$delivery=$order->email;if($delivery->status==='sent')return back()->with('success','อีเมลรายการนี้ส่งสำเร็จแล้ว');$sent=$mail->deliver($delivery->id);return back()->with($sent?'success':'error',$sent?'ส่งอีเมลสำเร็จ':'ยังส่งอีเมลไม่ได้ กรุณาตรวจสอบ SMTP และเปิดระบบอีเมล');}
 public function settings(){return view('admin.shop-settings',['settings'=>ShopSetting::current()]);}
 public function updateSettings(Request $r){
  $settings=ShopSetting::current();
  if(is_string($r->input('promptpay_id'))) $r->merge(['promptpay_id'=>preg_replace('/[\s-]/','',$r->input('promptpay_id'))]);
  $d=$r->validate(['product_name'=>'required|string|max:150','price'=>'required|decimal:0,2|min:1|max:100000','enabled'=>'required|boolean','promptpay_id'=>['nullable','regex:/^(?:0[689][0-9]{8}|[0-9]{13})$/'],'recipient_name'=>'nullable|string|max:150','mail_enabled'=>'required|boolean','smtp_host'=>'nullable|required_if:mail_enabled,1|string|max:190|regex:/^[a-zA-Z0-9.-]+$/','smtp_port'=>'required|integer|min:1|max:65535','smtp_scheme'=>'required|in:smtp,smtps','smtp_username'=>'nullable|string|max:190','smtp_password'=>'nullable|string|max:500','mail_from_address'=>'nullable|required_if:mail_enabled,1|email|max:190','mail_from_name'=>'required|string|max:100','store_url'=>'required|url:http,https|max:190']);
  if($r->boolean('enabled')&&!\App\Models\PaymentChannel::available()->exists()&&(!(($d['promptpay_id']??null)?:$settings->promptpay_id)||empty($d['recipient_name']))) throw \Illuminate\Validation\ValidationException::withMessages(['promptpay_id'=>'กรุณาระบุหมายเลข PromptPay และชื่อผู้รับก่อนเปิดขาย']);
  $d['price_satang']=(int)round((float)$d['price']*100);unset($d['price']);
  if(empty($d['smtp_password']))unset($d['smtp_password']);
  if(empty($d['promptpay_id']))unset($d['promptpay_id']);
  $d['store_url']=rtrim($d['store_url'],'/');$settings->update($d);AuditLog::record('shop.settings_updated',$settings,['enabled'=>$settings->enabled,'price_satang'=>$settings->price_satang,'mail_enabled'=>$settings->mail_enabled]);
  return back()->with('success','บันทึกการตั้งค่าร้านค้าและอีเมลแล้ว');
 }
}
