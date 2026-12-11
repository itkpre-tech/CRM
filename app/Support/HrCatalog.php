<?php
namespace App\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class HrCatalog
{
    public static function leaveRequestLabel(?string $value): string
    {
        return match ($value) {
            'annual' => Crm::t('Annual', 'سنوية'),
            'sick' => Crm::t('Sick', 'مرضية'),
            'unpaid' => Crm::t('Unpaid', 'بدون أجر'),
            'emergency' => Crm::t('Emergency', 'طارئة'),
            'other' => Crm::t('Other', 'أخرى'),
            'requested' => Crm::t('Requested', 'قيد الطلب'),
            'approved' => Crm::t('Approved', 'معتمد'),
            'rejected' => Crm::t('Rejected', 'مرفوض'),
            'cancelled' => Crm::t('Cancelled', 'ملغاة'),
            null, '' => '—',
            default => ucfirst(str_replace('_', ' ', $value)),
        };
    }

    public static function employeeDirectoryScope(bool $inactive = false): Builder
    {
        return DB::table('employees')->whereNull('deleted_at')->where('status', $inactive ? 'inactive' : 'active');
    }

    public static function employeeStatusLabels(): array
    {
        return [
            'active' => Crm::t('Active', 'نشط'),
            'inactive' => Crm::t('Inactive', 'غير نشط'),
            'on_leave' => Crm::t('On Leave', 'في إجازة'),
        ];
    }

    public static function employeeDepartmentKey(?string $department): string
    {
        return $department === null || $department === '' ? '__unassigned' : $department;
    }

    public static function directoryDepartmentOptions(Builder $employees, bool $includeUnassigned = true): Collection
    {
        $departments = (clone $employees)->groupBy('department');
        if (!$includeUnassigned) {
            $departments->whereNotNull('department')->whereRaw("LOWER(TRIM(department)) NOT IN ('', 'unassigned', '__unassigned')");
        }
        self::orderEmployeeDepartments($departments);
        return $departments->pluck('department')->map(self::employeeDepartmentKey(...))->unique()->values();
    }

    public const DEPARTMENT_ALIASES = [
        'medco' => 'Medco',
        'marketing & business' => 'Marketing',
        'marketing & business development' => 'Marketing',
    ];

    public static function canonicalDepartment(string $department): string
    {
        return self::DEPARTMENT_ALIASES[strtolower(trim($department))] ?? $department;
    }

