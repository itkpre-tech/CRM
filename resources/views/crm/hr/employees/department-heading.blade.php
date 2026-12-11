<tr class="employee-group-heading">
    <th scope="rowgroup" colspan="{{ $columnCount ?? 7 }}">
        <button class="employee-group-toggle" type="button" aria-expanded="true" data-employee-group-toggle>
            <svg class="kp-ui-icon" aria-hidden="true"><use href="#kp-ico-{{ $departmentIcon($key) }}"/></svg>
            <strong>{{ $departmentName ?? $departmentLabel($key) }}</strong><span>({{ $countLabel }})</span>
            <svg class="kp-ui-icon employee-group-chevron" aria-hidden="true"><use href="#kp-ico-chevron"/></svg>
        </button>
    </th>
</tr>
