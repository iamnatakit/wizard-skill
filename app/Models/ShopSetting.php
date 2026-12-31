<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class ShopSetting extends Model {
 protected $guarded=['id'];
 protected $hidden=['promptpay_id','smtp_password','smtp_username'];
 protected function casts():array{return ['enabled'=>'boolean','mail_enabled'=>'boolean','promptpay_id'=>'encrypted','smtp_password'=>'encrypted'];}
 public static function current():self{$s=static::unguarded(fn()=>static::firstOrCreate(['id'=>1]))->refresh();if($s->wasRecentlyCreated){$p=Product::primary();$s->update(['product_name'=>$p->name,'price_satang'=>$p->price_satang]);}return $s;}
 protected static function booted():void{
  static::saved(function($s){if($s->isDirty(['promptpay_id','recipient_name']))\Illuminate\Support\Facades\DB::table('payment_channels')->where('is_legacy',true)->where('type','promptpay')->update(['promptpay_id'=>$s->getAttributes()['promptpay_id']??null,'recipient_name'=>$s->recipient_name,'active'=>(bool)($s->promptpay_id && $s->recipient_name),'updated_at'=>now()]);});static::saved(function($s){if($s->isDirty(['product_name','price_satang'])) \Illuminate\Support\Facades\DB::table('products')->where('is_default',true)->update(['name'=>$s->product_name,'price_satang'=>$s->price_satang]);});}
 public function ready():bool{return $this->enabled && PaymentChannel::available()->exists();}
}
