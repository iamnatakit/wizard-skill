@extends('layouts.backoffice')
@section('title','Workflow Execution')
@section('content')
<a href="{{ route('admin.workflows.index') }}">← Agents & Workflows</a>
<section class="panel studio-card"><h1>Execution #{{ $run->id }}</h1><p>{{ $run->status }} · {{ $run->mode }} · {{ $run->trigger }} · Revision {{ $run->revision }}</p>
<p>Tokens {{ $run->input_tokens }} / {{ $run->output_tokens }} · Mock cost USD {{ number_format($run->cost_microusd/1000000,6) }} · {{ $run->error_code }}</p>
@if($answer!==null)<pre class="studio-output">{{ $answer }}</pre>@else<p>History keeps metadata only; prompt and result not retained.</p>@endif
@if(!empty($citations))<h2>Knowledge Sources</h2>@include('admin.knowledge.sources')@endif
<div class="studio-table"><table><thead><tr><th>Node</th><th>Skill Version ID</th><th>Provider / Intent</th><th>Status</th><th>Tokens</th><th>Latency (ms)</th></tr></thead><tbody>
@foreach($run->steps as $step)<tr><td>{{ $step->node_key }}</td><td>{{ $step->studio_version_id ?? '—' }}</td><td>{{ $step->provider }} / {{ $step->intent }}</td><td>{{ $step->status }}</td><td>{{ $step->input_tokens ?? '—' }} / {{ $step->output_tokens ?? '—' }}</td><td>{{ $step->latency_ms }}</td></tr>@endforeach
</tbody></table></div></section>
@endsection
