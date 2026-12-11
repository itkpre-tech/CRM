@php
    $profileRecords = $profileRecords ?? collect();
    $recordSections = \App\Support\EmployeeProfileRecords::sections();
    $sectionOrder = \App\Support\HrCatalog::employeeProfileSectionOrder();
    $fieldsByName = array_column($spec['fields'],null,'name');
    $choices = \App\Support\HrCatalog::employeeEditChoices();
    $canViewPayroll = auth()->user()->canResource('payroll','view');
    $canManage = $canEdit && empty($spec['locked']);
    $photo = $canSeeFiles ? ($employeeFiles ?? collect())->firstWhere('document_type','photo') : null;
    $statuses = \App\Support\HrCatalog::employeeStatusLabels();
    $status = $record->status ?: 'active';
    $statusLabel = $statuses[$status] ?? $status;
    $sectionIcons = [
        'identity'=>'users','work'=>'briefcase','passport'=>'file','emirates-id'=>'shield','visa'=>'file',
        'labour-card'=>'receipt','driving-license'=>'key','salary'=>'calculator','education'=>'file',
        'employment'=>'clock','languages'=>'message','family'=>'users','contacts'=>'phone',
    ];
    $primaryTitles = ['identity'=>$t('Employee Identity','هوية الموظف'),'work'=>$t('Work Information','معلومات العمل')];
    $fields = function (array $names) use ($fieldsByName,$record,$choices,$t,$statusLabel,$status) {
        $rows = [];
        foreach ($names as $name) {
            if (!isset($fieldsByName[$name])) continue;
            $field = $fieldsByName[$name];
            $label = $name === 'attendance_shift' ? $t('Attendance Shift','وردية الدوام') : \App\Support\Crm::field($field);
            $value = \App\Support\HrCatalog::employeeEditValue($name,$record->$name ?? null);
            if ($name === 'status') {
                $rows[] = [$label,$statusLabel,$status];
            } elseif (filled($value)) {
                $display = $field['type'] === 'date' ? \App\Support\Crm::date($value) : ($choices[$name][$value] ?? $value);
                $rows[] = [$label,$display];
            } else {
                $rows[] = [$label,'—'];
            }
        }
        return $rows;
    };
    $activeVisa = $profileRecords->get('visa',collect())->firstWhere('active',true);
    $activeId = $profileRecords->get('emirates-id',collect())->firstWhere('active',true);
    $identityColumns = [
        [
            [$t('Personal Information','البيانات الشخصية'),'users',$fields(['name','first_name','middle_name','last_name','gender','date_of_birth','nationality','country_of_origin','civil_status','blood_group','height_cm'])],
        ],
        [
            [$t('Employment Identity Details','بيانات الهوية الوظيفية'),'briefcase',$fields(['employee_code','contract_type','joining_date','status','company_branch'])],
            [$t('Additional Information','معلومات إضافية'),'file',[
                [$t('Visa Type','نوع التأشيرة'),$activeVisa->data['visa_type'] ?? '—'],
                [$t('Visa Number','رقم التأشيرة'),$activeVisa->data['number'] ?? $record->visa_number ?? '—'],
                [$t('Emirates ID Number','رقم الهوية الإماراتية'),$activeId->data['number'] ?? $record->emirates_id ?? '—'],
            ]],
        ],
        [
            [$t('Contact Information','بيانات الاتصال'),'phone',$fields(['phone','email','emergency_contact','residential_address'])],
            [$t('Status & Key Dates','الحالة والتواريخ الرئيسية'),'calendar',array_merge($fields(['status','joining_date','probation_end','contract_end']),[[$t('Created','تاريخ الإنشاء'),$record->created_at],[$t('Record ID','رقم السجل'),'#'.$record->id]])],
        ],
    ];
    $detailCards = [
        'work'=>[
            [$t('Work & Department','البيانات الوظيفية'),'briefcase',$fields(['department','company_branch','job_title','job_description','status'])],
            [$t('Employment Contract','عقد العمل'),'file',$fields(['contract_type','joining_date','contract_start','contract_end','probation_end'])],
            [$t('Schedule & Leave','الدوام والإجازة'),'calendar',$fields(['attendance_shift','work_hours','annual_leave_days'])],
        ],
    ];
    if($canViewPayroll) {
        $detailCards['salary'] = [
            [$t('Banking','البيانات البنكية'),'receipt',$fields(['bank_name','iban'])],
        ];
    }
@endphp

<link rel="stylesheet" href="{{ asset('assets/css/employee-details.css') }}?v=9">
<script src="{{ asset('assets/js/employee-details.js') }}?v=2" defer></script>

<header class="employee-heading">
    <div class="employee-heading-title">
        <svg class="kp-ui-icon employee-heading-icon" aria-hidden="true"><use href="#kp-ico-users"/></svg>
        <h1>@yield('title')</h1>
    </div>
</header>

