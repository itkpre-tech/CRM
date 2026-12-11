@extends('crm.layout')
@section('title', \App\Support\Crm::title($spec))
@section('content')
@php
    $t = \App\Support\Crm::t(...);
    $leaveLabel = \App\Support\HrCatalog::leaveRequestLabel(...);
    $user = auth()->user();
    $canViewEmployees = $user->canResource('employees', 'view');
    $canSeePhotos = $canViewEmployees && $user->canPermission('hr.employee_files_view');
    $indexUrl = route('crm.resource.index', $resource);
    $canEdit = $user->canResource($resource, 'edit');
    $departmentIcon = \App\Support\HrCatalog::employeeDepartmentIcon(...);
    $departmentLabel = \App\Support\HrCatalog::employeeDepartmentLabel(...);
    $sort = $filters['sort'];
    $direction = $filters['direction'];
    $sortUrl = fn ($column) => route('crm.resource.index', ['resource' => $resource, 'sort' => $column,
        'direction' => $sort === $column && $direction === 'asc' ? 'desc' : 'asc'] + \Illuminate\Support\Arr::except($listQuery, ['page']));
    $sortOptions = [
        'newest' => $t('Newest', 'الأحدث'),
        'oldest' => $t('Oldest', 'الأقدم'),
        'employee_code' => $t('Staff ID', 'الرقم الوظيفي'),
        'name' => $t('Employee', 'الموظف'),
        'date_asc' => $t('End date ↑', 'تاريخ الانتهاء تصاعديًا'),
        'date_desc' => $t('End date ↓', 'تاريخ الانتهاء تنازليًا'),
    ];
@endphp
<link rel="stylesheet" href="{{ asset('assets/css/leave-requests.css') }}?v=7">

