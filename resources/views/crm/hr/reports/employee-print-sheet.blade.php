@php
    $t = \App\Support\Crm::t(...);
    $fields = array_column(config('crm.resources.employees.fields'), null, 'name');
    $choices = \App\Support\HrCatalog::employeeEditChoices();
    $choices['status'] = [
        'active'=>$t('Active','نشط'), 'on_leave'=>$t('On Leave','في إجازة'), 'inactive'=>$t('Inactive','غير نشط'),
    ];
    $labels = fn ($names) => array_map(fn ($name) => $name === 'attendance_shift'
        ? $t('Attendance Shift','وردية الحضور')
        : \App\Support\Crm::field($fields[$name]), $names);
    $values = fn ($names) => array_map(function ($name) use ($employee, $choices, $fields) {
        $value = \App\Support\HrCatalog::employeeEditValue($name, $employee->$name ?? null);
        return $choices[$name][$value ?? ''] ?? \App\Support\Crm::displayValue($fields[$name], $value);
    }, $names);
    $personalFields = [
        'employee_code', 'name', 'first_name', 'middle_name', 'last_name', 'job_title', 'date_of_birth',
        'nationality', 'country_of_origin', 'originating_address', 'residential_address', 'gender',
        'blood_group', 'height_cm', 'civil_status',
    ];
    $overviewSections = [
        [$t('Time & Leave Details','تفاصيل الدوام والإجازة'), ['attendance_shift','work_hours','weekly_work_hours','annual_leave_days']],
        [$t('Contact Details','بيانات الاتصال'), ['email','phone','emergency_contact']],
        ...($canViewPayroll ? ['salary'] : []),
        [$t('Employment Details','تفاصيل التوظيف'), ['joining_date', 'job_title', 'department', 'company_branch', 'status', 'probation_end']],
        [$t('Employment Contract Details','تفاصيل عقد العمل'), ['contract_type','contract_start','contract_end','job_description']],
        'employment',
    ];
    $continuationSections = [
        'emirates-id', 'passport', 'visa', 'labour-card', 'driving-license',
        'education', 'languages', 'family', 'contacts',
    ];
    $sections = \App\Support\EmployeeProfileRecords::sections();
    $createdLabel = $t('Record Created','تاريخ إنشاء السجل');
    $statusLabel = $t('Status','الحالة');
    $sectionTitles = [
        'employment' => $t('Employment History Details','تفاصيل السجل الوظيفي'),
        'emirates-id' => $t('Emirates ID Details','تفاصيل الهوية الإماراتية'),
        'passport' => $t('Passport Details','تفاصيل جواز السفر'),
        'visa' => $t('Visa Details','تفاصيل التأشيرة'),
        'labour-card' => $t('Labour Card Details','تفاصيل بطاقة العمل'),
        'driving-license' => $t('Driving License Details','تفاصيل رخصة القيادة'),
        'salary' => $t('Salary History Details','تفاصيل سجل الرواتب'),
        'education' => $t('Education Background Details','تفاصيل الخلفية التعليمية'),
        'languages' => $t('Language Details','تفاصيل اللغات'),
        'family' => $t('Family Background Details','تفاصيل الخلفية العائلية'),
        'contacts' => $t('Contact Person Details','تفاصيل جهات الاتصال'),
    ];
    $profileTable = function ($type) use ($sections, $sectionTitles, $profileRecords, $employee, $createdLabel, $statusLabel, $t) {
        $section = $sections[$type];
        $records = $profileRecords->get($type, collect());
        $legacy = array_map(fn ($column) => $employee->$column ?? null, \App\Support\EmployeeProfileRecords::LEGACY_COLUMNS[$type] ?? []);
        if ($records->isEmpty() && array_filter($legacy, fn ($value) => filled($value))) {
            $records = collect([(object) ['data' => $legacy, 'created_at' => null, 'active' => true]]);
        }
        $rows = $records->map(function ($record) use ($section, $t) {
            $cells = [];
            foreach ($section['fields'] as $field => [$label, $kind]) {
                $value = $record->data[$field] ?? null;
                $cells[] = match (true) {
                    blank($value) => '—',
                    in_array($kind, ['money', 'calculated'], true) => \App\Support\Crm::displayValue(['type'=>'money'], $value),
                    $kind === 'date' => \App\Support\Crm::date($value),
                    default => $section['fields'][$field][2][$value] ?? $value,
                };
            }
            return [...$cells, \App\Support\Crm::date($record->created_at), $record->active ? $t('Active','نشط') : $t('Inactive','غير نشط')];
        });
        return [
            'title' => $sectionTitles[$type] ?? $section['title'],
            'headings' => [...array_column($section['fields'], 0), $createdLabel, $statusLabel],
            'rows' => $rows,
        ];
    };
    $fileTypes = [
        'emirates_id' => $t('Emirates ID','الهوية الإماراتية'), 'passport' => $t('Passport','جواز السفر'),
        'visa' => $t('Visa','التأشيرة'), 'contract' => $t('Employment Contract','عقد العمل'),
        'other' => $t('Other','أخرى'), 'private' => $t('Private','خاص'),
    ];
@endphp
<article class="attendance-print-document attendance-print-sheet employee-print-report" aria-label="{{ $employee->name }}">
    <div class="employee-print-page">
        @include('crm.hr.reports.employee-print-brand', ['reportTitle' => $t('Employee Details', 'تفاصيل الموظف')])

        <section class="employee-print-section">
            <h3>{{ $t('Personal Details','البيانات الشخصية') }}</h3>
            <div class="employee-print-personal">
                <dl class="employee-print-fields">
                    @foreach(array_merge(array_map(null, $labels($personalFields), $values($personalFields)), [
                        [$createdLabel, \App\Support\Crm::date($employee->created_at ?? null)],
                        [$t('Last Updated','آخر تحديث'), \App\Support\Crm::date($employee->updated_at ?? null)],
                    ]) as [$label, $value])
                        <div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
                    @endforeach
                </dl>
                @if($photo)
                    <img class="employee-print-photo" src="{{ route('crm.hr.employee.files.download',[$employee->id,$photo->id]) }}" alt="{{ $t('Employee photo','صورة الموظف') }}">
                @endif
            </div>
        </section>

        @include('crm.hr.reports.employee-print-sections', ['sectionOrder' => $overviewSections])
    </div>

    <div class="employee-print-page employee-print-continuation">
        @include('crm.hr.reports.employee-print-sections', ['sectionOrder' => $continuationSections])

        <section class="employee-print-section">
            <h3>{{ $t('Notes Details','تفاصيل الملاحظات') }}</h3>
            @include('crm.hr.reports.employee-print-fields', ['pairs' => array_map(null, $labels(['personnel_remarks']), $values(['personnel_remarks']))])
            @if($files->isNotEmpty())
                @include('crm.hr.reports.employee-print-table', [
                    'title' => $t('Uploaded Document Details','تفاصيل المستندات المرفوعة'),
                    'subsection' => true,
                    'headings' => [$t('Title','العنوان'),$t('File Name','اسم الملف'),$t('Type','النوع'),$createdLabel],
                    'rows' => $files->map(fn ($file) => [
                        $file->title ?? $file->original_name, $file->original_name,
                        $fileTypes[$file->document_type] ?? $file->document_type, $file->created_at,
                    ]),
                ])
            @endif
        </section>
    </div>
</article>
