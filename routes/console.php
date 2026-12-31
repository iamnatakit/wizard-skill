<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('ai:index-knowledge', function () {
    $result = app(\App\Services\KnowledgeService::class)->rebuild();
    $this->info("Indexed {$result['documents']} documents into {$result['chunks']} chunks.");
})->purpose('Index public website and local product Markdown for the sales chatbot');

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('analytics:prune', function () {
    $days=\App\Models\AnalyticsSetting::current()->retention_days;
    $deleted=\App\Models\PageVisit::where('visited_at','<',now()->subDays($days))->delete();
    $this->info("Removed {$deleted} expired page views.");
})->purpose('Delete visitor statistics older than the configured retention period');
\Illuminate\Support\Facades\Schedule::command('analytics:prune')->dailyAt('03:00');

Artisan::command('shop:send-emails', function () {
    $ids=\App\Models\OrderEmail::whereIn('status',['pending','failed'])->where('attempts','<',5)->where(fn($q)=>$q->whereNull('last_attempt_at')->orWhere('last_attempt_at','<',now()->subMinutes(5)))->limit(20)->pluck('id');
    $sent=0;foreach($ids as $id) if(app(\App\Services\OrderMailService::class)->deliver($id)) $sent++;
    $this->info("Sent {$sent} order emails.");
})->purpose('Retry pending order Token emails');
\Illuminate\Support\Facades\Schedule::command('shop:send-emails')->everyMinute()->withoutOverlapping();

Artisan::command('workflow:tick', function () {
    $claimed=app(\App\Services\Workflow\Engine::class)->tick();
    $this->info("Claimed workflow slots: {$claimed} (mock only)");
})->purpose('Process due private mock workflows, when explicitly enabled');
