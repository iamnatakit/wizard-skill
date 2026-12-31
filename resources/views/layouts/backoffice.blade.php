<!doctype html>
<html lang="th"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="csrf-token" content="{{ csrf_token() }}"><title>@yield('title', 'CRM') · WIZARD SKILL</title>@vite(['resources/css/admin.css','resources/js/admin.js'])<link rel="icon" type="image/png" href="{{ asset('favicon.png') }}?v={{ filemtime(public_path('favicon.png')) }}"></head>
<body>
<div class="workspace">
    <aside class="sidebar" id="sidebar">
        <button type="button" data-sidebar class="icon-button sidebar-close" aria-label="ปิดเมนู">×</button>
        <a class="brand wizard-brand" href="{{ route('admin.dashboard') }}" aria-label="WIZARD SKILL CRM"><img src="{{ asset('images/logo/wizard-skill.png') }}" alt="WIZARD SKILL" width="2172" height="724"><small>ADMINISTRATOR WORKSPACE</small></a>
        <div class="nav-caption">ภาพรวมและการขาย</div>
        <nav aria-label="เมนูหลังบ้าน">
            @foreach(['admin.dashboard'=>['◈','Dashboard'],'admin.leads.index'=>['◉','Lead management'],'admin.pipeline'=>['▦','Sales pipeline'],'admin.follow-ups.index'=>['◷','งานติดตาม'],'admin.studio.index'=>['✦','AI Skill Studio'],'admin.workflows.index'=>['▦','Agents & Workflows'],'admin.knowledge.index'=>['▤','Knowledge Base'],'admin.marketplace.index'=>['▧','AI Marketplace'],'saas.index'=>['▦','SaaS Organizations']] as $route=>[$icon,$label])
                <a class="nav-item {{ request()->routeIs($route, str_replace('.index','.*',$route)) ? 'selected' : '' }}" href="{{ route($route) }}"><span>{{ $icon }}</span>{{ $label }}</a>
            @endforeach
            @if(auth()->user()->isAdmin())
                <div class="nav-caption">ระบบจัดการ</div>
                @foreach(['admin.payment-channels.index'=>['▤','ช่องทางชำระเงิน'],'admin.products.index'=>['▧','จัดการสินค้า'],'admin.promotions.index'=>['%','โปรโมชั่น / ส่วนลด'],'admin.orders.index'=>['▣','คำสั่งซื้อ / สลิป'],'admin.shop.settings'=>['⚙','ร้านค้า / อีเมล'],'admin.ai.index'=>['✦','AI / ฐานความรู้'],'admin.analytics.index'=>['▥','สถิติผู้เข้าชม'],'admin.users.index'=>['♙','ผู้ใช้งาน'],'admin.tokens.index'=>['◇','Token management'],'admin.audit'=>['≡','ประวัติการจัดการ']] as $route=>[$icon,$label])
                    <a class="nav-item {{ request()->routeIs($route, str_replace('.index','.*',$route)) ? 'selected' : '' }}" href="{{ route($route) }}"><span>{{ $icon }}</span>{{ $label }}</a>
                @endforeach
            @endif
        </nav>
        <div class="sidebar-bottom"><span class="badge gold">{{ auth()->user()->isAdmin() ? 'Administrator' : 'Sales team' }}</span><a href="{{ route('home') }}">↗ เปิดเว็บไซต์</a><a href="{{ route('account') }}">บัญชีของฉัน</a></div>
    </aside>
    <button type="button" data-sidebar class="sidebar-backdrop" aria-label="ปิดเมนูและกลับหน้าปัจจุบัน"></button>
    <div class="main-workspace">
        <header class="topbar"><button type="button" data-sidebar class="icon-button" aria-label="เปิดเมนู" aria-expanded="false">☰</button><div><span class="overline">WIZARD SKILL</span><strong>@yield('title', 'Dashboard')</strong></div><div class="topbar-user"><span>{{ auth()->user()->name }}</span><form action="{{ route('logout') }}" method="post">@csrf<button class="link-button">ออกจากระบบ</button></form></div></header>
        <main class="workspace-content">
            @include('partials.crm-messages')
            @yield('content')
        </main>
        <footer class="workspace-footer">WIZARD SKILL CRM <span>เวลา {{ now()->format('d/m/Y H:i') }} · Asia/Bangkok</span></footer>
    </div>
</div>
</body></html>
