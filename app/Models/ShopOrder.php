<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class ShopOrder extends Model {
 protected $guarded=['id'];
 protected $hidden=['promptpay_id','payment_details'];
 const STATUSES=['pending_payment'=>'รอชำระเงิน','awaiting_review'=>'รอตรวจสอบสลิป','paid'=>'ชำระเงินแล้ว','rejected'=>'สลิปไม่ผ่าน กรุณาแนบใหม่','cancelled'=>'ยกเลิก'];
 protected function casts():array{return ['promptpay_id'=>'encrypted','paid_at'=>'datetime','payment_details'=>'encrypted:array'];}
 public function paymentChannel(){return $this->belongsTo(PaymentChannel::class);}
 public function user(){return $this->belongsTo(User::class);}
 public function token(){return $this->belongsTo(AccessToken::class,'access_token_id');}
 public function slips(){return $this->hasMany(PaymentSlip::class);}
 public function email(){return $this->hasOne(OrderEmail::class);}
 public function getStatusLabelAttribute():string{return self::STATUSES[$this->status]??$this->status;}
}
