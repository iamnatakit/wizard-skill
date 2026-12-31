<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('studio_agents', function (Blueprint $t) {
            $t->id();
            $t->foreignId('owner_id')->constrained('users')->restrictOnDelete();
            $t->foreignId('studio_skill_id')->nullable()->constrained()->restrictOnDelete();
            $t->string('name',120);
            $t->string('provider',20)->default('auto');
            $t->text('instructions');
            $t->boolean('archived')->default(false);
            $t->timestamps();
            $t->index(['owner_id','archived']);
        });
        Schema::create('studio_workflows', function (Blueprint $t) {
            $t->id();
            $t->foreignId('owner_id')->constrained('users')->restrictOnDelete();
            $t->string('name',120);
            $t->json('graph');
            $t->unsignedInteger('revision')->default(1);
            $t->boolean('archived')->default(false);
            $t->unsignedInteger('interval_minutes')->nullable();
            $t->text('schedule_input')->nullable();
            $t->timestamp('next_run_at')->nullable()->index();
            $t->timestamps();
            $t->index(['owner_id','archived']);
        });
        Schema::create('studio_workflow_runs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('studio_workflow_id')->constrained()->restrictOnDelete();
            $t->foreignId('owner_id')->constrained('users')->restrictOnDelete();
            $t->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $t->unsignedInteger('revision');
            $t->json('graph_snapshot');
            $t->string('trigger',15);
            $t->string('status',15);
            $t->string('mode',10)->default('mock');
            $t->unsignedInteger('input_tokens')->default(0);
            $t->unsignedInteger('output_tokens')->default(0);
            $t->unsignedBigInteger('cost_microusd')->default(0);
            $t->string('error_code',40)->nullable();
            $t->timestamp('finished_at')->nullable();
            $t->timestamps();
            $t->index(['owner_id','created_at']);
        });
        Schema::create('studio_workflow_steps', function (Blueprint $t) {
            $t->id();
            $t->foreignId('studio_workflow_run_id')->constrained()->restrictOnDelete();
            $t->foreignId('studio_version_id')->nullable()->constrained()->restrictOnDelete();
            $t->string('node_key',40);
            $t->string('provider',20);
            $t->string('intent',30);
            $t->string('status',15);
            $t->unsignedInteger('input_tokens')->nullable();
            $t->unsignedInteger('output_tokens')->nullable();
            $t->unsignedBigInteger('cost_microusd')->nullable();
            $t->unsignedInteger('latency_ms')->nullable();
            $t->timestamps();
            $t->unique(['studio_workflow_run_id','node_key']);
        });
    }
    public function down(): void
    {
        foreach (['studio_workflow_steps','studio_workflow_runs','studio_workflows','studio_agents'] as $table) Schema::dropIfExists($table);
    }
};
