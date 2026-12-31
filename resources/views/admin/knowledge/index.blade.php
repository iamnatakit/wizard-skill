@extends('layouts.backoffice')
@section('title','Private Knowledge Base')
@section('content')
<div class="page-heading"><div><h1>Knowledge Base & RAG</h1><p>คลังเอกสารส่วนตัวและ Mock Retrieval · ไม่เผยแพร่สู่ Catalog</p></div></div>
<div class="studio-grid"><section class="panel studio-card"><h2>สร้าง Knowledge Base</h2>
<form action="{{ route('admin.knowledge.store') }}" method="post" class="studio-form">@csrf<label>ชื่อ <input name="name" required maxlength="120"></label><button class="button primary">สร้างคลัง</button></form>
<h2>คลังที่เข้าถึงได้</h2><div class="studio-table"><table><thead><tr><th>ชื่อ</th><th>Documents</th></tr></thead><tbody>
@forelse($bases as $base)<tr><td><a href="{{ route('admin.knowledge.show',$base->id) }}">{{ $base->name }}</a></td><td>{{ $base->documents_count }}</td></tr>@empty<tr><td colspan="2">ยังไม่มีคลัง</td></tr>@endforelse
</tbody></table></div></section>
<section class="panel studio-card"><h2>Agent Knowledge Assignment</h2>
@forelse($agents as $agent)<p><a href="{{ route('admin.knowledge.assignment',$agent->id) }}">{{ $agent->name }}</a></p>@empty<p>ยังไม่มี Agent</p>@endforelse
</section></div>
<section class="panel studio-card"><h2>Knowledge Analytics</h2><div class="studio-metrics"><div><small>Queries</small><strong>{{ $stats->total }}</strong></div><div><small>No hit</small><strong>{{ $stats->no_hit ?? 0 }}</strong></div><div><small>Avg latency (ms)</small><strong>{{ number_format($stats->avg_ms,1) }}</strong></div></div>
<div class="studio-table"><table><thead><tr><th>Date</th><th>Mode</th><th>Hits</th><th>Latency (ms)</th></tr></thead><tbody>@forelse($queries as $query)<tr><td>{{ $query->created_at }}</td><td>{{ $query->mode }}</td><td>{{ $query->hits }}</td><td>{{ $query->latency_ms }}</td></tr>@empty<tr><td colspan="4">ยังไม่มี Query</td></tr>@endforelse</tbody></table></div></section>
@endsection
