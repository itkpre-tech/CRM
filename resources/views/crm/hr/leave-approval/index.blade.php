@extends('crm.layout')
@section('title', \App\Support\Crm::t('Leave Request Approval', 'اعتماد طلبات الإجازة'))
@section('content')
@php
    $t = \App\Support\Crm::t(...);
    $leaveLabel = \App\Support\HrCatalog::leaveRequestLabel(...);
    $indexUrl = route('crm.hr.leave-approval.index');
    $canViewEmployees = auth()->user()->canResource('employees', 'view');
    $canSeePhotos = $canViewEmployees && auth()->user()->canPermission('hr.employee_files_view');
@endphp
<link rel="stylesheet" href="{{ asset('assets/css/attendance-management.css') }}?v=8">
<link rel="stylesheet" href="{{ asset('assets/css/employee-report-picker.css') }}?v=7">
<link rel="stylesheet" href="{{ asset('assets/css/leave-requests.css') }}?v=6">
<script src="{{ asset('assets/js/leave-approval.js') }}?v=1" defer></script>

<div class="employee-directory leave-request-list">
    <header class="employee-heading">
        <div class="employee-heading-title">
            <svg class="kp-ui-icon employee-heading-icon" aria-hidden="true"><use href="#kp-ico-file"/></svg>
            <h1>@yield('title')</h1>
        </div>
        @if($canViewEmployees)
            <a class="btn employee-action" href="{{ route('crm.hr.reports.leave-summary') }}">{{ $t('Leave Summary', 'ملخص الإجازات') }}</a>
        @endif
    </header>

    <form action="{{ $indexUrl }}" method="get" class="employee-filters leave-approval-filters" role="search">
        <label class="leave-request-filter">
            <span>{{ $t('Search', 'بحث') }}</span>
            <input name="q" type="search" maxlength="100" value="{{ $search }}" placeholder="{{ $t('Employee, code or reason', 'الموظف أو الرمز أو السبب') }}">
        </label>
        <label class="leave-request-filter">
            <span>{{ $t('Status', 'الحالة') }}</span>
            <select name="state">
                <option value="all" @selected($state === 'all')>{{ $t('All statuses', 'جميع الحالات') }}</option>
                @foreach($statuses as $status)
                    <option value="{{ $status }}" @selected($state === $status)>{{ $leaveLabel($status) }}</option>
                @endforeach
            </select>
        </label>
        <div class="employee-filter-actions">
            <button class="btn employee-action" type="submit">{{ $t('Apply', 'تطبيق') }}</button>
            <a class="btn employee-action" href="{{ $indexUrl }}">{{ $t('Reset', 'مسح') }}</a>
        </div>
    </form>

    <div class="employee-table-card">
        <div class="employee-table-scroll" tabindex="0" aria-label="@yield('title')">
            <table class="employee-table leave-request-table">
                <thead><tr>
                    <th scope="col">{{ $t('Staff ID', 'الرقم الوظيفي') }}</th>
                    <th scope="col">{{ $t('Employee', 'الموظف') }}</th>
                    <th scope="col">{{ $t('Leave Type', 'نوع الإجازة') }}</th>
                    <th scope="col">{{ $t('Leave Dates', 'تواريخ الإجازة') }}</th>
                    <th scope="col">{{ $t('Status', 'الحالة') }}</th>
                    <th scope="col">{{ $t('Reason', 'السبب') }}</th>
                    @include('crm.hr.reports.leave-review-headings')
                    <th scope="col">{{ $t('Actions', 'الإجراءات') }}</th>
                </tr></thead>
                <tbody>
                    @forelse($items as $leave)
                        @php
                            $person = $profiles->get($leave->employee_id);
                            $dialogId = 'leave-approval-dialog-'.$leave->id;
                            $canAct = $canReview && \App\Support\LeaveRequestReview::actions($leave);
                        @endphp
                        <tr class="employee-row">
                            <td class="employee-code"><bdi>{{ $person->employee_code ?? '—' }}</bdi></td>
                            <td>
                                @if($person)
                                    @include('crm.hr.employees.person-cell', ['personUrl' => $canViewEmployees && !$person->deleted_at ? route('crm.resource.show', ['employees', $person->id]) : null])
                                @else
                                    —
                                @endif
                            </td>
                            <td>{{ $leaveLabel($leave->leave_type) }}</td>
                            <td>
                                <bdi>{{ \App\Support\Crm::date($leave->start_date ?? '—') }} – {{ \App\Support\Crm::date($leave->end_date ?? '—') }}</bdi>
                            </td>
                            <td>@include('crm.hr.reports.leave-request-status', ['status' => $leave->status])</td>
                            <td dir="auto">{{ filled($leave->reason) ? \Illuminate\Support\Str::limit($leave->reason, 100) : '—' }}</td>
                            @include('crm.hr.reports.leave-review-cells', ['reviewedLeave' => $leave])
                            <td class="leave-request-row-actions">
                                <button class="btn tiny" type="button" command="show-modal" commandfor="{{ $dialogId }}" aria-haspopup="dialog" aria-controls="{{ $dialogId }}">
                                    {{ $canAct ? $t('Review', 'مراجعة') : $t('View', 'عرض') }}
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="employee-empty">{{ $t('No leave requests match your filters.', 'لا توجد طلبات إجازة تطابق الفلاتر.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="employee-table-footer">
            <span>{{ $t('Requests shown', 'الطلبات المعروضة') }} {{ $items->firstItem() ?? 0 }}–{{ $items->lastItem() ?? 0 }} / {{ $items->total() }}</span>
            @if($items->hasPages())
                <nav class="leave-request-pagination" aria-label="{{ $t('Leave request pages', 'صفحات طلبات الإجازة') }}">
                    @if($items->previousPageUrl())<a class="btn tiny" href="{{ $items->previousPageUrl() }}" rel="prev">{{ $t('Previous', 'السابق') }}</a>@endif
                    @if($items->nextPageUrl())<a class="btn tiny" href="{{ $items->nextPageUrl() }}" rel="next">{{ $t('Next', 'التالي') }}</a>@endif
                </nav>
            @endif
        </div>
    </div>
</div>

@foreach($dialogs as $leave)
    @include('crm.hr.leave-approval.dialog', ['person' => $profiles->get($leave->employee_id)])
@endforeach
@endsection
