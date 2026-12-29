<?php
namespace App\Http\Controllers\Admin;
use App\Http\Controllers\Controller;
use App\Models\{Product,AuditLog};
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
class ProductController extends Controller {
 public function index(Request $r){$f=$r->validate(['q'=>'nullable|string|max:100','active'=>'nullable|in:0,1']);$products=Product::withCount('orders')->when($f['q']??null,fn($q,$v)=>$q->where(fn($q)=>$q->where('name','like','%'.$v.'%')->orWhere('sku','like','%'.$v.'%')))->when(isset($f['active']),fn($q)=>$q->where('active',$f['active']))->orderByDesc('is_default')->latest('id')->paginate(20)->withQueryString();return view('admin.products',['products'=>$products]);}
 public function create(){return view('admin.product-form',['product'=>new Product(['active'=>true,'price_satang'=>39900])]);}
 public function edit(Product $product){return view('admin.product-form',compact('product'));}
 private function data(Request $r,?Product $product=null):array {
  if(is_string($r->input('sku')))$r->merge(['sku'=>strtoupper(trim($r->input('sku')))]);
  $d=$r->validate(['sku'=>['required','string','max:60','regex:/^[A-Z0-9_-]+$/',Rule::unique('products')->ignore($product?->id)],'name'=>'required|string|max:150','description'=>'nullable|string|max:5000','price'=>'required|decimal:0,2|min:1|max:100000','compare_price'=>'nullable|decimal:0,2|gte:price|max:1000000','active'=>'required|boolean','token_days'=>'nullable|integer|min:1|max:3650','token_max_uses'=>'nullable|integer|min:1|max:100000']);
  $d['price_satang']=(int)round((float)$d['price']*100);$d['compare_price_satang']=isset($d['compare_price'])?(int)round((float)$d['compare_price']*100):null;unset($d['price'],$d['compare_price']);return array_merge($d,$this->discountData($r,$product));
 }
 public function store(Request $r){$p=Product::create($this->data($r));AuditLog::record('product.created',$p);return redirect()->route('admin.products.edit',$p)->with('success','เพิ่มสินค้าแล้ว');}
 public function update(Request $r,Product $product){$product->update($this->data($r,$product));AuditLog::record('product.updated',$product);return back()->with('success','บันทึกสินค้าแล้ว คำสั่งซื้อเดิมยังใช้ราคาและสิทธิ์เดิม');}
 private function discountData(Request $r,?Product $product=null):array {
  $d=$r->validate(['discount_type'=>'nullable|in:none,percent,fixed','discount_amount'=>'nullable|required_if:discount_type,percent,fixed|decimal:0,2|min:0.01|max:100000']);
  $type=$d['discount_type']??$product?->discount_type??'none';
  if($type==='percent'&&(float)($d['discount_amount']??0)>100)throw \Illuminate\Validation\ValidationException::withMessages(['discount_amount'=>'ส่วนลดเปอร์เซ็นต์ต้องไม่เกิน 100']);
  return ['discount_type'=>$type,'discount_value'=>$type==='none'?0:(isset($d['discount_amount'])?(int)round((float)$d['discount_amount']*100):($product?->discount_value??0))];
 }
 public function discount(Request $r,Product $product){
  $r->validate(['discount_type'=>'required|in:none,percent,fixed']);$product->update($this->discountData($r,$product));AuditLog::record('product.discount_updated',$product,['discount_type'=>$product->discount_type,'discount_value'=>$product->discount_value]);
  return back()->with('success','บันทึกส่วนลด '.$product->name.' แล้ว ราคาหลังลด ฿'.number_format($product->sale_price_satang/100,2));
 }}
