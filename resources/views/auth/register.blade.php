@extends('layouts.auth')
@section('title','สมัครสมาชิก / ขอรับสิทธิ์')
@section('content')
<p class="muted">กรอกข้อมูลเพื่อให้ทีมงานตรวจสอบและออก Token สำหรับบัญชีของคุณ</p>
<form method="post" action="{{ route('register') }}" class="stack">@csrf
    <label>ชื่อ–นามสกุล<input name="name" value="{{ old('name') }}" maxlength="150" required autocomplete="name"></label>
    <div class="form-grid"><label>อีเมล<input type="email" name="email" value="{{ old('email') }}" required autocomplete="email"></label><label>เบอร์โทรศัพท์<input name="phone" value="{{ old('phone') }}" maxlength="40" required autocomplete="tel"></label></div>
    <div class="form-grid"><label>LINE ID<input name="line_id" value="{{ old('line_id') }}" maxlength="100"></label><label>บริษัท / ชื่อธุรกิจ<input name="company" value="{{ old('company') }}" maxlength="190" autocomplete="organization"></label></div>
    <label>สนใจใช้งานด้านใด<input name="interest" value="{{ old('interest') }}" maxlength="255" placeholder="เช่น คอนเทนต์ งานขาย E-book"></label>
    <label>รู้จักเราจากช่องทางใด<select name="source">@foreach(['website'=>'เว็บไซต์','facebook'=>'Facebook','line'=>'LINE','referral'=>'เพื่อนแนะนำ','other'=>'อื่น ๆ'] as $value=>$label)<option value="{{ $value }}" @selected(old('source')===$value)>{{ $label }}</option>@endforeach</select></label>
    <label>รหัสผ่าน<input type="password" name="password" minlength="12" required autocomplete="new-password"><small>อย่างน้อย 12 ตัวอักษร มีตัวอักษรและตัวเลข</small></label>
    <label>ยืนยันรหัสผ่าน<input type="password" name="password_confirmation" required autocomplete="new-password"></label>
    <label class="check"><input type="checkbox" name="consent" value="1" required @checked(old('consent'))>ยินยอมให้ทีมงานจัดเก็บข้อมูลนี้และติดต่อกลับเกี่ยวกับคำขอรับสิทธิ์</label>
    <button class="button primary wide">ลงทะเบียนและส่งข้อมูล</button>
</form>
<p class="auth-switch">มีบัญชีแล้ว? <a href="{{ route('login') }}">เข้าสู่ระบบ</a></p>
@endsection