<div class="employee-directory leave-request-list">
    <header class="employee-heading">
        <div class="employee-heading-title">
            <svg class="kp-ui-icon employee-heading-icon" aria-hidden="true"><use href="#kp-ico-calendar"/></svg>
            <h1>@yield('title')</h1>
        </div>
        <div class="employee-filter-actions no-print">
            @if($user->canResource($resource, 'export'))
                <a class="btn employee-action" href="{{ route('crm.resource.export', ['resource' => $resource] + $listQuery) }}">{{ $t('Export filtered CSV', 'تصدير النتائج بصيغة CSV') }}</a>
            @endif
            @if($canCreate)
                <button type="button" class="btn employee-action" command="show-modal" commandfor="leave-request-dialog"
                    aria-haspopup="dialog" aria-controls="leave-request-dialog">
                    <span aria-hidden="true">+</span> {{ $t('Add New', 'إضافة جديد') }}
                </button>
            @endif
        </div>
    </header>

    <form action="{{ $indexUrl }}" method="get" class="employee-filters leave-request-filters no-print" role="search">
        <input type="hidden" name="direction" value="{{ $direction }}">
        @include('crm.hr.reports.department-employee-filters', ['selectedDepartment' => $filters['department']])
        @foreach(array_intersect_key($listQuery, array_flip(['link_field', 'link_id'])) as $field => $value)
            <input type="hidden" name="{{ $field }}" value="{{ $value }}">
        @endforeach
        <label class="leave-request-filter">
            <span>{{ $t('Search', 'بحث') }}</span>
            <input type="search" name="q" maxlength="100" placeholder="{{ $t('Search leave reasons…', 'ابحث في أسباب الإجازة…') }}" value="{{ $search }}">
        </label>
        <label class="leave-request-filter">
            <span>{{ $t('End date from', 'تاريخ الانتهاء من') }}</span>
            <input type="date" name="from" value="{{ $filters['from'] }}">
        </label>
        <label class="leave-request-filter">
            <span>{{ $t('End date to', 'تاريخ الانتهاء إلى') }}</span>
            <input type="date" name="to" value="{{ $filters['to'] }}">
        </label>
        <label class="leave-request-filter">
            <span>{{ $t('Status', 'الحالة') }}</span>
            <select name="state">
                <option value="">{{ $t('All statuses', 'جميع الحالات') }}</option>
                @foreach($filters['meta']['state']['options'] as $status)
                    <option value="{{ $status }}" @selected($filters['state'] === $status)>{{ $leaveLabel($status) }}</option>
                @endforeach
            </select>
        </label>
        <label class="leave-request-filter">
            <span>{{ $t('Order', 'الترتيب') }}</span>
            <select name="sort">
                @foreach($sortOptions as $value => $label)
                    <option value="{{ $value }}" @selected($filters['sort'] === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <div class="employee-filter-actions">
            <button type="submit" class="btn employee-action">{{ $t('Apply filters', 'تطبيق الفلاتر') }}</button>
            <a class="btn employee-action" href="{{ $indexUrl }}">{{ $t('Reset', 'مسح') }}</a>
        </div>
    </form>

    <div class="employee-table-card">
        <div class="employee-table-scroll">
            <table class="employee-table leave-request-table">
                <thead><tr>
                    @include('crm.hr.reports.employee-sort-headings')
                    <th scope="col">{{ $t('Leave Type', 'نوع الإجازة') }}</th>
                    <th scope="col">{{ $t('Start Date', 'تاريخ البداية') }}</th>
                    <th scope="col">{{ $t('End Date', 'تاريخ الانتهاء') }}</th>
                    <th scope="col">{{ $t('Status', 'الحالة') }}</th>
                    <th scope="col">{{ $t('Reason', 'السبب') }}</th>
                    @include('crm.hr.reports.leave-review-headings')
                    <th scope="col" class="leave-request-row-actions no-print">{{ $t('Actions', 'الإجراءات') }}</th>
                </tr></thead>
                @forelse($groups as $key => $requests)
                    <tbody class="employee-group">
                    @include('crm.hr.employees.department-heading', [
                        'columnCount' => 10,
                        'countLabel' => $requests->count().' '.($requests->count() === 1 ? $t('Request', 'طلب') : $t('Requests', 'طلبات')),
                    ])
                    @foreach($requests as $row)
                        @php($person = $profiles->get($row->employee_id))
                        <tr class="employee-row">
                            <td class="employee-code"><bdi>{{ $person->employee_code ?? '—' }}</bdi></td>
                            <td>
                                @if($person)
                                    @include('crm.hr.employees.person-cell', ['personUrl' => $canViewEmployees && !$person->deleted_at ? route('crm.hr.reports.employee-leave-details', ['employee' => $person->id]) : route('crm.resource.show', [$resource, $row->id])])
                                @else
                                    —
                                @endif
                            </td>
                            <td>{{ $leaveLabel($row->leave_type) }}</td>
                            <td><time datetime="{{ $row->start_date }}">{{ \App\Support\Crm::date($row->start_date) }}</time></td>
                            <td><time datetime="{{ $row->end_date }}">{{ \App\Support\Crm::date($row->end_date) }}</time></td>
                            <td>@include('crm.hr.reports.leave-request-status', ['status' => $row->status])</td>
                            <td>{{ filled($row->reason) ? \Illuminate\Support\Str::limit($row->reason, 100) : '—' }}</td>
                            @include('crm.hr.reports.leave-review-cells', ['reviewedLeave' => $row])
                            <td class="leave-request-row-actions no-print">
                                <div class="employee-row-actions">
                                    <a class="btn tiny" href="{{ route('crm.resource.show', [$resource, $row->id]) }}">{{ $t('View', 'عرض') }}</a>
                                    @if($canEdit && $row->status === 'requested')
                                        <a class="btn tiny" href="{{ route('crm.resource.edit', [$resource, $row->id]) }}">{{ $t('Edit', 'تعديل') }}</a>
                                        <form method="post" action="{{ route('crm.resource.leave_requests.cancel', ['id' => $row->id] + $listQuery) }}">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit" class="btn tiny danger" data-confirm="{{ $t('Cancel this leave request?', 'هل تريد إلغاء طلب الإجازة هذا؟') }}">{{ $t('Cancel', 'إلغاء') }}</button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                @empty
                    <tbody><tr><td colspan="10" class="employee-empty">{{ $t('No leave requests match your filters.', 'لا توجد طلبات إجازة تطابق الفلاتر.') }}</td></tr></tbody>
                @endforelse
            </table>
        </div>
        @if($items->hasPages())
            <div class="employee-table-footer">
                <nav class="leave-request-pagination no-print" aria-label="{{ $t('Leave request pages', 'صفحات طلبات الإجازة') }}">
                    @if($items->previousPageUrl())<a class="btn tiny" href="{{ $items->previousPageUrl() }}" rel="prev">{{ $t('Previous', 'السابق') }}</a>@endif
                    @if($items->nextPageUrl())<a class="btn tiny" href="{{ $items->nextPageUrl() }}" rel="next">{{ $t('Next', 'التالي') }}</a>@endif
                </nav>
            </div>
        @endif
    </div>
</div>

@if($canCreate)
    <link rel="stylesheet" href="{{ asset('assets/css/attendance-management.css') }}?v=8">
    <link rel="stylesheet" href="{{ asset('assets/css/employee-report-picker.css') }}?v=7">
    <script src="{{ asset('assets/js/employee-report-picker.js') }}?v=8" defer></script>
    @include('crm.hr.reports.leave-request-dialog')
@endif
@endsection
