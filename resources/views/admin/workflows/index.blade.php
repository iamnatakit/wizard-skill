@extends('layouts.backoffice')
@section('title','Agents & Workflows')
@section('content')
<div class="page-heading"><div><h1>AI Agent Studio</h1><p>สร้าง Agent และเชื่อม Skills เป็น Workflow ส่วนตัว · Mock execution only</p></div><a class="button primary" href="{{ route('admin.workflows.create') }}">สร้าง Workflow</a></div>
<div class="studio-grid"><section class="panel studio-card"><h2>สร้าง Agent</h2>
<form action="{{ route('admin.workflows.agents.store') }}" method="post" class="studio-form">@csrf
@include('admin.workflows.agent-fields',['agent'=>null])
<button class="button primary">บันทึก Agent</button></form></section>
<section class="panel studio-card"><h2>Agents</h2><div class="studio-table"><table><thead><tr><th>ชื่อ</th><th>Provider</th></tr></thead><tbody>
@forelse($agents as $agent)<tr><td><a href="{{ route('admin.workflows.agents.edit',$agent->id) }}">{{ $agent->name }}</a></td><td>{{ $agent->provider }}</td></tr>@empty<tr><td colspan="2">ยังไม่มี Agent</td></tr>@endforelse
</tbody></table></div></section></div>
<section class="panel studio-card"><h2>Workflows</h2><div class="studio-table"><table><thead><tr><th>ชื่อ</th><th>Revision</th><th>Schedule (minutes)</th><th>Next run</th></tr></thead><tbody>
@forelse($workflows as $workflow)<tr><td><a href="{{ route('admin.workflows.edit',$workflow->id) }}">{{ $workflow->name }}</a></td><td>{{ $workflow->revision }}</td><td>{{ $workflow->interval_minutes ?? 'Off' }}</td><td>{{ $workflow->next_run_at ?? '—' }}</td></tr>@empty<tr><td colspan="4">ยังไม่มี Workflow</td></tr>@endforelse
</tbody></table></div></section>
<section class="panel studio-card"><h2>Execution History</h2><div class="studio-table"><table><thead><tr><th>Run</th><th>Workflow / Rev</th><th>Trigger</th><th>Status</th><th>Tokens</th><th>Cost (USD)</th></tr></thead><tbody>
@forelse($runs as $run)<tr><td><a href="{{ route('admin.workflows.history',$run->id) }}">#{{ $run->id }}</a></td><td>#{{ $run->studio_workflow_id }} / {{ $run->revision }}</td><td>{{ $run->trigger }}</td><td>{{ $run->status }}</td><td>{{ $run->input_tokens }} / {{ $run->output_tokens }}</td><td>{{ number_format($run->cost_microusd/1000000,6) }}</td></tr>@empty<tr><td colspan="6">ยังไม่มีการรัน</td></tr>@endforelse
</tbody></table></div></section>
@endsection
