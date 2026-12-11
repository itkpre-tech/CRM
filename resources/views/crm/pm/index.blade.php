@extends('crm.layout')
@section('title',\App\Support\Crm::t('Property Management Workspace','إدارة العقارات'))
@section('content')
@php $t=fn($en,$ar)=>\App\Support\Crm::t($en,$ar);$me=auth()->user(); @endphp
<div class="page-header"><div><p class="eyebrow">KINGS PALACE · PROPERTY MANAGEMENT</p><h1>{{ $t('Property Management Workspace','مركز إدارة العقارات') }}</h1><p class="subtext">{{ $t('Manage owners, properties, units, tenants and lease agreements in one connected workflow.','إدارة الملاك والعقارات والوحدات والمستأجرين والعقود بخطوات واضحة ومترابطة.') }}</p></div>
<div class="header-actions">@if($me->canResource('properties','create')&&$me->canResource('contacts','view'))<a class="btn primary" href="{{ route('crm.pm.property.create') }}">＋ {{ $t('Add Property','إضافة عقار') }}</a>@endif</div></div>
<div class="pm-stepbar">
  <div><span>01</span><strong>{{ $t('Owner','المالك') }}</strong><small>{{ $t('Create or choose an owner','أضف أو اختر مالكًا') }}</small></div>
  <div><span>02</span><strong>{{ $t('Property','العقار') }}</strong><small>{{ $t('Connect to its owner','اربط العقار بمالكه') }}</small></div>
  <div><span>03</span><strong>{{ $t('Units','الوحدات') }}</strong><small>{{ $t('Each unit belongs to a property','كل وحدة تتبع عقارًا') }}</small></div>
  <div><span>04</span><strong>{{ $t('Tenant','المستأجر') }}</strong><small>{{ $t('New or existing tenant','مستأجر جديد أو مسجّل') }}</small></div>
  <div><span>05</span><strong>{{ $t('Lease contract','عقد الإيجار') }}</strong><small>{{ $t('Unit + tenant + term','الوحدة والمستأجر والمدة') }}</small></div>
</div>
<div class="pm-kpi-grid">
 @foreach(['properties'=>['Properties','العقارات'],'units'=>['Units','الوحدات'],'available'=>['Available units','الوحدات المتاحة'],'leases'=>['Active leases','العقود النشطة']] as $key=>$name)
  @if(array_key_exists($key,$summary))<div class="pm-kpi"><small>{{ $t($name[0],$name[1]) }}</small><strong>{{ number_format($summary[$key]) }}</strong></div>@endif
 @endforeach
</div>
<div class="pm-action-grid">
 @if($me->canResource('contacts','create'))<a class="pm-action-card" href="{{ route('crm.pm.contact.create','owner') }}"><span class="pm-icon"><svg class="kp-ui-icon" aria-hidden="true"><use href="#kp-ico-users"/></svg></span><b>{{ $t('Add Owner','إضافة مالك') }}</b><small>{{ $t('Create a new owner profile','ملف مالك جديد') }}</small></a>@endif
 @if($me->canResource('properties','create')&&$me->canResource('contacts','view'))<a class="pm-action-card" href="{{ route('crm.pm.property.create') }}"><span class="pm-icon"><svg class="kp-ui-icon" aria-hidden="true"><use href="#kp-ico-building"/></svg></span><b>{{ $t('Add Property','إضافة عقار') }}</b><small>{{ $t('Link it to an existing owner','ربطه بمالك مسجّل') }}</small></a>@endif
 @if($me->canResource('contacts','create'))<a class="pm-action-card" href="{{ route('crm.pm.contact.create','tenant') }}"><span class="pm-icon"><svg class="kp-ui-icon" aria-hidden="true"><use href="#kp-ico-home"/></svg></span><b>{{ $t('Add Tenant','إضافة مستأجر') }}</b><small>{{ $t('Create a tenant profile','إنشاء بيانات المستأجر') }}</small></a>@endif
 @if($me->canResource('leases','view'))<a class="pm-action-card" href="{{ route('crm.resource.index','leases') }}"><span class="pm-icon"><svg class="kp-ui-icon" aria-hidden="true"><use href="#kp-ico-file"/></svg></span><b>{{ $t('Lease Contracts','عقود الإيجار') }}</b><small>{{ $t('Review existing agreements','عرض العقود الحالية') }}</small></a>@endif
