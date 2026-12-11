@php
    $columns = [
        'employee_code' => $t('Staff ID', 'الرقم الوظيفي'),
        'name' => $t('Employee', 'الموظف'),
        'department' => $t('Department', 'القسم'),
        'job_title' => $t('Designation', 'المسمى الوظيفي'),
        'type' => $t('Alert', 'التنبيه'),
        'date' => $t('Date', 'التاريخ'),
        'days' => $t('Days remaining', 'الأيام المتبقية'),
        'status' => $t('Alert status', 'حالة التنبيه'),
    ];
    $filters = array_filter([
        'department' => $selectedDepartment,
        'status' => $selectedStatus,
        'alert_status' => $selectedAlertStatus,
        'window' => $window,
        'employee_id' => $selectedEmployee,
    ], fn ($value) => filled($value));
    $sortLink = fn ($column) => route('crm.hr.reports.alerts', $filters + ['sort' => $column, 'direction' => $sort === $column && $direction === 'asc' ? 'desc' : 'asc']);
    $departmentIcon = \App\Support\HrCatalog::employeeDepartmentIcon(...);
@endphp
<div class="employee-table-card">
    <div class="employee-table-scroll" tabindex="0" aria-label="{{ $t('HR alerts table', 'جدول تنبيهات الموارد البشرية') }}">
        <table class="employee-table hr-alerts-table">
            <thead>
                <tr>
                    @foreach($columns as $column => $label)
                        <th scope="col" @if($column === $sort) aria-sort="{{ $direction === 'asc' ? 'ascending' : 'descending' }}" @endif>
                            <a class="employee-sort" href="{{ $sortLink($column) }}" @if($column === $sort) aria-current="true" @endif>
                                {{ $label }}
                                <svg class="kp-ui-icon" viewBox="0 0 16 16" aria-hidden="true">
                                    <path class="employee-sort-up" d="m4 6 4-4 4 4"/>
                                    <path class="employee-sort-down" d="m4 10 4 4 4-4"/>
                                </svg>
                            </a>
                        </th>
                    @endforeach
                </tr>
            </thead>
            @forelse($groups as $key => $rows)
                <tbody class="employee-group">
                    @include('crm.hr.employees.department-heading', [
                        'departmentName' => $key,
                        'columnCount' => count($columns),
                        'countLabel' => $rows->count().' '.($rows->count() === 1 ? $t('Alert', 'تنبيه') : $t('Alerts', 'تنبيهات')),
                    ])
                    @foreach($rows as $row)
                        @php
                            $person = $row['employee'];
                        @endphp
                        <tr class="employee-row">
                            <td class="employee-code"><bdi>{{ $person->employee_code }}</bdi></td>
                            <td>@include('crm.hr.employees.person-cell', [
                                'personUrl' => route('crm.resource.show', ['employees', $person->id]),
                                'photoLoading' => 'eager',
                            ])</td>
                            <td>
                                <span class="employee-department-badge">
                                    <svg class="kp-ui-icon" aria-hidden="true"><use href="#kp-ico-{{ $departmentIcon($person->department) }}"/></svg>
                                    {{ $person->department }}
                                </span>
                            </td>
                            <td>{{ $person->job_title ?: '—' }}</td>
                            <td>{{ $t(...$row['type']) }}</td>
                            <td><time datetime="{{ $row['date'] }}" dir="ltr">{{ \App\Support\Crm::date($row['date']) }}</time></td>
                            <td><bdi>{{ $row['days'] }}</bdi></td>
                            <td><span class="employee-status hr-alert-status-{{ $row['status'] }}"><i aria-hidden="true"></i>{{ $statusLabels[$row['status']] }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            @empty
                <tbody><tr><td colspan="{{ count($columns) }}" class="employee-empty">{{ $t('No matching HR alerts found.', 'لا توجد تنبيهات ضمن الاختيار.') }}</td></tr></tbody>
            @endforelse
        </table>
    </div>
</div>
