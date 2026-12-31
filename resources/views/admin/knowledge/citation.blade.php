@extends('layouts.backoffice')
@section('title','Source Citation')
@section('content')
<a href="{{ route('admin.knowledge.index') }}">← Knowledge Base</a><section class="panel studio-card"><h1>{{ $document->name }}</h1><p>Chunk {{ $chunk->ordinal }} · C{{ $chunk->id }}</p><pre class="studio-output">{{ $chunk->content }}</pre></section>
@endsection
