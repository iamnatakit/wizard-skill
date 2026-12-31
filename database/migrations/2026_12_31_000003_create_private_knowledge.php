<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void
    {
        Schema::create('studio_knowledge_bases',function(Blueprint $t){
            $t->id();$t->foreignId('owner_id')->constrained('users')->restrictOnDelete();
            $t->string('name',120);$t->boolean('archived')->default(false);$t->timestamps();$t->index(['owner_id','archived']);
        });
        Schema::create('studio_documents',function(Blueprint $t){
            $t->id();$t->foreignId('studio_knowledge_base_id')->constrained()->restrictOnDelete();
            $t->string('name',180);$t->string('format',10);$t->string('sha256',64);$t->unsignedInteger('characters');
            $t->boolean('retrievable')->default(true);$t->boolean('archived')->default(false);$t->timestamps();
            $t->index(['studio_knowledge_base_id','retrievable','archived'],'studio_doc_visibility_idx');
        });
        Schema::create('studio_chunks',function(Blueprint $t){
            $t->id();$t->foreignId('studio_document_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('ordinal');$t->text('content');$t->text('embedding');
            $t->timestamps();$t->unique(['studio_document_id','ordinal']);
        });
        Schema::create('studio_agent_knowledge',function(Blueprint $t){
            $t->foreignId('studio_agent_id')->constrained()->cascadeOnDelete();
            $t->foreignId('studio_knowledge_base_id')->constrained()->cascadeOnDelete();
            $t->primary(['studio_agent_id','studio_knowledge_base_id'],'studio_agent_kb_pk');
        });
        Schema::create('studio_knowledge_queries',function(Blueprint $t){
            $t->id();$t->foreignId('owner_id')->constrained('users')->restrictOnDelete();
            $t->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('studio_knowledge_base_id')->nullable()->constrained()->restrictOnDelete();
            $t->foreignId('studio_agent_id')->nullable()->constrained()->restrictOnDelete();
            $t->string('mode',15);$t->unsignedInteger('hits');$t->unsignedInteger('latency_ms');$t->timestamps();
            $t->index(['owner_id','created_at']);
        });
    }
    public function down(): void
    {
        foreach(['studio_knowledge_queries','studio_agent_knowledge','studio_chunks','studio_documents','studio_knowledge_bases'] as $table) Schema::dropIfExists($table);
    }
};
