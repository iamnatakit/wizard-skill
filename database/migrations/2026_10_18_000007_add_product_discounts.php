<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{Schema,DB};
return new class extends Migration {
 public function up():void {
  Schema::table('products',function(Blueprint $t){$t->string('discount_type',10)->default('none');$t->unsignedInteger('discount_value')->default(0);});
  Schema::table('shop_orders',function(Blueprint $t){$t->unsignedInteger('product_discount_satang')->default(0);$t->unsignedInteger('coupon_discount_satang')->default(0);});
  DB::table('shop_orders')->update(['coupon_discount_satang'=>DB::raw('discount_satang')]);
 }
 public function down():void {Schema::table('shop_orders',fn(Blueprint $t)=>$t->dropColumn(['product_discount_satang','coupon_discount_satang']));Schema::table('products',fn(Blueprint $t)=>$t->dropColumn(['discount_type','discount_value']));}
};
