@extends('crm.layout')
@section('title',\App\Support\Crm::t('Daily Operations Center','مركز العمليات اليومية'))
@section('content')
@php $t=fn($en,$ar)=>\App\Support\Crm::t($en,$ar); @endphp
@php $focusMap=['occupancy'=>'leased','vacancy'=>'available','renewals'=>'renewals','overdue'=>'overdue','receivables'=>'receivables','complaints'=>'urgent','maintenance'=>'pending','followups'=>'followups','tasks'=>'due']; @endphp
<div class="page-header operations-heading">
  <div>
    <p class="eyebrow">KINGS PALACE / LIVE OPERATIONS</p>
    <h1>{{ $t('Daily Operations Center','مركز العمليات اليومية') }}</h1>
    <p class="subtext">{{ $t('A read-only view of the actions that need attention across authorized departments.','عرض مباشر للمهام التي تحتاج إلى متابعة في الأقسام المسموح بها لحسابك.') }}</p>
  </div>
  <div class="header-actions"><a class="btn" href="{{ route('crm.dashboard') }}">{{ $t('Dashboard','لوحة القيادة') }}</a><a class="btn primary" href="{{ route('crm.reports') }}">{{ $t('Department reports','تقارير الأقسام') }}</a></div>
</div>
<div class="operations-notice"><span class="operations-pulse" aria-hidden="true"></span><span>{{ $t('Updated when you open or refresh this page. All figures reflect current CRM records, not external services.','تُحدّث المؤشرات عند فتح الصفحة أو إعادة تحميلها، وتعتمد على سجلات النظام الحالية دون مصادر خارجية.') }}</span><span class="ops-timestamp">{{ now()->format('d-m-Y · H:i') }}</span></div>
@if(count($cards))
<section aria-label="{{ $t('Operational indicators','المؤشرات التشغيلية') }}" class="ops-metric-grid">
  @foreach($cards as $card)
  <a class="ops-metric" href="{{ route('crm.resource.index',['resource'=>$card['resource'],'focus'=>$focusMap[$card['key']]??'']) }}">
    <span class="ops-metric-header"><span>{{ $t($card['en'],$card['ar']) }}</span><span aria-hidden="true">↗</span></span>
    <strong>{{ $card['value'] }}</strong>
    <small>{{ $t($card['noteEn'],$card['noteAr']) }}</small>
  </a>
  @endforeach
</section>
@else
<div class="card ops-empty">{{ $t('No operational modules are assigned to this account.','لا توجد أقسام تشغيلية محددة لحسابك.') }}</div>
@endif
<div class="ops-section-title"><div><p class="eyebrow">TODAY'S ACTION QUEUES</p><h2>{{ $t('Items requiring follow-up','السجلات التي تحتاج إلى متابعة') }}</h2></div><small>{{ $t('Each queue shows up to 8 records · Open records for details','تعرض كل مجموعة حتى 8 سجلات · افتح السجل للاطلاع على التفاصيل') }}</small></div>
<div class="ops-queue-grid">
@forelse($queues as $queue)
<section class="card ops-queue">
  <div class="card-head"><div><h2>{{ $t($queue['en'],$queue['ar']) }}</h2><small>{{ $t('Prioritized from company records','مرتبة حسب سجلات الشركة') }}</small></div><a class="ops-view-all" href="{{ route('crm.resource.index',['resource'=>$queue['resource'],'focus'=>['leases'=>'expiries','installments'=>'overdue','complaints'=>'open','work_orders'=>'pending','leads'=>'followups','tasks'=>'due'][$queue['key']]??'']) }}">{{ $t('View all','عرض الكل') }} ↗</a></div>
  <div class="ops-queue-list">
  @forelse($queue['rows'] as $row)
  @php $label=(string)($row->{$queue['label']}??('#'.$row->id)); $detail=(string)($row->{$queue['sub']}??''); @endphp
  <a href="{{ route('crm.resource.show',[$queue['resource'],$row->id]) }}" class="ops-queue-item">
    <span class="ops-queue-item-main"><strong>{{ \Illuminate\Support\Str::limit($label,64) }}</strong><small>#{{ $row->id }} · {{ str_replace('_',' ', $detail) }}</small></span>
    <span aria-hidden="true">↗</span>
  </a>
  @empty
  <div class="ops-clean-state"><span aria-hidden="true">✓</span><p>{{ $t('No outstanding items in this queue','لا توجد عناصر معلقة في هذه المجموعة') }}</p></div>
  @endforelse
  </div>
</section>
@empty
<div class="card ops-empty">{{ $t('No accessible action queues','لا توجد مجموعات متابعة متاحة') }}</div>
@endforelse
</div>
<div class="ops-footnote">{{ $t('Outstanding invoices and overdue instalments represent different ledgers and must not be added together without reconciliation. Counts are operational indicators, not an audited financial statement.','الفواتير غير المحصلة والأقساط المتأخرة يمثلان سجلّين مختلفين؛ لا يجوز جمعهما دون تسوية محاسبية. هذه مؤشرات تشغيلية وليست قوائم مالية مدققة.') }}</div>
@endsection
