<?php

namespace App\Support;

use App\Models\User;
use App\Services\EmployeeFiles;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

final class EmployeeReportPicker
{
    public static function groups(User $user, bool $includeAllEmployees = false): Collection
    {
        $employees = DB::table('employees')->whereNull('deleted_at')
            ->select(['id', 'name', 'employee_code', 'department', 'joining_date', 'status']);

        if (!$includeAllEmployees) {
            $employees->whereIn('status', ['active', 'inactive'])->whereNotNull('department')
                ->whereRaw("LOWER(TRIM(department)) NOT IN (?, ?, ?)", ['', 'unassigned', '__unassigned']);
        }

        if ($user->canPermission('hr.employee_files_view')) {
            EmployeeFiles::addProfilePhotoId($employees);
        }

        HrCatalog::orderEmployeeDepartments($employees, maintenanceLast: true);

        return $employees->orderBy('employee_code')->orderBy('id')->get()->groupBy(function ($employee) {
            $department = HrCatalog::employeeDepartmentKey($employee->department);
            return in_array(strtolower(trim($department)), ['', 'unassigned', '__unassigned'], true) ? '__unassigned' : $department;
        });
    }

    public static function selectedIds(Request $request): array
    {
        $data = $request->validate(['selection' => ['required', 'string', 'json']]);

        return Validator::make(['ids' => json_decode($data['selection'], true)], [
            'ids' => ['required', 'array', 'list', 'min:1'],
            'ids.*' => ['required', 'integer', 'min:1', 'distinct'],
        ], [
            'ids.required' => Crm::t('Select at least one employee.', 'حدد موظفًا واحدًا على الأقل.'),
        ])->validate()['ids'];
    }
}
