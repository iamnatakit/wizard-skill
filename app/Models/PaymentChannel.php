<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
class PaymentChannel extends Model {
 public const TYPES=['promptpay'=>'PromptPay QR ตามยอดสั่งซื้อ','bank_transfer'=>'โอนเข้าบัญชีธนาคาร','qr_image'=>'รูป QR รับเงินของร้าน'];
 protected $guarded=['id','is_legacy'];protected $hidden=['promptpay_id','account_number','qr_path'];
 protected function casts():array{return ['active'=>'boolean','is_legacy'=>'boolean','promptpay_id'=>'encrypted','account_number'=>'encrypted'];}
 public function orders(){return $this->hasMany(ShopOrder::class);}
 public function scopeAvailable(Builder $q):Builder{return $q->where('active',true)->whereNotNull('recipient_name')->where('recipient_name','!=','')->where(fn($q)=>$q->where(fn($q)=>$q->where('type','promptpay')->whereNotNull('promptpay_id')->where('promptpay_id','!=',''))->orWhere(fn($q)=>$q->where('type','bank_transfer')->whereNotNull('bank_name')->whereNotNull('account_number')->where('bank_name','!=','')->where('account_number','!=',''))->orWhere(fn($q)=>$q->where('type','qr_image')->whereNotNull('qr_path')->where('qr_path','!=','')));}
 public function snapshot():array{return ['recipient_name'=>$this->recipient_name,'promptpay_id'=>$this->type==='promptpay'?$this->promptpay_id:null,'bank_name'=>$this->bank_name,'account_number'=>$this->type==='bank_transfer'?$this->account_number:null,'branch'=>$this->branch,'qr_path'=>$this->type==='qr_image'?$this->qr_path:null,'instructions'=>$this->instructions];}
 protected static function booted():void{static::saved(function($c){if($c->is_legacy&&$c->type==='promptpay') \Illuminate\Support\Facades\DB::table('shop_settings')->where('id',1)->update(['promptpay_id'=>$c->getAttributes()['promptpay_id']??null,'recipient_name'=>$c->recipient_name]);});}
}
