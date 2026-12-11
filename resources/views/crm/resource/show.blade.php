@extends('crm.layout')
@section('title',match($resource) {
    'employees' => \App\Support\Crm::t('Employee Details', 'تفاصيل الموظف'),
    'leave_requests' => \App\Support\Crm::t('Leave Request Details', 'تفاصيل طلب الإجازة'),
    default => \App\Support\Crm::title($spec),
})
@section('content')
@php
    $t = fn($a, $b) => \App\Support\Crm::t($a, $b);
    $canEdit = auth()->user()->canResource($resource, 'edit');
    $canDelete = auth()->user()->canResource($resource, 'delete');
    $canUploadFiles = auth()->user()->canPermission('hr.employee_files_upload');
    $canSeeFiles = auth()->user()->canPermission('hr.employee_files_view');
    $canManageAttachments = in_array(auth()->user()->role, ['owner', 'admin'], true);
@endphp
@unless($resource === 'leave_requests')
<div class="print-document-heading"><div class="print-brand">KINGS PALACE <small>REAL ESTATE · CRM</small></div><strong>{{ \App\Support\Crm::title($spec) }} — #{{ $record->id }}</strong><small>{{ now()->format('d-m-Y H:i') }}</small></div>
@endunless
@if($resource==='employees')
<div class="employee-detail-page">
@include('crm.hr.employees.details')
@elseif($resource==='leave_requests')
@include('crm.hr.reports.leave-request-details')
@else
<div class="page-header"><div><p class="eyebrow">{{ $resource==='employees'?$t('EMPLOYEE DETAILS','تفاصيل الموظف'):$t('RECORD DETAIL','تفاصيل السجل') }} · #{{ $record->id }}</p><h1>{{ \App\Support\Crm::reportValue($spec['display'], $record->{$spec['display']}??$record->id) }}</h1><p class="subtext">{{ \App\Support\Crm::title($spec) }} · {{ $t('Created','تاريخ الإنشاء') }} {{ \App\Support\Crm::date($record->created_at) }}</p></div><div class="header-actions"><button type="button" class="btn print-record-button" onclick="window.print()">▤ {{ $t('Print record','طباعة السجل') }}</button><a class="btn" href="{{ route('crm.resource.index',$resource) }}">← {{ $t('All records','كل السجلات') }}</a>@if($resource==='attendance' && auth()->user()->canPermission('hr.attendance_import'))<a class="btn primary" href="{{ route('crm.hr.attendance.import') }}">{{ $t('Import biometric CSV','استيراد بصمة CSV') }}</a>@endif @if($resource==='units' && auth()->user()->canResource('leases','create') && auth()->user()->canResource('contacts','view') && auth()->user()->canResource('units','view'))<a class="btn primary" href="{{ route('crm.pm.lease.create',$record->id) }}">＋ {{ $t('Assign tenant & lease','ربط مستأجر وعقد') }}</a>@endif @if($resource==='leases' && in_array($record->status,['active','renewal_due'],true) && auth()->user()->canPermission('leasing.deals_create'))<a class="btn primary" href="{{ route('crm.deals.create',['lease_id'=>$record->id]) }}">◇ {{ $t('Create commission deal','إنشاء صفقة العمولة') }}</a>@endif @if($resource==='properties' && auth()->user()->canResource('units','view'))<a class="btn primary" href="{{ route('crm.property.overview',$record->id) }}">▦ {{ $t('Property 360','ملف العقار الشامل') }}</a>@endif @if($canEdit && empty($spec['locked']))<a class="btn primary" href="{{ route('crm.resource.edit',[$resource,$record->id]) }}">✎ {{ $t('Edit record','تعديل السجل') }}</a>@endif</div></div>
<div class="card"><div class="card-head"><h2>{{ $t('Record Information','بيانات السجل') }}</h2><small>#{{ $record->id }}</small></div><div class="card-body"><div class="record-head">@foreach($spec['fields'] as $f)@php $value=$record->{$f['name']}??null;$label=\App\Support\Crm::displayValue($f,$value,$labels);@endphp<div class="record-field"><small>{{ \App\Support\Crm::field($f) }}</small><strong>@if($f['type']==='relation' && $value && $f['ref']!=='users' && auth()->user()->canResource($f['ref'],'view'))<a style="color:var(--wine)" href="{{ route('crm.resource.show',[$f['ref'],$value]) }}">{{ $label }} ↗</a>@else{{ $label }}@endif</strong></div>@endforeach</div></div></div>
@endif
@if($canManageAttachments && !in_array($resource, ['employees', 'leave_requests'], true))
<section class="card record-attachments" style="margin-top:20px">
 <div class="card-head"><h2>{{ $t('Private documents','المستندات الخاصة') }}</h2><small>{{ $t('Only owners and administrators can access attachments','المرفقات متاحة للمديرين فقط') }}</small></div>
 <div class="card-body">
  @include('crm.resource.attachments')
 </div>
</section>
@endif
@if($related)<section class="card" style="margin-top:20px"><div class="card-head"><h2>{{ $t('Connected Records','السجلات المرتبطة') }}</h2><small>{{ $t('Cross-department relationships','العلاقات بين الأقسام') }}</small></div><div class="card-body"><div class="related-grid">@foreach($related as $r)<a class="related-item" href="{{ route('crm.resource.index',['resource'=>$r['resource'],'link_field'=>$r['field'],'link_id'=>$record->id]) }}"><span>{{ $t($r['title'],$r['ar']) }}</span><b>{{ $r['count'] }}</b><small>{{ $t('Open module','فتح القسم') }} →</small></a>@if($r['canCreate'])<a class="related-add" href="{{ route('crm.resource.create',['resource'=>$r['resource'],'prefill_field'=>$r['field'],'prefill_id'=>$record->id]) }}">＋ {{ $t('Add linked','إضافة مرتبط') }}</a>@endif @endforeach</div></div></section>@endif
@if($canDelete && empty($spec['locked']) && !in_array($resource, ['employees', 'leave_requests', 'invoices', 'installments', 'accounts'], true))<div style="margin-top:24px"><form method="post" action="{{ route('crm.resource.delete',[$resource,$record->id]) }}">@csrf @method('DELETE')<button type="submit" class="btn danger" data-confirm="Archive this record? It will no longer appear in active lists.">⌫ {{ $t('Archive Record','أرشفة السجل') }}</button></form></div>@endif
@if($resource==='employees')</div>@endif
@endsection
