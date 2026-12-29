@extends('layouts.auth')
@section('title','คำสั่งซื้อของฉัน')
@section('content')
<div class="actions mb"><a class="button gold" href="{{ route('shop.checkout') }}">＋ สั่งซื้อ</a><a class="button" href="{{ route('account') }}">บัญชี / Token</a></div>
@forelse($orders as $order)<a class="pipeline-card" href="{{ route('shop.orders.show',$order->number) }}"><strong>{{ $order->product_name }}</strong><small>{{ $order->number }}<br>{{ $order->created_at->format('d/m/Y H:i') }}</small><p class="amount">฿{{ number_format($order->total_satang/100,2) }}</p><span class="badge {{ $order->status==='paid'?'green':'gold' }}">{{ $order->status_label }}</span></a>@empty<div class="empty">ยังไม่มีคำสั่งซื้อ</div>@endforelse
@include('partials.crm-pagination',['items'=>$orders])
@endsection
