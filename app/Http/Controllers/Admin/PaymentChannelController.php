<?php
namespace App\Http\Controllers\Admin;
use App\Http\Controllers\Controller;
use App\Models\{PaymentChannel,AuditLog};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
class PaymentChannelController extends Controller {
 public function index(Request $r){$d=$r->validate(['type'=>'nullable|in:promptpay,bank_transfer,qr_image','active'=>'nullable|in:0,1']);return view('admin.payment-channels',['channels'=>PaymentChannel::withCount('orders')->withCount(['orders as paid_count'=>fn($q)=>$q->where('status','paid')])->when($d['type']??null,fn($q,$v)=>$q->where('type',$v))->when(isset($d['active']),fn($q)=>$q->where('active',$d['active']))->orderBy('sort_order')->orderBy('id')->paginate(20)->withQueryString()]);}
 public function create(){return view('admin.payment-channel-form',['channel'=>new PaymentChannel(['type'=>'promptpay','active'=>false,'sort_order'=>0])]);}
 public function edit(PaymentChannel $payment_channel){return view('admin.payment-channel-form',['channel'=>$payment_channel]);}
 private function data(Request $r,?PaymentChannel $channel=null):array {
  foreach(['promptpay_id','account_number'] as $key)if(is_string($r->input($key)))$r->merge([$key=>preg_replace('/[\s-]/','',$r->input($key))]);
  $d=$r->validate(['name'=>'required|string|max:100','type'=>'required|in:promptpay,bank_transfer,qr_image','active'=>'required|boolean','sort_order'=>'required|integer|min:0|max:65535','recipient_name'=>'nullable|string|max:150','promptpay_id'=>['nullable','regex:/^(?:0[689][0-9]{8}|[0-9]{13})$/'],'bank_name'=>'nullable|string|max:100','account_number'=>['nullable','regex:/^[0-9]{6,20}$/'],'branch'=>'nullable|string|max:100','instructions'=>'nullable|string|max:3000','qr_image'=>'nullable|image|mimes:jpg,jpeg,png,webp|max:3072|dimensions:max_width=8000,max_height=8000']);
  if($channel?->is_legacy&&$d['type']!=='promptpay')throw \Illuminate\Validation\ValidationException::withMessages(['type'=>'ช่องทางเดิมใช้กับ PromptPay กรุณาสร้างช่องทางใหม่สำหรับประเภทอื่น']);
  if(empty($d['promptpay_id']))unset($d['promptpay_id']);if(empty($d['account_number']))unset($d['account_number']);
  if($r->boolean('active')){
   $errors=[];if(empty($d['recipient_name']))$errors['recipient_name']='ระบุชื่อผู้รับก่อนเปิดใช้งาน';
   if($d['type']==='promptpay'&&empty($d['promptpay_id'])&&!$channel?->promptpay_id)$errors['promptpay_id']='ระบุหมายเลข PromptPay ก่อนเปิดใช้งาน';
   if($d['type']==='bank_transfer'){if(empty($d['bank_name']))$errors['bank_name']='ระบุธนาคารก่อนเปิดใช้งาน';if(empty($d['account_number'])&&!$channel?->account_number)$errors['account_number']='ระบุเลขบัญชีก่อนเปิดใช้งาน';}
   if($d['type']==='qr_image'&&!$r->hasFile('qr_image')&&!$channel?->qr_path)$errors['qr_image']='อัปโหลดรูป QR ก่อนเปิดใช้งาน';
   if($errors)throw \Illuminate\Validation\ValidationException::withMessages($errors);
  }
  unset($d['qr_image']);return $d;
 }
 private function save(Request $r,PaymentChannel $channel):void {
  $d=$this->data($r,$channel->exists?$channel:null);$path=$r->hasFile('qr_image')?$r->file('qr_image')->store('payment-channel-qr','local'):null;if($path)$d['qr_path']=$path;
  try{\Illuminate\Support\Facades\DB::transaction(function()use($channel,$d){$channel->fill($d)->save();AuditLog::record('payment_channel.saved',$channel,['type'=>$channel->type,'active'=>$channel->active,'sort_order'=>$channel->sort_order]);});}catch(\Throwable $e){if($path)Storage::disk('local')->delete($path);throw $e;}
  // Keep prior QR files: existing orders retain their immutable image path.
 }
 public function store(Request $r){$c=new PaymentChannel;$this->save($r,$c);return redirect()->route('admin.payment-channels.edit',$c)->with('success','เพิ่มช่องทางชำระเงินแล้ว');}
 public function update(Request $r,PaymentChannel $payment_channel){$this->save($r,$payment_channel);return back()->with('success','บันทึกช่องทางแล้ว คำสั่งซื้อเดิมยังใช้ข้อมูลเดิม');}
 public function image(PaymentChannel $payment_channel){abort_unless($payment_channel->qr_path&&Storage::disk('local')->exists($payment_channel->qr_path),404);return response()->file(Storage::disk('local')->path($payment_channel->qr_path),['Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);}
 public function preview(Request $r,PaymentChannel $payment_channel){
  $data=$r->validate(['amount'=>'nullable|decimal:0,2|min:1|max:100000']);
  $amount=isset($data['amount'])?(int)round((float)$data['amount']*100):\App\Models\Product::primary()->sale_price_satang;
  return view('admin.payment-channel-preview',['channel'=>$payment_channel,'amount'=>$amount]);
 }}
