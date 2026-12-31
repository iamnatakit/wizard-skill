@extends('layouts.backoffice')
@section('title','Visual Workflow Builder')
@section('content')
<a href="{{ route('admin.workflows.index') }}">← Agents & Workflows</a>
<div class="page-heading"><div><h1>Visual Workflow Builder</h1><p>Agent และ Skill ทำงานตามลำดับลูกศร · DAG สูงสุด 8 nodes · Mock only</p></div></div>
<form method="post" action="{{ $workflow ? route('admin.workflows.update',$workflow->id) : route('admin.workflows.store') }}" class="studio-form" data-workflow-form>@csrf
@if($workflow) @method('PUT') <input type="hidden" name="base_revision" value="{{ $workflow->revision }}">@endif
<section class="panel studio-card">
<label>ชื่อ Workflow <input name="name" required maxlength="120" value="{{ $workflow?->name }}"></label>
<div class="wf-toolbar">
<label>Node source <select data-wf-source><option value="">เลือก Agent หรือ Skill</option>@foreach($agents as $agent)<option value="agent:{{ $agent->id }}">Agent · {{ $agent->name }}</option>@endforeach @foreach($skills as $skill)<option value="skill:{{ $skill->id }}">Skill · {{ $skill->title }}</option>@endforeach</select></label>
<button type="button" class="button" data-wf-add>+ Add node</button>
<label>From <select data-wf-from></select></label><label>To <select data-wf-to></select></label><button type="button" class="button" data-wf-connect>Connect</button>
</div>
<p><small>ลาก node หรือใช้ปุ่มลูกศรเมื่อ focus บน node เพื่อจัดตำแหน่ง เลือก From / To เพื่อเชื่อมเส้น</small></p>
<div class="wf-viewport"><div class="wf-canvas" data-wf-canvas aria-label="Workflow canvas"><svg data-wf-lines viewBox="0 0 960 640" aria-hidden="true"></svg><div data-wf-nodes></div></div></div>
<p data-wf-status aria-live="polite"></p><div data-wf-edges class="wf-edges"></div>
<details><summary>Graph JSON / fallback editor</summary><label>Graph <textarea name="graph" data-wf-json required maxlength="18000" rows="8">{{ json_encode($workflow?->graph ?? ['nodes'=>[],'edges'=>[]], JSON_UNESCAPED_UNICODE) }}</textarea></label><button type="button" class="button" data-wf-load>Load JSON into canvas</button></details>
</section>
<section class="panel studio-card"><h2>Workflow Scheduling</h2><p>Scheduler: {{ config('workflows.scheduling_enabled') ? 'Enabled' : 'Disabled by server config' }} · เวลาแอป {{ config('app.timezone') }}</p>
<label>Interval <select name="interval_minutes"><option value="">Off</option>@foreach([15,60,1440] as $m)<option value="{{ $m }}" @selected($workflow?->interval_minutes===$m)>{{ $m }} นาที</option>@endforeach</select></label>
<label>Scheduled input (encrypted) <textarea name="schedule_input" maxlength="4000" rows="3">{{ $workflow?->schedule_input }}</textarea></label>
<button class="button primary">บันทึก Workflow</button></section></form>
@if($workflow)
<section class="panel studio-card"><h2>Run saved workflow · Revision {{ $workflow->revision }}</h2><form method="post" action="{{ route('admin.workflows.run',$workflow->id) }}" class="studio-form">@csrf
<label>Input <textarea name="input" required maxlength="4000" rows="4"></textarea></label><button class="button primary">Run Mock Workflow</button></form></section>
<form method="post" action="{{ route('admin.workflows.archive',$workflow->id) }}" data-confirm="Archive workflow and stop its schedule?">@csrf @method('DELETE')<button class="button">Archive Workflow</button></form>
@endif
@endsection
