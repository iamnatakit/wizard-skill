@extends('layouts.backoffice')
@section('title','Marketplace Mock Run')
@section('content')
<section class="panel studio-card"><h1>Mock {{ ucfirst($kind) }} Demo</h1><p>Credits remaining: {{ $credits_remaining }} · No external calls</p><pre class="studio-output">{{ $answer }}</pre><a class="button" href="{{ route('admin.marketplace.index') }}">กลับ Marketplace</a></section>
@endsection