</div>
@if(auth()->user()->canResource('contacts','view'))
<div class="pm-directory-grid">
 @foreach(['owners'=>['Owners','الملاك'],'tenants'=>['Tenants','المستأجرون']] as $kind=>$label)
 <section class="card"><div class="card-head"><h2>{{ $t($label[0],$label[1]) }}</h2><a class="btn tiny" href="{{ route('crm.resource.index','contacts') }}">{{ $t('All contacts','كل جهات الاتصال') }}</a></div><div class="pm-directory-items">
 @forelse($directory[$kind] as $person)<a href="{{ route('crm.resource.show',['contacts',$person->id]) }}"><b>{{ $person->name }}</b><small>{{ $person->phone?:'—' }}</small></a>
 @empty<p>{{ $t('No records yet','لا توجد بيانات بعد') }}</p>@endforelse
 </div></section>
 @endforeach
</div>
@endif
<section class="card pm-property-list">
 <div class="card-head"><div><h2>{{ $t('Company Property Portfolio','محفظة عقارات الشركة') }}</h2><small>{{ $t('Select a property to manage its units and tenants','اختر عقارًا لإدارة الوحدات والمستأجرين') }}</small></div></div>
 <form method="get" class="pm-search"><label for="pm-search-q">{{ $t('Search properties','البحث عن عقار') }}</label><input id="pm-search-q" name="q" type="search" maxlength="80" value="{{ $search }}" placeholder="{{ $t('Name, reference, location','الاسم، المرجع، الموقع') }}"><button class="btn primary">{{ $t('Search','بحث') }}</button>@if($search!=='')<a class="btn" href="{{ route('crm.pm.index') }}">{{ $t('Reset','إلغاء') }}</a>@endif</form>
 <div class="pm-table-wrap"><table class="data-table"><thead><tr><th>{{ $t('Property','العقار') }}</th><th>{{ $t('Owner','المالك') }}</th><th>{{ $t('Location','الموقع') }}</th><th>{{ $t('Units','الوحدات') }}</th><th>{{ $t('Leased','مؤجرة') }}</th><th>{{ $t('Actions','الإجراءات') }}</th></tr></thead><tbody>
 @forelse($properties as $property)<tr><td><strong>{{ $property->title }}</strong><div class="pm-muted">{{ $property->reference }}</div></td><td>{{ $owners[$property->owner_contact_id]??($property->owner_contact_id?$t('Restricted','مقيّد'):'—') }}</td><td>{{ $property->location?:'—' }}</td><td>{{ $me->canResource('units','view') ? $property->units_count : '—' }}</td><td>{{ $me->canResource('units','view') ? $property->leased_count : '—' }}</td><td><div class="header-actions">@if($me->canResource('units','view'))<a class="btn tiny" href="{{ route('crm.property.overview',$property->id) }}">{{ $t('Open Property','فتح العقار') }}</a>@else<a class="btn tiny" href="{{ route('crm.resource.show',['properties',$property->id]) }}">{{ $t('View','عرض') }}</a>@endif @if($me->canResource('units','create'))<a class="btn tiny primary" href="{{ route('crm.pm.unit.create',$property->id) }}">＋ {{ $t('Unit','وحدة') }}</a>@endif</div></td></tr>
 @empty<tr><td colspan="6" class="empty">{{ $t('No properties yet. Start by adding an owner then a property.','لا توجد عقارات بعد. ابدأ بإضافة مالك ثم العقار.') }}</td></tr>@endforelse
 </tbody></table></div>
 @if($properties->hasPages())<div class="pagination"><span>{{ $properties->currentPage() }} / {{ $properties->lastPage() }}</span> @if($properties->previousPageUrl())<a href="{{ $properties->previousPageUrl() }}">‹</a>@endif @if($properties->nextPageUrl())<a href="{{ $properties->nextPageUrl() }}">›</a>@endif</div>@endif
</section>
<p class="pm-footnote">{{ $t('All entries use the existing CRM database, permissions and audit trail. A tenant is attached to a unit through the lease contract.','تستخدم جميع الخطوات قاعدة بيانات CRM الحالية وصلاحيات الموظفين وسجل العمليات. يرتبط المستأجر بالوحدة عن طريق عقد الإيجار.') }}</p>
@endsection
