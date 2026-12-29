<?php
namespace App\Services;
use App\Models\{Product,Promotion,User};
use Illuminate\Validation\ValidationException;
class PromotionService {
 public function quote(Product $product,?Promotion $promo,User $user):array {
  $subtotal=$product->price_satang;$productDiscount=$product->discount_satang;$couponBase=$subtotal-$productDiscount;$discount=0;
  if($promo){
   $error=match(true){!$promo->active=>'โค้ดนี้ปิดใช้งานแล้ว',$promo->starts_at?->isFuture()===true=>'โค้ดนี้ยังไม่ถึงเวลาใช้งาน',$promo->ends_at?->isPast()===true=>'โค้ดนี้หมดอายุแล้ว',$promo->product_id!==null && $promo->product_id!==$product->id=>'โค้ดนี้ใช้กับสินค้าที่เลือกไม่ได้',$couponBase<$promo->minimum_satang=>'ยอดสินค้าไม่ถึงขั้นต่ำสำหรับโค้ดนี้',$promo->usage_limit!==null && $promo->reserved()->count()>=$promo->usage_limit=>'โค้ดนี้ถูกใช้ครบจำนวนแล้ว',$promo->per_user_limit!==null && $promo->reserved()->where('user_id',$user->id)->count()>=$promo->per_user_limit=>'คุณใช้โค้ดนี้ครบสิทธิ์แล้ว',default=>null};
   if($error)throw ValidationException::withMessages(['coupon'=>$error]);
   $discount=$promo->type==='percent'?intdiv($couponBase*$promo->value,10000):$promo->value;
   if($promo->cap_satang!==null)$discount=min($discount,$promo->cap_satang);
   // PromptPay orders require at least 1 THB; free checkout is not offered.
   $discount=max(0,min($discount,$couponBase-100));
  }
  return ['subtotal_satang'=>$subtotal,'product_discount_satang'=>$productDiscount,'coupon_discount_satang'=>$discount,'discount_satang'=>$productDiscount+$discount,'total_satang'=>$subtotal-$productDiscount-$discount];
 }
}
