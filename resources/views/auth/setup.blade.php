@extends('layouts.auth')
@section('title','ตั้งค่า Administrator')
@section('content')
<p class="muted">สร้างบัญชีผู้ดูแลคนแรก หน้านี้เปิดได้จากเครื่องนี้และจะปิดหลังสร้างบัญชีสำเร็จ</p>
<form method="post" action="{{ route('admin.setup') }}" class="stack">@csrf
    <label>ชื่อผู้ดูแล<input name="name" value="{{ old('name') }}" maxlength="150" required autofocus autocomplete="name"></label>
    <label>อีเมล<input type="email" name="email" value="{{ old('email') }}" required autocomplete="username"></label>
    <label>รหัสผ่าน<input type="password" name="password" minlength="12" required autocomplete="new-password"><small>อย่างน้อย 12 ตัวอักษร มีทั้งตัวอักษรและตัวเลข</small></label>
    <label>ยืนยันรหัสผ่าน<input type="password" name="password_confirmation" required autocomplete="new-password"></label>
    <button class="button primary wide">สร้าง Administrator และเปิดหลังบ้าน</button>
</form>
@endsection
