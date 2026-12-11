<?php

namespace App\Http\Controllers;

use App\Support\Crm;
use App\Support\EmployeeProfileRecords;
use App\Support\EmployeeSalary;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class EmployeeProfileRecordsController
{
    public function save(Request $request, int $employee, string $type, ?int $id = null): RedirectResponse
    {
        $section = $this->section($request, $type);
        $singleActive = $section['single_active'] ?? $section['document'] ?? false;

        $savedId = DB::transaction(function () use ($request,$employee,$type,$id,$section,$singleActive) {
            $records = $this->lockRecords($employee,$type);
            $record = $id === null ? null : (clone $records)->where('id',$id);
            $stored = $record ? ($record->first() ?? abort(404)) : null;
            if ($stored && !$stored->active) {
                throw ValidationException::withMessages([
                    'profile_record'=>Crm::t('Activate this record before editing it.','نشّط هذا السجل قبل تعديله.'),
                ]);
            }
            $existing = $stored ? json_decode($stored->data,true,flags:JSON_THROW_ON_ERROR) : [];
            $fields = $this->validatedFields($request,$section['fields'],$existing);
            if ($type === 'salary') {
                $fields = EmployeeSalary::calculated(array_replace(array_fill_keys(EmployeeSalary::INPUTS,null),$fields),'fields.');
            }
            $values = ['data'=>json_encode($fields, JSON_THROW_ON_ERROR), 'updated_at'=>now()];
            if ($record) {
                $record->update($values);
                $action = 'updated';
            } else {
                if ($singleActive) (clone $records)->where('active',true)->update(['active'=>false,'updated_at'=>now()]);
                $id = DB::table('employee_profile_records')->insertGetId($values+[
                    'employee_id'=>$employee,'record_type'=>$type,'active'=>true,'created_at'=>now(),
                ]);
                $action = 'created';
            }
            $this->syncLegacyColumns($employee,$type,$records);
            $this->audit($request,$id,$employee,$type,$action);
            return $id;
        });

        return $this->backToSection($employee,$type,$savedId,Crm::t('Record saved.','تم حفظ السجل.'));
    }

    private function validatedFields(Request $request, array $fields, array $existing): array
    {
        $rules = [];
        $labels = [];
        foreach ($fields as $key => $field) {
            if ($field[1] === 'calculated') continue;
            $labels['fields.'.$key] = $field[0];
            $options = $field[1] === 'select' ? array_keys($field[2]) : [];
            if ($options && filled($existing[$key] ?? null)) $options[] = $existing[$key];
            $rules['fields.'.$key] = [($field[3] ?? false) ? 'required' : 'nullable', ...match ($field[1]) {
                'date' => ['date_format:Y-m-d'],
                'email' => ['email:rfc','max:190'],
                'number' => ['integer', ...($key==='age' ? ['between:0,130'] : ['between:1900,2100'])],
                'money' => ['numeric','min:0','max:99999999999999.99','decimal:0,2'],
                'select' => ['string', Rule::in($options)],
                'textarea' => ['string','max:2000'],
                default => ['string','max:255'],
            }];
        }
        foreach (['expiry_date'=>'issue_date','end_date'=>'start_date'] as $end=>$start) {
            if (isset($rules['fields.'.$end]) && $request->filled('fields.'.$start)) {
                $rules['fields.'.$end][] = 'after_or_equal:fields.'.$start;
            }
        }
        return $request->validate($rules, [], $labels)['fields'] ?? [];
    }

    public function status(Request $request, int $employee, string $type, int $id): RedirectResponse
    {
        $section = $this->section($request,$type);
        $singleActive = $section['single_active'] ?? $section['document'] ?? false;
        $active = (bool)$request->validate(['active'=>['required','boolean']])['active'];
        DB::transaction(function () use ($request,$employee,$type,$id,$active,$singleActive) {
            $records = $this->lockRecords($employee,$type);
            $record = (clone $records)->where('id',$id);
            $current = $record->first() ?? abort(404);
            if ((bool)$current->active === $active) return;

            if ($active && $singleActive) (clone $records)->where('id','!=',$id)->where('active',true)->update(['active'=>false,'updated_at'=>now()]);
            $record->update(['active'=>$active,'updated_at'=>now()]);
            $this->syncLegacyColumns($employee,$type,$records);
            $this->audit($request,$id,$employee,$type,$active ? 'activated' : 'deactivated');
        });
        return $this->backToSection($employee,$type,$id,Crm::t('Record status updated.','تم تحديث حالة السجل.'));
    }

    private function section(Request $request, string $type): array
    {
        $user = $request->user();
        abort_unless($user->canResource('employees','edit') && $user->canModule('hr',true),403);
        return EmployeeProfileRecords::sections()[$type] ?? abort(404);
    }

    private function lockRecords(int $employee, string $type): Builder
    {
        abort_unless(DB::table('employees')->where('id',$employee)->whereNull('deleted_at')->lockForUpdate()->first(['id']),404);
        return DB::table('employee_profile_records')->where('employee_id',$employee)->where('record_type',$type);
    }

    private function syncLegacyColumns(int $employee, string $type, Builder $records): void
    {
        $columns = $type === 'salary'
            ? array_combine(EmployeeSalary::COLUMNS,EmployeeSalary::COLUMNS)
            : (EmployeeProfileRecords::LEGACY_COLUMNS[$type] ?? []);
        if (!$columns) return;
        $payload = (clone $records)->where('active',true)->value('data');
        $data = $payload ? json_decode($payload,true,flags:JSON_THROW_ON_ERROR) : [];
        $updates = [];
        foreach ($columns as $field=>$column) $updates[$column] = $data[$field] ?? null;
        DB::table('employees')->where('id',$employee)->update($updates+['updated_at'=>now()]);
    }

    private function audit(Request $request, int $id, int $employee, string $type, string $action): void
    {
        DB::table('audit_logs')->insert([
            'user_id'=>$request->user()->id,'resource'=>'employee_profile_records','record_id'=>$id,
            'action'=>$action,'details'=>json_encode(['employee_id'=>$employee,'record_type'=>$type]),
            'ip'=>$request->ip(),'created_at'=>now(),
        ]);
    }

    private function backToSection(int $employee, string $type, int $id, string $message): RedirectResponse
    {
        $section = 'employee-profile-'.$type;
        return redirect()->route('crm.resource.edit',[
            'resource'=>'employees','id'=>$employee,'profile_type'=>$type,'profile_record'=>$id,
        ])->withFragment($section)->with([
            'success'=>$message,'employee_edit_open'=>['employee_id'=>$employee,'section'=>$section],
        ]);
    }
}
