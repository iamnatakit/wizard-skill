<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias(['staff' => \App\Http\Middleware\StaffAccess::class]);
        $middleware->web(append: [\App\Http\Middleware\SyncMemberAccess::class, \App\Http\Middleware\TrackPageVisit::class]);
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route(auth()->user()?->isStaff() ? 'admin.dashboard' : 'account'));
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->dontFlash(['smtp_password', 'promptpay_id', 'account_number', 'openai_key', 'easyslip_key', 'verification_account', 'input', 'instructions', 'schedule_input', 'graph', 'question']);
        //
    })->create();
