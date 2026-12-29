<?php
namespace App\Http\Controllers\Admin;
use App\Http\Controllers\Controller;
use App\Models\{Product,Promotion,AuditLog};
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
class PromotionController extends Controller {
 public function index(Request $r){$f=$r->validate(['q'=>'nullable|string|max:100']);$promotions=Promotion::with('product')->withCount(['orders as reserved_count'=>fn($q)=>$q->where('status','!=','cancelled'),'orders as paid_count'=>fn($q)=>$q->where('status','paid')])->when($f['q']??null,fn($q,$v)=>$q->where(fn($q)=>$q->where('code','like','%'.$v.'%')->orWhere('name','like','%'.$v.'%')))->latest()->paginate(20)->withQueryString();return view('admin.promotions',compact('promotions'));}
 private function form(Promotion $promotion){return view('admin.promotion-form',['promotion'=>$promotion,'products'=>Product::orderBy('name')->get()]);}
 public function create(){return $this->form(new Promotion(['active'=>true,'type'=>'percent','minimum_satang'=>0,'per_user_limit'=>1]));}
 public function edit(Promotion $promotion){return $this->form($promotion);}
 private function data(Request $r,?Promotion $p=null):array {
  if(is_string($r->input('code')))$r->merge(['code'=>strtoupper(trim($r->input('code')))]);
  $d=$r->validate(['code'=>['required','string','max:50','regex:/^[A-Z0-9_-]+$/',Rule::unique('promotions')->ignore($p?->id)],'name'=>'required|string|max:150','type'=>'required|in:percent,fixed','amount'=>'required|decimal:0,2|min:0.01|max:100000','minimum'=>'required|decimal:0,2|min:0|max:100000','cap'=>'nullable|decimal:0,2|min:0.01|max:100000','product_id'=>'nullable|exists:products,id','starts_at'=>'nullable|date','ends_at'=>'nullable|date','usage_limit'=>'nullable|integer|min:1|max:1000000','per_user_limit'=>'nullable|integer|min:1|max:1000000','active'=>'required|boolean']);
  if(!empty($d['starts_at'])&&!empty($d['ends_at'])&&\Illuminate\Support\Carbon::parse($d['ends_at'])->lt(\Illuminate\Support\Carbon::parse($d['starts_at'])))throw \Illuminate\Validation\ValidationException::withMessages(['ends_at'=>'วันสิ้นสุดต้องไม่ก่อนวันเริ่ม']);
  if($d['type']==='percent'&&(float)$d['amount']>100)throw \Illuminate\Validation\ValidationException::withMessages(['amount'=>'ส่วนลดเปอร์เซ็นต์ต้องไม่เกิน 100']);
  $d['value']=(int)round((float)$d['amount']*100);$d['minimum_satang']=(int)round((float)$d['minimum']*100);$d['cap_satang']=isset($d['cap'])?(int)round((float)$d['cap']*100):null;unset($d['amount'],$d['minimum'],$d['cap']);return $d;
 }
 public function store(Request $r){$p=Promotion::create($this->data($r));AuditLog::record('promotion.created',$p);return redirect()->route('admin.promotions.edit',$p)->with('success','สร้างโปรโมชั่นแล้ว');}
 public function update(Request $r,Promotion $promotion){$promotion->update($this->data($r,$promotion));AuditLog::record('promotion.updated',$promotion);return back()->with('success','บันทึกโปรโมชั่นแล้ว ส่วนลดในคำสั่งซื้อเดิมไม่เปลี่ยน');}
}
