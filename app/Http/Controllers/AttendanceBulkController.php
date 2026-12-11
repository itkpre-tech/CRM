<?php
namespace App\Http\Controllers;

use App\Support\HrCatalog;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Bulk HR attendance: existing punches are NEVER modified without explicit overwrite. */
class AttendanceBulkController extends Controller
{
    private function access(Request $request, string $action = 'view'): void
    {
        abort_unless($request->user()->canResource('employees', 'view')
            && $request->user()->canResource('attendance', $action), 403);
    }

    public function index(Request $request)
    {
        $this->access($request, 'view');
        $department = (string) $request->query('department', '');
        if ($department !== '' && !array_key_exists($department, HrCatalog::departments())) $department = '';
        $q = DB::table('employees')->whereNull('deleted_at')->where('status', 'active');
        if ($department !== '') $q->where('department', $department);
        $employees = $q->orderBy('department')->orderBy('name')
            ->get(['id', 'employee_code', 'name', 'department', 'job_title']);
        return view('crm.hr.attendance-bulk', [
            'employees'=>$employees,
            'departments'=>HrCatalog::departments(),
            'selectedDepartment'=>$department,
            'canCreate'=>$request->user()->canResource('attendance','create'),
            'canEdit'=>$request->user()->canResource('attendance','edit'),
        ]);
    }

    public function store(Request $request)
    {
        $this->access($request, 'view');
        $payload = $request->validate([
            'employee_ids' => ['required', 'array', 'min:1', 'max:150'],
            'employee_ids.*' => ['required', 'integer', 'distinct', 'min:1', Rule::exists('employees', 'id')->whereNull('deleted_at')->where('status','active')],
            'date_from' => ['required','date_format:Y-m-d'],
            'date_to' => ['required','date_format:Y-m-d','after_or_equal:date_from'],
            'status' => ['required', Rule::in(['present','late','half_day','field_work','remote','absent','holiday'])],
            'check_in' => ['nullable','date_format:H:i'],
            'check_out' => ['nullable','date_format:H:i'],
            'notes' => ['nullable','string','max:500'],
            'overwrite' => ['nullable','boolean'],
        ]);
        $start = CarbonImmutable::createFromFormat('!Y-m-d', $payload['date_from']);
        $end = CarbonImmutable::createFromFormat('!Y-m-d', $payload['date_to']);
        if ($start->diffInDays($end) > 30) {
            throw ValidationException::withMessages(['date_to'=>'Select a maximum of 31 days per batch.']);
        }
        if ($end->isAfter(today())) {
            throw ValidationException::withMessages(['date_to'=>'Future attendance cannot be recorded.']);
        }
        $overwrite = $request->boolean('overwrite');
        $canCreate = $request->user()->canResource('attendance', 'create');
        $canEdit = $request->user()->canResource('attendance', 'edit');
        abort_unless($canCreate || $canEdit, 403);
        if ($overwrite) abort_unless($canEdit, 403);
        $status = $payload['status'];
        $ids = array_map('intval', $payload['employee_ids']);
        $notes = trim($payload['notes'] ?? '');
        $in = isset($payload['check_in']) && $payload['check_in'] !== '' ? $payload['check_in'].':00' : null;
        $out = isset($payload['check_out']) && $payload['check_out'] !== '' ? $payload['check_out'].':00' : null;
        if (in_array($status, ['field_work','absent','holiday'], true)) { $in=null; $out=null; }
        $created = $updated = $skipped = 0;
        $days = (int) $start->diffInDays($end) + 1;
        DB::transaction(function () use ($request, $start, $days, $ids, $status, $notes, $in, $out,
            $overwrite, $canCreate, $canEdit, &$created, &$updated, &$skipped) {
            // Query per day / employee inside transaction to preserve the existing source records.
            foreach ($ids as $id) {
                for ($d=0; $d<$days; $d++) {
                    $date = $start->addDays($d)->format('Y-m-d');
                    $existing = DB::table('attendance')->whereNull('deleted_at')
                        ->where('employee_id', $id)->where('work_date', $date)->orderBy('id')->get();
                    $base = [
                        'status'=>$status,
                        'notes'=>$notes ?: ($status==='field_work' ? 'Official field duty / عمل خارجي' : null),
                        'source'=>'hr_bulk',
                        'updated_at'=>now(),
                    ];
                    if ($existing->isNotEmpty()) {
                        if (!$overwrite || !$canEdit || $existing->count() !== 1) { $skipped++; continue; }
                        $prior = $existing->first();
                        // A field-work/absence/holiday mark is an all-day status and has no office punches.
                        $base['check_in'] = in_array($status,['field_work','absent','holiday'],true) ? null : ($in ?? $prior->check_in);
                        $base['check_out'] = in_array($status,['field_work','absent','holiday'],true) ? null : ($out ?? $prior->check_out);
                        DB::table('attendance')->where('id',$prior->id)->update($base);
                        $updated++;
                    } else {
                        if (!$canCreate) { $skipped++; continue; }
                        DB::table('attendance')->insert($base + [
                            'employee_id'=>$id,'work_date'=>$date,'check_in'=>$in,'check_out'=>$out,
                            'created_by'=>$request->user()->id,'created_at'=>now(),
                        ]);
                        $created++;
                    }
                }
            }
            DB::table('audit_logs')->insert([
                'user_id'=>$request->user()->id, 'resource'=>'attendance', 'record_id'=>null,
                'action'=>'bulk_update',
                'details'=>json_encode(['employee_count'=>count($ids),'date_from'=>$start->format('Y-m-d'),
                    'days'=>$days,'status'=>$status,'overwrite'=>$overwrite,
                    'created'=>$created,'updated'=>$updated,'skipped'=>$skipped], JSON_UNESCAPED_UNICODE),
                'ip'=>$request->ip(), 'created_at'=>now(),
            ]);
        });
        return redirect()->route('crm.hr.attendance.bulk', ['department'=>$request->input('department_filter','')])
            ->with('attendance_bulk_result',compact('created','updated','skipped'));
    }
}
