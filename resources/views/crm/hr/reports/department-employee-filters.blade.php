<label class="leave-request-filter">
    <span>{{ $t('Department', 'القسم') }}</span>
    <select name="department">
        <option value="">{{ $t('All departments', 'جميع الأقسام') }}</option>
        @foreach($departmentOptions as $department)
            <option value="{{ $department }}" @selected($selectedDepartment === $department)>{{ $departmentLabel($department) }}</option>
        @endforeach
    </select>
</label>
<label class="leave-request-filter">
    <span>{{ $t('Employee', 'الموظف') }}</span>
    <select name="employee_id" data-report-employees>
        @include('crm.hr.reports.employee-filter-options', ['selectedEmployee' => $filters['employee_id'] ?? null])
    </select>
</label>
