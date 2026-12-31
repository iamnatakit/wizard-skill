@extends('saas.layout')
@section('title','Sandbox Invoice')
@section('content')
<section class="panel studio-card"><h1>Sandbox Invoice {{ $invoice->number }}</h1><p>{{ $tenant->name }}</p><p>Mock amount: {{ number_format($invoice->amount_satang/100,2) }} THB</p><p>Status: {{ $invoice->status }} · {{ $invoice->created_at }}</p><p>Simulation only — not a tax invoice or actual charge.</p><a class="button" href="{{ route('saas.workspace',$tenant->id) }}">กลับ Workspace</a></section>
@endsection
