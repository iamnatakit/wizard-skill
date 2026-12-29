@extends('layouts.backoffice')
@section('title','ตัวอย่างหน้าชำระเงิน')
@section('content')
<div class="page-heading"><div><span class="overline">PAYMENT PREVIEW</span><h1>ตัวอย่าง {{ $channel->name }}</h1><p>ตรวจข้อมูลที่บันทึกไว้ก่อนเปิดใช้งาน · หน้านี้ไม่สร้างคำสั่งซื้อ ไม่โอนเงิน และไม่ออก Token</p></div><a class="button" href="{{ route('admin.payment-channels.edit',$channel) }}">กลับไปแก้ไข</a></div>
<div class="payment-preview"><div class="alert {{ $channel->active?'success':'error' }}">สถานะช่องทาง: {{ $channel->active?'เปิดใช้งาน':'ปิดใช้งาน' }} · ผู้ดูแลเท่านั้นที่เปิดตัวอย่างนี้ได้</div><section class="panel"><form method="get" class="panel-body inline-form"><label>ยอดตัวอย่าง (บาท)<input type="number" name="amount" min="1" max="100000" step="0.01" value="{{ number_format($amount/100,2,'.','') }}" required></label><button class="button">อัปเดตตัวอย่าง</button></form></section>
<section class="qr-panel"><h2>{{ $channel->name }}</h2>
@if($channel->type==='promptpay')
@if($channel->promptpay_id)<canvas data-promptpay="{{ $channel->promptpay_id }}" data-satang="{{ $amount }}" role="img" aria-label="QR ตัวอย่างตามข้อมูล PromptPay ที่บันทึกไว้"></canvas><p data-qr-status role="status">กำลังสร้าง QR…</p><a data-qr-save hidden class="button">บันทึก QR</a>@else<p>ยังไม่ได้กรอกหมายเลข PromptPay</p>@endif
@elseif($channel->type==='bank_transfer')
<p>ธนาคาร: <strong>{{ $channel->bank_name?:'ยังไม่ระบุ' }}</strong></p><p>เลขบัญชี</p><strong id="preview-account" class="payment-account-number">{{ $channel->account_number?:'ยังไม่ระบุ' }}</strong>@if($channel->account_number)<button type="button" class="button small" data-copy="preview-account">คัดลอกเลขบัญชี</button>@endif
@if($channel->branch)<p>สาขา: {{ $channel->branch }}</p>@endif
@elseif($channel->type==='qr_image')
@if($channel->qr_path)<img class="payment-qr-image" src="{{ route('admin.payment-channels.qr',$channel) }}" alt="รูป QR รับเงินที่บันทึกไว้"><p>รูป QR นี้ไม่เปลี่ยนยอดอัตโนมัติ ต้องตรวจยอดในแอปก่อนโอน</p>@else<p>ยังไม่ได้อัปโหลดรูป QR</p>@endif
@endif
<p>ชื่อผู้รับ: <strong>{{ $channel->recipient_name?:'ยังไม่ระบุ' }}</strong></p><h2>฿{{ number_format($amount/100,2) }}</h2><p>กรุณาตรวจชื่อผู้รับและยอดในแอปธนาคารก่อนโอน</p>@if($channel->instructions)<p class="preline">{{ $channel->instructions }}</p>@endif</section></div>
@vite('resources/js/shop.js')
@endsection
