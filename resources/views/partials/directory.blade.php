<section id="skills" class="section">
    <div class="container-page">
        <div class="mb-10 max-w-3xl">
            <span class="eyebrow">Demon Skill Directory</span>
            <h2 class="mt-3 section-title">เลือก Skill ปีศาจ ที่ใช่ สำหรับงานที่ต้องทำวันนี้</h2>
            <p class="section-subtitle">ค้นหา Skill ปีศาจ ที่ต้องการ เลือกหมวด แล้ว Copy Prompt ไปใช้กับ Claude หรือดัดแปลงใช้กับ ChatGPT, Gemini, Manus AI และ AI ตัวอื่น ๆ ได้ทันที</p>
        </div>
        <form id="skill-filters" action="{{ url('/#skills') }}" method="get" class="glass-card sticky top-16 z-30 flex flex-col gap-3 p-3 sm:top-[72px] sm:flex-row sm:items-center sm:p-4">
            <label class="relative block flex-1">
                <span class="absolute left-3 top-1/2 -translate-y-1/2 text-white/40" aria-hidden="true">⌕</span>
                <span class="sr-only">ค้นหา Skill</span>
                <input name="q" type="search" maxlength="200" value="{{ $query }}" placeholder="ค้นหา Skill เช่น สคริปต์ตอบแชท, Funnel, เขียนแอด..." class="w-full rounded-xl border border-white/10 bg-ink-900/80 py-2.5 pl-10 pr-3 text-sm text-white placeholder:text-white/35">
            </label>
            <div class="flex items-center gap-2 sm:gap-3">
                <select name="category" aria-label="หมวด Skills" class="category-select flex-1 rounded-xl border border-white/10 bg-ink-900/80 px-3 py-2.5 text-sm text-white sm:hidden">
                    <option value="all">ทั้งหมด ({{ number_format($catalogTotal) }})</option>
                    @foreach ($categories as $item)
                        <option value="{{ $item['slug'] }}" @selected($category === $item['slug'])>{{ $item['label'] }} ({{ $item['count'] }})</option>
                    @endforeach
                </select>
                <select name="sort" aria-label="เรียงลำดับ Skills" class="rounded-xl border border-white/10 bg-ink-900/80 px-3 py-2.5 text-sm text-white">
                    <option value="popular" @selected($sort === 'popular')>Sort: Popular</option>
                    <option value="newest" @selected($sort === 'newest')>Sort: Newest</option>
                    <option value="az" @selected($sort === 'az')>Sort: A–Z</option>
                </select>
                <span class="hidden whitespace-nowrap text-xs text-white/55 sm:block"><span data-result-count>{{ number_format($total) }}</span> / {{ number_format($catalogTotal) }}</span>
            </div>
            <noscript><button class="btn-gold" type="submit">ค้นหา</button></noscript>
        </form>
        <div class="mt-5 hidden overflow-x-auto pb-2 clean-scroll sm:block">
            <div class="flex min-w-max gap-2" id="category-tabs" role="group" aria-label="เลือกหมวด Skills">
                <button type="button" class="category-tab" data-category="all" aria-pressed="{{ $category === 'all' ? 'true' : 'false' }}">ทั้งหมด ({{ number_format($catalogTotal) }})</button>
                @foreach ($categories as $item)
                    <button type="button" class="category-tab" data-category="{{ $item['slug'] }}" aria-pressed="{{ $category === $item['slug'] ? 'true' : 'false' }}">{{ $item['label'] }} ({{ $item['count'] }})</button>
                @endforeach
            </div>
        </div>
        <p id="directory-status" class="mt-3 text-xs text-white/55" role="status" aria-live="polite"></p>
        <div id="skill-grid" class="mt-8 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">@include('partials.skill-cards')</div>
        <div class="mt-10 flex justify-center">
            <button type="button" id="load-more" class="btn-outline" @if (!$remaining) hidden @endif>โหลด Skills เพิ่ม (<span data-remaining>{{ number_format($remaining) }}</span> เหลือ)</button>
        </div>
    </div>
</section>