<div class="employee-detail-banner">
    @include('crm.hr.employees.detail-banner-profile', ['employee' => $record, 'photoId' => $photo->id ?? null])
    <nav class="employee-detail-actions no-print" aria-label="{{ $t('Employee operations','عمليات الموظف') }}">
        <div class="employee-detail-action-row">
            @if($canManage)
                <a class="btn" href="{{ route('crm.resource.edit',['employees',$record->id]) }}">
                    <svg class="kp-ui-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="m14 6 4 4M4 20l4.5-1L20 7.5a2.8 2.8 0 0 0-4-4L4.5 15Z"/></svg>{{ $t('Edit','تعديل') }}
                </a>
                <details class="employee-detail-status-control" @if($errors->has('status')) open @endif>
                    <summary class="btn"><svg class="kp-ui-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M20 7v5h-5M4 17v-5h5m11 0A8 8 0 0 0 7 6m10 12a8 8 0 0 1-13-6"/></svg>{{ $t('Change Status','تغيير الحالة') }}</summary>
                    <form class="employee-detail-status-form" method="post" action="{{ route('crm.resource.employees.status',$record->id) }}">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="return_to" value="profile">
                        <label for="employee-detail-status">{{ $t('Status','الحالة') }}</label>
                        <select id="employee-detail-status" name="status">
                            @foreach($statuses as $value=>$label)
                                <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <button class="btn primary" type="submit">{{ $t('Save Changes','حفظ التغييرات') }}</button>
                    </form>
                </details>
            @endif
            @if(auth()->user()->canResource('attendance','view'))
                <a class="btn" href="{{ route('crm.hr.reports.attendance-summary',['employee_id'=>$record->id,'employment'=>'all']) }}"><svg class="kp-ui-icon" aria-hidden="true"><use href="#kp-ico-calendar"/></svg>{{ $t('Attendance colors','ألوان الحضور') }}</a>
                <a class="btn" href="{{ route('crm.hr.workflow',['page'=>'short-visits','employee_id'=>$record->id]) }}"><svg class="kp-ui-icon" aria-hidden="true"><use href="#kp-ico-calendar"/></svg>{{ $t('Short Visit','زيارة قصيرة') }}</a>
                <a class="btn" href="{{ route('crm.hr.workflow',['page'=>'overtime','employee_id'=>$record->id]) }}"><svg class="kp-ui-icon" aria-hidden="true"><use href="#kp-ico-clock"/></svg>{{ $t('Overtime','العمل الإضافي') }}</a>
            @endif
        </div>
        <div class="employee-detail-action-row">
            @if(auth()->user()->canResource('attendance','view'))
                <a class="btn" href="{{ route('crm.hr.workflow',['page'=>'approvals','employee_id'=>$record->id]) }}"><svg class="kp-ui-icon" aria-hidden="true"><use href="#kp-ico-shield"/></svg>{{ $t('Approvals','الموافقات') }}</a>
            @endif
            <a class="btn" href="{{ route('crm.hr.reports.index',['employee_id'=>$record->id]) }}"><svg class="kp-ui-icon" aria-hidden="true"><use href="#kp-ico-chart"/></svg>{{ $t('Reports','التقارير') }}</a>
            @if($canSeeFiles || in_array(auth()->user()->role,['owner','admin'],true))
                <a class="btn" href="#kp18-employee-files"><svg class="kp-ui-icon" aria-hidden="true"><use href="#kp-ico-file"/></svg>{{ $t('Share Documents','مشاركة المستندات') }}</a>
            @endif
            <button type="button" class="btn print-record-button" onclick="window.print()">{{ $t('Print Record','طباعة السجل') }}</button>
            <a class="btn" href="{{ route('crm.resource.index','employees') }}">{{ $t('All Records','كل السجلات') }}</a>
        </div>
    </nav>
</div>

<nav class="employee-detail-tabs no-print" data-employee-detail-tabs="{{ old('employee_details_upload') ? 'work' : 'identity' }}" aria-label="{{ $t('Employee details sections','أقسام تفاصيل الموظف') }}">
    @foreach($sectionOrder as $key)
        @continue($key === 'salary' && !$canViewPayroll)
        <a id="employee-detail-tab-{{ $key }}" href="#employee-detail-panel-{{ $key }}" @if($key === 'identity') aria-current="true" @endif>
            <svg class="kp-ui-icon" aria-hidden="true"><use href="#kp-ico-{{ $sectionIcons[$key] }}"/></svg>
            {{ $primaryTitles[$key] ?? $recordSections[$key]['title'] }}
        </a>
    @endforeach
</nav>

@foreach($sectionOrder as $key)
    @continue($key === 'salary' && !$canViewPayroll)
    <section id="employee-detail-panel-{{ $key }}" class="employee-detail-panel" aria-label="{{ $primaryTitles[$key] ?? $recordSections[$key]['title'] }}">
        @if($key === 'identity')
            <div class="employee-detail-overview">
                @foreach($identityColumns as $column)
                    <div class="employee-detail-overview-column">
                        @foreach($column as $card)
                            @include('crm.hr.employees.detail-card', ['card' => $card])
                        @endforeach
                    </div>
                @endforeach
            </div>
        @else
            <div @class([
                'employee-detail-grid',
                'employee-detail-grid-pair' => $key === 'salary',
                'employee-detail-grid-full' => !in_array($key, ['work','salary'],true),
            ])>
                @if($key === 'salary')
                    @include('crm.hr.employees.profile-records', ['editable' => false, 'profileSections' => ['salary' => $recordSections['salary']]])
                @endif
                @foreach($detailCards[$key] ?? [] as $card)
                    @include('crm.hr.employees.detail-card', ['card' => $card])
                @endforeach
                @if($key !== 'salary' && isset($recordSections[$key]))
                    @include('crm.hr.employees.profile-records', [
                        'editable' => false,
                        'profileSections' => [$key => $recordSections[$key]],
                        'contactNotes' => $key === 'contacts' ? $fields(['personnel_remarks','originating_address']) : [],
                    ])
                @endif
            </div>
            @if($key === 'work')
                @include('crm.hr.employees.detail-documents')
            @endif
        @endif
    </section>
@endforeach
