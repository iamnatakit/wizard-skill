@extends('layouts.auth')
@section('title','ชำระเงินและรับ Token')
@section('content')
@if($order->discount_satang)<div class="muted mt"><p>ราคาก่อนลด ฿{{ number_format($order->subtotal_satang/100,2) }}</p>@if($order->product_discount_satang)<p>ส่วนลดสินค้า −฿{{ number_format($order->product_discount_satang/100,2) }}</p>@endif
@if($order->promotion_code)<p>โค้ด {{ $order->promotion_code }} · ลด ฿{{ number_format($order->coupon_discount_satang/100,2) }}</p>@endif</div>@endif
<p class="muted">คำสั่งซื้อ {{ $order->number }}</p><h2 class="mt">{{ $order->product_name }}</h2><div class="shop-price">฿{{ number_format($order->total_satang/100,2) }}</div><span class="badge {{ $order->status==='paid'?'green':'gold' }}">{{ $order->status_label }}</span>
@if($order->review_note)<div class="alert mt">หมายเหตุจากผู้ดูแล: {{ $order->review_note }}</div>@endif
@if(in_array($order->status,['pending_payment','rejected']))
<section class="qr-panel mt"><h2>{{ $order->payment_name??'PromptPay QR' }}</h2>
@if(($order->payment_type??'promptpay')==='promptpay')
<canvas data-promptpay="{{ $order->promptpay_id }}" data-satang="{{ $order->total_satang }}" aria-label="QR PromptPay สำหรับชำระคำสั่งซื้อ" role="img"></canvas><p data-qr-status role="status">กำลังสร้าง QR…</p><a data-qr-save class="button" hidden>บันทึก QR</a>
@elseif($order->payment_type==='qr_image')
<img class="payment-qr-image" src="{{ route('shop.orders.payment-qr',$order->number) }}" alt="QR รับเงินของร้านสำหรับคำสั่งซื้อนี้"><p>กรอกหรือตรวจยอดในแอปให้ตรงกับคำสั่งซื้อนี้</p><a class="button" href="{{ route('shop.orders.payment-qr',['order'=>$order->number,'download'=>1]) }}">บันทึกรูป QR</a>
@else
<p>ธนาคาร: <strong>{{ $order->payment_details['bank_name']??'' }}</strong></p><p>เลขบัญชี</p><strong id="order-account-number" class="payment-account-number">{{ $order->payment_details['account_number']??'' }}</strong><button type="button" class="button small" data-copy="order-account-number">คัดลอกเลขบัญชี</button>@if($order->payment_details['branch']??null)<p>สาขา: {{ $order->payment_details['branch'] }}</p>@endif
@endif
<p>ชื่อผู้รับ: <strong>{{ $order->recipient_name }}</strong><br>ยอดชำระ: ฿{{ number_format($order->total_satang/100,2) }}</p><p>กรุณาตรวจชื่อผู้รับและยอดในแอปธนาคารก่อนโอน</p>@if($order->payment_details['instructions']??null)<p class="preline">{{ $order->payment_details['instructions'] }}</p>@endif</section>
<form method="post" action="{{ route('shop.slips.store',$order->number) }}" enctype="multipart/form-data" class="stack">@csrf<h2>แนบสลิปหลังโอนเงิน</h2><label>ยอดโอน (บาท)<input name="amount" type="number" step="0.01" value="{{ number_format($order->total_satang/100,2,'.','') }}" required></label><label>วันเวลาที่โอน<input name="transferred_at" type="datetime-local" value="{{ old('transferred_at',now()->format('Y-m-d\TH:i')) }}" max="{{ now()->format('Y-m-d\TH:i') }}" required></label><label>รูปสลิป JPG / PNG / WebP ไม่เกิน 5 MB<input name="slip" type="file" accept="image/jpeg,image/png,image/webp" required></label><button class="button primary wide">ส่งสลิปให้แอดมินตรวจสอบ</button></form>
<form method="post" action="{{ route('shop.orders.cancel',$order->number) }}" class="mt" data-confirm="ยกเลิกคำสั่งซื้อนี้? หากโอนแล้วกรุณาส่งสลิปแทนการยกเลิก">@csrf<button class="link-button">ยกเลิกคำสั่งซื้อที่ยังไม่ได้ชำระ</button></form>
@elseif($order->status==='awaiting_review')<div class="alert success mt">ได้รับสลิปแล้ว กำลังรอแอดมินตรวจยอดเงิน กรุณากลับมาตรวจสถานะที่หน้านี้ เมื่ออนุมัติจะเห็น Token ในบัญชี และระบบจะส่งอีเมลเมื่อร้านเปิดใช้งานอีเมล</div>
@elseif($order->status==='paid')<div class="alert success mt">ตรวจสอบการชำระเงินแล้ว Token พร้อมใช้งานในบัญชีของคุณ</div>
@if($order->token?->usable())<label class="mt">Token ของคำสั่งซื้อนี้<input id="order-token" type="password" value="{{ $order->token->token_ciphertext }}" readonly autocomplete="off"></label><div class="actions mt"><button type="button" class="button" data-reveal="order-token">แสดงรหัส</button><button type="button" class="button gold" data-copy="order-token">คัดลอก Token</button></div>@else<p class="muted mt">Token ถูกระงับหรือหมดอายุ กรุณาติดต่อผู้ดูแล</p>@endif
<p class="muted mt">อีเมล: {{ $order->email?->status==='sent'?'ส่งแล้ว':'รอส่ง / ยังไม่เปิดบริการอีเมล' }} · {{ $order->customer_email }}</p><a class="button primary wide mt" href="{{ route('account') }}">ไปบัญชีเพื่อปลดล็อกและดาวน์โหลด →</a>
@endif
@if($order->slips->isNotEmpty())<details class="mt"><summary>สลิปที่แนบแล้ว ({{ $order->slips->count() }})</summary>@foreach($order->slips as $slip)<p class="mt"><a class="button small" href="{{ route('shop.slips.show',$slip) }}" target="_blank" rel="noopener">ดูสลิป · {{ $slip->created_at->format('d/m/Y H:i') }}</a></p>@endforeach</details>@endif
<p class="auth-switch"><a href="{{ route('shop.orders.index') }}">← คำสั่งซื้อของฉัน</a></p>
@vite('resources/js/shop.js')
@endsection
