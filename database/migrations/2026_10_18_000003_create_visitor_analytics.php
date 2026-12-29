<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::create('analytics_settings', function(Blueprint $t){$t->id();$t->boolean('enabled')->default(true);$t->unsignedSmallInteger('retention_days')->default(180);$t->timestamps();});
  Schema::create('page_visits', function(Blueprint $t){$t->id();$t->char('visitor_key',64)->index();$t->char('visit_key',64)->index();$t->string('path',255);$t->string('referrer_host',255)->nullable();$t->string('source',100)->default('direct');$t->string('medium',100)->nullable();$t->string('campaign',100)->nullable();$t->string('device',20);$t->timestamp('visited_at')->index();});
 }
 public function down(): void {Schema::dropIfExists('page_visits');Schema::dropIfExists('analytics_settings');}
};
