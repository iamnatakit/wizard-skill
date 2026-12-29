<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('ai_settings', function (Blueprint $t) {
            $t->id();
            $t->boolean('chat_enabled')->default(false);
            $t->text('openai_key')->nullable();
            $t->string('chat_model')->default('gpt-4.1-mini');
            $t->unsignedInteger('daily_chat_limit')->default(200);
            $t->timestamp('indexed_at')->nullable();
            $t->timestamps();
        });
        Schema::create('knowledge_chunks', function (Blueprint $t) {
            $t->id();
            $t->string('source');
            $t->string('title');
            $t->string('link_path')->nullable();
            $t->text('content');
            $t->timestamps();
        });
        Schema::create('ai_daily_usages', function (Blueprint $t) {
            $t->date('day')->primary();
            $t->unsignedInteger('requests')->default(0);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_daily_usages');
        Schema::dropIfExists('knowledge_chunks');
        Schema::dropIfExists('ai_settings');
    }
};
