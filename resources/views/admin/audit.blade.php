@extends('layouts.backoffice')
@section('title','ประวัติการจัดการ')
@section('content')
<div class="page-heading"><div><span class="overline">AUDIT TRAIL</span><h1>ประวัติการจัดการระบบ</h1><p>ตรวจสอบการเปลี่ยนข้อมูล ผู้ใช้งาน และสิทธิ์ Token</p></div></div><section class="panel"><div class="table-wrap"><table><thead><tr><th>วันเวลา</th><th>ผู้ดำเนินการ</th><th>กิจกรรม</th><th>รายการ</th><th>รายละเอียด</th></tr></thead><tbody>@forelse($logs as $log)<tr><td>{{ $log->created_at->format('d/m/Y H:i:s') }}</td><td>{{ $log->user?->name ?? 'ระบบ / ผู้สมัคร' }}</td><td>{{ $log->action }}</td><td>{{ $log->subject_type }} #{{ $log->subject_id }}</td><td><code>{{ json_encode($log->metadata,JSON_UNESCAPED_UNICODE) }}</code></td></tr>@empty<tr><td colspan="5" class="empty">ยังไม่มีประวัติ</td></tr>@endforelse</tbody></table></div>@include('partials.crm-pagination',['items'=>$logs])</section>
@endsection
