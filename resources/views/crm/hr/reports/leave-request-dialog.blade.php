@php
    $formErrors = $errors->getBag('leaveRequest');
    $linkedEmployee = ($listQuery['link_field'] ?? null) === 'employee_id' ? ($listQuery['link_id'] ?? null) : null;
    $oldSelection = old('selection');
    $restoredIds = is_string($oldSelection) ? json_decode($oldSelection, true) : null;
    $requestedIds = $formErrors->any() ? (is_array($restoredIds) ? $restoredIds : [old('employee_id')]) : [$linkedEmployee];
    $pickerEmployees = $employeeGroups->flatten(1)->keyBy('id');
    $selectedIds = collect($requestedIds)
        ->map(fn ($id) => filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]))
        ->filter(fn ($id) => $id !== false && $pickerEmployees->has($id))->unique()->values()->all();
    $selectedDepartments = $employeeGroups->filter(fn ($group) => $group->contains(fn ($person) => in_array((int) $person->id, $selectedIds, true)));
    $selectedDepartment = $selectedDepartments->count() === 1 ? $selectedDepartments->keys()->first() : null;
    $selectedStatuses = collect($selectedIds)->map(fn ($id) => $pickerEmployees[$id]->status)->unique();
    $initialStatus = $selectedStatuses->isEmpty() ? 'active' : '';
    if ($selectedStatuses->count() === 1 && in_array($selectedStatuses->first(), ['active', 'inactive', 'on_leave'], true)) {
        $initialStatus = $selectedStatuses->first();
    }
@endphp
@include('crm.hr.reports.employee-picker', ['listing' => false, 'leaveRequest' => true])
