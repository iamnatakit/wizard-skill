<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\SkillController;
use App\Http\Controllers\MemberController;

Route::post('/chat', [\App\Http\Controllers\SalesChatController::class,'store'])->middleware('throttle:10,1')->name('chat.store');
Route::delete('/chat', [\App\Http\Controllers\SalesChatController::class,'reset'])->middleware('throttle:10,1')->name('chat.reset');

Route::get('/contact',[\App\Http\Controllers\ContactController::class,'show'])->name('contact');
Route::post('/contact',[\App\Http\Controllers\ContactController::class,'store'])->middleware('throttle:5,1')->name('contact.store');

Route::get('/cart',[\App\Http\Controllers\ShopController::class,'cart'])->name('shop.cart');
Route::get('/shop', [\App\Http\Controllers\ShopController::class,'catalog'])->name('shop.catalog');
Route::get('/', [SkillController::class, 'index'])->name('home');
Route::get('/skills/results', [SkillController::class, 'results'])->name('skills.results');
Route::get('/skill/{id}', [SkillController::class, 'show'])->where('id', '[a-zA-Z0-9_-]+')->name('skills.show');
Route::post('/member/unlock', [MemberController::class, 'unlock'])->middleware('throttle:10,1');
Route::get('/member/skill/{id}', [MemberController::class, 'skill'])->where('id', '[a-zA-Z0-9_-]+');

Route::get('/member/download/{type}/{key?}', [MemberController::class, 'download'])->where('type', 'pack|category|ebook')->where('key', '[a-zA-Z0-9_-]+')->middleware('throttle:60,1')->name('member.download');

