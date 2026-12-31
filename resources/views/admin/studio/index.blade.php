@extends('layouts.backoffice')
@section('title','AI Skill Studio')
@section('content')
<div class="page-heading"><div><h1>AI Skill Studio</h1><p>พื้นที่ส่วนตัวสำหรับสร้าง Skill และทดลองรัน AI — ไม่เผยแพร่สู่ Catalog</p></div></div>
<div class="studio-grid">
<section class="panel studio-card">
<h2>สร้าง Skill ใหม่</h2>
<form method="post" action="{{ route('admin.studio.store') }}" class="studio-form">@csrf
<label>ชื่อ Skill <input name="title" required maxlength="120" value="{{ old('title') }}"></label>
<label>คำอธิบาย <input name="description" maxlength="500" value="{{ old('description') }}"></label>
<label>Instructions <textarea name="instructions" required maxlength="6000" rows="6"></textarea></label>
<button class="button primary">บันทึก Skill</button>
</form>
</section>
<section class="panel studio-card">
<h2>AI Skill Builder / Playground</h2>
<form action="{{ route('admin.studio.run') }}" method="post" class="studio-form">@csrf
<label>ประเภท <select name="purpose"><option value="build">Skill Builder</option><option value="playground">Prompt Playground</option></select></label>
@include('admin.studio.provider')
<label>โจทย์หรือ Prompt <textarea name="input" required maxlength="4000" rows="4" placeholder="อธิบายโจทย์ธุรกิจ หรือคำสั่งที่ต้องการทดลอง"></textarea></label>
<label>System Instructions (Playground เท่านั้น) <textarea name="instructions" maxlength="6000" rows="3"></textarea></label>
<button class="button primary">ทดลองรัน AI</button>
</form>
</section>
</div>
<section class="panel studio-card"><h2>Skills ที่เข้าถึงได้</h2>
<div class="studio-table"><table><thead><tr><th>ชื่อ</th><th>Version</th><th>แก้ไขล่าสุด</th></tr></thead><tbody>
@forelse($skills as $skill)
<tr><td><a href="{{ route('admin.studio.show',$skill->id) }}">{{ $skill->title }}</a></td><td>{{ $skill->latestVersion?->version }}</td><td>{{ $skill->updated_at->format('d/m/Y H:i') }}</td></tr>
@empty<tr><td colspan="3">ยังไม่มี Skill</td></tr>@endforelse
</tbody></table></div>{{ $skills->links() }}</section>
<section class="panel studio-card"><h2>Token & Cost Monitor</h2>
<div class="studio-metrics"><div><small>Run ทั้งหมด</small><strong>{{ $stats->total }}</strong></div><div><small>Input tokens (known)</small><strong>{{ $stats->tokens_in }}</strong></div><div><small>Output tokens (known)</small><strong>{{ $stats->tokens_out }}</strong></div><div><small>Known cost (USD, estimate)</small><strong>{{ number_format($stats->known_cost/1000000,6) }}</strong></div><div><small>ไม่ทราบต้นทุน</small><strong>{{ $stats->unknown_cost ?? 0 }}</strong></div></div>
<p>Mock: จำนวน Token เป็นค่าประมาณ ต้นทุน $0; Live: ใช้ usage จาก Provider และอัตราที่ผู้ดูแลกำหนด ไม่ใช่ใบแจ้งหนี้</p>
<div class="studio-table"><table><thead><tr><th>เวลา</th><th>Provider / Model</th><th>Intent</th><th>Mode</th><th>สถานะ</th><th>Tokens in/out</th><th>USD estimate</th></tr></thead><tbody>
@forelse($runs as $run)<tr><td>{{ $run->created_at->format('d/m H:i') }}</td><td>{{ $run->provider }} / {{ $run->model }}</td><td>{{ $run->intent }}</td><td>{{ $run->mode }}</td><td>{{ $run->status }}</td><td>{{ $run->input_tokens ?? '—' }} / {{ $run->output_tokens ?? '—' }}</td><td>{{ $run->cost_microusd === null ? 'Unknown' : number_format($run->cost_microusd/1000000,6) }}</td></tr>
@empty<tr><td colspan="7">ยังไม่มีการทดลอง</td></tr>@endforelse
</tbody></table></div></section>
@endsection
