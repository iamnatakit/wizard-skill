<?php
namespace App\Services;
use App\Mail\OrderTokenMail;
use App\Models\{OrderEmail,ShopSetting};
use Illuminate\Support\Facades\{Cache,Mail,Log};
class OrderMailService {
 public function deliver(int $id):bool {
  return (bool) Cache::lock('order-email-'.$id,60)->get(function()use($id){
   $delivery=OrderEmail::with('order.token')->findOrFail($id);$settings=ShopSetting::current();
   if($delivery->status==='sent') return true;
   if(!$settings->mail_enabled||!$settings->smtp_host||!$settings->mail_from_address) return false;
   $order=$delivery->order;
   if($order->status!=='paid'||!$order->token?->usable()) return false;
   $delivery->increment('attempts');$delivery->update(['last_attempt_at'=>now()]);
   try {
    $mailer=Mail::build(['transport'=>'smtp','scheme'=>$settings->smtp_scheme,'host'=>$settings->smtp_host,'port'=>$settings->smtp_port,'username'=>$settings->smtp_username,'password'=>$settings->smtp_password,'timeout'=>15,'require_tls'=>true]);
    $mailer->to($delivery->recipient)->send(new OrderTokenMail($order->number,$order->product_name,$order->token->token_ciphertext,rtrim($settings->store_url ?: config('app.url'),'/').'/account',$settings->mail_from_address,$settings->mail_from_name));
    $delivery->update(['status'=>'sent','sent_at'=>now()]);return true;
   }catch(\Throwable $e){$delivery->update(['status'=>'failed']);Log::warning('Order email delivery failed',['order_id'=>$order->id,'error_type'=>class_basename($e)]);return false;}
  });
 }
}
