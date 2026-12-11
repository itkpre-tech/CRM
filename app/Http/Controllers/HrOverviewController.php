<?php

namespace App\Http\Controllers;

use App\Services\EmployeeFiles;
use App\Support\Crm;
use App\Support\HrCatalog;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class HrOverviewController extends Controller
{
    private const DOCUMENTS = [
        'emirates_id_expiry' => ['Emirates ID', 'الهوية الإماراتية'],
        'passport_expiry' => ['Passport', 'جواز السفر'],
        'visa_expiry' => ['Residency visa', 'تأشيرة الإقامة'],
        'labor_card_expiry' => ['Work permit', 'تصريح العمل'],
        'contract_end' => ['Employment contract', 'عقد العمل'],
    ];

    public function index(Request $request)
    {
        $user = $request->user();
        abort_unless($user->canResource('employees', 'view'), 403);
        $statuses = HrCatalog::employeeStatusLabels() + ['all' => Crm::t('All', 'الكل')];
        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', Rule::when($request->filled('from'), 'after_or_equal:from')],
            'department' => ['nullable', 'string', 'max:255'],
            'employment_status' => ['nullable', Rule::in(array_keys($statuses))],
            'employee_id' => ['nullable', 'integer', 'min:1'],
            'sort' => ['nullable', Rule::in(['employee_code', 'name'])],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
        ]);
        $today = today();
        $from = $filters['from'] ?? null;
        $to = $request->hasAny(['from', 'to']) ? ($filters['to'] ?? null) : $today->copy()->addDays(60)->toDateString();
        $selectedDepartment = $filters['department'] ?? '';
        $selectedStatus = $filters['employment_status'] ?? 'active';
        $sort = $filters['sort'] ?? null;
        $direction = $filters['direction'] ?? 'asc';
        $canSeePhotos = $user->canPermission('hr.employee_files_view');

        $staff = DB::table('employees')->whereNull('deleted_at');
        $employeeOptions = (clone $staff)->orderBy('name')->orderBy('id')->get(['id', 'employee_code', 'name', 'department', 'status']);
        if ($selectedStatus !== 'all') $staff->where('status', $selectedStatus);
        $departmentOptions = HrCatalog::directoryDepartmentOptions($staff, includeUnassigned: false);
        if ($selectedDepartment !== '') $staff->where('department', $selectedDepartment);
        if (isset($filters['employee_id'])) $staff->where('id', $filters['employee_id']);
        $staff->select(['id', 'name', 'employee_code', 'joining_date', 'department', ...array_keys(self::DOCUMENTS)]);
        if ($canSeePhotos) EmployeeFiles::addProfilePhotoId($staff);
        if ($sort) $staff->orderBy($sort, $direction);

        $records = collect();
        $todayDate = $today->toDateString();
        foreach ($staff->orderBy('id')->get() as $person) {
            $documents = [];
            foreach (self::DOCUMENTS as $field => $type) {
                $date = $person->{$field};
                if (!$date || ($from && $date < $from) || ($to && $date > $to)) continue;
                $documents[] = compact('person', 'type', 'date') + ['expired' => $date < $todayDate];
            }
            foreach (collect($documents)->sortBy('date') as $document) $records->push($document);
        }
        if (!$sort) $records = $records->sortBy('date');

        return view('crm.hr.overview', compact('records', 'employeeOptions', 'departmentOptions', 'filters', 'statuses',
            'selectedDepartment', 'selectedStatus', 'from', 'to', 'sort', 'direction', 'canSeePhotos'));
    }
}
