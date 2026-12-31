@extends('layouts.backoffice')
@section('title','Skill Editor')
@section('content')
<div class="page-heading"><div><a href="{{ route('admin.studio.index') }}">← AI Skill Studio</a><h1>{{ $skill->title }}</h1><p>Version {{ $version->version }} · Private workspace</p></div></div>
<div class="studio-grid"><section class="panel studio-card"><h2>Skill editor</h2>
<form action="{{ route('admin.studio.update',$skill->id) }}" method="post" class="studio-form">@csrf @method('PUT')
<input type="hidden" name="base_version" value="{{ $version->version }}">
<label>ชื่อ Skill <input name="title" required maxlength="120" value="{{ $skill->title }}"></label>
<label>คำอธิบาย <input name="description" maxlength="500" value="{{ $skill->description }}"></label>
<label>Instructions <textarea name="instructions" required maxlength="6000" rows="12">{{ $version->instructions }}</textarea></label>
<button class="button primary">บันทึก Version ใหม่</button></form>
<form action="{{ route('admin.studio.destroy',$skill->id) }}" method="post" class="studio-form">@csrf @method('DELETE')<button class="button">เก็บ Skill เข้าคลัง (Archive)</button></form>
</section><section class="panel studio-card"><h2>Prompt Playground</h2>
<form action="{{ route('admin.studio.run') }}" method="post" class="studio-form">@csrf
<input type="hidden" name="purpose" value="playground"><input type="hidden" name="skill_id" value="{{ $skill->id }}">
@include('admin.studio.provider')
<label>Input <textarea name="input" required maxlength="4000" rows="8"></textarea></label><button class="button primary">รัน Skill ล่าสุด</button></form>
</section></div>
<section class="panel studio-card"><h2>Version History</h2><div class="studio-table"><table><thead><tr><th>Version</th><th>วันที่</th><th>กู้จาก</th><th>Restore</th></tr></thead><tbody>
@foreach($versions as $v)
<tr><td>{{ $v->version }}</td><td>{{ $v->created_at }}</td><td>{{ $v->restored_from ?? '—' }}</td><td>@if($v->version !== $version->version)<form method="post" action="{{ route('admin.studio.restore',[$skill->id,$v->version]) }}">@csrf<input type="hidden" name="base_version" value="{{ $version->version }}"><button class="button">สร้าง Version จากรายการนี้</button></form>@endif</td></tr>
@endforeach
</tbody></table></div></section>
@endsection
