@extends('crm.layout')
@section('title', \App\Support\Crm::t('Attendance Management','إدارة الحضور'))
@section('content')
@php
    $t = \App\Support\Crm::t(...);
    $departmentLabel = \App\Support\HrCatalog::employeeDepartmentLabel(...);
    $departmentIcon = \App\Support\HrCatalog::employeeDepartmentIcon(...);
    $today = today()->toImmutable();
    $day = $date->toDateString();
    $tableFilters = ['date' => $day, 'department' => $department, 'q' => $search];
    $sortLink = fn ($column) => route('crm.hr.attendance.index', $tableFilters + ['sort' => $column, 'direction' => $sort === $column && $direction === 'asc' ? 'desc' : 'asc']);
    $sortState = fn ($column) => $sort === $column ? ($direction === 'asc' ? 'ascending' : 'descending') : 'none';
    $oldSelection = old('selection');
    $checked = is_string($oldSelection) ? json_decode($oldSelection, true) : [];
    $checked = is_array($checked) ? $checked : [];
    $printErrors = array_filter($errors->getBag('default')->getMessages(), fn ($key) => in_array($key, ['date_from', 'date_to', 'sort', 'direction']) || str_starts_with($key, 'selection'), ARRAY_FILTER_USE_KEY);
    $printDate = fn ($field) => $printErrors && is_string($value = old($field)) ? $value : $day;
    $canUpdate = auth()->user()->canResource('attendance', 'create') || auth()->user()->canResource('attendance', 'edit');
