@extends('crm.layout')
@section('title', \App\Support\Crm::t('Employee Leave Details', 'تفاصيل إجازات الموظف'))
@section('content')
@php
    $t = \App\Support\Crm::t(...);
    $leaveLabel = \App\Support\HrCatalog::leaveRequestLabel(...);
    $detailRoute = 'crm.hr.reports.employee-leave-details';
    $personRoute = ['employee' => $person->id];
    $detailsUrl = route($detailRoute, $personRoute);
    $resetUrl = route($detailRoute, $personRoute + $returnFilters).'#leave-history';
    $statusLabels = [
        'requested' => $t('Pending Requests', 'الطلبات المعلقة'),
        'approved' => $t('Approved Requests', 'الطلبات المعتمدة'),
        'rejected' => $t('Rejected Requests', 'الطلبات المرفوضة'),
        'cancelled' => $t('Cancelled Requests', 'الطلبات الملغاة'),
    ];
@endphp
<link rel="stylesheet" href="{{ asset('assets/css/employee-details.css') }}?v=9">
<link rel="stylesheet" href="{{ asset('assets/css/leave-reports.css') }}?v=10">

<article class="employee-detail-page leave-report">
    <header class="employee-heading">
        <div class="employee-heading-title">
            <svg class="kp-ui-icon employee-heading-icon no-print" aria-hidden="true"><use href="#kp-ico-calendar"/></svg>
            <h1>@yield('title')</h1>
        </div>
    </header>

    <div class="employee-detail-banner employee-leave-banner">
        @include('crm.hr.employees.detail-banner-profile', ['employee' => $person, 'photoId' => $person->photo_id ?? null])
        <nav class="employee-detail-actions no-print" aria-label="{{ $t('Leave report actions', 'إجراءات تقرير الإجازات') }}">
            <div class="employee-detail-action-row">
                <a class="btn" href="{{ $returnUrl }}">{{ $t('Back to Leave Summary', 'العودة إلى ملخص الإجازات') }}</a>
                <a class="btn" href="{{ route('crm.resource.show', ['employees', $person->id]) }}">{{ $t('Employee Details', 'تفاصيل الموظف') }}</a>
                <button type="button" class="btn" data-print-report>{{ $t('Print / Save PDF', 'طباعة / حفظ PDF') }}</button>
            </div>
        </nav>
    </div>

    <section class="employee-detail-card leave-report-section" id="leave-status-summary">
        <h2><svg class="kp-ui-icon" aria-hidden="true"><use href="#kp-ico-chart"/></svg>{{ $t('Leave Requests by Status', 'طلبات الإجازة حسب الحالة') }}</h2>
        <div class="leave-status-grid">
            @foreach($statusLabels as $status => $label)
                <section class="leave-status-column" aria-labelledby="leave-status-{{ $status }}">
                    <h3 id="leave-status-{{ $status }}">{{ $label }}</h3>
                    <dl>
                        @foreach($leaveTypes as $type)
                            <div>
                                <dt>{{ $leaveLabel($type) }}</dt>
                                <dd>{{ number_format($countsByStatus->get($status)?->get($type, 0) ?? 0) }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </section>
            @endforeach
        </div>
    </section>

    <section class="employee-detail-card leave-report-section" id="leave-history">
        <header class="leave-report-bar">
            <h2><svg class="kp-ui-icon" aria-hidden="true"><use href="#kp-ico-calendar"/></svg>{{ $t('Leave history', 'سجل الإجازات') }}</h2>
            <form class="leave-report-filters leave-history-filter no-print" method="get" action="{{ $detailsUrl }}#leave-history">
                @foreach($returnFilters as $name => $value)
                    <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                @endforeach
                <div class="leave-report-date-range" role="group" aria-label="{{ $t('Leave history date range', 'نطاق تواريخ سجل الإجازات') }}">
                    <label>
                        <span>{{ $t('From', 'من') }}</span>
                        <input type="date" name="from" value="{{ old('from', $from) }}" min="0001-01-01" max="2100-12-31" required>
                    </label>
                    <label>
                        <span>{{ $t('To', 'إلى') }}</span>
                        <input type="date" name="to" value="{{ old('to', $to) }}" min="0001-01-01" max="2100-12-31" required>
                    </label>
                </div>
                <label>
                    <span>{{ $t('Leave type', 'نوع الإجازة') }}</span>
                    <select name="history_type">
                        <option value="">{{ $t('All leave types', 'جميع أنواع الإجازات') }}</option>
                        @foreach($leaveTypes as $type)
                            <option value="{{ $type }}" @selected($historyType === $type)>{{ $leaveLabel($type) }}</option>
                        @endforeach
                    </select>
                </label>
                <div class="employee-filter-actions">
                    <button class="btn employee-action" type="submit">{{ $t('Filter history', 'تصفية السجل') }}</button>
                    <a class="btn employee-action" href="{{ $resetUrl }}">{{ $t('Reset', 'إعادة ضبط') }}</a>
                </div>
            </form>
        </header>
        <div class="employee-table-scroll" tabindex="0" aria-label="{{ $t('Leave history table', 'جدول سجل الإجازات') }}">
            <table class="employee-table leave-report-table leave-history-table">
                <thead><tr>
                    <th scope="col">{{ $t('Leave type', 'نوع الإجازة') }}</th>
                    <th scope="col">{{ $t('From', 'من') }}</th>
                    <th scope="col">{{ $t('To', 'إلى') }}</th>
                    <th scope="col">{{ $t('Days in range', 'الأيام ضمن الفترة') }}</th>
                    <th scope="col">{{ $t('Approval status', 'حالة الموافقة') }}</th>
                    @include('crm.hr.reports.leave-review-headings')
                    <th scope="col" class="no-print">{{ $t('Request', 'الطلب') }}</th>
                </tr></thead>
                <tbody>
                    @forelse($historyRows as $row)
                        <tr class="employee-row">
                            <td>{{ $leaveLabel($row->leave_type) }}</td>
                            <td><time datetime="{{ $row->start_date }}" dir="ltr">{{ \App\Support\Crm::date($row->start_date) }}</time></td>
                            <td><time datetime="{{ $row->end_date }}" dir="ltr">{{ \App\Support\Crm::date($row->end_date) }}</time></td>
                            <td>{{ $row->days }}</td>
                            <td>@include('crm.hr.reports.leave-request-status', ['status' => $row->status])</td>
                            @include('crm.hr.reports.leave-review-cells', ['reviewedLeave' => $row])
                            <td class="no-print">
                                <form method="get" action="{{ route('crm.resource.show', ['leave_requests', $row->request_id]) }}">
                                    <button type="submit" class="btn tiny" aria-label="{{ $t('View request', 'عرض الطلب') }} #{{ $row->request_id }}">{{ $t('View', 'عرض') }}</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td class="employee-empty" colspan="8">{{ $t('No leave requests match the selected range and type.', 'لا توجد طلبات إجازة تطابق الفترة والنوع المحددين.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</article>
@endsection
