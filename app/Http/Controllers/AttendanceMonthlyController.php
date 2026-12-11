<?php
namespace App\Http\Controllers;

use App\Services\AttendanceReport;
use App\Services\EmployeeFiles;
use App\Support\Crm;
use App\Support\HrCatalog;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AttendanceMonthlyController extends Controller
{
    private const MAX_REPORT_DAYS = 366;

    private function access(Request $request, bool $export = false): void
    {
        abort_unless($request->user()->canResource('attendance', $export ? 'export' : 'view')
            && $request->user()->canResource('employees', 'view'), 403);
    }

    public function buildReport(Request $request, bool $withPhotos = false, ?int $maxRowsPerPage = null): array
    {
        $dateRules = ['nullable', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:2100-12-31'];
        $data = $request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
            'from' => $dateRules,
            'to' => $dateRules,
            'department' => ['nullable', 'string', 'max:255'],
            'employee_id' => ['nullable', 'integer', 'min:1'],
            'employment' => ['nullable', Rule::in(['all','active','on_leave','inactive'])],
            'view' => ['nullable', Rule::in(['times','compact'])],
            'sort' => ['nullable', Rule::in(['employee_code', 'name', 'department'])],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
        ]);
        $anchor = CarbonImmutable::parse($data['from'] ?? $data['to'] ?? (($data['month'] ?? now()->format('Y-m')).'-01'));
        abort_unless($anchor->year >= 2000 && $anchor->year <= 2100, 422);
        $first = isset($data['from']) ? CarbonImmutable::parse($data['from']) : $anchor->startOfMonth();
        $last = isset($data['to']) ? CarbonImmutable::parse($data['to']) : $anchor->endOfMonth()->startOfDay();
        if ($last->lessThan($first)) {
            throw ValidationException::withMessages(['to' => Crm::t('The end date must be on or after the start date.', 'يجب أن يكون تاريخ الانتهاء في تاريخ البداية أو بعده.')]);
        }

        $days = (int) $first->diffInDays($last) + 1;
        if ($days > self::MAX_REPORT_DAYS) {
            throw ValidationException::withMessages(['to' => Crm::t('Select a date range of up to 366 days.', 'اختر فترة لا تتجاوز ٣٦٦ يومًا.')]);
        }
        $month = $first->format('Y-m');
        $selectedEmployment = $data['employment'] ?? 'active';
        $sort = $data['sort'] ?? 'name';
        $direction = $data['direction'] ?? 'asc';
        $q = DB::table('employees')->whereNull('deleted_at');
        $availableEmployees = (clone $q)->orderBy('name')->orderBy('id')->get(['id','employee_code','name','department','status']);
        if ($selectedEmployment !== 'all') $q->where('status', $selectedEmployment);
        $departmentOptions = HrCatalog::directoryDepartmentOptions($q);
        if (($data['department'] ?? '') === '__unassigned') {
            $q->where(fn ($query) => $query->whereNull('department')->orWhere('department', ''));
        } elseif (!empty($data['department'])) {
            $q->where('department', $data['department']);
        }
        if (!empty($data['employee_id'])) $q->where('id', (int) $data['employee_id']);
        $q->select([
            'id','employee_code','name','department','job_title','status','joining_date',... (Schema::hasColumn('employees','attendance_shift') ? ['attendance_shift'] : [])
        ]);
        if ($withPhotos) {
            EmployeeFiles::addProfilePhotoId($q);
        }
        HrCatalog::orderEmployeeDepartments($q, $sort === 'department' ? $direction : 'asc', maintenanceLast: true);
        if ($sort !== 'department') $q->orderBy($sort, $direction);
        if ($sort !== 'employee_code') $q->orderBy('employee_code');
        $q->orderBy('id');
        $employeePages = $maxRowsPerPage === null
            ? null
            : $q->paginate(max(1, intdiv($maxRowsPerPage, $days)))->withQueryString();
        $employees = $employeePages?->getCollection() ?? $q->get();
        ['rows' => $rows, 'totals' => $totals] = app(AttendanceReport::class)->build($first, $last, $employees);
        return compact('month','first','last','days','rows','totals','employees','employeePages','availableEmployees','selectedEmployment','sort','direction') + [
            'selectedDepartment'=>$data['department']??'', 'selectedEmployee'=>(int)($data['employee_id']??0),
            'selectedView'=>$data['view']??'times',
            'departmentOptions'=>$departmentOptions,
        ];
    }

    public function index(Request $request)
    {
        $this->access($request);
        $canSeePhotos = $request->user()->canPermission('hr.employee_files_view');

        return view('crm.hr.attendance-monthly', $this->buildReport($request, $canSeePhotos) + compact('canSeePhotos'));
    }

    public function redirectToReport(Request $request)
    {
        $this->access($request);

        return redirect()->route('crm.hr.reports.attendance-summary', $request->only([
            'month', 'from', 'to', 'department', 'employee_id', 'employment', 'view', 'sort', 'direction',
        ]));
    }

    public function export(Request $request)
    {
        $this->access($request, true);
        $report = $this->buildReport($request);
        $first = $report['first'];
        $last = $report['last'];
        $wholeMonth = $first->isSameMonth($last) && $first->day === 1 && $last->day === $last->daysInMonth;
        $period = $wholeMonth ? $report['month'] : $first->toDateString().'-to-'.$last->toDateString();
        $filename = 'kings-palace-attendance-'.$period.'.csv';
        return response()->streamDownload(function () use ($report, $first, $wholeMonth) {
            $output = fopen('php://output','w');
            fwrite($output, "\xEF\xBB\xBF");
            $header=['Employee Code','Employee Name','Department','Job Title'];
            for ($offset = 0; $offset < $report['days']; $offset++) {
                $header[] = $wholeMonth ? 'Day '.($offset + 1) : $first->addDays($offset)->toDateString();
            }
            $header = array_merge($header,['Present','Late','Remote','Half days','Absent','Holidays','Approved Leave','Unrecorded','Partial Punches','Recorded Hours','Field Work Days','Early Exit Days']);
            fputcsv($output,$header);
            $safe = static function($v): string {
                $s=(string)$v;
                return preg_match('/^[=+@\-\t\r]/u',$s) ? "'".$s : $s;
            };
            foreach ($report['rows'] as $row) {
                $e=$row['employee']; $s=$row['summary'];
                $data=[$safe($e->employee_code),$safe($e->name),$safe($e->department),$safe($e->job_title)];
                foreach ($row['days'] as $cell) {
                    $in = $cell['check_in'] ? substr($cell['check_in'],0,5) : '';
                    $out = $cell['check_out'] ? substr($cell['check_out'],0,5) : '';
                    $data[] = ($in || $out ? trim($in.' / '.$out).($cell['late_in']?' [LATE]':'').($cell['early_out']?' [EARLY]':'') : $cell['code']).($cell['adjustments']?' [CM: '.implode('; ',$cell['adjustments']).']':'');
                }
                $data=array_merge($data,[$s['present'],$s['late'],$s['remote'],$s['half_day'],$s['absent'],$s['holiday'],$s['leave'],$s['missing'],$s['partial'],number_format($s['minutes']/60,2,'.',''),$s['field_work'],$s['early_out']]);
                fputcsv($output,$data);
            }
            fclose($output);
        },$filename,['Content-Type'=>'text/csv; charset=UTF-8','Cache-Control'=>'private, no-store']);
    }
}
