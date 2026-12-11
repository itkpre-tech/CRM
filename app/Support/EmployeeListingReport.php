<?php

namespace App\Support;

use Illuminate\Support\Collection;

final class EmployeeListingReport
{
    public static function columns(): array
    {
        $t = Crm::t(...);

        return [
            'staff-id' => ['title' => $t('Staff', 'الرقم الوظيفي'), 'field' => 'employee_code'],
            'official-email' => ['title' => $t('Email', 'البريد الإلكتروني'), 'field' => 'email'],
            'employee' => ['title' => $t('Employee', 'الموظف'), 'field' => 'name'],
            'date-joined' => ['title' => $t('Date Joined', 'تاريخ الالتحاق'), 'field' => 'joining_date'],
            'position' => ['title' => $t('Position', 'المسمى الوظيفي'), 'field' => 'job_title'],
            'department' => ['title' => $t('Department', 'القسم'), 'field' => 'department'],
            'passport-number' => ['title' => $t('Passport No', 'رقم جواز السفر'), 'profile' => 'passport', 'field' => 'number'],
            'passport-expiry' => ['title' => $t('Passport Exp', 'انتهاء جواز السفر'), 'profile' => 'passport', 'field' => 'expiry_date'],
            'visa-number' => ['title' => $t('Visa No', 'رقم التأشيرة'), 'profile' => 'visa', 'field' => 'number'],
            'visa-expiry' => ['title' => $t('Visa Exp', 'انتهاء التأشيرة'), 'profile' => 'visa', 'field' => 'expiry_date'],
            'sponsor-company' => ['title' => $t('Company', 'الشركة الكفيلة'), 'profile' => 'visa', 'field' => 'sponsor_company'],
            'labor-card-number' => ['title' => $t('Labour Crd', 'رقم بطاقة العمل'), 'profile' => 'labour-card', 'field' => 'number'],
            'labor-card-expiry' => ['title' => $t('Labour Crd Exp', 'انتهاء بطاقة العمل'), 'profile' => 'labour-card', 'field' => 'expiry_date'],
            'contract-number' => ['title' => $t('Contract No', 'رقم العقد'), 'field' => 'contract_number'],
            'contract-end-date' => ['title' => $t('Contract Exp', 'تاريخ انتهاء العقد'), 'field' => 'contract_end'],
            'contact-details' => ['title' => $t('Contacts', 'بيانات الاتصال'), 'field' => 'phone'],
            'user-name' => ['title' => $t('Username', 'اسم المستخدم'), 'field' => 'listing_username'],
            'status' => ['title' => $t('Status', 'الحالة'), 'field' => 'status'],
        ];
    }

    /** @return list<string> */
    public static function values(object $employee, Collection $profiles, string $key, array $column): array
    {
        $field = $column['field'];
        if (isset($column['profile'])) {
            $type = $column['profile'];
            $records = $profiles->get($type, collect());
            if ($records->isNotEmpty()) {
                return $records->map(fn ($record) => self::display($record->data[$field] ?? null))->values()->all();
            }

            $legacy = EmployeeProfileRecords::LEGACY_COLUMNS[$type][$field] ?? null;
            return [self::display($legacy ? ($employee->$legacy ?? null) : null)];
        }

        $value = match ($key) {
            'department' => HrCatalog::employeeDepartmentLabel(HrCatalog::employeeDepartmentKey($employee->department)),
            'contact-details' => collect([$employee->phone ?? null, $employee->emergency_contact ?? null])
                ->filter(fn ($contact) => filled($contact))->unique()->implode(' · '),
            'status' => match ($employee->status) {
                'active' => Crm::t('Active', 'نشط'),
                'inactive' => Crm::t('Inactive', 'غير نشط'),
                default => $employee->status,
            },
            default => $employee->$field ?? null,
        };

        return [self::display($value)];
    }

    private static function display(mixed $value): string
    {
        return filled($value) ? preg_replace('/\s+/u', ' ', trim((string) $value)) : '—';
    }
}
