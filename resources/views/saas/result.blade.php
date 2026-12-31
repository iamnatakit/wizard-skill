@extends('saas.layout')
@section('title','Tenant Mock Run')
@section('content')
<section class="panel studio-card"><h1>Mock response</h1><pre class="studio-output">{{ $answer }}</pre><p>Estimated: {{ $estimated_cost_microusd }} microUSD · Actual: zero</p><a class="button" href="{{ route('saas.workspace',$tenant_id) }}">กลับ Workspace</a></section>
@endsection
