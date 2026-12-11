@extends('crm.layout')
@section('title',\App\Support\Crm::t('Activity Audit','سجل العمليات'))
@section('content')
@php $t=fn($a,$b)=>\App\Support\Crm::t($a,$b);@endphp
<div class="page-header"><div><p class="eyebrow">ADMIN TOOLS / COMPLIANCE</p><h1>{{ $t('Activity Audit','سجل العمليات') }}</h1><p class="subtext">{{ $t('Track record creation, updates, archiving and permission changes.','تتبّع إنشاء وتعديل وأرشفة السجلات وتغيير الصلاحيات.') }}</p></div></div>
<div class="card"><div class="table-wrap"><table class="data-table"><thead><tr><th>Date</th><th>User</th><th>Module</th><th>Record</th><th>Action</th><th>IP Address</th></tr></thead><tbody>@forelse($logs as $log)<tr><td>{{ \App\Support\Crm::date($log->created_at) }}</td><td>{{ $log->actor??'System' }}</td><td>{{ $log->resource }}</td><td>#{{ $log->record_id }}</td><td><span class="badge {{ $log->action==='created'?'ok':'' }}">{{ strtoupper($log->action) }}</span></td><td>{{ $log->ip }}</td></tr>@empty<tr><td colspan="6" class="empty">No activity yet.</td></tr>@endforelse</tbody></table></div><div class="pagination">{{ $logs->currentPage() }} / {{ $logs->lastPage() }} @if($logs->previousPageUrl())<a href="{{ $logs->previousPageUrl() }}">‹</a>@endif @if($logs->nextPageUrl())<a href="{{ $logs->nextPageUrl() }}">›</a>@endif</div></div>
@endsection
