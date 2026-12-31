@extends('layouts.backoffice')
@section('title','Agent Knowledge Assignment')
@section('content')
<a href="{{ route('admin.knowledge.index') }}">← Knowledge Base</a>
<div class="studio-grid"><section class="panel studio-card"><h1>{{ $agent->name }}</h1><p>เลือกคลังของเจ้าของ Agent ได้สูงสุด 3 คลัง</p>
<form method="post" action="{{ route('admin.knowledge.assign',$agent->id) }}" class="studio-form">@csrf @method('PUT')
@forelse($bases as $base)<label class="studio-check"><input type="checkbox" name="base_ids[]" value="{{ $base->id }}" @checked(in_array($base->id,$assigned))>{{ $base->name }}</label>@empty<p>ยังไม่มี Knowledge Base</p>@endforelse
<button class="button primary">บันทึก Assignment</button></form></section>
<section class="panel studio-card"><h2>Test Agent Retrieval</h2><form method="post" action="{{ route('admin.knowledge.search') }}" class="studio-form">@csrf<input type="hidden" name="agent_id" value="{{ $agent->id }}"><label>Question <textarea name="question" maxlength="1000" required rows="4"></textarea></label><button class="button primary">Run Mock RAG</button></form></section></div>
@endsection