Route::get('/admin/setup', [\App\Http\Controllers\AuthController::class, 'setup'])->name('admin.setup');
Route::post('/admin/setup', [\App\Http\Controllers\AuthController::class, 'storeSetup'])->middleware('throttle:5,1');
Route::middleware('guest')->group(function () {
    Route::get('/login', [\App\Http\Controllers\AuthController::class, 'login'])->name('login');
    Route::post('/login', [\App\Http\Controllers\AuthController::class, 'authenticate'])->middleware('throttle:20,1');
    Route::get('/register', [\App\Http\Controllers\AuthController::class, 'register'])->name('register');
    Route::post('/register', [\App\Http\Controllers\AuthController::class, 'storeRegistration'])->middleware('throttle:5,1');
});
Route::post('/logout', [\App\Http\Controllers\AuthController::class, 'logout'])->middleware('auth')->name('logout');
Route::middleware(['auth', 'auth.session'])->group(function () {
    Route::get('/checkout', [\App\Http\Controllers\ShopController::class,'checkout'])->name('shop.checkout');
    Route::post('/checkout', [\App\Http\Controllers\ShopController::class,'store'])->middleware('throttle:10,1')->name('shop.store');
    Route::get('/orders', [\App\Http\Controllers\ShopController::class,'index'])->name('shop.orders.index');
    Route::get('/orders/{order:number}', [\App\Http\Controllers\ShopController::class,'show'])->name('shop.orders.show');
    Route::get('/orders/{order:number}/payment-qr', [\App\Http\Controllers\ShopController::class,'paymentQr'])->name('shop.orders.payment-qr');
    Route::post('/orders/{order:number}/slips', [\App\Http\Controllers\ShopController::class,'slip'])->middleware('throttle:10,1')->name('shop.slips.store');
    Route::post('/orders/{order:number}/cancel', [\App\Http\Controllers\ShopController::class,'cancel'])->name('shop.orders.cancel');
    Route::get('/payment-slips/{slip}', [\App\Http\Controllers\ShopController::class,'image'])->name('shop.slips.show');
    Route::get('/account', [\App\Http\Controllers\AccountController::class, 'show'])->name('account');
    Route::patch('/account', [\App\Http\Controllers\AccountController::class, 'update'])->name('account.update');
    Route::put('/account/password', [\App\Http\Controllers\AccountController::class, 'password'])->name('account.password');
});
Route::prefix('saas')->name('saas.')->middleware(['auth','auth.session'])->controller(\App\Http\Controllers\SaasController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/platform','platform')->name('platform');
    Route::post('/platform/tenants','createTenant')->middleware('throttle:15,1,saas-tenant-create')->name('tenants.store');
    Route::patch('/platform/tenants/{id}','suspend')->whereNumber('id')->name('tenants.suspend');
    Route::post('/platform/plans','createPlan')->middleware('throttle:15,1,saas-plan-create')->name('plans.store');
    Route::patch('/platform/plans/{id}','planStatus')->whereNumber('id')->name('plans.status');
    Route::get('/tenants/{id}','workspace')->whereNumber('id')->name('workspace');
    Route::patch('/tenants/{id}','rename')->whereNumber('id')->name('tenants.rename');
    Route::post('/tenants/{id}/subscribe','subscribe')->whereNumber('id')->middleware('throttle:15,1,saas-subscribe')->name('subscribe');
    Route::post('/tenants/{id}/members','putMember')->whereNumber('id')->middleware('throttle:30,1,saas-team')->name('members.save');
    Route::delete('/tenants/{id}/members/{user}','removeMember')->whereNumber(['id','user'])->name('members.remove');
    Route::post('/tenants/{id}/assets','createAsset')->whereNumber('id')->middleware('throttle:30,1,saas-asset')->name('assets.store');
    Route::get('/tenants/{id}/assets/{asset}','editAsset')->whereNumber(['id','asset'])->name('assets.edit');
    Route::put('/tenants/{id}/assets/{asset}','updateAsset')->whereNumber(['id','asset'])->name('assets.update');
    Route::delete('/tenants/{id}/assets/{asset}','archiveAsset')->whereNumber(['id','asset'])->name('assets.archive');
    Route::post('/tenants/{id}/assets/{asset}/run','run')->whereNumber(['id','asset'])->middleware('throttle:30,1,saas-run')->name('assets.run');
    Route::get('/tenants/{id}/invoices/{invoice}','invoice')->whereNumber(['id','invoice'])->name('invoices.show');
});
Route::prefix('admin')->name('admin.')->middleware(['auth','auth.session','staff'])->group(function () {
    Route::get('/shop', [\App\Http\Controllers\ShopController::class,'catalog'])->name('shop.catalog');
Route::get('/', \App\Http\Controllers\Admin\DashboardController::class)->name('dashboard');
    Route::prefix('marketplace')->name('marketplace.')->controller(\App\Http\Controllers\Admin\MarketplaceController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/listings','store')->middleware('throttle:15,1,market-create')->name('store');
        Route::post('/listings/{id}/versions','revise')->whereNumber('id')->middleware('throttle:15,1,market-revise')->name('revise');
        Route::delete('/listings/{id}','withdraw')->whereNumber('id')->name('withdraw');
        Route::post('/versions/{id}/moderation','moderate')->whereNumber('id')->middleware('staff:admin')->name('moderate');
        Route::post('/versions/{id}/purchase','purchase')->whereNumber('id')->middleware('throttle:20,1,market-buy')->name('purchase');
        Route::post('/membership','join')->middleware('throttle:10,1,market-join')->name('join');
        Route::post('/orders/{id}/run','run')->whereNumber('id')->middleware('throttle:20,1,market-run')->name('run');
        Route::put('/orders/{id}/review','review')->whereNumber('id')->middleware('throttle:15,1,market-review')->name('review');
    });
    Route::prefix('knowledge')->name('knowledge.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Admin\KnowledgeController::class,'index'])->name('index');
        Route::post('/', [\App\Http\Controllers\Admin\KnowledgeController::class,'store'])->middleware('throttle:20,1,knowledge-base')->name('store');
        Route::get('/{id}', [\App\Http\Controllers\Admin\KnowledgeController::class,'show'])->whereNumber('id')->name('show');
        Route::put('/{id}', [\App\Http\Controllers\Admin\KnowledgeController::class,'update'])->whereNumber('id')->name('update');
        Route::delete('/{id}', [\App\Http\Controllers\Admin\KnowledgeController::class,'archive'])->whereNumber('id')->name('archive');
        Route::post('/{id}/documents', [\App\Http\Controllers\Admin\KnowledgeController::class,'upload'])->whereNumber('id')->middleware('throttle:5,1,knowledge-upload')->name('upload');
        Route::patch('/{id}/documents/{document}', [\App\Http\Controllers\Admin\KnowledgeController::class,'visibility'])->whereNumber(['id','document'])->name('visibility');
        Route::delete('/{id}/documents/{document}', [\App\Http\Controllers\Admin\KnowledgeController::class,'archiveDocument'])->whereNumber(['id','document'])->name('document.archive');
        Route::get('/agents/{id}/assignment', [\App\Http\Controllers\Admin\KnowledgeController::class,'assignment'])->whereNumber('id')->name('assignment');
        Route::put('/agents/{id}/assignment', [\App\Http\Controllers\Admin\KnowledgeController::class,'assign'])->whereNumber('id')->name('assign');
        Route::post('/search', [\App\Http\Controllers\Admin\KnowledgeController::class,'search'])->middleware('throttle:10,1,knowledge-search')->name('search');
        Route::get('/citations/{id}', [\App\Http\Controllers\Admin\KnowledgeController::class,'citation'])->whereNumber('id')->middleware('throttle:30,1,knowledge-citation')->name('citation');
    });
    Route::prefix('workflows')->name('workflows.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Admin\WorkflowController::class,'index'])->name('index');
        Route::post('/agents', [\App\Http\Controllers\Admin\WorkflowController::class,'storeAgent'])->middleware('throttle:30,1')->name('agents.store');
        Route::get('/agents/{id}', [\App\Http\Controllers\Admin\WorkflowController::class,'editAgent'])->whereNumber('id')->name('agents.edit');
        Route::put('/agents/{id}', [\App\Http\Controllers\Admin\WorkflowController::class,'updateAgent'])->whereNumber('id')->middleware('throttle:30,1')->name('agents.update');
        Route::delete('/agents/{id}', [\App\Http\Controllers\Admin\WorkflowController::class,'archiveAgent'])->whereNumber('id')->name('agents.archive');
        Route::get('/create', [\App\Http\Controllers\Admin\WorkflowController::class,'create'])->name('create');
        Route::post('/', [\App\Http\Controllers\Admin\WorkflowController::class,'store'])->middleware('throttle:30,1')->name('store');
        Route::get('/{id}', [\App\Http\Controllers\Admin\WorkflowController::class,'edit'])->whereNumber('id')->name('edit');
        Route::put('/{id}', [\App\Http\Controllers\Admin\WorkflowController::class,'update'])->whereNumber('id')->middleware('throttle:30,1')->name('update');
        Route::delete('/{id}', [\App\Http\Controllers\Admin\WorkflowController::class,'archive'])->whereNumber('id')->name('archive');
        Route::post('/{id}/run', [\App\Http\Controllers\Admin\WorkflowController::class,'run'])->whereNumber('id')->middleware('throttle:10,1')->name('run');
        Route::get('/runs/{id}', [\App\Http\Controllers\Admin\WorkflowController::class,'history'])->whereNumber('id')->name('history');
    });
    Route::prefix('studio')->name('studio.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Admin\StudioController::class,'index'])->name('index');
        Route::post('/skills', [\App\Http\Controllers\Admin\StudioController::class,'store'])->middleware('throttle:30,1')->name('store');
        Route::post('/run', [\App\Http\Controllers\Admin\StudioController::class,'run'])->middleware('throttle:10,1')->name('run');
        Route::get('/skills/{id}', [\App\Http\Controllers\Admin\StudioController::class,'show'])->whereNumber('id')->name('show');
        Route::put('/skills/{id}', [\App\Http\Controllers\Admin\StudioController::class,'update'])->whereNumber('id')->middleware('throttle:30,1')->name('update');
        Route::post('/skills/{id}/restore/{version}', [\App\Http\Controllers\Admin\StudioController::class,'restore'])->whereNumber(['id','version'])->middleware('throttle:30,1')->name('restore');
        Route::delete('/skills/{id}', [\App\Http\Controllers\Admin\StudioController::class,'destroy'])->whereNumber('id')->name('destroy');
    });
    Route::get('/pipeline', [\App\Http\Controllers\Admin\LeadController::class,'pipeline'])->name('pipeline');
    Route::get('/leads/export', [\App\Http\Controllers\Admin\LeadController::class,'export'])->name('leads.export');
    Route::get('/leads/archived', [\App\Http\Controllers\Admin\LeadController::class,'archived'])->middleware('staff:admin')->name('leads.archived');
    Route::post('/leads/{lead}/restore', [\App\Http\Controllers\Admin\LeadController::class,'restore'])->middleware('staff:admin')->withTrashed()->name('leads.restore');
    Route::resource('leads', \App\Http\Controllers\Admin\LeadController::class)->except('destroy');
    Route::patch('/leads/{lead}/stage', [\App\Http\Controllers\Admin\LeadController::class,'stage'])->name('leads.stage');
    Route::post('/leads/{lead}/activities', [\App\Http\Controllers\Admin\LeadController::class,'activity'])->name('leads.activity');
    Route::post('/leads/{lead}/follow-ups', [\App\Http\Controllers\Admin\FollowUpController::class,'store'])->name('follow-ups.store');
    Route::get('/follow-ups', [\App\Http\Controllers\Admin\FollowUpController::class,'index'])->name('follow-ups.index');
    Route::patch('/follow-ups/{task}', [\App\Http\Controllers\Admin\FollowUpController::class,'update'])->name('follow-ups.update');
    Route::middleware('staff:admin')->group(function () {
        Route::get('/ai', [\App\Http\Controllers\Admin\AiController::class,'index'])->name('ai.index');
        Route::patch('/ai', [\App\Http\Controllers\Admin\AiController::class,'update'])->name('ai.update');
        Route::post('/ai/rebuild', [\App\Http\Controllers\Admin\AiController::class,'rebuild'])->middleware('throttle:3,1')->name('ai.rebuild');
        Route::post('/ai/documents', [\App\Http\Controllers\Admin\AiController::class,'upload'])->middleware('throttle:5,1')->name('ai.upload');
        Route::delete('/ai/documents/{file}', [\App\Http\Controllers\Admin\AiController::class,'destroy'])->name('ai.documents.destroy');
        Route::get('/payment-channels/{payment_channel}/preview',[\App\Http\Controllers\Admin\PaymentChannelController::class,'preview'])->name('payment-channels.preview');
        Route::get('/payment-channels/{payment_channel}/qr',[\App\Http\Controllers\Admin\PaymentChannelController::class,'image'])->name('payment-channels.qr');
        Route::resource('payment-channels',\App\Http\Controllers\Admin\PaymentChannelController::class)->except(['show','destroy']);
        Route::patch('/products/{product}/discount',[\App\Http\Controllers\Admin\ProductController::class,'discount'])->name('products.discount');
        Route::resource('products', \App\Http\Controllers\Admin\ProductController::class)->except(['show','destroy']);
        Route::resource('promotions', \App\Http\Controllers\Admin\PromotionController::class)->except(['show','destroy']);
        Route::get('/shop/settings', [\App\Http\Controllers\Admin\ShopAdminController::class,'settings'])->name('shop.settings');
        Route::patch('/shop/settings', [\App\Http\Controllers\Admin\ShopAdminController::class,'updateSettings'])->name('shop.settings.update');
        Route::get('/orders', [\App\Http\Controllers\Admin\ShopAdminController::class,'index'])->name('orders.index');
        Route::get('/orders/{order:number}', [\App\Http\Controllers\Admin\ShopAdminController::class,'show'])->name('orders.show');
        Route::post('/orders/{order:number}/approve', [\App\Http\Controllers\Admin\ShopAdminController::class,'approve'])->middleware('throttle:20,1')->name('orders.approve');
        Route::post('/orders/{order:number}/reject', [\App\Http\Controllers\Admin\ShopAdminController::class,'reject'])->name('orders.reject');
        Route::post('/orders/{order:number}/email', [\App\Http\Controllers\Admin\ShopAdminController::class,'resend'])->middleware('throttle:3,1')->name('orders.email');
        Route::get('/analytics', [\App\Http\Controllers\Admin\AnalyticsController::class,'index'])->name('analytics.index');
        Route::get('/analytics/export', [\App\Http\Controllers\Admin\AnalyticsController::class,'export'])->name('analytics.export');
        Route::patch('/analytics/settings', [\App\Http\Controllers\Admin\AnalyticsController::class,'settings'])->name('analytics.settings');
        Route::resource('users', \App\Http\Controllers\Admin\UserController::class)->only(['index','create','store','show','update']);
        Route::get('/tokens', [\App\Http\Controllers\Admin\TokenController::class,'index'])->name('tokens.index');
        Route::post('/tokens', [\App\Http\Controllers\Admin\TokenController::class,'store'])->middleware('throttle:30,1')->name('tokens.store');
        Route::delete('/tokens/{token}', [\App\Http\Controllers\Admin\TokenController::class,'revoke'])->name('tokens.revoke');
        Route::post('/leads/import', [\App\Http\Controllers\Admin\LeadController::class,'import'])->name('leads.import');
        Route::delete('/leads/{lead}', [\App\Http\Controllers\Admin\LeadController::class,'archive'])->name('leads.archive');
        Route::get('/audit', \App\Http\Controllers\Admin\AuditController::class)->name('audit');
    });
});
