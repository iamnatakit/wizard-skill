@extends('layouts.backoffice')
@section('title','Lead ที่เก็บเข้าคลัง')
@section('content')
<div class="page-heading"><div><span class="overline">ARCHIVED LEADS</span><h1>Lead ที่เก็บเข้าคลัง</h1><p>กู้คืนรายชื่อได้ โดยประวัติการติดต่อยังอยู่ครบ</p></div><a class="button" href="{{ route('admin.leads.index') }}">← กลับรายชื่อ</a></div><section class="panel"><div class="table-wrap"><table><thead><tr><th>ชื่อ / อีเมล</th><th>ผู้รับผิดชอบ</th><th>เก็บเมื่อ</th><th></th></tr></thead><tbody>@forelse($leads as $lead)<tr><td>{{ $lead->name }}<small>{{ $lead->email }}</small></td><td>{{ $lead->owner?->name ?? '—' }}</td><td>{{ $lead->deleted_at->format('d/m/Y H:i') }}</td><td><form method="post" action="{{ route('admin.leads.restore',$lead) }}">@csrf<button class="button small">กู้คืน Lead</button></form></td></tr>@empty<tr><td class="empty" colspan="4">ไม่มี Lead ในคลัง</td></tr>@endforelse</tbody></table></div>@include('partials.crm-pagination',['items'=>$leads])</section>
@endsection
