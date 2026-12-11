@extends('crm.layout')
@section('title', \App\Support\Crm::t('Employee Details – Print Preview','تفاصيل الموظف – معاينة الطباعة'))
@section('content')
@php $t = \App\Support\Crm::t(...); @endphp

<link rel="stylesheet" href="{{ asset('assets/css/attendance-print.css') }}?v=2">
<link rel="stylesheet" href="{{ asset('assets/css/employee-print-brand.css') }}?v=1">
<link rel="stylesheet" href="{{ asset('assets/css/employee-report-print.css') }}?v=7">

<header class="attendance-preview-bar employee-print-toolbar">
    <h1>@yield('title')</h1>
    <div class="attendance-preview-actions">
        <button type="button" onclick="window.print()">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 8V3h12v5M6 17H3V8h18v9h-3M6 15h12v6H6zM7 11h1"/></svg>
            {{ $t('Print','طباعة') }}
        </button>
        <a href="{{ $returnUrl }}"
            aria-label="{{ $t('Back to HR Reports','العودة إلى تقارير الموارد البشرية') }}"
            title="{{ $t('Back to HR Reports','العودة إلى تقارير الموارد البشرية') }}">×</a>
    </div>
</header>

@foreach($reports as $report)
    @include('crm.hr.reports.employee-print-sheet', $report)
@endforeach
@endsection
