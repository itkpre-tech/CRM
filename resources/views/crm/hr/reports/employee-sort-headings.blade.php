@foreach(['employee_code' => $t('Staff ID', 'الرقم الوظيفي'), 'name' => $t('Employee', 'الموظف')] as $column => $label)
    <th scope="col" @if($sort === $column) aria-sort="{{ $direction === 'asc' ? 'ascending' : 'descending' }}" @endif>
        <a class="employee-sort" href="{{ $sortUrl($column) }}">
            {{ $label }}
            <svg class="kp-ui-icon" viewBox="0 0 16 16" aria-hidden="true"><path class="employee-sort-up" d="m4 6 4-4 4 4"/><path class="employee-sort-down" d="m4 10 4 4 4-4"/></svg>
        </a>
    </th>
@endforeach
