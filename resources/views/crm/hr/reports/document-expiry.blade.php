@extends('crm.layout')
@section('title', \App\Support\Crm::t('Document Expiry Report','تقرير انتهاء وثائق الموظفين'))
@section('content')
@php $t=fn($en,$ar)=>\App\Support\Crm::t($en,$ar); @endphp
<link rel="stylesheet" href="{{ asset('assets/css/hr-v16.css') }}?v=16.1">
<div class="hr16-page">
 <div class="page-header no-print"><div><p class="eyebrow">HR / REPORTS</p><h1>{{ $t('Employee Document Expiry','انتهاء وثائق الموظفين') }}</h1><p class="subtext">{{ $t('Printable report without personal ID or passport numbers.','تقرير للطباعة دون كشف أرقام الهويات أو جوازات السفر.') }}</p></div><div class="header-actions"><a class="btn" href="{{ route('crm.hr.reports.index') }}">{{ $t('All reports','كل التقارير') }}</a><button type="button" class="btn primary" onclick="window.print()">{{ $t('Print / Save PDF','طباعة / حفظ PDF') }}</button></div></div>
 <form method="get" class="hr16-filters card no-print">
 @if(!empty($selectedEmployee))<input type="hidden" name="employee_id" value="{{ $selectedEmployee }}">@endif
 <label>{{ $t('Department','القسم') }}<select name="department"><option value="">{{ $t('All departments','كل الأقسام') }}</option>@foreach($departmentOptions as $code=>$name)<option value="{{ $code }}" @selected($selectedDepartment===$code)>{{ $t($name['en'],$name['ar']) }}</option>@endforeach</select></label>
 <label>{{ $t('Period','المدة') }}<select name="window"><option value="30" @selected($window==='30')>30 {{ $t('days','يومًا') }}</option><option value="60" @selected($window==='60')>60 {{ $t('days','يومًا') }}</option><option value="90" @selected($window==='90')>90 {{ $t('days','يومًا') }}</option><option value="all" @selected($window==='all')>{{ $t('All dates','كل التواريخ') }}</option></select></label>
 <button type="submit" class="btn primary">{{ $t('Show report','عرض التقرير') }}</button>
 </form>
 <div class="hr16-print-title"><strong>KINGS PALACE — {{ $t('Document Expiration Report','تقرير انتهاء الوثائق') }}</strong><span>{{ now()->format('d-m-Y') }} · {{ count($rows) }} {{ $t('documents','وثيقة') }}</span></div>
 <div class="hr16-table-scroll"><table class="hr16-table"><thead><tr><th>{{ $t('Employee / Code','الموظف / الرقم') }}</th><th>{{ $t('Department','القسم') }}</th><th>{{ $t('Document','الوثيقة') }}</th><th>{{ $t('Expiry date','تاريخ الانتهاء') }}</th><th>{{ $t('Days remaining','الأيام المتبقية') }}</th><th>{{ $t('Status','الحالة') }}</th></tr></thead><tbody>
 @forelse($rows as $row)<tr><td><strong>{{ $row['employee']->name }}</strong><small class="hr16-muted">{{ $row['employee']->employee_code }}</small></td><td>{{ isset($departmentOptions[$row['employee']->department]) ? $t($departmentOptions[$row['employee']->department]['en'],$departmentOptions[$row['employee']->department]['ar']) : $row['employee']->department }}</td><td>{{ $t($row['type'][0],$row['type'][1]) }}</td><td>{{ \App\Support\Crm::date($row['date']) }}</td><td>{{ $row['days'] }}</td><td><span class="hr16-status hr16-status-{{ $row['status'] }}">{{ $row['status']==='expired' ? $t('Expired','منتهية') : ($row['status']==='urgent' ? $t('Urgent','عاجلة') : $t('Upcoming','قريبة')) }}</span></td></tr>
 @empty<tr><td colspan="6">{{ $t('No matching documents found.','لا توجد وثائق ضمن الاختيار.') }}</td></tr>@endforelse
 </tbody></table></div>
 <div class="hr16-signature">{{ $t('Prepared by HR','إعداد HR') }} __________________　 {{ $t('Management review','اعتماد الإدارة') }} __________________</div>
</div>
@endsection
