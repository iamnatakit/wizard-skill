@extends('layouts.backoffice')
@section('title','Mock RAG Result')
@section('content')
<a href="{{ route('admin.knowledge.index') }}">← Knowledge Base</a>
<section class="panel studio-card"><h1>Mock RAG Result</h1><p>Extractive mock · no external model or cost</p><pre class="studio-output">{{ $answer }}</pre><h2>Sources</h2>@include('admin.knowledge.sources')</section>
@endsection
