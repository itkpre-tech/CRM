<?php

namespace App\Http\Controllers;

use App\Services\EmployeeFiles;
use App\Support\Crm;
use App\Support\EmployeeProfileRecords;
use App\Support\EmployeeListingReport;
use App\Support\EmployeeReportPicker;
use App\Support\HrCatalog;
use App\Support\LeaveReport;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Read-only HR reporting. No changes to attendance, payroll, or employee records. */
class HrReportsController extends Controller
{
    private const ALERT_SORT_COLUMNS = ['employee_code', 'name', 'department', 'job_title', 'joining_date', 'type', 'date', 'days', 'status'];
    private const LEAVE_SORT_COLUMNS = ['employee_code', 'name', 'department', 'job_title', 'leave_type', 'start_date', 'end_date', 'days', 'approved_days', 'status'];
    private const LEAVE_EMPLOYMENT_STATUSES = ['active', 'inactive', 'all'];
    private const LEAVE_DATE_RULES = ['nullable', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:2100-12-31'];
    private const MAX_ATTENDANCE_ROWS_PER_PAGE = 20000;

    private function guard(Request $request, string ...$resources): void
    {
        foreach ($resources as $resource) {
            abort_unless($request->user()->canResource($resource, 'view'), 403);
        }
    }

    public function index(Request $request)
    {
        abort_unless($request->user()->canResource('employees','view') ||
            $request->user()->canResource('attendance','view') ||
            $request->user()->canResource('leave_requests','view') ||
            $request->user()->canResource('payroll','view'),403);
        $employeeGroups = collect();
        $listingGroups = collect();
        if ($request->user()->canResource('employees', 'view')) {
            $listingGroups = EmployeeReportPicker::groups($request->user());
            $employeeGroups = $listingGroups->map(fn ($group) => $group->where('status', 'active'))->filter(fn ($group) => $group->isNotEmpty());
        }

        $registerGroups = $request->user()->canResource('employees', 'view') && $request->user()->canResource('attendance', 'view')
            && $request->user()->canResource('attendance', 'create')
            ? EmployeeReportPicker::groups($request->user(), includeAllEmployees: true)->except('__unassigned')
            : collect();
        return view('crm.hr.reports.index', compact('employeeGroups', 'listingGroups', 'registerGroups'));
    }

    public function employeeDetails(Request $request)
    {
        $this->guard($request, 'employees');
        if ($request->isMethod('post')) {
            $ids = EmployeeReportPicker::selectedIds($request);
        } else {
            $data = $request->validate(['employee_id' => ['required', 'integer', 'min:1']]);
            $ids = [$data['employee_id']];
        }
        $employees = DB::table('employees')->whereNull('deleted_at')->whereIntegerInRaw('id', $ids)->get()->keyBy('id');
        abort_unless($employees->count() === count($ids), 404);

        $user = $request->user();
        $canViewPayroll = $user->canResource('payroll', 'view');
        $profiles = EmployeeProfileRecords::forEmployees($ids, $canViewPayroll);
        $files = collect();
        if ($user->canPermission('hr.employee_files_view')) {
            $files = DB::table('employee_files')->whereIntegerInRaw('employee_id', $ids)
                ->when(!in_array($user->role, ['owner', 'admin'], true), fn ($query) => $query->where('document_type', '!=', 'private'))
                ->latest('id')->get(['id', 'employee_id', 'document_type', 'title', 'original_name', 'mime_type', 'created_at'])
                ->groupBy('employee_id');
        }
        $reports = array_map(function ($id) use ($employees, $profiles, $files) {
            $employeeFiles = $files->get($id, collect());
            return [
                'employee' => $employees->get($id),
                'profileRecords' => $profiles->get($id, collect()),
                'files' => $employeeFiles->where('document_type', '!=', 'photo'),
                'photo' => $employeeFiles->first(fn ($file) => $file->document_type === 'photo'
                    && in_array($file->mime_type, ['image/jpeg', 'image/png', 'image/webp'], true)),
            ];
        }, $ids);

        $returnUrl = route('crm.hr.reports.index', count($ids) === 1 ? ['employee_id' => $ids[0]] : []);
        return response()->view('crm.hr.reports.employee-details', compact('reports', 'canViewPayroll', 'returnUrl'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function employeeListing(Request $request)
    {
        $this->guard($request, 'employees');
        if ($request->isMethod('get')) {
            return redirect()->route('crm.hr.reports.index', ['picker' => 'listing'] + $request->only(['department', 'employee_id']));
        }

        $ids = EmployeeReportPicker::selectedIds($request);
        $definitions = EmployeeListingReport::columns();
        $data = $request->validate([
            'reports' => ['required', 'array', 'list', 'min:1'],
            'reports.*' => ['required', 'string', 'distinct', Rule::in(array_keys($definitions))],
        ]);
        $columns = array_intersect_key($definitions, array_flip($data['reports']));
        $query = DB::table('employees')->whereNull('deleted_at')
            ->whereIn('status', ['active', 'inactive'])->whereIntegerInRaw('id', $ids)->select('employees.*');
        if (isset($columns['user-name'])) {
            $query->addSelect(['listing_username' => DB::table('users')->select('username')
                ->whereColumn('employee_id', 'employees.id')->whereNotNull('username')
                ->orderByDesc('active')->orderByDesc('id')->limit(1)]);
        }
        HrCatalog::orderEmployeeDepartments($query);
        $employees = $query->orderBy('employee_code')->orderBy('id')->get();
        abort_unless($employees->count() === count($ids), 404);
        $profileTypes = array_unique(array_column($columns, 'profile'));
        $profiles = $profileTypes
            ? EmployeeProfileRecords::forEmployees($ids, false, $profileTypes)
            : collect();

        return response()->view('crm.hr.reports.employee-list', compact('employees', 'columns', 'profiles'))
            ->header('Cache-Control', 'private, no-store');
    }

    /** One isolated attendance report page. Monthly register remains free of daily punch tables. */
    public function attendanceDetails(Request $request)
    {
        $this->guard($request, 'employees', 'attendance');
        $daily = $request->routeIs('crm.hr.reports.daily');
        $input = $request->only(['month', 'from', 'to', 'department', 'employee_id', 'employment', 'sort', 'direction']);
        if ($daily && !$request->anyFilled(['from', 'to'])) {
            $date = $request->validate(['date' => ['nullable', 'date_format:Y-m-d']])['date'] ?? now()->toDateString();
            $input['from'] = $input['to'] = $date;
        }
        $input['sort'] ??= 'employee_code';
        $canSeePhotos = $request->user()->canPermission('hr.employee_files_view');
        // Keep large date ranges from producing an oversized report, with each employee's dates together.
        $report = app(AttendanceMonthlyController::class)->buildReport(
            $request->duplicate($input), $canSeePhotos, self::MAX_ATTENDANCE_ROWS_PER_PAGE,
        );

        $records = [];
        foreach ($report['rows'] as $row) {
            foreach ($row['days'] as $cell) {
                if (!$daily && $cell['status'] === 'not_due') continue;
                $records[] = ['employee' => $row['employee'], 'day' => $cell];
            }
        }

        return view('crm.hr.reports.attendance-details', $report + compact('records', 'daily', 'canSeePhotos'));
    }

    private function leaveSummaryRules(): array
    {
        return [
            'month' => ['nullable', 'date_format:Y-m'],
            'from' => self::LEAVE_DATE_RULES,
            'to' => self::LEAVE_DATE_RULES,
            'department' => ['nullable', 'string', 'max:500'],
            'employment_status' => ['nullable', Rule::in(self::LEAVE_EMPLOYMENT_STATUSES)],
            'employee_id' => ['nullable', 'integer', 'min:1'],
            'leave_type' => ['nullable', Rule::in(LeaveReport::types())],
            'sort' => ['nullable', Rule::in(self::LEAVE_SORT_COLUMNS)],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
        ];
    }

    private function leaveDateRange(array $filters): array
    {
        $date = $filters['from'] ?? $filters['to'] ?? (isset($filters['month']) ? $filters['month'].'-01' : 'today');
        $month = CarbonImmutable::parse($date);
        abort_unless($month->year >= 2000 && $month->year <= 2100, 422);
        $from = $filters['from'] ?? $month->startOfMonth()->toDateString();
        $to = $filters['to'] ?? $month->endOfMonth()->toDateString();
        if ($to < $from) {
            throw ValidationException::withMessages(['to' => Crm::t('The end date must be on or after the start date.', 'يجب أن يكون تاريخ الانتهاء في تاريخ البداية أو بعده.')]);
        }

        return [$from, $to];
    }

    public function leaveSummary(Request $request)
    {
        $this->guard($request, 'employees', 'leave_requests');
        $filters = $request->validate($this->leaveSummaryRules());
        [$from, $to] = $this->leaveDateRange($filters);
        unset($filters['month']);
        $sort = $filters['sort'] ?? 'employee_code';
        $direction = $filters['direction'] ?? 'asc';
        $selectedDepartment = $filters['department'] ?? '';
        $selectedStatus = ($filters['employment_status'] ?? null) ?: 'active';
        $selectedType = $filters['leave_type'] ?? '';
        $canSeePhotos = $request->user()->canPermission('hr.employee_files_view');

        $employees = DB::table('employees')->whereNull('deleted_at');
        HrCatalog::orderEmployeeDepartments($employees, maintenanceLast: true);
        $employeeOptions = $employees->orderBy('name')->orderBy('employee_code')->orderBy('id')
            ->get(['id', 'employee_code', 'name', 'department', 'status']);
        $departmentOptions = $employeeOptions->pluck('department')->map(HrCatalog::employeeDepartmentKey(...))->uniqueStrict();
        $matchingEmployees = $employeeOptions->filter(fn ($employee) =>
            ($selectedDepartment === '' || HrCatalog::employeeDepartmentKey($employee->department) === $selectedDepartment)
            && ($selectedStatus === 'all' || $employee->status === $selectedStatus)
        )->keyBy('id');
        if (isset($filters['employee_id']) && !$matchingEmployees->has($filters['employee_id'])) {
            unset($filters['employee_id']);
        }

        $query = LeaveReport::requests($from, $to)->join('employees', 'employees.id', '=', 'l.employee_id')
            ->whereNull('employees.deleted_at')
            ->addSelect(['employees.id', 'employees.employee_code', 'employees.name', 'employees.department', 'employees.job_title', 'employees.joining_date']);
        if ($selectedDepartment === '__unassigned') {
            $query->where(fn ($query) => $query->whereNull('employees.department')->orWhere('employees.department', ''));
        } elseif ($selectedDepartment !== '') {
            $query->where('employees.department', $selectedDepartment);
        }
        if ($selectedStatus !== 'all') {
            $query->where('employees.status', $selectedStatus);
        }
        if (isset($filters['employee_id'])) {
            $query->where('l.employee_id', $filters['employee_id']);
        }
        if ($selectedType !== '') {
            $query->where('l.leave_type', $selectedType);
        }
        if ($canSeePhotos) {
            EmployeeFiles::addProfilePhotoId($query);
        }

        HrCatalog::orderEmployeeDepartments($query, $sort === 'department' ? $direction : 'asc', maintenanceLast: true);
        $rows = LeaveReport::withDays($query->orderBy('l.start_date')->orderBy('l.id')->get(), $from, $to);
        $approvedDays = LeaveReport::approvedDaysByEmployee($rows);
        $groups = $rows->groupBy(fn ($row) => HrCatalog::employeeDepartmentKey($row->department));
        if ($sort !== 'department') {
            $sortValue = match ($sort) {
                'approved_days' => fn ($row) => $approvedDays->get($row->employee_id, 0),
                'leave_type', 'status' => fn ($row) => HrCatalog::leaveRequestLabel($row->{$sort}),
                default => $sort,
            };
            $options = in_array($sort, ['days', 'approved_days'], true) ? SORT_NUMERIC : SORT_NATURAL | SORT_FLAG_CASE;
            $groups = $groups->map(fn ($group) => $group->sortBy($sortValue, $options, $direction === 'desc'));
        }

        $filters = array_filter(compact('from', 'to', 'sort', 'direction') + ['employment_status' => $selectedStatus] + $filters, fn ($value) => filled($value));

        return view('crm.hr.reports.leave-summary', compact(
            'groups', 'from', 'to', 'sort', 'direction', 'filters', 'selectedDepartment', 'selectedStatus', 'selectedType',
            'departmentOptions', 'employeeOptions', 'matchingEmployees', 'canSeePhotos', 'approvedDays',
        ) + ['leaveTypes' => LeaveReport::types()]);
    }

    public function employeeLeaveDetails(Request $request, int $employee)
    {
        $this->guard($request, 'employees', 'leave_requests');
        $leaveTypes = LeaveReport::types();
        $dateRules = ['nullable', 'date_format:Y-m-d', 'after_or_equal:0001-01-01', 'before_or_equal:2100-12-31'];
        $filters = $request->validate(array_replace($this->leaveSummaryRules(), [
            'from' => $dateRules,
            'to' => $dateRules,
            'summary_from' => self::LEAVE_DATE_RULES,
            'summary_to' => self::LEAVE_DATE_RULES,
            'history_type' => ['nullable', Rule::in($leaveTypes)],
        ]));
        $historyType = $filters['history_type'] ?? '';

        $query = DB::table('employees')->whereNull('deleted_at')->where('id', $employee)
            ->select(['id', 'employee_code', 'name', 'department', 'job_title', 'status', 'joining_date']);
        if ($request->user()->canPermission('hr.employee_files_view')) {
            EmployeeFiles::addProfilePhotoId($query);
        }
        $person = $query->first();
        abort_unless($person, 404);

        $counts = DB::table('leave_requests')->where('employee_id', $employee)->whereNull('deleted_at')
            ->select('status', 'leave_type')
            ->selectRaw('COUNT(*) as request_count, MAX(end_date) as last_end_date')
            ->groupBy('status', 'leave_type')->get();
        $countsByStatus = $counts->groupBy('status')->map(fn ($rows) => $rows->pluck('request_count', 'leave_type'));

        $today = now()->toDateString();
        $joinedOn = $person->joining_date;
        $defaultFrom = $joinedOn && $joinedOn !== '0000-00-00' && $joinedOn <= $today ? $joinedOn : substr($today, 0, 7).'-01';
        $from = $filters['from'] ?? min($defaultFrom, $filters['to'] ?? $defaultFrom);
        $latestEnd = min($counts->max('last_end_date') ?? $today, '2100-12-31');
        $to = $filters['to'] ?? max($today, $latestEnd, $from);
        if ($to < $from) {
            throw ValidationException::withMessages(['to' => Crm::t('The end date must be on or after the start date.', 'يجب أن يكون تاريخ الانتهاء في تاريخ البداية أو بعده.')]);
        }

        $history = LeaveReport::requests($from, $to)->where('l.employee_id', $employee);
        if ($historyType !== '') {
            $history->where('l.leave_type', $historyType);
        }
        $historyRows = LeaveReport::withDays($history->orderByDesc('l.start_date')->orderByDesc('l.id')->get(), $from, $to);
        $returnFilters = array_filter(array_diff_key($filters, array_flip(['from', 'to', 'history_type'])), fn ($value) => filled($value));
        $returnUrl = route('crm.hr.reports.leave-summary', [
            'from' => $filters['summary_from'] ?? null,
            'to' => $filters['summary_to'] ?? null,
        ] + array_diff_key($returnFilters, ['summary_from' => true, 'summary_to' => true]));

        return view('crm.hr.reports.employee-leave-details', compact(
            'person', 'from', 'to', 'returnFilters', 'returnUrl', 'leaveTypes',
            'historyType', 'historyRows', 'countsByStatus',
        ));
    }

    /** Document expiry report and HR alerts share expiry calculations and the date window. */
    public function documentExpiry(Request $request)
    {
        $this->guard($request, 'employees');
        $alerts = $request->routeIs('crm.hr.reports.alerts');
        $q = DB::table('employees')->whereNull('deleted_at');
        if ($alerts) {
            $q->whereNotNull('department')->whereRaw('LOWER(TRIM(department)) NOT IN (?, ?, ?)', ['', 'unassigned', '__unassigned']);
            $departmentQuery = (clone $q)->groupBy('department');
            HrCatalog::orderEmployeeDepartments($departmentQuery, maintenanceLast: true);
            $departmentOptions = $departmentQuery->pluck('department');
            $employmentStatuses = ['all' => Crm::t('All', 'الكل')] + HrCatalog::employeeStatusLabels();
            $statusLabels = [
                'expired' => Crm::t('Expired', 'منتهية'),
                'upcoming' => Crm::t('Upcoming', 'قريبة'),
                'urgent' => Crm::t('Urgent', 'عاجلة'),
            ];
        } else {
            $q->where('status', '!=', 'inactive');
            $departmentOptions = HrCatalog::departments();
        }
        $rules = [
            'department' => $alerts ? ['nullable', 'string', 'max:255'] : ['nullable', Rule::in(array_keys($departmentOptions))],
            'window'=>['nullable', Rule::in(['30','60','90','all'])],
            'employee_id'=>['nullable','integer','min:1'],
        ];
        if ($alerts) {
            $rules['status'] = ['nullable', Rule::in(array_keys($employmentStatuses))];
            $rules['alert_status'] = ['nullable', Rule::in(['all', ...array_keys($statusLabels)])];
            $rules['sort'] = ['nullable', Rule::in(self::ALERT_SORT_COLUMNS)];
            $rules['direction'] = ['nullable', Rule::in(['asc', 'desc'])];
        }
        $data = $request->validate($rules);
        $window=$data['window']??'60';
        $sort = $data['sort'] ?? 'date';
        $direction = $data['direction'] ?? 'asc';
        $selectedDepartment = $data['department'] ?? '';
        $selectedEmployee = $data['employee_id'] ?? null;
        $selectedStatus = ($data['status'] ?? null) ?: 'active';
        $selectedAlertStatus = $data['alert_status'] ?? 'all';
        $canSeePhotos = $alerts && $request->user()->canPermission('hr.employee_files_view');
        $today=CarbonImmutable::today();
        $types=[
            'emirates_id_expiry'=>['Emirates ID','الهوية الإماراتية'],
            'passport_expiry'=>['Passport','الجواز'],
            'visa_expiry'=>['Residency visa','الإقامة'],
            'labor_card_expiry'=>['Labour card','بطاقة العمل'],
            'contract_end'=>['Employment contract','عقد العمل'],
        ];
        $columns=array_keys(array_filter($types, fn($v,$key)=>Schema::hasColumn('employees',$key), ARRAY_FILTER_USE_BOTH));
        $includeBirthdays = $alerts && Schema::hasColumn('employees', 'date_of_birth');
        if ($selectedDepartment !== '') $q->where('department', $selectedDepartment);
        if ($selectedEmployee !== null) $q->where('id', $selectedEmployee);
        if ($alerts && $selectedStatus !== 'all') $q->where('status', $selectedStatus);
        $employeeColumns = ['id', 'employee_code', 'name', 'department'];
        if ($alerts) {
            $employeeColumns = [...$employeeColumns, 'job_title', 'joining_date'];
        }
        $q->select(array_merge($employeeColumns, $columns, $includeBirthdays ? ['date_of_birth'] : []));
        if ($canSeePhotos) {
            EmployeeFiles::addProfilePhotoId($q);
        }
        if ($alerts) {
            HrCatalog::orderEmployeeDepartments($q, $sort === 'department' ? $direction : 'asc', maintenanceLast: true);
        } else {
            $q->orderBy('department');
        }
        $staff = $q->orderBy('name')->orderBy('id')->get();
        $rows=[];
        foreach($staff as $employee){
            if ($includeBirthdays) {
                $birthday = $this->upcomingBirthday($employee->date_of_birth, $today);
                unset($employee->date_of_birth);
                if ($birthday && ($window === 'all' || $today->diffInDays($birthday) <= (int) $window)) {
                    $rows[] = [
                        'employee' => $employee,
                        'type' => ['Birthday', 'عيد الميلاد'],
                        'date' => $birthday->toDateString(),
                        'days' => (int) $today->diffInDays($birthday),
                        'status' => 'upcoming',
                    ];
                }
            }
            foreach($columns as $key){
                $raw=(string)($employee->{$key}??'');
                if(!$raw)continue;
                try{$expiry=CarbonImmutable::parse(substr($raw,0,10));}catch(\Throwable $e){continue;}
                $delta=(int)$today->diffInDays($expiry, false);
                if($window!=='all' && $delta>(int)$window)continue;
                $rows[]=['employee'=>$employee,'type'=>$types[$key],
                    'date'=>$expiry->toDateString(),'days'=>$delta,
                    'status'=>$delta<0?'expired':($delta<=30?'urgent':'upcoming')];
            }
        }
        if ($selectedAlertStatus !== 'all') {
            $rows = array_filter($rows, fn ($row) => $row['status'] === $selectedAlertStatus);
        }
        usort($rows,fn($a,$b)=>strcmp($a['date'],$b['date']));
        if ($sort !== 'department' && ($sort !== 'date' || $direction !== 'asc')) {
            $sortKey = match ($sort) {
                'employee_code', 'name', 'job_title', 'joining_date' => 'employee.'.$sort,
                'type' => fn ($row) => Crm::t(...$row['type']),
                default => $sort,
            };
            $options = $sort === 'days' ? SORT_NUMERIC : SORT_NATURAL | SORT_FLAG_CASE;
            $rows = collect($rows)->sortBy($sortKey, $options, $direction === 'desc')->values()->all();
        }
        $report = compact('window', 'selectedEmployee', 'selectedDepartment', 'departmentOptions');
        if ($alerts) {
            $rowsByDepartment = collect($rows)->groupBy('employee.department');
            $groups = $staff->pluck('department')->uniqueStrict()
                ->mapWithKeys(fn ($department) => [$department => $rowsByDepartment->get($department)])
                ->filter();

            return view('crm.hr.reports.hr-alerts', $report + compact('groups', 'sort', 'direction', 'canSeePhotos', 'selectedStatus', 'employmentStatuses', 'selectedAlertStatus', 'statusLabels'));
        }

        return view('crm.hr.reports.document-expiry', $report + compact('rows'));
    }

    private function upcomingBirthday(?string $value, CarbonImmutable $today): ?CarbonImmutable
    {
        if (!$value) {
            return null;
        }

        $birthDate = substr($value, 0, 10);
        try {
            $birth = CarbonImmutable::createFromFormat('!Y-m-d', $birthDate);
        } catch (\InvalidArgumentException) {
            return null;
        }
        if (!$birth || $birth->toDateString() !== $birthDate || $birth->year < 1 || $birth->greaterThan($today)) {
            return null;
        }

        $month = $today->startOfYear()->month($birth->month);
        // Use the last day of February for leap-day birthdays in other years.
        $birthday = $month->day(min($birth->day, $month->daysInMonth));
        if ($birthday->lessThan($today)) {
            $month = $month->addYear();
            $birthday = $month->day(min($birth->day, $month->daysInMonth));
        }

        return $birthday;
    }

    public function performance(Request $request)
    {
        $this->guard($request,'employees');
        abort_unless($request->user()->canPermission('leasing.deals_view') ||
            $request->user()->canPermission('accounting.deals_view'),403);
        $employmentStatuses = HrCatalog::employeeStatusLabels() + ['all' => Crm::t('All', 'الكل')];
        $filters = $request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
            'department' => ['nullable', 'string', 'max:255'],
            'employee_id' => ['nullable', 'integer', 'min:1'],
            'employment_status' => ['nullable', Rule::in(array_keys($employmentStatuses))],
            'sort' => ['nullable', Rule::in(['employee_code', 'name'])],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
        ]);
        $month = $filters['month'] ?? now()->format('Y-m');
        $from = CarbonImmutable::createFromFormat('!Y-m-d', $month.'-01');
        abort_unless($from && $from->year >= 2000 && $from->year <= 2100, 422);
        $selectedStatus = $filters['employment_status'] ?? 'active';
        $selectedDepartment = $filters['department'] ?? '';
        $sort = $filters['sort'] ?? null;
        $direction = $filters['direction'] ?? 'asc';
        $canSeePhotos = $request->user()->canPermission('hr.employee_files_view');
        $staff = DB::table('employees')->whereNull('deleted_at');
        $rows = collect();
        if (Schema::hasTable('leasing_deals')) {
            $deals = DB::table('leasing_deals')->where('created_at', '>=', $from->toDateString())
                ->where('created_at', '<', $from->addMonth()->toDateString())->groupBy('employee_id')
                ->select('employee_id')->selectRaw("COUNT(*) as deal_count,
                    SUM(CASE WHEN status IN ('approved','paid') THEN 1 ELSE 0 END) as approved_count,
                    SUM(CASE WHEN status IN ('approved','paid') THEN commission_amount ELSE 0 END) as company_commission,
                    SUM(CASE WHEN status IN ('approved','paid') THEN employee_share_amount ELSE 0 END) as employee_share");
            $query = DB::query()->fromSub($deals, 'deals')->leftJoin('employees', 'employees.id', '=', 'deals.employee_id')
                ->select('deals.*', 'employees.id', 'employee_code', 'name', 'department', 'joining_date', 'deleted_at');
            if ($selectedStatus !== 'all') $query->whereNull('deleted_at')->where('employees.status', $selectedStatus);
            if ($selectedDepartment === '__unassigned') {
                $query->where(fn ($q) => $q->whereNull('department')->orWhere('department', ''));
            } elseif ($selectedDepartment !== '') {
                $query->where('department', $selectedDepartment);
            }
            if (isset($filters['employee_id'])) $query->where('deals.employee_id', $filters['employee_id']);
            if ($canSeePhotos) EmployeeFiles::addProfilePhotoId($query);
            $staff->orWhereIn('id', DB::table('leasing_deals')->select('employee_id'));
            HrCatalog::orderEmployeeDepartments($query, maintenanceLast: true);
            $query->orderBy($sort ?? 'approved_count', $sort ? $direction : 'desc');
            $rows = $query->orderBy('deals.employee_id')->get();
        }
        HrCatalog::orderEmployeeDepartments($staff, maintenanceLast: true);
        $employeeOptions = $staff->orderBy('name')->orderBy('id')->get(['id', 'name', 'employee_code', 'department', 'status', 'deleted_at']);
        $departmentOptions = $employeeOptions->pluck('department')->map(HrCatalog::employeeDepartmentKey(...))->uniqueStrict();
        $groups = $rows->groupBy(fn ($row) => HrCatalog::employeeDepartmentKey($row->department));
        return view('crm.hr.reports.performance', compact('filters', 'month', 'selectedStatus', 'selectedDepartment',
            'employmentStatuses', 'sort', 'direction', 'canSeePhotos', 'employeeOptions', 'departmentOptions', 'groups'));
    }
}
