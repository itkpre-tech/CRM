@extends('crm.layout')
@section('title', \App\Support\Crm::t('Short Visit Approvals', 'اعتماد الزيارات القصيرة'))
@section('content')
@php
    $t = \App\Support\Crm::t(...);
    $user = auth()->user();
    $canReview = $user->canPermission('hr.cm_approval');
    $print = request()->boolean('print');
    $url = route('crm.hr.workflow', 'approvals');
    $scope = \Illuminate\Support\Arr::only($f, ['department','employee_id','month']);
    $selectedDepartment = $f['department'] ?? '';
@endphp
<link rel="stylesheet" href="{{ asset('assets/css/attendance-management.css') }}?v=8">
<link rel="stylesheet" href="{{ asset('assets/css/employee-report-picker.css') }}?v=7">
<link rel="stylesheet" href="{{ asset('assets/css/leave-reports.css') }}?v=11">
<link rel="stylesheet" href="{{ asset('assets/css/leave-requests.css') }}?v=8">
<script src="{{ asset('assets/js/leave-approval.js') }}?v=1" defer></script>
<div class="employee-directory leave-request-list">
    <header class="employee-heading">
        <div class="employee-heading-title">
            <svg class="kp-ui-icon employee-heading-icon" aria-hidden="true"><use href="#kp-ico-file"/></svg>
            <h1>@yield('title')</h1>
        </div>
        <div class="employee-filter-actions no-print">
            @if($print)<button type="button" class="btn employee-action" data-print-report>{{ $t('Print', 'طباعة') }}</button>@endif
            @if(!empty($f['employee_id']))
                <a class="btn employee-action" href="{{ route('crm.resource.show', ['employees', $f['employee_id']]) }}">{{ $t('Employee Details', 'تفاصيل الموظف') }}</a>
            @endif
            <a class="btn employee-action" href="{{ route('crm.hr.reports.register-summary', ['register'=>'short-visits'] + $scope) }}">{{ $t('Short Visit Summary', 'ملخص الزيارات القصيرة') }}</a>
        </div>
    </header>
    <form action="{{ $url }}" method="get" class="employee-filters leave-approval-filters no-print" role="search">
        <label class="leave-request-filter">
            <span>{{ $t('Search', 'بحث') }}</span>
            <input type="search" name="q" maxlength="100" value="{{ $f['q'] ?? '' }}" placeholder="{{ $t('Employee, staff ID or note', 'الموظف أو الرقم الوظيفي أو الملاحظة') }}">
        </label>
        <label class="leave-request-filter">
            <span>{{ $t('Status', 'الحالة') }}</span>
            <select name="state">
                @foreach(['pending'=>$t('Pending','قيد المراجعة'), 'approved'=>$t('Approved','معتمد'), 'rejected'=>$t('Rejected','مرفوض'), 'all'=>$t('All statuses','جميع الحالات')] as $key=>$label)
                    <option value="{{ $key }}" @selected($state === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <div class="employee-filter-actions">
            <button class="btn employee-action">{{ $t('Apply', 'تطبيق') }}</button>
            <a class="btn employee-action" href="{{ route('crm.hr.workflow', ['page'=>'approvals','employee_id'=>$f['employee_id'] ?? null]) }}">{{ $t('Reset', 'إعادة ضبط') }}</a>
        </div>
        <details class="visit-approval-extra-filters" @if($selectedDepartment || !empty($f['employee_id'])) open @endif>
            <summary>{{ $t('More filters', 'فلاتر إضافية') }} · {{ \App\Support\Crm::date($month) }}</summary>
            <div class="leave-report-filters">
                <label>{{ $t('Month', 'الشهر') }}<input type="month" name="month" required value="{{ $month }}"></label>
                @include('crm.hr.reports.department-employee-filters', [
                    'employeeOptions'=>$employees, 'departmentOptions'=>$departments, 'departmentLabel'=>\App\Support\HrCatalog::employeeDepartmentLabel(...), 'filters'=>$f,
                ])
                <label>{{ $t('Application', 'الطلب') }}
                    <select name="kind">
                        <option value="short" selected>{{ $t('Short visit', 'زيارة قصيرة') }}</option>
                        @if($user->canResource('leave_requests','view'))<option value="leave">{{ $t('Leave', 'إجازة') }}</option>@endif
                        @if($user->canPermission('hr.financial_applications'))
                            <option value="loan">{{ $t('Loan', 'قرض') }}</option>
                            <option value="payment-plan">{{ $t('Payment plan', 'خطة سداد') }}</option>
                        @endif
                    </select>
                </label>
                <a class="btn employee-action" href="{{ route('crm.hr.workflow', ['page'=>'approvals','print'=>1] + $f) }}">{{ $t('Printable register', 'السجل القابل للطباعة') }}</a>
            </div>
        </details>
    </form>
    <div class="employee-table-card">
        <div class="employee-table-scroll" tabindex="0" aria-label="@yield('title')">
            <table class="employee-table leave-request-table">
                <thead><tr>
                    <th scope="col">{{ $t('Staff ID', 'الرقم الوظيفي') }}</th>
                    <th scope="col">{{ $t('Employee', 'الموظف') }}</th>
                    <th scope="col">{{ $t('Adjustment', 'التعديل') }}</th>
                    <th scope="col">{{ $t('Visit dates and times', 'مواعيد الزيارة') }}</th>
                    <th scope="col">{{ $t('Status', 'الحالة') }}</th>
                    <th scope="col">{{ $t('Note', 'ملاحظة') }}</th>
                    <th scope="col">{{ $t('CM Notes', 'ملاحظات المدير') }}</th>
                    @unless($print)<th scope="col" class="no-print">{{ $t('Actions', 'الإجراءات') }}</th>@endunless
                </tr></thead>
                <tbody>
                    @forelse($rows as $visit)
                        @php($person = $profiles->get($visit->employee_id))
                        <tr class="employee-row">
                            <td class="employee-code"><bdi>{{ $visit->employee_code ?: '—' }}</bdi></td>
                            <td>
                                @if($person)
                                    @include('crm.hr.employees.person-cell', ['personUrl'=>route('crm.resource.show', ['employees',$visit->employee_id])])
                                @else
                                    {{ $visit->name }}
                                @endif
                            </td>
                            <td>{{ \App\Http\Controllers\RemsHrController::TYPES[$visit->adjustment_type] ?? $visit->adjustment_type }}</td>
                            <td>@include('crm.hr.reports.short-visit-dates')</td>
                            <td>@include('crm.hr.reports.short-visit-status', ['status'=>$visit->status])</td>
                            <td dir="auto">{{ $visit->remarks }}</td>
                            <td dir="auto">{{ $visit->review_remarks ?? '—' }}</td>
                            @unless($print)
                                <td class="leave-request-row-actions no-print">
                                    <button type="button" class="btn tiny" command="show-modal" commandfor="visit-review-{{ $visit->id }}" aria-haspopup="dialog">{{ $canReview ? $t('Review','مراجعة') : $t('View','عرض') }}</button>
                                </td>
                            @endunless
                        </tr>
                    @empty
                        <tr><td colspan="{{ $print ? 7 : 8 }}" class="employee-empty">{{ $t('No short visit requests match your filters.', 'لا توجد طلبات زيارات قصيرة تطابق الفلاتر.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="employee-table-footer">
            <span>{{ $t('Requests shown', 'الطلبات المعروضة') }} {{ $rows->firstItem() ?? 0 }}–{{ $rows->lastItem() ?? 0 }} / {{ $rows->total() }}</span>
            @if($rows->hasPages()){{ $rows->links() }}@endif
        </div>
    </div>
</div>
@unless($print)
    @foreach($rows as $visit)
        @include('crm.hr.reports.short-visit-review', ['person'=>$profiles->get($visit->employee_id)])
    @endforeach
@endunless
@endsection
