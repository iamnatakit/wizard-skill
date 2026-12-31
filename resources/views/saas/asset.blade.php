@extends('saas.layout')
@section('title','Edit Workspace Asset')
@section('content')
<section class="panel studio-card"><h1>{{ $a->name }}</h1><form method="post" class="studio-form" action="{{ route('saas.assets.update',[$tenant->id,$a->id]) }}">@csrf @method('PUT')<label>Name <input name="name" maxlength="120" value="{{ $a->name }}" required></label><label>Instructions <textarea name="instructions" maxlength="2000" required>{{ $a->instructions }}</textarea></label><button class="button primary">Save</button></form></section>
@endsection
