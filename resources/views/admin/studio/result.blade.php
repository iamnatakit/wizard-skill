@extends('layouts.backoffice')
@section('title','AI Execution Result')
@section('content')
<a href="{{ route('admin.studio.index') }}">← AI Skill Studio</a>
<section class="panel studio-card"><h1>Execution Result</h1>
<p>{{ $run->status }} · {{ $run->mode }} · {{ $run->provider }} / {{ $run->model }} · {{ $run->intent }}</p>
<p>Tokens: {{ $run->input_tokens ?? '—' }} / {{ $run->output_tokens ?? '—' }} · {{ $run->latency_ms }} ms · Cost USD {{ $run->cost_microusd === null ? 'unknown' : number_format($run->cost_microusd/1000000,6) }}</p>
<pre class="studio-output">{{ $answer }}</pre>
@if($run->status === 'completed' && $run->purpose === 'build')
<form action="{{ route('admin.studio.store') }}" method="post" class="studio-form">@csrf
<label>ชื่อ Skill <input name="title" required maxlength="120"></label>
<label>ตรวจและแก้ไข Draft ก่อนบันทึก <textarea name="instructions" maxlength="6000" required rows="10">{{ mb_substr($answer,0,6000) }}</textarea></label>
<button class="button primary">บันทึกเป็น Private Skill</button>
</form>
@endif</section>
@endsection
