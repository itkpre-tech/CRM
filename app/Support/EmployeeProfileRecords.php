<?php

namespace App\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class EmployeeProfileRecords
{
    public const LEGACY_COLUMNS = [
        'passport' => ['number'=>'passport_number', 'expiry_date'=>'passport_expiry'],
        'emirates-id' => ['number'=>'emirates_id', 'expiry_date'=>'emirates_id_expiry'],
        'visa' => ['number'=>'visa_number', 'expiry_date'=>'visa_expiry'],
        'labour-card' => ['number'=>'labor_card_number', 'expiry_date'=>'labor_card_expiry'],
    ];

    public static function sections(): array
    {
        $t = fn($en, $ar) => Crm::t($en, $ar);
        $countries = \Carbon\Language::regions();
        natcasesort($countries);
        $named = fn($values) => array_combine($values, $values);
        $issue = [$t('Date of Issue','تاريخ الإصدار'), 'date'];
        $expiry = [$t('Expiry Date','تاريخ الانتهاء'), 'date'];
        $relation = [$t('Relation','صلة القرابة'), 'text'];
        $address = [$t('Address','العنوان'), 'textarea'];
        $proficiency = $named(['None','Basic','Intermediate','Advanced','Fluent']);
        $familyRelations = [
            'Spouse'=>$t('Spouse','الزوج أو الزوجة'), 'Father'=>$t('Father','الأب'), 'Mother'=>$t('Mother','الأم'),
            'Son'=>$t('Son','الابن'), 'Daughter'=>$t('Daughter','الابنة'), 'Brother'=>$t('Brother','الأخ'),
            'Sister'=>$t('Sister','الأخت'), 'Sibling'=>$t('Sibling','أخ أو أخت'), 'Grandparent'=>$t('Grandparent','جد أو جدة'),
            'Grandchild'=>$t('Grandchild','حفيد أو حفيدة'), 'Guardian'=>$t('Guardian','ولي الأمر'), 'Other'=>$t('Other','أخرى'),
        ];
        $contactRelations = $familyRelations + [
            'Friend'=>$t('Friend','صديق'), 'Colleague'=>$t('Colleague','زميل'),
            'Employer'=>$t('Employer','صاحب العمل'), 'Neighbour'=>$t('Neighbour','جار'),
        ];
        $occupations = [
            'Student'=>$t('Student','طالب'),'Self-employed'=>$t('Self-employed','عمل حر'),
            'Homemaker'=>$t('Homemaker','متفرغ للأسرة'),'Unemployed'=>$t('Unemployed','غير موظف'),
            'Retired'=>$t('Retired','متقاعد'),'Other'=>$t('Other','أخرى'),
        ] + $named(HrCatalog::employeeEditJobTitles());

        return [
            'passport' => [
                'title'=>$t('Passport','جواز السفر'), 'add'=>$t('Add Passport','إضافة جواز سفر'), 'document'=>true,
                'fields'=>[
                    'number'=>[$t('Passport Number','رقم جواز السفر'),'text',null,true],
                    'issue_date'=>$issue, 'expiry_date'=>$expiry,
                    'issuing_authority'=>[$t('Issuing Authority','جهة الإصدار'),'text'],
                ],
            ],
            'emirates-id' => [
                'title'=>$t('Emirates ID','الهوية الإماراتية'), 'add'=>$t('Add Emirates ID','إضافة هوية إماراتية'), 'document'=>true,
                'fields'=>[
                    'number'=>[$t('Emirates ID Number','رقم الهوية الإماراتية'),'text',null,true],
                    'issue_date'=>$issue, 'expiry_date'=>$expiry,
                    'issuing_place'=>[$t('Issuing Place','مكان الإصدار'),'select',$named(['Abu Dhabi','Dubai','Sharjah','Ajman','Umm Al Quwain','Ras Al Khaimah','Fujairah'])],
                ],
            ],
            'visa' => [
                'title'=>$t('Visa','التأشيرة'), 'add'=>$t('Add Visa','إضافة تأشيرة'), 'document'=>true,
                'fields'=>[
                    'visa_type'=>[$t('Visa Type','نوع التأشيرة'),'text'],
                    'number'=>[$t('Visa Number','رقم التأشيرة'),'text',null,true],
                    'issue_date'=>$issue, 'expiry_date'=>$expiry,
                ],
            ],
            'labour-card' => [
                'title'=>$t('Labour Card','بطاقة العمل'), 'add'=>$t('Add Labour Card','إضافة بطاقة عمل'), 'document'=>true,
                'fields'=>[
                    'number'=>[$t('Labour Card Number','رقم بطاقة العمل'),'text',null,true],
                    'personal_number'=>[$t('Personal Number','الرقم الشخصي'),'text'],
                    'issue_date'=>$issue, 'expiry_date'=>$expiry,
                    'company'=>[$t('Company','الشركة'),'text'],
                ],
            ],
            'driving-license' => [
                'title'=>$t('Driving License','رخصة القيادة'), 'add'=>$t('Add Driving License','إضافة رخصة قيادة'), 'document'=>true,
                'fields'=>[
                    'number'=>[$t('Driving License Number','رقم رخصة القيادة'),'text',null,true],
                    'issue_date'=>$issue, 'expiry_date'=>$expiry,
                ],
            ],
            'salary' => [
                'title'=>$t('Salary','الراتب'), 'add'=>$t('Add Salary Record','إضافة سجل راتب'),
                'icon'=>'calculator', 'single_active'=>true,
                'fields'=>[
                    'basic_salary'=>[$t('Basic Salary','الراتب الأساسي'),'money'],
                    'housing_allowance'=>[$t('Staff Allowance','بدل الموظف'),'money'],
                    'other_allowances'=>[$t('Other Allowance','بدل آخر'),'money'],
                    'transport_allowance'=>[$t('Transport Allowance','بدل النقل'),'money'],
                    'fixed_bonus'=>[$t('Fixed Monthly Bonus','المكافأة الشهرية الثابتة'),'money'],
                    'monthly_deductions'=>[$t('Monthly Deductions','الاستقطاعات الشهرية'),'money'],
                    'net_salary'=>[$t('Total Monthly Salary','إجمالي الراتب الشهري'),'calculated'],
                    'bank_name'=>[$t('Bank Name','اسم البنك'),'text'],
                    'iban'=>[$t('IBAN','رقم الآيبان'),'text'],
                ],
            ],
            'family' => [
                'title'=>$t('Family Background','الخلفية العائلية'), 'add'=>$t('Add Family Member','إضافة فرد من العائلة'),
                'fields'=>[
                    'name'=>[$t('Family Member','اسم فرد العائلة'),'text',null,true],
                    'relation'=>[$relation[0],'select',$familyRelations], 'age'=>[$t('Age','العمر'),'number'],
                    'occupation'=>[$t('Occupation','المهنة'),'select',$occupations],
                    'gender'=>[$t('Gender','الجنس'),'select',['Male'=>$t('Male','ذكر'),'Female'=>$t('Female','أنثى')]],
                ],
            ],
            'languages' => [
                'title'=>$t('Languages','اللغات'), 'add'=>$t('Add Language','إضافة لغة'),
                'fields'=>[
                    'language'=>[$t('Language','اللغة'),'text',null,true],
                    'read'=>[$t('Read','القراءة'),'select',$proficiency],
                    'write'=>[$t('Write','الكتابة'),'select',$proficiency],
                    'speak'=>[$t('Speak','المحادثة'),'select',$proficiency],
                    'listen'=>[$t('Listen','الاستماع'),'select',$proficiency],
                ],
            ],
            'education' => [
                'title'=>$t('Education Background','الخلفية التعليمية'), 'add'=>$t('Add Education Record','إضافة سجل تعليمي'),
                'fields'=>[
                    'field'=>[$t('Field','التخصص'),'text',null,true],
                    'university'=>[$t('University','الجامعة'),'text'], 'address'=>$address,
                    'year'=>[$t('Year','السنة'),'number'],
                    'degree'=>[$t('Degree Achieved','الدرجة العلمية'),'select',[
                        'high_school'=>$t('High School','الثانوية العامة'),
                        'certificate'=>$t('Certificate','شهادة'),
                        'diploma'=>$t('Diploma','دبلوم'),
                        'associate'=>$t('Associate Degree','درجة الزمالة'),
                        'bachelors'=>$t('Bachelor’s Degree','بكالوريوس'),
                        'masters'=>$t('Master’s Degree','ماجستير'),
                        'doctorate'=>$t('Doctorate','دكتوراه'),
                        'other'=>$t('Other','أخرى'),
                    ]],
                ],
            ],
            'employment' => [
                'title'=>$t('Employment History','السجل الوظيفي'), 'add'=>$t('Add Employment Record','إضافة وظيفة سابقة'),
                'fields'=>[
                    'organization'=>[$t('Organization','جهة العمل'),'text',null,true],
                    'designation'=>[$t('Designation','المسمى الوظيفي'),'text'], 'address'=>$address,
                    'start_date'=>[$t('Start Date','تاريخ البدء'),'date'],
                    'end_date'=>[$t('End Date','تاريخ الانتهاء'),'date'],
                ],
            ],
            'contacts' => [
                'title'=>$t('Notes & Contact Persons','الملاحظات وجهات الاتصال'), 'add'=>$t('Add Contact Person','إضافة جهة اتصال'),
                'fields'=>[
                    'name'=>[$t('Contact Person Name','اسم جهة الاتصال'),'text',null,true],
                    'relation'=>[$relation[0],'select',$contactRelations], 'address'=>$address,
                    'email'=>[$t('Email','البريد الإلكتروني'),'email'],
                    'phone'=>[$t('Contact Number','رقم الاتصال'),'tel'],
                    'country'=>[$t('Country','الدولة'),'select',$named($countries)],
                ],
            ],
        ];
    }

    public static function forEmployee(int $employee, bool $includeSalary = true): Collection
    {
        return self::forEmployees([$employee], $includeSalary)->get($employee, collect());
    }

    public static function forEmployees(array $employees, bool $includeSalary, ?array $types = null): Collection
    {
        return DB::table('employee_profile_records')->whereIntegerInRaw('employee_id', $employees)
            ->when(!$includeSalary, fn ($query) => $query->where('record_type', '!=', 'salary'))
            ->when($types !== null, fn ($query) => $query->whereIn('record_type', $types))
            ->latest('id')->get()
            ->each(fn($row) => $row->data = json_decode($row->data, true, flags: JSON_THROW_ON_ERROR))
            ->groupBy('employee_id')->map(fn ($records) => $records->groupBy('record_type'));
    }
}
