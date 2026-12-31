@extends('saas.layout')
@section('title',$tenant->name)
@section('content')
<div class="page-heading"><div><h1>{{ $tenant->name }}</h1><p>Organization #{{ $tenant->id }} · {{ ucfirst($member->role) }} · Tenant Sandbox</p></div></div>
@if(in_array($member->role,['owner','manager'],true))
<section class="panel studio-card"><h2>Organization Usage & Analytics</h2>
@if($sub)<p>{{ $sub->plan_name }} · expires {{ $sub->expires_at }}</p><div class="studio-metrics"><div><small>Runs</small><strong>{{ $sub->runs_used }} / {{ $sub->max_runs }}</strong></div><div><small>Tokens</small><strong>{{ $sub->tokens_used }} / {{ $sub->max_tokens }}</strong></div><div><small>Estimated cost (microUSD)</small><strong>{{ $sub->estimated_cost_microusd }} / {{ $sub->max_cost_microusd }}</strong></div><div><small>Actual AI cost</small><strong>$0</strong></div></div>@else<p>ไม่มี Subscription ที่ใช้งานได้</p>@endif
</section>
@endif
@if($member->role==='owner')
<div class="studio-grid"><section class="panel studio-card"><h2>Organization settings</h2><form class="studio-form" method="post" action="{{ route('saas.tenants.rename',$tenant->id) }}">@csrf @method('PATCH')<label>ชื่อ <input name="name" value="{{ $tenant->name }}" required maxlength="120"></label><button class="button">บันทึก</button></form>
<h2>Subscription packages</h2>@foreach($plans as $p)<form class="studio-form" method="post" action="{{ route('saas.subscribe',$tenant->id) }}">@csrf<input type="hidden" name="plan_id" value="{{ $p->id }}"><p>{{ $p->name }} · {{ number_format($p->price_satang/100,2) }} THB mock · 30 days · {{ $p->max_seats }} seats, {{ $p->max_runs }} runs</p><button class="button primary">Activate / renew sandbox</button></form>@endforeach</section>
<section class="panel studio-card"><h2>Team management</h2><form method="post" id="add-member-form" class="studio-form" action="{{ route('saas.members.save',[$tenant->id]) }}">@csrf<label>Existing active user ID <input type="number" name="user_id" min="1" required></label><label>Role <select name="role"><option value="viewer">Viewer</option><option value="editor">Editor</option><option value="manager">Manager</option></select></label><button class="button primary">เพิ่ม / เปลี่ยน Role</button></form>
<h2>Billing & Invoices</h2>@forelse($invoices as $i)<p><a href="{{ route('saas.invoices.show',[$tenant->id,$i->id]) }}">{{ $i->number }}</a> · {{ number_format($i->amount_satang/100,2) }} THB · {{ $i->status }}</p>@empty<p>ไม่มี Invoice</p>@endforelse</section></div>
@endif
@if(in_array($member->role,['owner','manager'],true))
<section class="panel studio-card"><h2>Team</h2>@foreach($members as $m)<p>#{{ $m->user_id }} · {{ $m->name }} · {{ $m->role }} · {{ $m->status }}</p>@if($member->role==='owner'&&$m->role!=='owner')<form method="post" action="{{ route('saas.members.remove',[$tenant->id,$m->user_id]) }}">@csrf @method('DELETE')<button class="button">Remove member</button></form>@endif @endforeach</section>
@endif
@if(in_array($member->role,['owner','manager','editor'],true))
<section class="panel studio-card"><h2>Create tenant-native asset</h2><form class="studio-form" action="{{ route('saas.assets.store',$tenant->id) }}" method="post">@csrf<label>Kind <select name="kind"><option value="skill">Skill</option><option value="agent">Agent</option><option value="workflow">Workflow demo</option></select></label><label>Name <input required name="name" maxlength="120"></label><label>Synthetic instructions <textarea name="instructions" maxlength="2000" required></textarea></label><button class="button primary">Create</button></form></section>
@endif
<section class="panel studio-card"><h2>Workspace assets</h2><div class="studio-grid">
@forelse($assets as $a)<article class="panel studio-card"><h3>{{ $a->name }}</h3><p>{{ $a->kind }}</p>
@if(in_array($member->role,['owner','manager','editor'],true))<p><a class="button" href="{{ route('saas.assets.edit',[$tenant->id,$a->id]) }}">Edit</a></p><form class="studio-form" action="{{ route('saas.assets.run',[$tenant->id,$a->id]) }}" method="post">@csrf<label>Mock input <textarea name="input" maxlength="1000" required></textarea></label><button class="button primary">Run Mock</button></form>@endif
@if(in_array($member->role,['owner','manager'],true))<form method="post" action="{{ route('saas.assets.archive',[$tenant->id,$a->id]) }}">@csrf @method('DELETE')<button class="button">Archive</button></form>@endif
</article>@empty<p>ไม่มี Workspace asset</p>@endforelse
</div></section>
@if(in_array($member->role,['owner','manager'],true))
<section class="panel studio-card"><h2>Tenant Audit Log</h2>@forelse($audits as $a)<p>{{ $a->created_at }} · {{ $a->action }} · {{ $a->subject_type }} #{{ $a->subject_id }} · actor #{{ $a->actor_id }}</p>@empty<p>ไม่มี Audit</p>@endforelse</section>
<section class="panel studio-card"><h2>Execution History</h2>@forelse($runs as $run)<p>{{ $run->created_at }} · asset #{{ $run->asset_id }} · {{ $run->input_tokens+$run->output_tokens }} tokens · estimated {{ $run->estimated_cost_microusd }} microUSD</p>@empty<p>ไม่มี Run</p>@endforelse</section>
@endif
@endsection
