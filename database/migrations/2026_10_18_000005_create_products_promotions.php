<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{Schema,DB};
return new class extends Migration {
 public function up():void {
  Schema::create('products',function(Blueprint $t){$t->id();$t->string('sku',60)->unique();$t->string('name',150);$t->text('description')->nullable();$t->unsignedInteger('price_satang');$t->unsignedInteger('compare_price_satang')->nullable();$t->boolean('active')->default(true);$t->boolean('is_default')->default(false);$t->unsignedSmallInteger('token_days')->nullable();$t->unsignedInteger('token_max_uses')->nullable();$t->timestamps();});
  $s=DB::table('shop_settings')->first();
  $primaryId=DB::table('products')->insertGetId(['sku'=>'WIZARD-COMPLETE','name'=>$s?->product_name??'Wizard Skill Complete Pack','description'=>'Skills 1,010 ไฟล์ · 30 หมวด · Bonus E-book 5 เล่ม พร้อม Copy Prompt และดาวน์โหลดคลังเต็มชุด','price_satang'=>$s?->price_satang??39900,'active'=>true,'is_default'=>true,'created_at'=>now(),'updated_at'=>now()]);
  Schema::create('promotions',function(Blueprint $t){$t->id();$t->string('code',50)->unique();$t->string('name',150);$t->string('type',10);$t->unsignedInteger('value');$t->unsignedInteger('minimum_satang')->default(0);$t->unsignedInteger('cap_satang')->nullable();$t->foreignId('product_id')->nullable()->constrained()->restrictOnDelete();$t->timestamp('starts_at')->nullable();$t->timestamp('ends_at')->nullable();$t->unsignedInteger('usage_limit')->nullable();$t->unsignedInteger('per_user_limit')->nullable();$t->boolean('active')->default(true);$t->timestamps();});
  Schema::table('shop_orders',function(Blueprint $t){$t->foreignId('product_id')->nullable()->constrained()->restrictOnDelete();$t->string('product_sku',60)->nullable();$t->unsignedInteger('subtotal_satang')->nullable();$t->unsignedInteger('discount_satang')->default(0);$t->foreignId('promotion_id')->nullable()->constrained()->restrictOnDelete();$t->string('promotion_code',50)->nullable();$t->unsignedSmallInteger('token_days')->nullable();$t->unsignedInteger('token_max_uses')->nullable();});
  DB::table('shop_orders')->update(['subtotal_satang'=>DB::raw('total_satang'),'product_id'=>$primaryId,'product_sku'=>'WIZARD-COMPLETE']);
 }
 public function down():void {Schema::table('shop_orders',function(Blueprint $t){$t->dropConstrainedForeignId('product_id');$t->dropConstrainedForeignId('promotion_id');$t->dropColumn(['product_sku','subtotal_satang','discount_satang','promotion_code','token_days','token_max_uses']);});Schema::dropIfExists('promotions');Schema::dropIfExists('products');}
};
