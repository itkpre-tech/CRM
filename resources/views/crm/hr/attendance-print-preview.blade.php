@extends('crm.layout')
@section('title', \App\Support\Crm::t('Attendance Report – Preview', 'معاينة تقرير الحضور'))
@section('content')
@php
    $t = \App\Support\Crm::t(...);
    $departmentLabel = \App\Support\HrCatalog::employeeDepartmentLabel(...);
    $departmentIcon = \App\Support\HrCatalog::employeeDepartmentIcon(...);
    $formatDate = fn ($date) => $date->format('d-m-Y');
@endphp
<link rel="stylesheet" href="{{ asset('assets/css/attendance-management.css') }}?v=5">
<link rel="stylesheet" href="{{ asset('assets/css/attendance-print.css') }}?v=2">
    <header class="attendance-preview-bar">
        <h1>@yield('title')</h1>
        <div class="attendance-preview-actions">
            <button type="button" onclick="window.print()">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 8V3h12v5M6 17H3V8h18v9h-3M6 15h12v6H6zM7 11h1"/></svg>
                {{ $t('Print', 'طباعة') }}
            </button>
            <button type="button" onclick="window.print()" title="{{ $t('Choose Save as PDF in the print dialog', 'اختر حفظ كملف PDF في نافذة الطباعة') }}">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v13m-5-5 5 5 5-5M4 16v5h16v-5"/></svg>
                {{ $t('Export PDF', 'تصدير PDF') }}
            </button>
            <a href="{{ $returnUrl }}" aria-label="{{ $t('Close preview', 'إغلاق المعاينة') }}" title="{{ $t('Close preview', 'إغلاق المعاينة') }}">×</a>
        </div>
    </header>

    <div class="attendance-print-document">
        @foreach($sections as $section)
            @php
                $start = $section['start'];
                $end = $section['end'];
                $days = \Carbon\CarbonPeriod::create($start, $end);
            @endphp
            <section class="attendance-print-sheet">
                <div class="attendance-report-brand">
                    <img src="{{ asset('assets/images/logo.svg') }}" alt="Kings’ Palace Real Estate">
                    <address dir="ltr">
                        <strong>Kings’ Palace Real Estate, PJSC</strong><br>
                        M-13,14 Al Andalus Bldg, Abu Hail Road, Deira<br>
                        Dubai, U.A.E<br>
                        info@getkp.com · www.getkp.com
                    </address>
                </div>
                <div class="attendance-report-heading">
                    <h2>{{ $t('Attendance Report', 'تقرير الحضور') }}</h2>
                    <p>{{ $formatDate($first) }}{{ !$first->isSameDay($last) ? ' – '.$formatDate($last) : '' }}</p>
                    @if(!$start->isSameDay($first) || !$end->isSameDay($last))
                        <p>{{ $formatDate($start) }} – {{ $formatDate($end) }}</p>
                    @endif
                </div>

                @if($section['groups']->isEmpty())
                    <p>{{ $t('No selected employees are available.', 'لا يوجد موظفون محددون متاحون.') }}</p>
                @else
                    <div class="attendance-report-table-wrap">
                        <table class="attendance-report-table" aria-label="{{ $t('Attendance Report', 'تقرير الحضور') }}">
                            <thead><tr>
                                <th scope="col" class="attendance-report-id">{{ $t('Staff ID', 'الرقم الوظيفي') }}</th>
                                <th scope="col" class="attendance-report-name">{{ $t('Employee Name', 'اسم الموظف') }}</th>
                                <th scope="col" class="attendance-report-time">{{ $t('Time', 'الوقت') }}</th>
                                @foreach($days as $day)
                                    <th scope="col" title="{{ $day->format('d-m-Y') }}">{{ $day->day }}</th>
                                @endforeach
                                <th scope="col" class="attendance-report-signature">{{ $t('Signature', 'التوقيع') }}</th>
                            </tr></thead>
                            @foreach($section['groups'] as $department => $rows)
                                <tbody class="attendance-report-group">
                                    <tr><th colspan="{{ 5 + (int) $start->diffInDays($end) }}" scope="row">
                                        <span class="attendance-report-department-title">
                                            <svg class="kp-ui-icon" aria-hidden="true"><use href="#kp-ico-{{ $departmentIcon($department) }}"/></svg>
                                            {{ $departmentLabel($department) }}
                                        </span>
                                    </th></tr>
                                </tbody>
                                @foreach($rows as $row)
                                    <tbody class="attendance-report-person">
                                        <tr>
                                            <td rowspan="2">{{ $row['employee']->employee_code }}</td>
                                            <th scope="rowgroup" rowspan="2">{{ $row['employee']->name }}</th>
                                            <th scope="row">{{ $t('In', 'دخول') }}</th>
                                            @foreach($row['days'] as $cell)
                                                <td @class(['attendance-report-weekend' => $cell['weekend']])>@include('crm.hr.attendance-punch', ['punch' => 'in', 'compact' => true])</td>
                                            @endforeach
                                            <td rowspan="2"></td>
                                        </tr>
                                        <tr>
                                            <th scope="row">{{ $t('Out', 'خروج') }}</th>
                                            @foreach($row['days'] as $cell)
                                                <td @class(['attendance-report-weekend' => $cell['weekend']])>@include('crm.hr.attendance-punch', ['punch' => 'out', 'compact' => true])</td>
                                            @endforeach
                                        </tr>
                                    </tbody>
                                @endforeach
                            @endforeach
                        </table>
                    </div>
                @endif
                <div class="attendance-report-signoff">
                    <div>{{ $t('Prepared by', 'إعداد') }}</div>
                    <div>{{ $t('Reviewed by', 'مراجعة') }}</div>
                    <div>{{ $t('Approved by', 'اعتماد') }}</div>
                </div>
            </section>
        @endforeach
    </div>
@endsection
