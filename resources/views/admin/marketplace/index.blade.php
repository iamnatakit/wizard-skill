@extends('layouts.backoffice')
@section('title','AI Marketplace Sandbox')
@section('content')
<div class="page-heading"><div><h1>AI Skill & Agent Marketplace</h1><p>Internal Sandbox · ไม่มีการเผยแพร่ Content · ไม่มีการเรียกเก็บเงินจริง</p></div></div>
<div class="studio-grid">
<section class="panel studio-card"><h2>Creator Studio</h2>
<form class="studio-form" action="{{ route('admin.marketplace.store') }}" method="post">@csrf
<label>ประเภท <select name="kind" required>@foreach($sources as $kind=>$items)<option value="{{ $kind }}">{{ ucfirst($kind) }}</option>@endforeach</select></label>
<label>Source ID <input type="number" min="1" name="source_id" required></label>
<details><summary>รายการ Source ของคุณ</summary>@foreach($sources as $kind=>$items)<h3>{{ ucfirst($kind) }}</h3>@forelse($items as $source)<p>#{{ $source->id }} · {{ $source->name }}</p>@empty<p>ไม่มีรายการ</p>@endforelse @endforeach</details>
@include('admin.marketplace.fields')
<button class="button primary">ส่งตรวจสอบ Sandbox</button>
</form>
</section>
<section class="panel studio-card"><h2>Sandbox Membership</h2>
<p>99 บาท / 30 วัน · 10 Demo Credits · ไม่เรียกเก็บเงินจริง</p>
@if($membership)<p>Credits: {{ $membership->credits_remaining }} · expires {{ $membership->expires_at }}</p>@endif
<form method="post" action="{{ route('admin.marketplace.join') }}">@csrf<button class="button primary">เริ่ม / ต่ออายุจำลอง</button></form>
<h2>Creator Analytics</h2><div class="studio-metrics"><div><small>Sandbox orders</small><strong>{{ $revenue->sales }}</strong></div><div><small>Simulated revenue (THB)</small><strong>{{ number_format($revenue->creator_total/100,2) }}</strong></div></div><p>80% creator / 20% platform · ไม่ใช่ยอดเงินจริง</p>
</section></div>
<section class="panel studio-card"><h2>My Listings & Versions</h2>
@forelse($listings as $listing)
<details><summary>#{{ $listing->id }} · {{ $listing->kind }} · {{ $listing->withdrawn?'withdrawn':'active' }}</summary>
@foreach($versions[$listing->id]??[] as $version)<p>v{{ $version->revision }} · {{ $version->title }} · {{ $version->status }} · {{ number_format($version->price_satang/100,2) }} THB (mock)</p>@endforeach
@if(!$listing->withdrawn)
<form class="studio-form" method="post" action="{{ route('admin.marketplace.revise',$listing->id) }}">@csrf @include('admin.marketplace.fields')<button class="button">ส่ง Version ใหม่</button></form>
<form method="post" action="{{ route('admin.marketplace.withdraw',$listing->id) }}">@csrf @method('DELETE')<button class="button">ถอนรายการ Sandbox</button></form>
@endif
</details>
@empty<p>ยังไม่มีรายการ</p>@endforelse
</section>
@if(auth()->user()->isAdmin())
<section class="panel studio-card"><h2>Independent Sandbox Review</h2><p>การอนุมัตินี้ใช้กับรายการทดสอบเท่านั้น ไม่ใช่ Content Release</p>
@forelse($pending as $v)<article><h3>{{ $v->title }} · v{{ $v->revision }}</h3><p>{{ $v->description }}</p><p>Creator #{{ $v->creator_id }} · {{ $v->kind }}</p>
@if($v->creator_id!==auth()->id())<form method="post" action="{{ route('admin.marketplace.moderate',$v->id) }}">@csrf<button class="button primary" name="decision" value="sandbox_approved">อนุมัติ Sandbox</button> <button class="button" name="decision" value="rejected">ปฏิเสธ</button></form>@else<p>ต้องให้ผู้ตรวจสอบคนอื่นดำเนินการ</p>@endif
</article>@empty<p>ไม่มีรายการรอตรวจสอบ</p>@endforelse
</section>
@endif
<section class="panel studio-card"><h2>Sandbox Catalog</h2><div class="studio-grid">
@forelse($catalog as $v)<article class="panel studio-card"><h3>{{ $v->title }}</h3><p>{{ $v->kind }} · v{{ $v->revision }}</p><p>{{ $v->description }}</p><p>{{ number_format($v->price_satang/100,2) }} THB (mock)</p>
@if(isset($reviews[$v->id]))<p>Rating: {{ number_format($reviews[$v->id]->average,1) }}/5 ({{ $reviews[$v->id]->total }})</p>@endif
@if($v->creator_id!==auth()->id())<form action="{{ route('admin.marketplace.purchase',$v->id) }}" method="post">@csrf<button class="button primary">ซื้อจำลอง</button></form>@endif
</article>@empty<p>ยังไม่มีรายการผ่านการตรวจสอบ Sandbox</p>@endforelse
</div></section>
<section class="panel studio-card"><h2>My Sandbox Library</h2>
@forelse($orders as $o)<details><summary>{{ $o->title }} · v{{ $o->revision }} · Order #{{ $o->id }}</summary>
<form class="studio-form" method="post" action="{{ route('admin.marketplace.run',$o->id) }}">@csrf<label>ข้อความทดสอบ <textarea name="input" maxlength="1000" required></textarea></label><button class="button primary">Run Mock (1 Credit)</button></form>
<form class="studio-form" method="post" action="{{ route('admin.marketplace.review',$o->id) }}">@csrf @method('PUT')<label>Rating <input type="number" name="rating" min="1" max="5" required></label><label>ความคิดเห็นทดสอบ <textarea name="comment" maxlength="500"></textarea></label><button class="button">บันทึก Review</button></form>
</details>@empty<p>ยังไม่มีการซื้อจำลอง</p>@endforelse
</section>
@endsection
