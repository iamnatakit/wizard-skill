@extends('layouts.backoffice')
@section('title','Knowledge Base')
@section('content')
<a href="{{ route('admin.knowledge.index') }}">← Knowledge Base</a>
<h1>{{ $base->name }}</h1>
<div class="studio-grid">
<section class="panel studio-card"><h2>Document Upload</h2><p>PDF (first 20 pages; {{ config('knowledge.pdf_enabled')?'enabled':'disabled' }}), DOCX, UTF-8 TXT, Markdown · ≤2 MiB, ≤18,000 chars</p>
<form action="{{ route('admin.knowledge.upload',$base->id) }}" method="post" enctype="multipart/form-data" class="studio-form">@csrf
<label>Document <input type="file" name="document" accept=".pdf,.docx,.txt,.md" required></label>
<small>ไฟล์ต้นฉบับใช้ชั่วคราวเพื่อสกัดข้อความเท่านั้น ข้อความที่จัดทำดัชนีเข้ารหัสและไม่เผยแพร่</small><button class="button primary">Upload & Index</button></form>
</section>
<section class="panel studio-card"><h2>Mock RAG Search</h2><form action="{{ route('admin.knowledge.search') }}" method="post" class="studio-form">@csrf
<input type="hidden" name="base_id" value="{{ $base->id }}"><label>Question <textarea name="question" required maxlength="1000" rows="4"></textarea></label><button class="button primary">ค้นหาแหล่งอ้างอิง</button></form></section></div>
<section class="panel studio-card"><h2>Documents</h2><div class="studio-table"><table><thead><tr><th>ชื่อ</th><th>Format</th><th>Chunks</th><th>Retrieval</th><th>Manage</th></tr></thead><tbody>
@forelse($documents as $doc)<tr><td>{{ $doc->name }}</td><td>{{ $doc->format }}</td><td>{{ $doc->chunks_count }}</td><td>{{ $doc->archived?'Archived':($doc->retrievable?'Enabled':'Excluded') }}</td><td>@unless($doc->archived)
<form action="{{ route('admin.knowledge.visibility',[$base->id,$doc->id]) }}" method="post">@csrf @method('PATCH')<input type="hidden" name="retrievable" value="{{ $doc->retrievable?0:1 }}"><button class="button">{{ $doc->retrievable?'Exclude':'Enable' }}</button></form>
<form action="{{ route('admin.knowledge.document.archive',[$base->id,$doc->id]) }}" method="post" data-confirm="Remove indexed chunks permanently?">@csrf @method('DELETE')<button class="button">Archive & delete chunks</button></form>@endunless</td></tr>@empty<tr><td colspan="5">No documents</td></tr>@endforelse
</tbody></table></div></section>
<section class="panel studio-card"><h2>Settings</h2><form action="{{ route('admin.knowledge.update',$base->id) }}" class="studio-form" method="post">@csrf @method('PUT')<label>Name <input name="name" maxlength="120" required value="{{ $base->name }}"></label><button class="button">Rename</button></form>
<form action="{{ route('admin.knowledge.archive',$base->id) }}" method="post" data-confirm="Archive knowledge base and remove agent assignments?">@csrf @method('DELETE')<button class="button">Archive base</button></form></section>
@endsection
