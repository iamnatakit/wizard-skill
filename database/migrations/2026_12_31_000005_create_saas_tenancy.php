<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};

return new class extends Migration {
    public function up(): void
    {
        Schema::create('saas_tenants',function(Blueprint $t){
            $t->id();$t->string('name',120);$t->string('slug',80)->unique();$t->boolean('suspended')->default(false);$t->timestamps();
        });
        Schema::create('saas_members',function(Blueprint $t){
            $t->id();$t->foreignId('tenant_id')->constrained('saas_tenants')->restrictOnDelete();$t->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $t->string('role',12);$t->timestamps();$t->unique(['tenant_id','user_id']);$t->index(['user_id','tenant_id']);
        });
        Schema::create('saas_plans',function(Blueprint $t){
            $t->id();$t->string('code',40)->unique();$t->string('name',100);$t->unsignedInteger('price_satang');
            $t->unsignedInteger('max_seats');$t->unsignedInteger('max_assets');$t->unsignedInteger('max_runs');$t->unsignedInteger('max_tokens');$t->unsignedBigInteger('max_cost_microusd');
            $t->boolean('allow_skill');$t->boolean('allow_agent');$t->boolean('allow_workflow');$t->boolean('active')->default(true);$t->timestamps();
        });
        Schema::create('saas_assets',function(Blueprint $t){
            $t->id();$t->foreignId('tenant_id')->constrained('saas_tenants')->restrictOnDelete();$t->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $t->string('kind',12);$t->string('name',120);$t->text('instructions');$t->boolean('archived')->default(false);$t->timestamps();
            $t->unique(['tenant_id','id'],'saas_asset_tenant_id');$t->index(['tenant_id','archived']);
        });
        Schema::create('saas_subscriptions',function(Blueprint $t){
            $t->id();$t->foreignId('tenant_id')->constrained('saas_tenants')->restrictOnDelete();$t->foreignId('plan_id')->constrained('saas_plans')->restrictOnDelete();
            $t->timestamp('starts_at');$t->timestamp('expires_at');$t->unsignedInteger('runs_used')->default(0);$t->unsignedBigInteger('tokens_used')->default(0);$t->unsignedBigInteger('estimated_cost_microusd')->default(0);$t->timestamps();
            $t->unique(['tenant_id','id'],'saas_sub_tenant_id');$t->index(['tenant_id','expires_at']);
        });
        Schema::create('saas_invoices',function(Blueprint $t){
            $t->id();$t->foreignId('tenant_id')->constrained('saas_tenants')->restrictOnDelete();$t->unsignedBigInteger('subscription_id')->unique();
            $t->foreign(['tenant_id','subscription_id'],'saas_invoice_sub_fk')->references(['tenant_id','id'])->on('saas_subscriptions')->restrictOnDelete();
            $t->string('number',50)->unique();$t->unsignedInteger('amount_satang');$t->string('status',20)->default('sandbox_paid');$t->timestamps();
        });
        Schema::create('saas_runs',function(Blueprint $t){
            $t->id();$t->foreignId('tenant_id')->constrained('saas_tenants')->restrictOnDelete();$t->unsignedBigInteger('asset_id');$t->unsignedBigInteger('subscription_id');
            $t->foreign(['tenant_id','asset_id'],'saas_run_asset_fk')->references(['tenant_id','id'])->on('saas_assets')->restrictOnDelete();
            $t->foreign(['tenant_id','subscription_id'],'saas_run_sub_fk')->references(['tenant_id','id'])->on('saas_subscriptions')->restrictOnDelete();
            $t->foreignId('actor_id')->constrained('users')->restrictOnDelete();$t->unsignedInteger('input_tokens');$t->unsignedInteger('output_tokens');
            $t->unsignedBigInteger('estimated_cost_microusd');$t->unsignedBigInteger('actual_cost_microusd')->default(0);$t->timestamps();$t->index(['tenant_id','created_at']);
        });
        Schema::create('saas_audits',function(Blueprint $t){
            $t->id();$t->foreignId('tenant_id')->constrained('saas_tenants')->restrictOnDelete();$t->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $t->string('action',50);$t->string('subject_type',30);$t->unsignedBigInteger('subject_id');$t->timestamps();$t->index(['tenant_id','id']);
        });
        DB::table('saas_plans')->insert([
            ['code'=>'sandbox-starter','name'=>'Sandbox Starter','price_satang'=>9900,'max_seats'=>3,'max_assets'=>5,'max_runs'=>10,'max_tokens'=>20000,'max_cost_microusd'=>100000,'allow_skill'=>true,'allow_agent'=>false,'allow_workflow'=>false,'active'=>true,'created_at'=>now(),'updated_at'=>now()],
            ['code'=>'sandbox-team','name'=>'Sandbox Team','price_satang'=>49900,'max_seats'=>15,'max_assets'=>30,'max_runs'=>100,'max_tokens'=>200000,'max_cost_microusd'=>1000000,'allow_skill'=>true,'allow_agent'=>true,'allow_workflow'=>true,'active'=>true,'created_at'=>now(),'updated_at'=>now()],
        ]);
    }
    public function down(): void
    {
        foreach(['saas_audits','saas_runs','saas_invoices','saas_subscriptions','saas_assets','saas_plans','saas_members','saas_tenants'] as $table)Schema::dropIfExists($table);
    }
};
