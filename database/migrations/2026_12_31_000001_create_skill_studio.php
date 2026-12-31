<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('studio_skills', function (Blueprint $t) {
            $t->id();
            $t->foreignId('owner_id')->constrained('users')->restrictOnDelete();
            $t->string('title', 120);
            $t->string('description', 500)->nullable();
            $t->boolean('archived')->default(false);
            $t->timestamps();
            $t->index(['owner_id', 'archived']);
        });
        Schema::create('studio_versions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('studio_skill_id')->constrained()->restrictOnDelete();
            $t->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $t->unsignedInteger('version');
            $t->text('instructions');
            $t->unsignedInteger('restored_from')->nullable();
            $t->timestamps();
            $t->unique(['studio_skill_id', 'version']);
        });
        Schema::create('studio_runs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->foreignId('studio_version_id')->nullable()->constrained()->restrictOnDelete();
            $t->string('purpose', 20);
            $t->string('intent', 30);
            $t->string('provider', 20);
            $t->string('model', 120);
            $t->string('mode', 10);
            $t->string('status', 15);
            $t->unsignedInteger('input_tokens')->nullable();
            $t->unsignedInteger('output_tokens')->nullable();
            $t->unsignedBigInteger('cost_microusd')->nullable();
            $t->unsignedInteger('latency_ms')->nullable();
            $t->timestamps();
            $t->index(['user_id', 'created_at']);
        });
        Schema::create('studio_daily_usage', function (Blueprint $t) {
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->date('day');
            $t->unsignedInteger('requests')->default(0);
            $t->primary(['user_id', 'day']);
        });
    }

    public function down(): void
    {
        foreach (['studio_daily_usage','studio_runs','studio_versions','studio_skills'] as $table) Schema::dropIfExists($table);
    }
};
