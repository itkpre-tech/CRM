@extends('crm.layout')
@section('title',\App\Support\Crm::t('Department Intelligence','تقارير الأقسام'))
@section('content')
@php $t=fn($a,$b)=>\App\Support\Crm::t($a,$b); @endphp
<div class="page-header"><div><p class="eyebrow">KINGS PALACE / OPERATIONAL INTELLIGENCE</p><h1>{{ $t('Business Intelligence','تقارير ومؤشرات الأعمال') }}</h1><p class="subtext">{{ $t('Live counts and status distributions across departments available to your account.','إحصاءات مباشرة وتوزيعات حالات السجلات في الأقسام التي تملك صلاحية الاطلاع عليها.') }}</p></div><a class="btn" href="{{ route('crm.operations') }}">◈ {{ $t('Daily operations','العمليات اليومية') }}</a></div>
@if(count($distributions))
<div class="ops-section-title"><div><p class="eyebrow">LIVE PORTFOLIO ANALYTICS</p><h2>{{ $t('Portfolio and pipeline distribution','توزيع المحفظة والعمليات') }}</h2></div><small>{{ $t('Reflects saved CRM records · No external synchronization','وفق السجلات المحفوظة · دون مزامنة خارجية') }}</small></div>
<div class="reports-charts-grid">
@foreach($distributions as $distribution)
<section class="card report-distribution"><div class="card-head"><div><h2>{{ $t($distribution['en'],$distribution['ar']) }}</h2><small>{{ number_format($distribution['sum']) }} {{ $t('records','سجل') }}</small></div><a href="{{ route('crm.resource.index',$distribution['resource']) }}" class="ops-view-all">↗</a></div>
@if($distribution['sum']>0)
@foreach($distribution['rows'] as $row)
@php $value=(int)$row->total;$percent=round($value/$distribution['sum']*100,1); @endphp
<div class="report-progress-row"><div class="report-progress-title"><span>{{ ucfirst(str_replace('_',' ',(string)($row->label??'Unspecified'))) }}</span><strong>{{ number_format($value) }} <small>({{ $percent }}%)</small></strong></div><div class="report-progress-track"><div class="report-progress-fill" style="width:{{ $percent }}%"></div></div></div>
@endforeach
@else
<div class="ops-clean-state">{{ $t('No records to analyze yet','لا توجد بيانات للتحليل بعد') }}</div>
@endif
</section>
@endforeach
</div>
@endif
<div class="ops-section-title"><div><p class="eyebrow">ALL COMPANY DEPARTMENTS</p><h2>{{ $t('Department register','سجل أقسام الشركة') }}</h2></div></div>
<div class="grid-3">@foreach($sections as $section)<section class="section-summary"><p class="eyebrow">{{ $section['section']['icon'] }} {{ strtoupper($section['section']['key']) }}</p><h3>{{ $t($section['section']['name'],$section['section']['ar']) }}</h3>@foreach($section['rows'] as $row)@php $sp=config('crm.resources.'.$row['resource']); @endphp<div class="report-row"><a href="{{ route('crm.resource.index',$row['resource']) }}">{{ $t($sp['title'],$sp['ar']) }}</a><b>{{ number_format($row['count']) }}</b></div>@endforeach</section>@endforeach</div>
<div class="ops-footnote">{{ $t('These are operational counts. Accounting conclusions should rely on reconciled ledgers and reviewed financial statements.','هذه إحصاءات تشغيلية، أما النتائج المحاسبية فيجب اعتمادها من الدفاتر المسوّاة والقوائم المالية المراجعة.') }}</div>
@endsection
