<?php
namespace App\Services;
use App\Models\{ShopOrder,OrderEmail,AuditLog,Lead,User};
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
class OrderService {
 public function approve(ShopOrder $order, string $reference, ?string $note): ShopOrder {
  return DB::transaction(function()use($order,$reference,$note){
   $order=ShopOrder::lockForUpdate()->findOrFail($order->id);
   if($order->status==='paid') return $order;
   if($order->status!=='awaiting_review'||!$order->slips()->exists()) throw ValidationException::withMessages(['order'=>'ต้องมีสลิปและอยู่ในสถานะรอตรวจสอบก่อนอนุมัติ']);
   $user=User::lockForUpdate()->findOrFail($order->user_id);
   if($user->status==='suspended') throw ValidationException::withMessages(['order'=>'บัญชีนี้ถูกระงับ กรุณาตรวจสอบก่อนอนุมัติ']);
   if(ShopOrder::where('bank_reference',$reference)->where('id','!=',$order->id)->exists()) throw ValidationException::withMessages(['bank_reference'=>'เลขอ้างอิงนี้ถูกใช้กับคำสั่งซื้ออื่นแล้ว']);
   $user->forceFill(['status'=>'active'])->save();
   [$token]=app(TokenService::class)->issue($user,['name'=>$order->product_name.' / '.$order->number,'expires_at'=>$order->token_days?now()->addDays($order->token_days):null,'max_uses'=>$order->token_max_uses]);
   $order->update(['status'=>'paid','access_token_id'=>$token->id,'bank_reference'=>$reference,'review_note'=>$note,'reviewed_by'=>auth()->id(),'paid_at'=>now()]);
   OrderEmail::firstOrCreate(['shop_order_id'=>$order->id],['recipient'=>$order->customer_email]);
   $lead=Lead::where('user_id',$user->id)->first();
   if($lead){$lead->update(['stage'=>'won','value'=>$order->total_satang/100]);$lead->activities()->create(['user_id'=>auth()->id(),'type'=>'system','body'=>'อนุมัติการชำระเงินคำสั่งซื้อ '.$order->number]);}
   AuditLog::record('order.approved',$order,['total_satang'=>$order->total_satang]);
   return $order;
  });
 }
}