@endphp
<link rel="stylesheet" href="{{ asset('assets/css/attendance-management.css') }}?v=8">
<div class="employee-directory attendance-management" id="attendance-management">
    <div class="employee-heading">
        <div class="employee-heading-title">
            <svg class="kp-ui-icon employee-heading-icon" aria-hidden="true"><use href="#kp-ico-users"/></svg>
            <h1>@yield('title')</h1>
        </div>
    </div>
    @if($result = session('attendance_edit_result'))
        <div class="alert {{ $result['skipped'] ? '' : 'good' }}" role="status">
            {{ $result['created'] || $result['updated'] ? $t('Attendance saved.', 'تم حفظ الحضور.') : $t('No attendance changes saved.', 'لم تُحفظ أي تغييرات في الحضور.') }}
            {{ $t('Updated', 'تم التحديث') }} {{ $result['updated'] }} ·
            {{ $t('Created', 'تم الإنشاء') }} {{ $result['created'] }} ·
            {{ $t('Skipped', 'تم التخطي') }} {{ $result['skipped'] }}
        </div>
    @endif

    <form class="employee-filters attendance-filters no-print" action="{{ route('crm.hr.attendance.index') }}" method="get">
        <input type="hidden" name="sort" value="{{ $sort }}">
        <input type="hidden" name="direction" value="{{ $direction }}">
        <div class="employee-search">
            <button type="submit" class="employee-search-icon" aria-label="{{ $t('Search', 'بحث') }}"><svg class="kp-ui-icon" aria-hidden="true"><use href="#kp-ico-search"/></svg></button>
            <input type="search" name="q" value="{{ $search }}" maxlength="255" placeholder="{{ $t('Search by Name', 'البحث بالاسم') }}" aria-label="{{ $t('Search by Name', 'البحث بالاسم') }}">
        </div>
        <select name="department" aria-label="{{ $t('Department', 'القسم') }}" data-attendance-filter>
            <option value="">{{ $t('All Departments', 'جميع الأقسام') }}</option>
            @foreach($departments as $key)
                <option value="{{ $key }}" @selected($department === $key)>{{ $departmentLabel($key) }}</option>
            @endforeach
        </select>
        <input type="date" name="date" value="{{ $day }}" min="2000-01-01" max="2100-12-31" aria-label="{{ $t('Date', 'التاريخ') }}" required data-attendance-filter>
        <div class="employee-filter-actions">
            @if(auth()->user()->canPermission('hr.attendance_import'))
                <a class="btn employee-action" href="{{ route('crm.hr.attendance.import') }}">
                    <svg class="kp-ui-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 16V3m-5 5 5-5 5 5M4 15v5h16v-5"/></svg>
                    {{ $t('Upload Attendance', 'رفع الحضور') }}
                </a>
            @endif
            <button type="button" class="btn employee-action" id="attendance-view-print" aria-haspopup="dialog" aria-controls="attendance-print-dialog" disabled>
                <svg class="kp-ui-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 8V3h12v5M6 17H3V8h18v9h-3M6 15h12v6H6zM7 11h1"/></svg>
                {{ $t('View/Print Attendance', 'عرض وطباعة الحضور') }}
            </button>
            <a class="btn employee-action" href="{{ route('crm.hr.workflow', ['page' => 'approvals', 'kind' => 'short', 'month' => $date->format('Y-m')]) }}">
                <svg class="kp-ui-icon" aria-hidden="true"><use href="#kp-ico-shield"/></svg>
                {{ $t('Short Visit CM Approval', 'اعتماد الزيارة القصيرة') }}
            </a>
            @if($canUpdate)
                <button type="button" class="btn employee-action" data-attendance-edit="single" aria-controls="attendance-edit-dialog" aria-haspopup="dialog" disabled>
                    <svg class="kp-ui-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 16v4h4L20 8l-4-4L4 16Zm10-10 4 4"/></svg>
                    {{ $t('Single Edit', 'تعديل فردي') }}
                </button>
                <button type="button" class="btn employee-action" data-attendance-edit="bulk" aria-controls="attendance-edit-dialog" aria-haspopup="dialog" disabled>
                    <svg class="kp-ui-icon" aria-hidden="true"><use href="#kp-ico-rows"/></svg>
                    {{ $t('Bulk Edit', 'تعديل جماعي') }}
                </button>
            @endif
        </div>
    </form>

    <div class="attendance-table-heading">
        <h2><svg class="kp-ui-icon" aria-hidden="true"><use href="#kp-ico-calendar"/></svg>
            {{ $t('Attendance', 'الحضور') }} · {{ $date->format('d-m-Y') }}
        </h2>
        <span>{{ $employees->count() }} {{ $t('Employees', 'موظف') }}</span>
    </div>

    <div class="employee-table-card">
        <div class="employee-table-scroll">
            <table class="employee-table attendance-table" aria-label="{{ $t('Daily Attendance', 'الحضور اليومي') }}">
                <colgroup>
                    <col class="attendance-select-column">
                    <col class="attendance-code-column">
                    <col class="attendance-name-column">
                    <col class="attendance-department-column">
                    <col>
                    <col class="attendance-time-column" span="2">
                </colgroup>
                <thead><tr>
                    <th scope="col"><input type="checkbox" id="attendance-select-all" aria-label="{{ $t('Select all listed employees', 'تحديد جميع الموظفين المعروضين') }}" @disabled($employees->isEmpty())></th>
                    @foreach(['employee_code' => $t('Staff ID', 'الرقم الوظيفي'), 'name' => $t('Employee', 'الموظف'), 'department' => $t('Department', 'القسم')] as $column => $label)
                        <th scope="col" aria-sort="{{ $sortState($column) }}">
                            <a class="employee-sort" href="{{ $sortLink($column) }}">
                                {{ $label }}
                                <svg class="kp-ui-icon" viewBox="0 0 16 16" aria-hidden="true">
                                    <path class="employee-sort-up" d="m4 6 4-4 4 4"/>
                                    <path class="employee-sort-down" d="m4 10 4 4 4-4"/>
                                </svg>
                            </a>
                        </th>
                    @endforeach
                    <th scope="col">{{ $t('Designation', 'المسمى الوظيفي') }}</th>
                    <th scope="col">{{ $t('Time In', 'وقت الدخول') }}</th>
                    <th scope="col">{{ $t('Time Out', 'وقت الخروج') }}</th>
                </tr></thead>
                @forelse($groups as $key => $rows)
                    <tbody class="employee-group">
                        @include('crm.hr.employees.department-heading', ['countLabel' => $rows->count()])
                        @foreach($rows as $row)
                            @php $employee = $row['employee']; $cell = $row['days'][0]; @endphp
                            <tr class="employee-row">
                                <td><input type="checkbox" value="{{ $employee->id }}" data-attendance-employee aria-label="{{ $employee->name }}" @checked(in_array($employee->id, $checked))></td>
                                <td><span class="employee-code">{{ $employee->employee_code }}</span></td>
                                <td>@include('crm.hr.employees.person-cell', ['person' => $employee, 'personUrl' => route('crm.hr.attendance.employee-month', ['employee' => $employee->id] + $tableFilters + compact('sort', 'direction'))])</td>
                                <td><span class="employee-department-badge"><svg class="kp-ui-icon" aria-hidden="true"><use href="#kp-ico-{{ $departmentIcon($key) }}"/></svg>{{ $departmentLabel($key) }}</span></td>
                                <td>{{ $employee->job_title ?: '—' }}</td>
                                @foreach(['in', 'out'] as $punch)
                                    <td>@include('crm.hr.attendance-punch', ['cell' => $cell, 'punch' => $punch, 'compact' => false])</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                @empty
                    <tbody><tr><td class="attendance-empty" colspan="7">{{ $t('No employees match these filters.', 'لا يوجد موظفون مطابقون للتصفية.') }}</td></tr></tbody>
                @endforelse
            </table>
        </div>
    </div>

    <dialog id="attendance-print-dialog" class="attendance-print-dialog" aria-labelledby="attendance-print-title" closedby="none" @if($printErrors) data-reopen @endif>
        <form method="post" action="{{ route('crm.hr.attendance.print.prepare') }}" id="attendance-print-form">
            @csrf
            <input type="hidden" name="selection" value="[]">
            <input type="hidden" name="date" value="{{ $day }}">
            <input type="hidden" name="department" value="{{ $department }}">
            <input type="hidden" name="q" value="{{ $search }}">
            <input type="hidden" name="table_sort" value="{{ $sort }}">
            <input type="hidden" name="table_direction" value="{{ $direction }}">
            <h2 id="attendance-print-title">{{ $t('View/Print Attendance', 'عرض وطباعة الحضور') }}</h2>
            @if($printErrors)
                <ul class="attendance-form-errors" role="alert">
                    @foreach($printErrors as $messages)
                        @foreach($messages as $message)<li>{{ $message }}</li>@endforeach
                    @endforeach
                </ul>
            @endif
            @include('crm.hr.attendance-date-ranges')
            <div class="attendance-print-fields">
                <label for="attendance-date-from">{{ $t('Start date', 'تاريخ البدء') }}</label>
                <input type="date" name="date_from" id="attendance-date-from" value="{{ $printDate('date_from') }}" min="2000-01-01" max="2100-12-31" required autofocus>
                <label for="attendance-date-to">{{ $t('End date', 'تاريخ الانتهاء') }}</label>
                <input type="date" name="date_to" id="attendance-date-to" value="{{ $printDate('date_to') }}" min="2000-01-01" max="2100-12-31" required>
                <label for="attendance-sort">{{ $t('Sort according to', 'الترتيب حسب') }}</label>
                <select name="sort" id="attendance-sort">
                    <option value="">{{ $t('Default', 'الافتراضي') }}</option>
                    <option value="employee_code" @selected(old('sort') === 'employee_code')>{{ $t('Staff ID', 'الرقم الوظيفي') }}</option>
                    <option value="name" @selected(old('sort') === 'name')>{{ $t('Employee Name', 'اسم الموظف') }}</option>
                    <option value="job_title" @selected(old('sort') === 'job_title')>{{ $t('Designation', 'المسمى الوظيفي') }}</option>
                </select>
                <label for="attendance-direction">{{ $t('Sort order', 'اتجاه الترتيب') }}</label>
                <select name="direction" id="attendance-direction">
                    <option value="">{{ $t('Default', 'الافتراضي') }}</option>
                    <option value="asc" @selected(old('direction') === 'asc')>{{ $t('Ascending', 'تصاعدي') }}</option>
                    <option value="desc" @selected(old('direction') === 'desc')>{{ $t('Descending', 'تنازلي') }}</option>
                </select>
            </div>
            <div class="attendance-print-actions">
                <button class="btn employee-action" type="submit">{{ $t('Show / Print', 'عرض وطباعة') }}</button>
                <button class="btn employee-action" id="attendance-print-close" type="button">{{ $t('Close', 'إغلاق') }}</button>
            </div>
        </form>
    </dialog>
    @if($canUpdate)
        @include('crm.hr.attendance-edit-dialog')
    @endif
</div>
<script src="{{ asset('assets/js/attendance-management.js') }}?v=7" defer></script>
@endsection
