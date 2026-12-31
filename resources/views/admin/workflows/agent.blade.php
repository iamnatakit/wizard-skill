@extends('layouts.backoffice')
@section('title','Agent Editor')
@section('content')
<a href="{{ route('admin.workflows.index') }}">← Agents & Workflows</a>
<a class="button" href="{{ route('admin.knowledge.assignment',$agent->id) }}">Knowledge Assignment</a>
<section class="panel studio-card"><h1>{{ $agent->name }}</h1>
<form method="post" action="{{ route('admin.workflows.agents.update',$agent->id) }}" class="studio-form">@csrf @method('PUT')
@include('admin.workflows.agent-fields')
<button class="button primary">บันทึก</button></form>
<form method="post" action="{{ route('admin.workflows.agents.archive',$agent->id) }}" data-confirm="Archive agent? Workflows referencing it will be blocked." class="studio-form">@csrf @method('DELETE')<button class="button">Archive Agent</button></form></section>
@endsection
