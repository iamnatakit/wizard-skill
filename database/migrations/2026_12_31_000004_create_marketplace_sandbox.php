<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('marketplace_listings',function(Blueprint $t){
            $t->id();$t->foreignId('creator_id')->constrained('users')->restrictOnDelete();
            $t->string('kind',12);$t->unsignedBigInteger('source_id');$t->boolean('withdrawn')->default(false);
            $t->timestamps();$t->unique(['creator_id','kind','source_id'],'market_source_unique');
        });
        Schema::create('marketplace_versions',function(Blueprint $t){
            $t->id();$t->foreignId('listing_id')->constrained('marketplace_listings')->restrictOnDelete();
            $t->unsignedInteger('revision');$t->string('title',120);$t->string('description',500);
            $t->unsignedInteger('price_satang');$t->string('status',20)->default('pending');
            $t->foreignId('reviewer_id')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamp('reviewed_at')->nullable();$t->timestamps();
            $t->unique(['listing_id','revision']);$t->index(['status','listing_id']);
        });
        Schema::create('marketplace_orders',function(Blueprint $t){
            $t->id();$t->foreignId('version_id')->constrained('marketplace_versions')->restrictOnDelete();
            $t->foreignId('buyer_id')->constrained('users')->restrictOnDelete();
            $t->unsignedInteger('price_satang');$t->unsignedInteger('creator_share_satang');$t->unsignedInteger('platform_share_satang');
            $t->string('payment_mode',12)->default('sandbox');$t->timestamps();$t->unique(['buyer_id','version_id']);
        });
        Schema::create('marketplace_memberships',function(Blueprint $t){
            $t->id();$t->foreignId('user_id')->unique()->constrained('users')->restrictOnDelete();
            $t->timestamp('expires_at');$t->unsignedInteger('credits_remaining');$t->unsignedInteger('price_satang');$t->timestamps();
        });
        Schema::create('marketplace_runs',function(Blueprint $t){
            $t->id();$t->foreignId('order_id')->constrained('marketplace_orders')->restrictOnDelete();
            $t->unsignedInteger('input_tokens');$t->unsignedInteger('output_tokens');$t->timestamps();
        });
        Schema::create('marketplace_reviews',function(Blueprint $t){
            $t->id();$t->foreignId('order_id')->unique()->constrained('marketplace_orders')->restrictOnDelete();
            $t->unsignedTinyInteger('rating');$t->string('comment',500)->nullable();$t->timestamps();
        });
    }
    public function down(): void
    {
        foreach(['marketplace_reviews','marketplace_runs','marketplace_memberships','marketplace_orders','marketplace_versions','marketplace_listings'] as $name)Schema::dropIfExists($name);
    }
};
