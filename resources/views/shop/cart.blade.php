@extends('layouts.auth')
@section('title','ตะกร้าสินค้า')
@section('content')
<section class="shop-product"><span class="badge gold">1 รายการ · DIGITAL DOWNLOAD</span><h2 class="mt">{{ $product->name }}</h2><p class="muted mt preline">{{ $product->description }}</p><p class="muted mt">จำนวน 1 แพ็กเกจ · Token {{ $product->token_days?$product->token_days.' วันหลังอนุมัติ':'ไม่หมดอายุ' }}</p><div class="shop-price">฿{{ number_format($product->sale_price_satang/100,2) }}</div>@if($product->discount_satang)<p class="text-green">ส่วนลดสินค้า −฿{{ number_format($product->discount_satang/100,2) }}</p><p class="muted"><s>ราคาก่อนลด ฿{{ number_format($product->price_satang/100,2) }}</s></p>@endif</section>
<section class="panel mt"><div class="panel-body"><p>ยอดรวมหลังส่วนลดสินค้า</p><h2 class="text-gold">฿{{ number_format($product->sale_price_satang/100,2) }}</h2><p class="muted mt">ใช้โค้ดส่วนลดเพิ่มเติมและเลือกช่องทางชำระเงินได้ในขั้นตอนถัดไป</p></div></section>
@if($product->active)<a class="button gold wide" href="{{ route('shop.checkout',['product'=>$product->id]) }}">ดำเนินการชำระเงิน →</a>@guest<p class="muted mt">กรุณาเข้าสู่ระบบหรือสมัครสมาชิกก่อนสร้างคำสั่งซื้อ</p>@endguest
@else<div class="alert error">สินค้านี้ปิดขายแล้ว กรุณาเลือกสินค้าอื่น</div>@endif
<p class="auth-switch"><a href="{{ route('shop.catalog') }}">เลือกสินค้าอื่น</a> · <a href="{{ route('home') }}">กลับหน้าหลัก</a></p>
@endsection
