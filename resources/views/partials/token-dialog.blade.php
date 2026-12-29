<dialog id="token-dialog" aria-labelledby="token-heading" class="token-dialog">
    <button type="button" data-close-dialog class="dialog-close" aria-label="ปิด">×</button>
    <div class="token-dialog-heading"><span class="token-icon" aria-hidden="true"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="4" y="10" width="16" height="11" rx="2"/><path d="M8 10V6a4 4 0 0 1 8 0v4"/></svg></span><div><span class="eyebrow">Token Unlock</span><h3 id="token-heading" class="mt-3 text-xl font-bold text-white">ปลดล็อกคลัง Skills ก่อนใช้งานครับ</h3><p class="mt-3 text-sm leading-relaxed text-white/65">กรุณาใส่ Token ที่ได้รับหลังสั่งซื้อ เพื่อใช้งานฟีเจอร์ทั้งหมด: Copy Prompt, Download ราย Skill, Download รายหมวด, Download ทั้งชุด และ Bonus E-book 5 เล่ม</p></div></div>
    <form id="token-form" class="mt-8">
        @guest<p class="mb-4 text-sm"><a class="text-gold-400" href="{{ route('login') }}">เข้าสู่ระบบ</a> หรือ <a class="text-gold-400" href="{{ route('register') }}">ลงทะเบียนขอรับสิทธิ์</a> ก่อนใช้ Token ของคุณ</p>@endguest
        <label for="member-token" class="block text-xs font-semibold text-white/55">TOKEN ของคุณ</label>
        <input id="member-token" name="token" type="password" maxlength="128" required autocomplete="off" placeholder="ใส่ Token ของคุณ" class="token-input mt-2">
        <p id="token-message" role="status" aria-live="polite" class="mt-3 text-sm text-rose-300"></p>
        <div class="mt-4 grid gap-2 sm:grid-cols-2"><button type="submit" class="btn-infernal">ปลดล็อก</button><a class="btn-outline text-sm" href="{{ route('shop.checkout') }}">ยังไม่มี Token? สั่งซื้อที่นี่</a></div>
        <p class="mt-4 text-xs text-white/40">หลังแอดมินอนุมัติการชำระเงิน คุณดู Token ในบัญชีได้ และจะได้รับอีเมลเมื่อร้านเปิดระบบอีเมล</p>
    </form>
</dialog>
<div id="toast" role="status" aria-live="polite" hidden></div>
