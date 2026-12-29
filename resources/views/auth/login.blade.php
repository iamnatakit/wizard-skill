@extends('layouts.auth')
@section('title','เข้าสู่ระบบ')
@section('content')
<p class="muted">เข้าสู่ระบบสมาชิกหรือพื้นที่จัดการสำหรับทีมงาน</p>
<form method="post" action="{{ route('login') }}" class="stack">@csrf
    <label>อีเมล<input type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username"></label>
    <label>รหัสผ่าน<input type="password" name="password" required autocomplete="current-password"></label>
    <label class="check"><input type="checkbox" name="remember" value="1">จดจำการเข้าสู่ระบบ</label>
    <button class="button primary wide">เข้าสู่ระบบ →</button>
</form>
<p class="auth-switch">ยังไม่มีบัญชี? <a href="{{ route('register') }}">สมัครสมาชิก</a></p>
@endsection
