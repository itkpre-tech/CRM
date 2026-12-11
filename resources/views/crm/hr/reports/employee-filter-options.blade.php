<option value="">{{ $t('All employees', 'جميع الموظفين') }}</option>
@foreach($employeeOptions as $option)
    @php
        $departmentKey = \App\Support\HrCatalog::employeeDepartmentKey($option->department);
        $employmentKey = empty($option->deleted_at) ? ($option->status ?? '') : '';
        $matchesFilters = (!$selectedDepartment || $selectedDepartment === $departmentKey)
            && (empty($selectedStatus) || $selectedStatus === 'all' || $selectedStatus === $employmentKey);
    @endphp
    <option value="{{ $option->id }}" data-department="{{ $departmentKey }}" data-employment-status="{{ $employmentKey }}"
        @selected((int) $selectedEmployee === (int) $option->id) @disabled(!$matchesFilters) @if(!$matchesFilters) hidden @endif>
        {{ $option->name }}{{ filled($option->employee_code) ? ' · '.$option->employee_code : '' }}
    </option>
@endforeach
