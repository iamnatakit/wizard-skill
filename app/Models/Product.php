<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Product extends Model {
 protected $guarded=['id','is_default'];
 protected function casts():array{return ['active'=>'boolean','is_default'=>'boolean'];}
 public static function primary():self{return static::where('is_default',true)->firstOrFail();}
 protected static function booted():void{static::saved(function($p){if($p->is_default)\Illuminate\Support\Facades\DB::table('shop_settings')->where('id',1)->update(['product_name'=>$p->name,'price_satang'=>$p->price_satang]);});}
 public function getDiscountSatangAttribute():int {
  $amount=match($this->discount_type){'percent'=>intdiv($this->price_satang*($this->discount_value??0),10000),'fixed'=>(int)$this->discount_value,default=>0};
  return max(0,min($amount,$this->price_satang-100));
 }
 public function getSalePriceSatangAttribute():int{return $this->price_satang-$this->discount_satang;}
 public function orders(){return $this->hasMany(ShopOrder::class);}
}
