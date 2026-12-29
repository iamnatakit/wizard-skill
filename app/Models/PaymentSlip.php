<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class PaymentSlip extends Model {
 protected $guarded=['id'];protected $hidden=['path','sha256'];
 protected function casts():array{return ['transferred_at'=>'datetime'];}
 public function order(){return $this->belongsTo(ShopOrder::class,'shop_order_id');}
}
