<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::create('shop_settings',function(Blueprint $t){$t->id();$t->string('product_name')->default('Wizard Skill Complete Pack');$t->unsignedInteger('price_satang')->default(39900);$t->boolean('enabled')->default(false);$t->text('promptpay_id')->nullable();$t->string('recipient_name')->nullable();$t->boolean('mail_enabled')->default(false);$t->string('smtp_host')->nullable();$t->unsignedSmallInteger('smtp_port')->default(587);$t->string('smtp_scheme')->default('smtp');$t->string('smtp_username')->nullable();$t->text('smtp_password')->nullable();$t->string('mail_from_address')->nullable();$t->string('mail_from_name')->default('Wizard Skill');$t->string('store_url')->nullable();$t->timestamps();});
  Schema::create('shop_orders',function(Blueprint $t){$t->id();$t->uuid('number')->unique();$t->foreignId('user_id')->constrained()->restrictOnDelete();$t->string('product_name');$t->unsignedInteger('total_satang');$t->text('promptpay_id');$t->string('recipient_name');$t->string('customer_email');$t->string('status')->default('pending_payment')->index();$t->foreignId('access_token_id')->nullable()->unique()->constrained('access_tokens')->nullOnDelete();$t->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();$t->text('review_note')->nullable();$t->string('bank_reference')->nullable()->unique();$t->timestamp('paid_at')->nullable();$t->timestamps();});
  Schema::create('payment_slips',function(Blueprint $t){$t->id();$t->foreignId('shop_order_id')->constrained()->cascadeOnDelete();$t->string('path');$t->string('mime',30);$t->char('sha256',64)->unique();$t->unsignedInteger('claimed_satang');$t->timestamp('transferred_at');$t->timestamps();});
  Schema::create('order_emails',function(Blueprint $t){$t->id();$t->foreignId('shop_order_id')->unique()->constrained()->cascadeOnDelete();$t->string('recipient');$t->string('status')->default('pending');$t->unsignedSmallInteger('attempts')->default(0);$t->timestamp('sent_at')->nullable();$t->timestamp('last_attempt_at')->nullable();$t->timestamps();});
 }
 public function down(): void {Schema::dropIfExists('order_emails');Schema::dropIfExists('payment_slips');Schema::dropIfExists('shop_orders');Schema::dropIfExists('shop_settings');}
};
