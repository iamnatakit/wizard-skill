@extends('layouts.app')
@section('title', $skill['title'].' — Wizard Skill Pack')
@section('content')
<main class="section"><div class="container-page">
    <a href="{{ url('/#skills') }}" class="text-sm text-white/60 hover:text-gold-400">← กลับไปคลัง Skills</a>
    <div class="skill-detail-grid">
        <div class="min-w-0">
            <div class="flex items-center gap-2"><span class="pill">{{ $skill['category_label'] }}</span>@if($skill['is_popular'])<span class="pill-gold">Popular</span>@endif</div>
            <h1 class="mt-5 section-title">{{ $skill['display_title'] }}</h1>
            <p class="section-subtitle">{{ $skill['display_description'] }}</p>
            <div class="mt-5 flex flex-wrap gap-4 text-sm text-white/55"><span>ระดับ: {{ $skill['level'] }}</span><span>เวลาใช้งาน: {{ $skill['estimated_time'] }}</span><span>v{{ $skill['version'] }}</span></div>
            <div class="glass-card mt-8 p-6"><h3 class="text-xs font-semibold tracking-wider text-gold-400">TRIGGER ที่ใช้พิมพ์เรียก SKILL นี้</h3><div class="mt-4 flex flex-wrap gap-2">@foreach($skill['trigger'] as $trigger)<span class="pill">“{{ $trigger }}”</span>@endforeach</div></div>
            <div class="mt-6 flex flex-wrap gap-3"><button type="button" data-unlock data-skill-id="{{ $skill['id'] }}" data-action="copy" class="btn-gold">🔒 Copy Prompt</button><button type="button" data-unlock data-skill-id="{{ $skill['id'] }}" data-action="download" class="btn-outline">🔒 Download ราย Skill</button><button type="button" data-unlock data-download-type="category" data-download-key="{{ $skill['category_folder'] }}" class="btn-outline">🔒 Download หมวด</button></div>
            <section class="glass-card mt-8 p-6"><h2 class="text-lg font-semibold">Skill ปีศาจนี้ทำหน้าที่อะไร</h2><p class="mt-4 text-sm leading-relaxed text-white/70">{{ $skill['description'] }}</p><h3 class="mt-6 font-semibold">เหมาะกับใคร / ใช้แก้ปัญหาอะไร</h3><ul class="mt-3 space-y-2 text-sm text-white/65">@foreach(array_slice($skill['trigger'], 0, 4) as $trigger)<li>• {{ $trigger }}</li>@endforeach</ul></section>
            <section class="card-glow mt-8 overflow-hidden p-6 sm:p-10"><div class="flex items-center justify-between gap-2 text-xs text-white/45"><span>รายละเอียดเชิงลึกถูกล็อกไว้</span><span class="pill">🔒 Locked</span></div><div class="py-10 text-center"><div class="text-4xl" aria-hidden="true">🔒</div><h2 class="mt-5 text-xl font-bold">Skill ปีศาจตัวนี้ยังไม่ถูกปลดปล่อย</h2><p class="mx-auto mt-4 max-w-xl text-sm leading-relaxed text-white/65">รายละเอียดเชิงลึก ขั้นตอนการทำงาน ตัวอย่าง Input / Output และ Prompt เต็ม ถูกล็อกไว้สำหรับสมาชิกเท่านั้น ถ้าต้องการดู Skill เต็มและนำไปใช้งานจริง กรุณาใส่ Token หรือทักเพจเพื่อรับสิทธิ์ปลดล็อก</p><button type="button" data-unlock class="btn-infernal mt-6">ใส่ Token เพื่อปลดล็อก Skill นี้</button><a class="mt-4 block text-sm text-gold-400" href="https://m.me/61589052824806" target="_blank" rel="noopener noreferrer">ทักเพจเพื่อรับ Token →</a></div></section>
        </div>
        <aside><div class="card-glow overflow-hidden"><img src="{{ asset($skill['image']) }}@if(!empty($skill['image']) && file_exists(public_path(ltrim($skill['image'], '/'))))?v={{ filemtime(public_path(ltrim($skill['image'], '/'))) }}@endif" alt="ปีศาจประจำหมวด {{ $skill['category_label'] }}" class="w-full" width="640" height="800"><p class="p-5 text-center text-sm text-white/60">{{ $skill['category_label'] }}</p></div><div class="glass-card mt-6 p-6"><span class="eyebrow">Get the Pack</span><h3 class="mt-4 text-xl font-semibold">ต้องการ Token ปลดล็อก?</h3><p class="mt-3 text-sm text-white/65">สั่งซื้อ Wizard Skill Pack ราคาเปิดตัว 399 บาท เพื่อรับ Token และปลดล็อกการใช้งานทั้งหมด</p><a class="btn-infernal mt-6 w-full" href="https://m.me/61589052824806" target="_blank" rel="noopener noreferrer">ทักเพจเพื่อรับ Token</a></div></aside>
    </div>
</div></main>
@endsection
