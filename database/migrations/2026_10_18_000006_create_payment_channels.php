<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{Schema,DB};
return new class extends Migration {
 public function up():void {
  Schema::create('payment_channels',function(Blueprint $t){$t->id();$t->string('name',100);$t->string('type',20);$t->boolean('active')->default(false);$t->boolean('is_legacy')->default(false);$t->unsignedSmallInteger('sort_order')->default(0);$t->string('recipient_name',150)->nullable();$t->text('promptpay_id')->nullable();$t->string('bank_name',100)->nullable();$t->text('account_number')->nullable();$t->string('branch',100)->nullable();$t->string('qr_path')->nullable();$t->text('instructions')->nullable();$t->timestamps();});
  $s=DB::table('shop_settings')->first();
  DB::table('payment_channels')->insert(['name'=>'PromptPay QR','type'=>'promptpay','active'=>(bool)($s?->promptpay_id && $s?->recipient_name),'is_legacy'=>true,'sort_order'=>0,'recipient_name'=>$s?->recipient_name,'promptpay_id'=>$s?->promptpay_id,'created_at'=>now(),'updated_at'=>now()]);
  Schema::table('shop_orders',function(Blueprint $t){$t->foreignId('payment_channel_id')->nullable()->constrained()->restrictOnDelete();$t->string('payment_type',20)->nullable();$t->string('payment_name',100)->nullable();$t->text('payment_details')->nullable();});
 }
 public function down():void {Schema::table('shop_orders',function(Blueprint $t){$t->dropConstrainedForeignId('payment_channel_id');$t->dropColumn(['payment_type','payment_name','payment_details']);});Schema::dropIfExists('payment_channels');}
};