    public static function orderEmployeeDepartments(Builder $query, string $direction = 'asc', bool $maintenanceLast = false): void
    {
        $direction = $direction === 'desc' ? 'desc' : 'asc';
        $maintenance = $maintenanceLast ? "WHEN LOWER(TRIM(department)) IN ('maintenance', 'maintenance department') THEN 4" : '';
        $query->orderByRaw("CASE
            WHEN LOWER(TRIM(department)) IN ('management', 'executive management', 'management department') THEN 0
            WHEN LOWER(TRIM(department)) IN ('it', 'it department', 'information technology') THEN 1
            WHEN department IS NULL OR department = '' THEN 3
            $maintenance
            ELSE 2 END")
            ->orderByRaw("COALESCE(department, '') ".$direction);
    }

    public static function employeeDepartmentLabel(string $department): string
    {
        $department = self::canonicalDepartment($department);
        $label = match ($department) {
            '__unassigned' => ['en' => 'Unassigned', 'ar' => 'غير محدد'],
            'Call Center' => ['en' => 'Call Centre', 'ar' => 'مركز الاتصال'],
            'Assets' => ['en' => 'Assets', 'ar' => 'الأصول'],
            'Local Sales' => ['en' => 'Local Sales', 'ar' => 'المبيعات المحلية'],
            'HR' => null,
            default => self::departments()[$department] ?? null,
        };

        return $label ? Crm::t($label['en'], $label['ar']) : $department;
    }

    public static function employeeDepartmentIcon(string $department): string
    {
        return match ($department) {
            'Administration', 'Property Management' => 'building',
            'Executive Management' => 'briefcase',
            'Accounting' => 'calculator',
            'Call Center' => 'headphones',
            'Marketing' => 'megaphone',
            'Assets' => 'package',
            'Leasing' => 'key',
            'Selling' => 'home',
            'IT' => 'layers',
            default => 'users',
        };
    }

    public static function employeeProfileSectionOrder(): array
    {
        return [
            'identity','work','passport','emirates-id','visa','labour-card','driving-license','salary',
            'education','employment','languages','family','contacts',
        ];
    }

    public static function employeeEditSections(array $fields): array
    {
        $sections = [
            'identity' => [
                ['employee_code','name','first_name','middle_name','last_name','date_of_birth','gender','blood_group','civil_status'],
                ['height_cm','nationality','country_of_origin','email','phone','emergency_contact','residential_address'],
            ],
            'work' => [['department','company_branch','job_title','status','contract_type','joining_date','probation_end','contract_start','contract_end','attendance_shift','work_hours','annual_leave_days','job_description']],
            'compensation' => [['basic_salary','housing_allowance','other_allowances','transport_allowance','fixed_bonus','monthly_deductions','net_salary','bank_name','iban']],
            'notes' => [['originating_address','personnel_remarks']],
        ];
        $grouped = collect($sections)->flatten()->all();
        $legacyDocuments = collect(EmployeeProfileRecords::LEGACY_COLUMNS)->flatten()->all();
        $sections['notes'][0] = array_merge($sections['notes'][0], array_diff(
            array_column($fields,'name'), $grouped, $legacyDocuments, ['gross_salary','weekly_work_hours']
        ));
        return $sections;
    }

    public static function employeeEditChoices(): array
    {
        $locations = \Carbon\Language::regions();
        asort($locations, SORT_NATURAL | SORT_FLAG_CASE);
        $countries = array_combine($locations, $locations);
        $bloodTypes = ['A+','A-','B+','B-','AB+','AB-','O+','O-'];
        $t = fn($en,$ar) => Crm::t($en,$ar);

        return [
            'gender' => ['Male'=>$t('Male','ذكر'),'Female'=>$t('Female','أنثى')],
            'blood_group' => array_combine($bloodTypes, $bloodTypes),
            'civil_status' => ['Single'=>$t('Single','أعزب'),'Married'=>$t('Married','متزوج'),'Divorced'=>$t('Divorced','مطلق'),'Widowed'=>$t('Widowed','أرمل')],
            'nationality' => $countries + ['Stateless'=>$t('Stateless','عديم الجنسية')],
            'country_of_origin' => $countries,
            'department' => [
                'Executive Management'=>$t('Management','الإدارة العليا'),
                'IT'=>$t('Information and Technology','تقنية المعلومات'),
                'HR'=>$t('Human Resources','الموارد البشرية'),
                'Accounting'=>$t('Accounts','الحسابات'),
                'Legal'=>$t('Legal','الشؤون القانونية'),
                'Leasing'=>$t('Leasing','التأجير'),
                'Property Management'=>$t('Property Management','إدارة العقارات'),
                'Administration'=>$t('Administration','الإدارة'),
                'Procurement'=>$t('Procurement','المشتريات'),
                'Medco'=>'Medco',
                'Local Sales'=>$t('Local Sales','المبيعات المحلية'),
                'Marketing'=>$t('Marketing','التسويق'),
                'Maintenance'=>$t('Maintenance','الصيانة'),
            ],
            'company_branch' => [
                'Head Office, KPRE & MEDCO'=>'Head Office, KPRE & MEDCO',
                'KPRE, Sharjah'=>'KPRE, Sharjah',
                'KPRE, Ajman'=>'KPRE, Ajman',
            ],
            'contract_type' => ['full_time'=>$t('Full Time','دوام كامل'),'part_time'=>$t('Part Time','دوام جزئي'),'temporary'=>$t('Temporary','مؤقت')],
            'attendance_shift' => ['morning'=>$t('Morning','صباحي'),'extended'=>$t('Evening','مسائي')],
        ];
    }

    public static function employeeEditValue(string $field, mixed $value): mixed
    {
        return match ($field) {
            'department' => is_string($value) ? self::canonicalDepartment($value === 'Management' ? 'Executive Management' : $value) : $value,
            'company_branch' => match ($value) {
                'Head Office Dubai','Head Office (KPRE & MEDCO)','Head Office KPRE','Head Office, KPRE & MEDCO, Dubai' => 'Head Office, KPRE & MEDCO',
                'KPRE Sharjah' => 'KPRE, Sharjah',
                'KPRE Ajman' => 'KPRE, Ajman',
                default => $value,
            },
            'work_hours' => is_numeric($value) ? (float)$value : $value,
            'job_title' => $value==='Web Programmer' ? 'Software Engineer' : $value,
            default => $value,
        };
    }

    public static function employeeEditJobTitles(): array
    {
        $titles = [
            'AC Technician','Accountant','Acting Leasing Manager','Assistant','Assistant Engineer','Assistant Finance Manager',
            'Assistant Freehold General Manager','Assistant Leasing Manager','Assistant Local Sales General Manager',
            'Assistant Local Sales Manager','Assistant Manager','Assistant Administrator','Business Development Assistant',
            'Business Development Coordinator','Business Development Manager (International)','Business Development Manager (UAE and GCC)',
            'Business Development Officer','Carpenter','Chief Accountant','Chief Operation Officer','CIS Regional Investment Manager',
            'CIS Regional Sales Manager','Civil Engineer','CRM Manager','Customer Service Officer','Designer','Director Freehold',
            'Director Property Management','Director Property Management & Leasing','Director-Property/Facility Management and Leasing Divisions',
            'Driver','Driving Instructor','Electrical Engineer','Electrician','Engineer','Engineering Coordinator',
            'Executive Officer Coordinator','Executive Secretary','Facility Management and Maintenance Coordinator',
            'Facility Services Management Coordinator','Finance and Administration Manager','Finance Manager','Foreman',
            'Freehold General Manager','Freehold Incharge','Freehold Manager','General Coordinator','General Helper','General Manager',
            'General Manager, Freehold Sales','General Supervisor','Group Chairman & CEO','Head of Freehold, Evaluations & Facility Management',
            'Head of Legal Department','Head of Legal Department and Support Administrator','Helper','Incharge I.T. Department',
            'Incharge of Engineering & Facility Srv. Mgmt. Dpt.','Incharge of Public Relation Department','Incharge Sharjah Branch',
            'IT Assistant','IT Manager','Leasing and Prop/Facility M. Manager Local and Freehold prop','Leasing Consultant','Leasing Manager',
            'Legal adviser','Legal Assistant','Legal Director','Local Sales Assistant Manager','Local Sales Director','Local Sales General Manager',
            'Local Sales Manager','Maintenance Coordinator','Maintenance In-charge','Maintenance Staff','Manager','Manager C.R.',
            'Manager Property/Facility Management Department','Managing Director','Marketing & Business Development Manager-International',
            'Marketing and Facility Management Officer','Marketing Assistant','Marketing Assistant cum Secretary','Marketing Coordinator',
            'Marketing Cum Property Management','Mason','Network Administrator','None','Office Assistant','Office Boy','Office Staff',
            'Office Technical Engineer','Online Consultant','Operations Helper','Operations Manager','Painter','Personal Assistant',
            'Plumber','PRO','Procurement Assistant','Procurement Consultant','Procurement Incharge','Procurement Manager','Procurement Secretary',
            'Property / Facility Management Support','Property and Facility Management Assistant',
            'Property and Facility Management Assistant Manager','Property and Facility Management Manager',
            'Property and Facility Management Manager-Freehold','Property Consultant','Property In-Charge',
            'Property Management and Procurement Director','Property Management Assistant','Property Management Director',
            'Property Management Manager','Property Management Support','Property Searcher','Public Relation and Property Development Manager',
            'Receptionis cum Secretary','Sales','Sales Consultant','Sales Executive','Sales Incharge','Sales Manager','Secretary',
            'Secretary and Marketing coordinator','Security Guard','Security Manager','Senior Consultant',
            'Senior Facility Services Management Coordinator','Senior Marketing Executive','Senior PRO','Senior Procurement Officer',
            'Senior Sales Executive','Sharjah/ Ajman Branch In charge cum Property Consultant','Site Inspector','Swimming Pool Technician',
            'Team Leader','Watchman','Software Engineer',
        ];
        $titles = collect(array_merge($titles, ...array_values(self::jobTitles())))
            ->unique(fn($title) => strtolower($title))
            ->all();
        natcasesort($titles);
        return array_values($titles);
    }

    public static function employeeIntakeFields(array $fields): array
    {
        $order = [
            'employee_code', 'first_name', 'middle_name', 'last_name',
            'department', 'job_title', 'company_branch', 'date_of_birth',
            'joining_date', 'gender', 'blood_group', 'civil_status', 'height_cm',
            'nationality', 'country_of_origin', 'originating_address',
            'residential_address', 'personnel_remarks',
        ];
        $required = ['first_name', 'last_name', 'company_branch', 'residential_address'];
        $fields = array_column($fields, null, 'name');

        return array_map(fn ($name) => in_array($name, $required, true)
            ? array_replace($fields[$name], ['required' => true])
            : $fields[$name], $order);
    }

    public static function departments(): array
    {
        return [
            'Administration'=>['en'=>'Administration','ar'=>'الإدارة'],
            'Executive Management'=>['en'=>'Executive Management','ar'=>'الإدارة العليا'],
            'Accounting'=>['en'=>'Accounting','ar'=>'المحاسبة'],
            'HR'=>['en'=>'Human Resources','ar'=>'الموارد البشرية'],
            'Assets'=>['en'=>'Company Assets','ar'=>'أصول الشركة'],
            'Call Center'=>['en'=>'Call Center','ar'=>'مركز الاتصال'],
            'Property Management'=>['en'=>'Property Management','ar'=>'إدارة العقارات'],
            'Instalments'=>['en'=>'Instalments','ar'=>'الأقساط'],
            'Complaints'=>['en'=>'Complaints','ar'=>'الشكاوى'],
            'Leasing'=>['en'=>'Leasing','ar'=>'التأجير'],
            'Local Sales'=>['en'=>'Local Sales','ar'=>'المبيعات المحلية'],
            'Sales'=>['en'=>'Sales (legacy)','ar'=>'المبيعات (سابقاً)'],
            'Marketing'=>['en'=>'Marketing','ar'=>'التسويق'],
            'Medco'=>['en'=>'Medco','ar'=>'مدكو'],
            'IT'=>['en'=>'Information Technology','ar'=>'تقنية المعلومات'],
            'Legal'=>['en'=>'Legal & Compliance','ar'=>'الشؤون القانونية'],
            'Facilities'=>['en'=>'Facilities & Maintenance','ar'=>'المرافق والصيانة'],
            'Maintenance'=>['en'=>'Maintenance Department','ar'=>'قسم الصيانة'],
        ];
    }

    public static function jobTitles(): array
    {
        return [
            'Procurement'=>['Procurement Manager', 'Procurement Officer', 'Buyer', 'Purchasing Coordinator'],
            'Administration'=>['General Manager', 'Administration Manager', 'Office Manager', 'Administrative Officer', 'Executive Assistant', 'Office Administrator', 'Secretary', 'Receptionist', 'Document Controller', 'Business Coordinator', 'Operations Manager', 'Operations Coordinator', 'Procurement Officer', 'Compliance Officer'],
            'Executive Management'=>['Chairman', 'Chief Executive Officer (CEO)', 'Managing Director', 'Executive Director', 'Chief Operating Officer (COO)', 'Chief Financial Officer (CFO)', 'General Manager', 'Executive Secretary', 'Executive Assistant', 'Strategy Manager'],
            'Accounting'=>['Finance Manager', 'Chief Accountant', 'Senior Accountant', 'General Accountant', 'Property Accountant', 'Accounts Payable Accountant', 'Accounts Receivable Accountant', 'Treasury Officer', 'Cashier', 'Petty Cash Custodian', 'Collection Officer', 'Billing Officer', 'Payroll Accountant', 'Internal Auditor', 'VAT / Tax Accountant', 'Financial Controller'],
            'HR'=>['HR Manager', 'HR Supervisor', 'HR Officer', 'HR Administrator', 'HR Coordinator', 'Recruitment Specialist', 'Talent Acquisition Officer', 'Payroll Officer', 'Time & Attendance Officer', 'PRO / Government Relations Officer', 'Employee Relations Officer', 'Training Coordinator', 'HR Assistant'],
            'Assets'=>['Assets Manager', 'Asset Controller', 'Asset Officer', 'Inventory Controller', 'Storekeeper', 'Procurement Officer', 'Fleet Coordinator', 'Maintenance Coordinator'],
            'Call Center'=>['Call Center Manager', 'Call Center Supervisor', 'Call Center Team Leader', 'Call Center Agent', 'Customer Service Representative', 'Customer Service Supervisor', 'Inquiry Coordinator', 'Lead Dispatcher', 'Quality Assurance Officer', 'Customer Experience Officer', 'Receptionist'],
            'Property Management'=>['Head of Property Management', 'Property Manager', 'Senior Property Manager', 'Property Officer', 'Property Administrator', 'Building Manager', 'Community Manager', 'Property Coordinator', 'Facilities Manager', 'Facilities Supervisor', 'Maintenance Supervisor', 'Maintenance Coordinator', 'Property Inspector', 'Handover Officer', 'Owner Relations Officer', 'Tenant Relations Officer', 'Property Registration Officer'],
            'Instalments'=>['Collections Manager', 'Collection Supervisor', 'Collection Officer', 'Instalments Officer', 'Payment Follow-up Officer', 'Receivables Coordinator', 'Cheque Collection Officer', 'Recovery Officer'],
            'Complaints'=>['Complaints Manager', 'Complaints Supervisor', 'Complaints Officer', 'Customer Care Officer', 'Customer Resolution Specialist', 'Customer Relations Officer', 'Escalation Coordinator', 'Quality Assurance Officer'],
            'Leasing'=>['Leasing Director', 'Head of Leasing', 'Leasing Manager', 'Leasing Team Leader', 'Senior Leasing Consultant', 'Leasing Consultant', 'Leasing Agent', 'Leasing Coordinator', 'Leasing Administrator', 'Rental Listing Agent', 'Renewal Officer', 'Viewing Coordinator', 'Leasing Documentation Officer'],
            'Local Sales'=>['Sales Director', 'Head of Local Sales', 'Sales Manager', 'Sales Team Leader', 'Senior Sales Consultant', 'Property Sales Consultant', 'Real Estate Broker', 'Sales Agent', 'Sales Coordinator', 'Sales Administrator', 'Listing Agent', 'Sales Negotiator', 'Business Development Executive', 'Sales Support Officer'],
            'Sales'=>['Sales Director', 'Sales Manager', 'Sales Team Leader', 'Senior Sales Consultant', 'Sales Consultant', 'Real Estate Broker', 'Sales Agent', 'Sales Coordinator', 'Sales Administrator'],
            'Marketing'=>['Marketing Director', 'Marketing Manager', 'Digital Marketing Manager', 'Marketing Executive', 'Digital Marketing Specialist', 'Social Media Manager', 'Social Media Executive', 'Content Creator', 'Graphic Designer', 'Videographer', 'Photographer', 'SEO Specialist', 'Paid Ads Specialist', 'CRM Marketing Specialist', 'Marketing Coordinator', 'Brand Manager'],
            'Medco'=>['Project Director', 'Projects Manager', 'Construction Manager', 'Site Engineer', 'Civil Engineer', 'MEP Engineer', 'Project Engineer', 'Quantity Surveyor', 'Planning Engineer', 'QS Engineer', 'Site Supervisor', 'Foreman', 'HSE Officer', 'Procurement Engineer', 'Project Coordinator', 'Cost Controller', 'Document Controller', 'Technician'],
            'IT'=>['IT Manager', 'IT Supervisor', 'System Administrator', 'Network Administrator', 'IT Support Engineer', 'IT Service Desk Engineer', 'IT Support Technician', 'Software Developer', 'Database Administrator', 'Information Security Officer', 'IT Infrastructure Engineer', 'ERP Administrator'],
            'Legal'=>['Legal Manager', 'Legal Counsel', 'Legal Advisor', 'Legal Officer', 'Contracts Manager', 'Contracts Administrator', 'Compliance Manager', 'Compliance Officer', 'Legal Secretary', 'Legal Assistant'],
            'Facilities'=>['Facilities Manager', 'Facilities Supervisor', 'Maintenance Manager', 'Maintenance Supervisor', 'MEP Technician', 'Electrician', 'Plumber', 'HVAC Technician', 'General Maintenance Technician', 'Cleaning Supervisor', 'Security Supervisor', 'Handover Inspector'],
            'Maintenance'=>['Maintenance Manager', 'Maintenance Supervisor', 'Maintenance Engineer', 'Maintenance Coordinator', 'Maintenance Technician', 'MEP Technician', 'Electrician', 'Plumber', 'HVAC Technician', 'AC Technician', 'Carpenter', 'Painter', 'Mason', 'Handyman', 'General Technician', 'Field Technician', 'Facility Maintenance Worker', 'Workshop Supervisor'],
        ];
    }
}
