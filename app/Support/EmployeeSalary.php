<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class EmployeeSalary
{
    public const COMPONENTS = ['basic_salary','housing_allowance','other_allowances','transport_allowance','fixed_bonus'];
    public const INPUTS = [...self::COMPONENTS,'monthly_deductions','bank_name','iban'];
    public const COLUMNS = [...self::INPUTS,'gross_salary','net_salary'];

    public static function totals(array $values): array
    {
        $gross = 0.0;
        foreach (self::COMPONENTS as $component) $gross += (float)($values[$component] ?? 0);

        return [
            'gross_salary'=>round($gross,2),
            'net_salary'=>round($gross-(float)($values['monthly_deductions'] ?? 0),2),
        ];
    }

    public static function calculated(array $values, string $prefix = ''): array
    {
        $totals = self::totals($values);
        if ($totals['net_salary'] < 0) {
            throw ValidationException::withMessages([$prefix.'monthly_deductions'=>'Deductions cannot exceed gross salary.']);
        }
        if ($totals['gross_salary'] >= 100000000000000) {
            throw ValidationException::withMessages([$prefix.'basic_salary'=>'Total income exceeds the supported salary amount.']);
        }
        return array_replace($values,$totals);
    }

    // Existing employee forms can still write directly to the employee's current salary.
    public static function syncFromEmployee(int $employee): void
    {
        $salary = (array)DB::table('employees')->where('id',$employee)->first(self::COLUMNS);
        $record = DB::table('employee_profile_records')->where('employee_id',$employee)->where('record_type','salary')->where('active',true);
        $values = ['data'=>json_encode($salary, JSON_THROW_ON_ERROR), 'updated_at'=>now()];
        if ((clone $record)->exists()) {
            $record->update($values);
        } elseif (collect($salary)->only(self::INPUTS)->contains(fn($value) => filled($value))) {
            DB::table('employee_profile_records')->insert($values+[
                'employee_id'=>$employee,'record_type'=>'salary','active'=>true,'created_at'=>now(),
            ]);
        }
    }
}
