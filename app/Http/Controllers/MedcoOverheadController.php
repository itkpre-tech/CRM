<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * REMS Medco Overhead port.
 *
 * Source: Rems2020/property_management/AddProjectDetails.aspx(.cs),
 * ViewSummaryDetails.aspx and the MEDCOBasicPayView / MEDCOBasicOHPayView
 * data contracts. The original hourly cost formula is BasicPay / 30 / 9 * HrsWork.
 */
class MedcoOverheadController extends Controller
{
    private function allowed(Request $request, string $permission): void
    {
        abort_unless($request->user()->canPermission($permission), 403);
    }

    public function index(Request $request)
    {
        $this->allowed($request, 'accounting.medco_overhead_view');

        $projects = DB::table('medco_projects')
            ->whereNull('deleted_at')
            ->orderByDesc('id')
            ->get(['id', 'project_code', 'name', 'property_id', 'start_date', 'due_date', 'budget', 'status',
                'quotation_no', 'project_site', 'clients_name', 'est_starting_date', 'project_details']);

        $projectId = $request->integer('project_id') ?: (int) optional($projects->first())->id;
        $project = $projectId ? $projects->firstWhere('id', $projectId) : null;
        $employees = DB::table('employees')
            ->whereNull('deleted_at')
            ->where('status', 'active')
            ->orderBy('department')->orderBy('name')
            ->get(['id', 'employee_code', 'name', 'department', 'job_title', 'basic_salary', 'gross_salary']);

        $labor = collect();
        $parts = collect();
        $totals = ['hours' => 0.0, 'labor_cost' => 0.0, 'parts_cost' => 0.0];
        if ($project) {
            $labor = DB::table('MedcoLaborDailyAttendance as m')
                ->leftJoin('employees as e', 'e.employee_code', '=', 'm.StaffID')
                ->where('m.ProjectID', $projectId)
                ->orderByDesc('m.AttendanceDate')->orderBy('m.StaffID')
                ->get(['m.AttendanceID', 'm.ProjectID', 'm.AttendanceDate', 'm.StaffID', 'm.Designation',
                    'm.HrsWork', 'm.LaborCost', 'm.EnteredBy', 'm.DateEntered', 'e.name as EmployeeName']);
            $parts = DB::table('ProjectMaintenanceParts')
                ->where('ProjectID', $projectId)->orderByDesc('PartsID')->get();
            $totals['hours'] = (float) $labor->sum('HrsWork');
            $totals['labor_cost'] = (float) $labor->sum('LaborCost');
            $totals['parts_cost'] = (float) $parts->sum('totalprice');
        }

        $startDate = $request->input('start_date', now()->startOfMonth()->toDateString());
        $endDate = $request->input('end_date', now()->toDateString());
        $summary = collect();
        if ($project) {
            $summary = DB::table('MedcoLaborDailyAttendance as m')
                ->leftJoin('employees as e', 'e.employee_code', '=', 'm.StaffID')
                ->where('m.ProjectID', $projectId)
                ->whereBetween('m.AttendanceDate', [$startDate, $endDate])
                ->groupBy('m.StaffID', 'e.name', 'm.AttendanceDate', 'e.gross_salary', 'e.basic_salary')
                ->orderBy('m.AttendanceDate')->orderBy('m.StaffID')
                ->selectRaw("m.StaffID, COALESCE(e.name, m.StaffID) as FullName, m.AttendanceDate,
                    COALESCE(e.gross_salary, e.basic_salary, 0) as PerMonth,
                    COALESCE(e.gross_salary, e.basic_salary, 0) / 30 as Perday,
                    SUM(m.LaborCost) as LaborCost, SUM(m.HrsWork) as Hours")
                ->get();
        }

        return view('crm.finance.medco-overhead', compact(
            'projects', 'project', 'projectId', 'employees', 'labor', 'parts', 'totals',
            'summary', 'startDate', 'endDate'
        ));
    }

    public function storeLabor(Request $request)
    {
        $this->allowed($request, 'accounting.medco_overhead_manage');
        $data = $request->validate([
            'project_id' => ['required', 'integer', 'exists:medco_projects,id'],
            'attendance_date' => ['required', 'date'],
            'selected' => ['required', 'array', 'min:1'],
            'selected.*' => ['required', 'integer', 'exists:employees,id'],
            'hours' => ['required', 'array'],
            'hours.*' => ['nullable', 'numeric', 'gt:0', 'lte:24'],
        ]);

        $created = 0;
        DB::transaction(function () use ($request, $data, &$created) {
            foreach ($data['selected'] as $employeeId) {
                $hoursValue = $data['hours'][$employeeId] ?? null;
                if (!is_numeric($hoursValue) || (float) $hoursValue <= 0 || (float) $hoursValue > 24) {
                    throw ValidationException::withMessages(['hours' => 'Enter hours between 0 and 24 for every selected employee.']);
                }
                $employee = DB::table('employees')->where('id', $employeeId)
                    ->whereNull('deleted_at')->lockForUpdate()->first();
                if (!$employee) {
                    throw ValidationException::withMessages(['staff' => 'An employee is no longer available.']);
                }
                $staffId = (string) $employee->employee_code;
                $duplicate = DB::table('MedcoLaborDailyAttendance')
                    ->where('ProjectID', $data['project_id'])
                    ->where('AttendanceDate', $data['attendance_date'])
                    ->where('StaffID', $staffId)->exists();
                if ($duplicate) {
                    throw ValidationException::withMessages(['staff' =>
                        $employee->name.' already has a Medco labour entry for this project and date.']);
                }

                // REMS AddProjectDetails.aspx: (BasicPay / 30 / 9) * NoOfHours.
                $basicPay = (float) ($employee->basic_salary ?? 0);
                if ($basicPay <= 0) {
                    throw ValidationException::withMessages(['staff' =>
                        $employee->name.' has no Basic Salary configured.']);
                }
                $hours = (float) $hoursValue;
                $laborCost = round((($basicPay / 30) / 9) * $hours, 2);
                DB::table('MedcoLaborDailyAttendance')->insert([
                    'ProjectID' => $data['project_id'],
                    'EnteredBy' => $request->user()->id,
                    'AttendanceDate' => $data['attendance_date'],
                    'StaffID' => $staffId,
                    'Designation' => (string) ($employee->job_title ?? ''),
                    'HrsWork' => $hours,
                    'LaborCost' => $laborCost,
                    'DateEntered' => now(),
                ]);

                // Preserve the legacy HR_AttendanceSummary update (adjustment type 6).
                if (DB::getSchemaBuilder()->hasTable('HR_AttendanceSummary')) {
                    $summary = DB::table('HR_AttendanceSummary')
                        ->where('PersonnelID', $employee->id)
                        ->where('AttendanceDate', $data['attendance_date']);
                    if ($summary->exists()) {
                        $summary->update(['AttendanceAdjustmentTypeID' => 6]);
                    } else {
                        DB::table('HR_AttendanceSummary')->insert([
                            'PersonnelID' => $employee->id,
                            'AttendanceDate' => $data['attendance_date'],
                            'AttendanceAdjustmentTypeID' => 6,
                        ]);
                    }
                }

                // Preserve the legacy attendance-adjustment side effect (type 6).
                if (DB::getSchemaBuilder()->hasTable('attendance')) {
                    $attendance = DB::table('attendance')
                        ->where('employee_id', $employee->id)
                        ->where('work_date', $data['attendance_date']);
                    if (DB::getSchemaBuilder()->hasColumn('attendance', 'attendance_adjustment_type_id')) {
                        $attendance->update(['attendance_adjustment_type_id' => 6, 'updated_at' => now()]);
                    }
                }
                if (DB::getSchemaBuilder()->hasTable('HR_AttendanceAdjustment')) {
                    DB::table('HR_AttendanceAdjustment')->insert([
                        'ApprovedBy' => $request->user()->id,
                        'UserWhoModified' => $request->user()->id,
                        'AttendanceID' => 0,
                        'StaffID' => $staffId,
                        'IPUSERWHOMODIFIED' => (string) ($request->ip() ?? ''),
                        'DateEncoded' => now(),
                        'AttendanceAdjustmentTypeID' => 6,
                        'AttendanceAdjustedForID' => 1,
                    ]);
                }
                $created++;
            }
        });

        return redirect()->route('crm.accounts.medco-overhead', ['project_id' => $data['project_id']])
            ->with('success', $created.' Medco labour record(s) saved.');
    }

    public function storePart(Request $request)
    {
        $this->allowed($request, 'accounting.medco_overhead_manage');
        $data = $request->validate([
            'project_id' => ['required', 'integer', 'exists:medco_projects,id'],
            'date_inserted' => ['required', 'date'],
            'item' => ['required', 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:2000'],
            'quantity' => ['required', 'numeric', 'gt:0'],
            'unitprice' => ['required', 'numeric', 'gte:0'],
        ]);
        $data['totalprice'] = round((float) $data['quantity'] * (float) $data['unitprice'], 2);
        DB::table('ProjectMaintenanceParts')->insert([
            'ProjectID' => $data['project_id'],
            'GenUserID' => $request->user()->id,
            'DateInserted' => $data['date_inserted'],
            'Item' => $data['item'],
            'description' => $data['description'] ?? null,
            'quantity' => $data['quantity'],
            'unitprice' => $data['unitprice'],
            'totalprice' => $data['totalprice'],
        ]);
        return redirect()->route('crm.accounts.medco-overhead', ['project_id' => $data['project_id']])
            ->with('success', 'Project maintenance part saved.');
    }

    public function deleteLabor(Request $request, int $id)
    {
        $this->allowed($request, 'accounting.medco_overhead_manage');
        $row = DB::table('MedcoLaborDailyAttendance')->where('AttendanceID', $id)->first();
        abort_unless($row, 404);
        DB::table('MedcoLaborDailyAttendance')->where('AttendanceID', $id)->delete();
        return redirect()->route('crm.accounts.medco-overhead', ['project_id' => $row->ProjectID])
            ->with('success', 'Medco labour record deleted.');
    }

    public function deletePart(Request $request, int $id)
    {
        $this->allowed($request, 'accounting.medco_overhead_manage');
        $row = DB::table('ProjectMaintenanceParts')->where('PartsID', $id)->first();
        abort_unless($row, 404);
        DB::table('ProjectMaintenanceParts')->where('PartsID', $id)->delete();
        return redirect()->route('crm.accounts.medco-overhead', ['project_id' => $row->ProjectID])
            ->with('success', 'Project maintenance part deleted.');
    }

    public function export(Request $request)
    {
        $this->allowed($request, 'accounting.medco_overhead_export');
        $projectId = $request->integer('project_id');
        $startDate = $request->input('start_date', now()->startOfMonth()->toDateString());
        $endDate = $request->input('end_date', now()->toDateString());
        $rows = DB::table('MedcoLaborDailyAttendance as m')
            ->leftJoin('employees as e', 'e.employee_code', '=', 'm.StaffID')
            ->where('m.ProjectID', $projectId)
            ->whereBetween('m.AttendanceDate', [$startDate, $endDate])
            ->orderBy('m.AttendanceDate')->orderBy('m.StaffID')
            ->get(['m.AttendanceDate', 'm.StaffID', 'e.name as EmployeeName', 'm.Designation', 'm.HrsWork', 'm.LaborCost']);
        $filename = 'medco-overhead-'.$projectId.'-'.now()->format('Ymd-His').'.csv';
        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Attendance Date', 'Staff ID', 'Employee', 'Designation', 'Hours', 'Labour Cost']);
            foreach ($rows as $row) {
                fputcsv($out, [$row->AttendanceDate, $row->StaffID, $row->EmployeeName, $row->Designation, $row->HrsWork, $row->LaborCost]);
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv']);
    }
}
