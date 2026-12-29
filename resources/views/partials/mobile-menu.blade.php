<nav id="mobile-menu" hidden aria-label="เมนูหลัก" class="mobile-menu">
    @foreach (['skills' => 'Skills', 'bonus' => 'Bonus E-book', 'how-to-use' => 'วิธีใช้', 'reviews' => 'รีวิว', 'pricing' => 'ราคา', 'faq' => 'FAQ'] as $anchor => $label)
        <a href="{{ url('/') }}#{{ $anchor }}">{{ $label }}</a>
    @endforeach
    <a href="{{ route('shop.checkout') }}">สั่งซื้อ / ชำระเงิน</a>
    <a href="{{ route('shop.catalog') }}">สินค้าทั้งหมด / โปรโมชั่น</a>
    <a href="{{ route('shop.cart') }}">ตะกร้าสินค้า</a>
    @auth
        <a href="{{ route('account') }}">บัญชีของฉัน / Token</a>
        @if(auth()->user()->isStaff())<a href="{{ route('admin.dashboard') }}">Administrator / CRM</a>@endif
    @else
        <a href="{{ route('register') }}">สมัครสมาชิก / ขอรับสิทธิ์</a>
        <a href="{{ route('login') }}">เข้าสู่ระบบ</a>
    @endauth
</nav>
