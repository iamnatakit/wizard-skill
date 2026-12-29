<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class OrderEmail extends Model {
 protected $guarded=['id'];
 protected function casts():array{return ['sent_at'=>'datetime','last_attempt_at'=>'datetime'];}
 public function order(){return $this->belongsTo(ShopOrder::class,'shop_order_id');}
}
