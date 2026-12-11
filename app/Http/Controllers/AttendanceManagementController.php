<?php

namespace App\Http\Controllers;

use App\Services\AttendanceReport;
use App\Services\EmployeeFiles;
use App\Support\HrCatalog;
use App\Support\HrAttendancePolicy;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\LazyCollection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AttendanceManagementController extends Controller
{
    private const TABLE_SORT_COLUMNS = ['employee_code', 'name', 'department'];
    private const PRINT_SORT_COLUMNS = ['employee_code', 'name', 'job_title'];

    public function __construct(private AttendanceReport $report) {}

    public function index(Request $request)
    {
        $this->authorizeAttendance($request);
        $filters = $request->validate($this->tableRules());
        $date = CarbonImmutable::parse($filters['date'] ?? today()->toDateString());
        $department = $filters['department'] ?? '';
        $search = $filters['q'] ?? '';
        $sort = $filters['sort'] ?? 'employee_code';
        $direction = $filters['direction'] ?? 'asc';

        $query = $this->attendanceEmployees();
        $departmentQuery = (clone $query)->groupBy('department');
        HrCatalog::orderEmployeeDepartments($departmentQuery, maintenanceLast: true);
        $departments = $departmentQuery->pluck('department');

        if ($departments->containsStrict($department)) {
            $query->where('department', $department);
        } else {
            $department = '';
        }
        if ($search !== '') {
            $query->where('name', 'like', '%'.$search.'%');
        }

        HrCatalog::orderEmployeeDepartments($query, $sort === 'department' ? $direction : 'asc', maintenanceLast: true);
        if ($sort !== 'department') {
            $query->orderBy($sort, $direction);
        }
        if ($sort !== 'employee_code') {
            $query->orderBy('employee_code');
        }
        $query->select([...$this->employeeColumns(), 'joining_date']);
        $canSeePhotos = $request->user()->canPermission('hr.employee_files_view');
        if ($canSeePhotos) {
            EmployeeFiles::addProfilePhotoId($query);
        }
        $employees = $query->orderBy('id')->get();
        $rows = $this->report->build($date, $date, $employees)['rows'];
        $groups = collect($rows)->groupBy('employee.department');

        return view('crm.hr.attendance-management', compact('date', 'department', 'departments', 'search', 'sort', 'direction', 'groups', 'employees', 'canSeePhotos'));
    }

    public function update(Request $request)
    {
        $this->authorizeAttendance($request);
        $user = $request->user();
        $canCreate = $user->canResource('attendance', 'create');
        $canEdit = $user->canResource('attendance', 'edit');
        abort_unless($canCreate || $canEdit, 403);

        $data = $request->validateWithBag('attendanceEdit', $this->tableRules() + [
            'edit_mode' => ['required', Rule::in(['single', 'bulk'])],
            'selection' => ['required', 'string', 'json'],
            'date_from' => $this->dateRules(true),
            'date_to' => [...$this->dateRules(true), 'after_or_equal:date_from', 'before_or_equal:'.today()->toDateString()],
            'attendance_type' => ['required', Rule::in(array_keys(HrAttendancePolicy::EDIT_TYPES))],
            'check_in' => ['nullable', 'date_format:H:i'],
            'check_out' => ['nullable', 'date_format:H:i'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);
        $single = $data['edit_mode'] === 'single';
        $ids = Validator::make(['selection' => json_decode($data['selection'], true)], [
            'selection' => ['required', 'array', 'list', $single ? 'size:1' : 'min:2'],
            'selection.*' => ['required', 'integer', 'min:1', 'distinct'],
        ], [
            'selection.size' => 'Select exactly one employee for Single Edit.',
            'selection.min' => 'Select at least two employees for Bulk Edit.',
        ])->validateWithBag('attendanceEdit')['selection'];

        $start = CarbonImmutable::parse($data['date_from']);
        $end = CarbonImmutable::parse($data['date_to']);
        $days = (int) $start->diffInDays($end) + 1;
        if ($days > 366) {
            throw ValidationException::withMessages(['date_to' => 'Select a maximum of 366 days per update.'])->errorBag('attendanceEdit');
        }
        $dates = [];
        for ($date = $start; $date <= $end; $date = $date->addDay()) {
            $dates[] = $date->toDateString();
        }
        $punches = [];
        foreach (['check_in', 'check_out'] as $field) {
            if (filled($data[$field] ?? null)) {
                $punches[$field] = $data[$field].':00';
            }
        }
        $checkIn = $punches['check_in'] ?? null;
        $type = $data['attendance_type'];
        $autoLate = $type === 'present' && HrAttendancePolicy::isLateArrival($checkIn);
        $status = $autoLate ? 'late' : $type;
        $source = $autoLate ? HrAttendancePolicy::AUTO_LATE_SOURCE : HrAttendancePolicy::EDIT_SOURCE;

        $result = DB::transaction(function () use ($request, $user, $data, $ids, $dates, $days, $canCreate, $canEdit, $single, $punches, $checkIn, $status, $source) {
            $employees = $this->attendanceEmployees()->whereIntegerInRaw('id', $ids)->orderBy('id')->lockForUpdate()->pluck('id');
            if ($employees->count() !== count($ids)) {
                throw ValidationException::withMessages(['selection' => 'One or more selected employees are no longer available.'])->errorBag('attendanceEdit');
            }

            $created = $updated = $skipped = 0;
            $now = now();
            $values = ['status' => $status, 'source' => $source, 'updated_at' => $now] + $punches;
            if (filled($data['reason'] ?? null)) {
                $values['notes'] = $data['reason'];
            }

            $batchSize = min(200, intdiv(6000, $days));
            foreach ($employees->chunk($batchSize) as $batch) {
                $entries = DB::table('attendance')->whereNull('deleted_at')->whereIntegerInRaw('employee_id', $batch->all())
                    ->whereBetween('work_date', [$data['date_from'], $data['date_to']])->lockForUpdate()
                    ->get(['id', 'employee_id', 'work_date', 'check_in']);
                $recorded = $entries->groupBy(['employee_id', 'work_date']);
                $recordedDays = $recorded->sum(fn ($dates) => $dates->count());
                if ($canEdit && $entries->isNotEmpty()) {
                    $lateIds = $status === 'present' && $checkIn === null ? $recorded->flatten(1)
                        ->filter(fn ($punches) => HrAttendancePolicy::isLateArrival($punches->min('check_in')))
                        ->flatMap(fn ($punches) => $punches->pluck('id'))->all() : [];
                    $otherIds = $entries->pluck('id')->diff($lateIds)->all();
                    if ($otherIds) {
                        DB::table('attendance')->whereIntegerInRaw('id', $otherIds)->update($values);
                    }
                    if ($lateIds) {
                        DB::table('attendance')->whereIntegerInRaw('id', $lateIds)
                            ->update(array_replace($values, ['status' => 'late', 'source' => HrAttendancePolicy::AUTO_LATE_SOURCE]));
                    }
                    $updated += $recordedDays;
                } else {
                    $skipped += $recordedDays;
                }

                if (!$canCreate) {
                    $skipped += $batch->count() * $days - $recordedDays;
                    continue;
                }
                $newEntries = [];
                foreach ($batch as $employee) {
                    foreach ($dates as $date) {
                        if (isset($recorded[$employee][$date])) {
                            continue;
                        }
                        $newEntries[] = $values + ['employee_id' => $employee, 'work_date' => $date, 'created_by' => $user->id, 'created_at' => $now];
                    }
                }
                foreach (array_chunk($newEntries, 200) as $chunk) {
                    DB::table('attendance')->insert($chunk);
                }
                $created += count($newEntries);
            }

            DB::table('audit_logs')->insert([
                'user_id' => $user->id, 'resource' => 'attendance', 'record_id' => null,
                'action' => $single ? 'single_update' : 'bulk_update',
                'details' => json_encode(['employee_ids' => $employees->all(), 'date_from' => $data['date_from'],
                    'date_to' => $data['date_to'], 'status' => $data['attendance_type'], 'check_in' => $checkIn,
                    'check_out' => $punches['check_out'] ?? null, 'created' => $created,
                    'updated' => $updated, 'skipped' => $skipped]),
                'ip' => $request->ip(), 'created_at' => $now,
            ]);

            return compact('created', 'updated', 'skipped');
        }, 3);

        return redirect()->route('crm.hr.attendance.index', array_intersect_key($data, $this->tableRules()))
            ->with('attendance_edit_result', $result);
    }

    public function preparePrint(Request $request)
    {
        $this->authorizeAttendance($request);
        $data = $request->validate($this->filterRules() + [
            'selection' => ['required', 'string', 'json'],
            'date_from' => $this->dateRules(true),
            'date_to' => [...$this->dateRules(true), 'after_or_equal:date_from'],
            'sort' => ['nullable', Rule::in(self::PRINT_SORT_COLUMNS)],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
            'table_sort' => ['nullable', Rule::in(self::TABLE_SORT_COLUMNS)],
            'table_direction' => ['nullable', Rule::in(['asc', 'desc'])],
        ]);
        $selection = json_decode($data['selection'], true);
        Validator::make(['selection' => $selection], [
            'selection' => ['required', 'array', 'list', 'min:1'],
            'selection.*' => ['required', 'integer', 'min:1', 'distinct'],
        ], ['selection.required' => 'Select at least one employee.'])->validate();

        $token = (string) Str::uuid();
        $previews = $request->session()->get('attendance_previews', []);
        $data['selection'] = $selection;
        $data['user_id'] = $request->user()->getAuthIdentifier();
        $previews[$token] = $data;
        $request->session()->put('attendance_previews', array_slice($previews, -5, null, true));

        return redirect()->route('crm.hr.attendance.print.preview', $token);
    }

    public function preview(Request $request, string $token)
    {
        $this->authorizeAttendance($request);
        $data = $request->session()->get('attendance_previews.'.$token);
        abort_unless($data && $data['user_id'] === $request->user()->getAuthIdentifier(), 404);

        $query = $this->attendanceEmployees()->whereIntegerInRaw('id', $data['selection']);
        HrCatalog::orderEmployeeDepartments($query, maintenanceLast: true);
        $employees = $query->orderBy($data['sort'] ?? 'employee_code', $data['direction'] ?? 'asc')
            ->orderBy('id')->get($this->employeeColumns());
        $first = CarbonImmutable::parse($data['date_from']);
        $last = CarbonImmutable::parse($data['date_to']);
        $returnUrl = route('crm.hr.attendance.index', array_intersect_key($data, $this->filterRules()) + [
            'sort' => $data['table_sort'] ?? null,
            'direction' => $data['table_direction'] ?? null,
        ]);

        return $this->renderPreview($first, $last, $employees, $returnUrl);
    }

    public function employeeMonth(Request $request, int $employee)
    {
        $this->authorizeAttendance($request);
        $filters = $request->validate($this->tableRules());
        $person = $this->attendanceEmployees()->where('id', $employee)->first($this->employeeColumns());
        abort_unless($person, 404);

        $first = CarbonImmutable::today()->startOfMonth();
        $last = $first->endOfMonth()->startOfDay();

        return $this->renderPreview($first, $last, collect([$person]), route('crm.hr.attendance.index', $filters));
    }

    private function renderPreview(CarbonImmutable $first, CarbonImmutable $last, Collection $employees, string $returnUrl)
    {
        $sections = LazyCollection::make(function () use ($first, $last, $employees) {
            for ($start = $first; $start <= $last; $start = $end->addDay()) {
                $end = $start->endOfMonth()->startOfDay()->min($last);
                $rows = $this->report->build($start, $end, $employees)['rows'];
                $groups = collect($rows)->groupBy('employee.department');
                yield ['start' => $start, 'end' => $end, 'groups' => $groups];
            }
        });
        return response()->view('crm.hr.attendance-print-preview', compact('first', 'last', 'sections', 'returnUrl'))
            ->header('Cache-Control', 'private, no-store');
    }

    private function authorizeAttendance(Request $request): void
    {
        abort_unless($request->user()->canResource('employees', 'view') && $request->user()->canResource('attendance', 'view'), 403);
    }

    private function filterRules(): array
    {
        return [
            'date' => $this->dateRules(),
            'department' => ['nullable', 'string', 'max:255'],
            'q' => ['nullable', 'string', 'max:255'],
        ];
    }

    private function tableRules(): array
    {
        return $this->filterRules() + [
            'sort' => ['nullable', Rule::in(self::TABLE_SORT_COLUMNS)],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
        ];
    }

    private function attendanceEmployees(): Builder
    {
        return DB::table('employees')->whereNull('deleted_at')->where('status', 'active')
            ->whereRaw('LOWER(TRIM(department)) NOT IN (?, ?, ?)', ['', 'unassigned', '__unassigned']);
    }

    private function dateRules(bool $required = false): array
    {
        return [$required ? 'required' : 'nullable', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:2100-12-31'];
    }

    private function employeeColumns(): array
    {
        return ['id', 'employee_code', 'name', 'department', 'job_title',
            ...(Schema::hasColumn('employees', 'attendance_shift') ? ['attendance_shift'] : [])];
    }
}
