@extends('crm.layout')
@section('title',\App\Support\Crm::title($spec))
@section('content')
@php
$t=fn($a,$b)=>\App\Support\Crm::t($a,$b);
$canCreate=auth()->user()->canResource($resource,'create');$canEdit=auth()->user()->canResource($resource,'edit');$canExport=auth()->user()->canResource($resource,'export');
$fields=$spec['fields']; $columns=array_slice($fields,0,6);
$stateField=$filters['meta']['state']; $dateField=$filters['meta']['date'];
$filtersActive=collect([$search,$filters['state'],$filters['from'],$filters['to'],$filters['focus']??''])->filter(fn($v)=>$v!=='')->count() || $filters['sort']!=='newest';
@endphp
<div class="page-header"><div><p class="eyebrow">{{ strtoupper($spec['module']) }} / {{ $t('WORKSPACE','مساحة العمل') }}</p><h1>{{ \App\Support\Crm::title($spec) }}</h1><p class="subtext">{{ $t('Manage linked operational records with advanced filters.','إدارة السجلات التشغيلية المترابطة باستخدام فلاتر متقدمة.') }} · {{ number_format($items->total()) }} {{ $t('matching records','سجل مطابق') }}</p></div>
<div class="header-actions">@if($resource==='properties' && auth()->user()->canResource('properties','view'))<a class="btn" href="{{ route('crm.pm.index') }}">▦ {{ $t('Property Workspace','مركز العقارات') }}</a>@endif @if($resource==='attendance' && auth()->user()->canPermission('hr.attendance_import'))<a href="{{ route('crm.hr.attendance.import') }}" class="btn">⇪ {{ $t('Import fingerprint CSV','استيراد ملف البصمة') }}</a>@endif @if($canExport)<a href="{{ route('crm.resource.export',array_merge(['resource'=>$resource],request()->query())) }}" class="btn" title="{{ $t('Export current filtered view','تصدير النتائج بحسب الفلاتر الحالية') }}">↧ {{ $t('Export filtered CSV','تصدير CSV') }}</a>@endif @if($canCreate)<a class="btn primary" href="{{ route('crm.resource.create',$resource) }}">＋ {{ $t('Add New','إضافة جديد') }}</a>@endif</div></div>
@if(!empty($filters['focus']))<div class="focus-label"><strong>◆ {{ \App\Services\OperationsFocus::label($resource,$filters['focus']) }}</strong><span>{{ $t('A focused list from Daily Operations. CSV export includes only matching records.','قائمة متابعة من العمليات اليومية. يتضمن تصدير CSV السجلات المطابقة فقط.') }}</span><a href="{{ route('crm.resource.index',$resource) }}">{{ $t('Show all','عرض الجميع') }}</a></div>@endif
<div class="card records-card">
  <form action="{{ route('crm.resource.index',$resource) }}" method="get" class="record-filter-form" role="search">
    @if(!empty($filters['focus']))<input type="hidden" name="focus" value="{{ $filters['focus'] }}">@endif
    @if(request()->filled('link_field') && request()->filled('link_id'))<input type="hidden" name="link_field" value="{{ request('link_field') }}"><input type="hidden" name="link_id" value="{{ request('link_id') }}">@endif
    <div class="record-filter-field record-filter-search"><label for="r-search">{{ $t('Search','بحث') }}</label><input type="search" id="r-search" name="q" value="{{ $search }}" maxlength="100" placeholder="{{ $t('Search by name, reference or description','الاسم أو الرقم المرجعي أو الوصف') }}"></div>
    @if($stateField)
    <div class="record-filter-field"><label for="r-state">{{ \App\Support\Crm::field($stateField) }}</label><select id="r-state" name="state"><option value="">{{ $t('All statuses','جميع الحالات') }}</option>@foreach($stateField['options'] as $option)<option value="{{ $option }}" @selected($filters['state']===$option)>{{ ucfirst(str_replace('_',' ',$option)) }}</option>@endforeach</select></div>
    @endif
    @if($dateField)
    <div class="record-filter-field"><label for="r-from">{{ $t('From','من') }} · {{ str_replace('_',' ',$dateField) }}</label><input id="r-from" type="date" name="from" value="{{ $filters['from'] }}"></div>
    <div class="record-filter-field"><label for="r-to">{{ $t('To','حتى') }}</label><input id="r-to" type="date" name="to" value="{{ $filters['to'] }}"></div>
    @endif
    <div class="record-filter-field"><label for="r-sort">{{ $t('Order','الترتيب') }}</label><select id="r-sort" name="sort"><option value="newest" @selected($filters['sort']==='newest')>{{ $t('Newest','الأحدث') }}</option><option value="oldest" @selected($filters['sort']==='oldest')>{{ $t('Oldest','الأقدم') }}</option>@if($dateField)<option value="date_asc" @selected($filters['sort']==='date_asc')>{{ $t('Date ascending','التاريخ تصاعدي') }}</option><option value="date_desc" @selected($filters['sort']==='date_desc')>{{ $t('Date descending','التاريخ تنازلي') }}</option>@endif</select></div>
    <div class="record-filter-actions"><button class="btn primary" type="submit">{{ $t('Apply filters','تطبيق الفلاتر') }}</button><a class="btn" href="{{ route('crm.resource.index',$resource) }}">{{ $t('Clear','مسح') }}</a></div>
  </form>
  <div class="records-list-meta"><span>{{ $filtersActive ? $t('Filtered results','نتائج مُفلترة') : $t('All records','جميع السجلات') }}</span><span>{{ $items->firstItem()??0 }}–{{ $items->lastItem()??0 }} / {{ $items->total() }}</span></div>
  <div class="table-wrap"><table class="data-table"><thead><tr><th>#</th>@foreach($columns as $field)<th>{{ \App\Support\Crm::field($field) }}</th>@endforeach<th>{{ $t('Actions','الإجراءات') }}</th></tr></thead><tbody>
  @forelse($items as $row)
  <tr><td>{{ $row->id }}</td>
  @foreach($columns as $i=>$field)
  @php $value=$row->{$field['name']}??null; $label=\App\Support\Crm::displayValue($field,$value,$labels); @endphp
  <td class="{{ $i===0?'primary-cell':'' }}">
  @if($i===0)<a href="{{ route('crm.resource.show',[$resource,$row->id]) }}">{{ \Illuminate\Support\Str::limit($label,56) }}</a>
  @elseif($field['type']==='select')<span class="badge {{ in_array($value,['paid','active','completed','done','won','approved','resolved','present'])?'ok':'' }}">{{ ucfirst(str_replace('_',' ',$label)) }}</span>
  @elseif($field['type']==='relation' && $value && $field['ref']!=='users' && auth()->user()->canResource($field['ref'],'view'))<a href="{{ route('crm.resource.show',[$field['ref'],$value]) }}">{{ \Illuminate\Support\Str::limit($label,55) }}</a>
  @else {{ \Illuminate\Support\Str::limit($label,80) }} @endif
  </td>
  @endforeach
  <td><div class="header-actions">@if($resource==='properties' && auth()->user()->canResource('units','view'))<a class="btn tiny" href="{{ route('crm.property.overview',$row->id) }}">{{ $t('360 View','ملف العقار') }}</a>@endif<a class="btn tiny" href="{{ route('crm.resource.show',[$resource,$row->id]) }}">{{ $t('View','عرض') }}</a>@if($canEdit && empty($spec['locked']))<a class="btn tiny" href="{{ route('crm.resource.edit',[$resource,$row->id]) }}">{{ $t('Edit','تعديل') }}</a>@endif</div></td></tr>
  @empty<tr><td colspan="{{ count($columns)+2 }}" class="empty"><strong>{{ $t('No matching records','لا توجد سجلات مطابقة') }}</strong>{{ $t('Change the filters or add a new record.','غيّر الفلاتر أو أضف سجلًا جديدًا.') }}</td></tr>@endforelse
  </tbody></table></div>
  @if($items->hasPages())<div class="pagination">@if($items->onFirstPage())<span>‹</span>@else<a href="{{ $items->previousPageUrl() }}">‹</a>@endif <span class="on">{{ $items->currentPage() }} / {{ $items->lastPage() }}</span>@if($items->hasMorePages())<a href="{{ $items->nextPageUrl() }}">›</a>@else<span>›</span>@endif</div>@endif
</div>
@if(!empty($spec['locked']))<p class="notice wide-spaced">{{ $t('Posted financial records cannot be edited or deleted. Corrections require controlled accounting entries.','السجلات المالية المعتمدة غير قابلة للتعديل أو الحذف؛ التصحيح يتم بقيود محاسبية موثقة.') }}</p>@endif
@endsection
