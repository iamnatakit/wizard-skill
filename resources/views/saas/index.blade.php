@extends('saas.layout')
@section('title','My Organizations')
@section('content')
<div class="page-heading"><h1>My Organizations</h1></div><div class="studio-grid">
@forelse($tenants as $t)<section class="panel studio-card"><h2>{{ $t->name }}</h2><p>{{ ucfirst($t->role) }} · {{ $t->suspended?'Suspended':'Active' }}</p>@if(!$t->suspended)<a class="button primary" href="{{ route('saas.workspace',$t->id) }}">เปิด Workspace</a>@endif</section>@empty<p>ยังไม่ได้รับสิทธิ์ในองค์กร</p>@endforelse
</div>
@endsection
