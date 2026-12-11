<?php

use App\Support\EmployeeSalary;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::transaction(function () {
            $importedAt = now();
            DB::table('employees')->select('id', ...EmployeeSalary::COLUMNS)
                ->whereNotExists(fn($query) => $query->selectRaw('1')->from('employee_profile_records')
                    ->whereColumn('employee_profile_records.employee_id','employees.id')->where('record_type','salary'))
                ->chunkById(250, function ($employees) use ($importedAt) {
                    $records = [];
                    foreach ($employees as $employee) {
                        $salary = array_intersect_key((array)$employee,array_flip(EmployeeSalary::COLUMNS));
                        $hasInputs = collect($salary)->only(EmployeeSalary::INPUTS)->contains(fn($value) => filled($value));
                        if (!$hasInputs && !(float)$salary['gross_salary'] && !(float)$salary['net_salary']) continue;

                        $totals = EmployeeSalary::totals($salary);
                        $salary['gross_salary'] ??= $totals['gross_salary'];
                        $salary['net_salary'] ??= $totals['net_salary'];
                        $records[] = [
                            'employee_id'=>$employee->id,'record_type'=>'salary',
                            'data'=>json_encode($salary, JSON_THROW_ON_ERROR),
                            'active'=>true,'created_at'=>$importedAt,'updated_at'=>$importedAt,
                        ];
                    }
                    if ($records) DB::table('employee_profile_records')->insert($records);
                });
        });
    }

    public function down(): void
    {
        // Keep salary history on rollback. Re-running the migration skips employees already imported.
    }
};
