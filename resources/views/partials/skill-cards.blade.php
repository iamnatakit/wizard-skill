@forelse ($skills as $skill)
<article class="card-glow img-premium group flex h-full flex-col overflow-hidden">
    <a class="relative block aspect-[16/10] overflow-hidden bg-ink-950" href="{{ route('skills.show', $skill['id']) }}">
        <img alt="{{ $skill['category_label'] }}" loading="lazy" width="640" height="400" class="absolute inset-0 h-full w-full object-cover object-top transition duration-500 group-hover:scale-[1.05]" src="{{ asset($skill['image']) }}@if(!empty($skill['image']) && file_exists(public_path(ltrim($skill['image'], '/'))))?v={{ filemtime(public_path(ltrim($skill['image'], '/'))) }}@endif">
        <div class="absolute inset-0 bg-gradient-to-t from-ink-950 via-ink-950/15 to-transparent"></div>
    </a>
    <div class="flex flex-1 flex-col p-5">
        <div class="flex items-center justify-between gap-2"><span class="pill">{{ $skill['category_label'] }}</span>@if($skill['is_popular'])<span class="pill-gold">Popular</span>@elseif($skill['is_new'])<span class="pill-gold">New</span>@endif</div>
        <h3 class="mt-3 text-base font-semibold leading-snug text-white sm:text-[17px]"><a class="hover:text-gold-400" href="{{ route('skills.show', $skill['id']) }}">{{ $skill['display_title'] }}</a></h3>
        <p class="mt-2 line-clamp-3 text-sm leading-relaxed text-white/65">{{ $skill['display_description'] }}</p>
        <div class="mt-3 flex flex-wrap gap-1.5">@foreach(array_slice($skill['trigger'], 0, 2) as $trigger)<span class="rounded-md border border-white/10 bg-white/[0.04] px-2 py-0.5 text-[11px] text-white/55">“{{ $trigger }}”</span>@endforeach</div>
        <div class="mt-4 flex items-center gap-3 text-[11px] text-white/55"><span>ระดับ: {{ $skill['level'] }}</span><span aria-hidden="true">·</span><span>{{ $skill['estimated_time'] }}</span></div>
        <div class="mt-auto flex flex-col gap-2 pt-5 sm:flex-row">
            <button type="button" data-unlock data-skill-id="{{ $skill['id'] }}" data-action="copy" class="btn-gold flex-1 !py-2 text-sm">🔒 ใส่ Token เพื่อ Copy</button>
            <button type="button" data-unlock data-skill-id="{{ $skill['id'] }}" data-action="download" class="btn-outline flex-1 !py-2 text-sm">🔒 ใส่ Token เพื่อ Download</button>
        </div>
        <a class="mt-3 text-center text-xs text-white/45 transition hover:text-gold-400" href="{{ route('skills.show', $skill['id']) }}">ดูรายละเอียด Skill →</a>
    </div>
</article>
@empty
    <div class="glass-card col-span-full p-10 text-center"><h3 class="text-xl font-semibold">ไม่พบ Skill ที่ตรงกับการค้นหา</h3><p class="mt-3 text-white/60">ลองเปลี่ยนคำค้น หรือเลือกหมวดทั้งหมด</p><button type="button" data-reset-filters class="btn-outline mt-5">ล้างตัวกรอง</button></div>
@endforelse
