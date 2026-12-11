@extends('crm.layout')
@section('title',\App\Support\Crm::t('Property Overview','ملف العقار الشامل'))
@section('content')
@php
$t=fn($en,$ar)=>\App\Support\Crm::t($en,$ar);
$mayAddUnit=auth()->user()->canResource('units','create');
$canLease=auth()->user()->canResource('leases','create')&&auth()->user()->canResource('contacts','view')&&auth()->user()->canResource('units','view');
@endphp
<div class="page-header">
  <div>
    <p class="eyebrow">KINGS PALACE / PROPERTY 360</p>
    <h1>{{ $property->title }}</h1>
    <p class="subtext">{{ $property->reference }} · {{ $property->location }} · {{ $t('Real estate overview','ملخص إدارة العقار') }}</p>
  </div>
  <div class="header-actions">
    <a class="btn" href="{{ route('crm.pm.index') }}">{{ $t('Property Workspace','مركز العقارات') }}</a>
    <a class="btn" href="{{ route('crm.resource.show',['properties',$property->id]) }}">← {{ $t('Property record','السجل الأساسي') }}</a>
    @if($mayAddUnit)<a class="btn primary" href="{{ route('crm.pm.unit.create',$property->id) }}">＋ {{ $t('Add unit','إضافة وحدة') }}</a>@endif
  </div>
</div>
<div class="property-summary-bar">
  <div><small>{{ $t('Property type','نوع العقار') }}</small><b>{{ ucfirst(str_replace('_',' ',$property->property_type??'—')) }}</b></div>
  <div><small>{{ $t('Status','الحالة') }}</small><b>{{ ucfirst(str_replace('_',' ',$property->status??'—')) }}</b></div>
  <div><small>{{ $t('Location','الموقع') }}</small><b>{{ $property->location ?: '—' }}</b></div>
  @if($owner)<div><small>{{ $t('Owner','المالك') }}</small><a href="{{ route('crm.resource.show',['contacts',$owner->id]) }}">{{ $owner->name }} ↗</a></div>@endif
</div>
<div class="property-stat-grid">
  @foreach([['unitTotal','All units','إجمالي الوحدات'],['available','Available','متاحة'],['leased','Leased','مؤجرة'],['sold','Sold','مباعة']] as [$key,$en,$ar])
   <div class="property-stat"><small>{{ $t($en,$ar) }}</small><strong>{{ number_format($stats[$key]) }}</strong></div>
  @endforeach
</div>
<div class="property-overview-columns">
  <section class="card property-overview-card">
    <div class="card-head"><div><h2>{{ $t('Units in this property','الوحدات داخل العقار') }}</h2><small>{{ $t('Select a unit to view its leases, services and related records.','افتح الوحدة للاطلاع على عقودها والخدمات والسجلات المرتبطة.') }}</small></div><a href="{{ route('crm.resource.index',['resource'=>'units','link_field'=>'property_id','link_id'=>$property->id]) }}">{{ $t('All units','كل الوحدات') }} ↗</a></div>
    <div class="property-unit-grid">
    @forelse($units as $unit)
      <div class="property-unit pm-unit-card"><a class="pm-unit-open" href="{{ route('crm.resource.show',['units',$unit->id]) }}"><span class="property-unit-name">{{ $unit->unit_number }}</span><small>{{ str_replace('_',' ',$unit->unit_type??'') }} · {{ $unit->floor ? $t('Floor','طابق').' '.$unit->floor : '—' }}</small><em class="property-status {{ in_array($unit->availability,['available','leased','sold'])?'is-good':'' }}">{{ str_replace('_',' ',$unit->availability??'—') }}</em></a>
      @if(isset($unitLeases[$unit->id]))
       @php $occupied=$unitLeases[$unit->id]; @endphp
       <div class="pm-unit-current">
          @if($occupied['tenant']!==null)<span>{{ $t('Tenant','المستأجر') }}: <b>{{ $occupied['tenant'] }}</b></span>@endif
          <a href="{{ route('crm.resource.show',['leases',$occupied['id']]) }}">{{ $t('Contract','العقد') }} {{ $occupied['contract'] }} ↗</a>
       </div>
      @endif
      @if($canLease)<a class="btn tiny pm-assign-lease" href="{{ route('crm.pm.lease.create',$unit->id) }}">＋ {{ $t('Tenant / Lease','مستأجر / عقد') }}</a>@endif
      </div>
    @empty<div class="property-empty">{{ $t('No units added yet.','لم تتم إضافة وحدات بعد.') }}</div>@endforelse
    </div>
    @if($stats['unitTotal']>count($units))<p class="property-card-note">{{ $t('Showing the first 120 units. Select All units for the full list.','يتم عرض أول 120 وحدة. اختر كل الوحدات لعرض القائمة كاملة.') }}</p>@endif
  </section>
  <section class="property-side-list">
    @if($dueCount!==null)<div class="card property-due"><div><small>{{ $t('Overdue instalments linked to this property','أقساط متأخرة مرتبطة بهذا العقار') }}</small><strong>{{ $dueCount }}</strong></div><p>{{ $t('Count of overdue schedules, not a financial balance.','عدد الاستحقاقات المتأخرة وليس رصيدًا محاسبيًا.') }}</p></div>@endif
    @foreach($cards as $card)
      <div class="card property-activity-card">
        <div class="card-head"><div><h2>{{ $t($card['en'],$card['ar']) }}</h2><small>{{ number_format($card['count']) }} {{ $t('connected records','سجلات مرتبطة') }}</small></div><a href="{{ route('crm.resource.index',['resource'=>$card['resource']]) }}">{{ $t('Module','القسم') }} ↗</a></div>
        <div class="property-activity-rows">
        @forelse($card['rows'] as $item)
          <a href="{{ route('crm.resource.show',[$card['resource'],$item->id]) }}"><strong>{{ $item->{$card['display']} ?: '#'.$item->id }}</strong><small>{{ ucfirst(str_replace('_',' ',$item->{$card['sub']}??'—')) }}</small></a>
        @empty<span class="property-empty">{{ $t('No records for these units.','لا توجد سجلات مرتبطة بهذه الوحدات.') }}</span>@endforelse
        </div>
      </div>
    @endforeach
  </section>
</div>
<p class="property-footnote">{{ $t('This overview is built from existing CRM records and honors your assigned department access. It does not replace approved accounting reports.','يعتمد الملخص على السجلات الحالية ويحترم صلاحيات الأقسام الممنوحة لك، ولا يستبدل التقارير المحاسبية المعتمدة.') }}</p>
@endsection
