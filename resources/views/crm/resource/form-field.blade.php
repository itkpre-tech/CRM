@php $name=$field['name'];$type=$field['type'];$value=old($name,$record->{$name}??($prefill[$name]??($resource==='employees' && $name==='employee_code' ? ($suggestedEmployeeCode??'') : '')));$value = ($resource==='employees' && $name==='attendance_shift' && !$value) ? 'morning' : $value;$isRead=!empty($field['readonly']);$label=\App\Support\Crm::field($field); @endphp
@php
    $employeeEdit=$resource==='employees' && $editing;
    if ($resource === 'leave_requests') {
        if (!is_scalar($value)) $value = '';
        if ($name === 'employee_id') $label = $t('Employee', 'الموظف');
    }
    if($employeeEdit) {
        if($name==='work_hours')$value=old($name,$record->work_hours??8);
        $value=\App\Support\HrCatalog::employeeEditValue($name,$value);
        $label=match($name) {
            'attendance_shift'=>$t('Attendance Shift','وردية الدوام'),
            'email'=>$t('Employee Email','البريد الإلكتروني للموظف'),
            'phone'=>$t('Employee Phone','هاتف الموظف'),
            'residential_address'=>$t('Employee Residential Address','عنوان سكن الموظف'),
            'basic_salary'=>$t('Basic Salary','الراتب الأساسي'),
            'housing_allowance'=>$t('Staff Allowance','بدل الموظف'),
            'other_allowances'=>$t('Other Allowance','بدل آخر'),
            'transport_allowance'=>$t('Transport Allowance','بدل النقل'),
            'net_salary'=>$t('Total Monthly Salary','إجمالي الراتب الشهري'),
            default=>$label,
        };
        if($name==='annual_leave_days')$value=old($name,$record->annual_leave_days??30);
    }
@endphp
@if($employeeIntake)
    @php
        $label=match($name) {
            'employee_code'=>$t('Staff ID','رقم الموظف'),
            'job_title'=>$t('Designation','المسمى الوظيفي'),
            'date_of_birth'=>$t('Date of Birth','تاريخ الميلاد'),
            'joining_date'=>$t('Joined On','تاريخ الانضمام'),
            'height_cm'=>$t('Height','الطول'),
            'residential_address'=>$t('Current Address','العنوان الحالي'),
            'personnel_remarks'=>$t('Remarks','ملاحظات'),
            default=>$label,
        };
    @endphp
@endif
@php
    $labelTarget=match (true) {
        $employeeIntake && $name==='height_cm'=>'height-feet',
        $resource==='employees' && $name==='job_title'=>'job-title',
        default=>$name,
    };
@endphp
<div @class(['form-field', 'full' => $type==='textarea', 'employee-edit-job-title' => $employeeEdit && $name==='job_title'])><label for="field-{{ $labelTarget }}">{{ $label }} @if(!empty($field['required']))<span style="color:#b8204b">*</span>@endif</label>
@if($resource==='leave_requests' && $name==='status')
@php $leaveStatus = $record->status ?? 'requested'; @endphp
<input id="field-status" readonly value="{{ \App\Support\HrCatalog::leaveRequestLabel($leaveStatus) }}">
<input type="hidden" name="status" value="{{ $leaveStatus }}">
@unless($hideLeaveApprovalHelp ?? false)
    <small>{{ $t('Use HR Approvals to change status.', 'استخدم موافقات الموارد البشرية لتغيير الحالة.') }}</small>
@endunless
@elseif($resource==='leave_requests' && $name==='leave_type')
<select id="field-leave_type" name="leave_type">
    @foreach($field['options'] as $option)
        <option value="{{ $option }}" @selected(($value ?: $field['options'][0]) === $option)>{{ \App\Support\HrCatalog::leaveRequestLabel($option) }}</option>
    @endforeach
</select>
@elseif($isRead)<input @if($employeeEdit) id="field-{{ $labelTarget }}" @endif readonly disabled value="{{ $value?:'0.00' }}">@unless($employeeEdit)<span class="field-help">{{ $t('Calculated automatically','محسوب تلقائياً') }}</span>@endunless
@elseif($employeeEdit && isset($editChoices[$name]))
    @php
        $choices=$editChoices[$name];
        $storedValue=\App\Support\HrCatalog::employeeEditValue($name,$record->{$name}??null);
        if($name==='company_branch' && !is_string($value))$value='';
        if($name!=='company_branch' && filled($storedValue) && !isset($choices[$storedValue]))$choices[$storedValue]=$storedValue;
    @endphp
    <select id="field-{{ $labelTarget }}" name="{{ $name }}" @required(!empty($field['required']))>
        @if($name==='company_branch')
            <option value="" disabled @selected(!isset($choices[$value]))>{{ $t('Select a branch','اختر الفرع') }}</option>
        @elseif($name!=='attendance_shift')
            <option value="">{{ $name==='department'?$t('Select a department','اختر القسم'):$t('Select…','اختر…') }}</option>
        @endif
        @foreach($choices as $choice=>$choiceLabel)
            <option value="{{ $choice }}" @selected((string)$value===(string)$choice)>{{ $choiceLabel }}</option>
        @endforeach
    </select>
@elseif($resource==='employees' && $name==='department')
@php $employeeDepartments=\App\Support\HrCatalog::departments(); @endphp
<select id="field-department" name="department" required>
 <option value="">{{ $t('Select a department','اختر القسم') }}</option>
 @if(filled($record->department??null) && !isset($employeeDepartments[$record->department]))
 <option value="{{ $record->department }}" @selected((string)$value===$record->department)>{{ $record->department }}</option>
 @endif
 @foreach($employeeDepartments as $deptKey=>$deptLabels)
 <option value="{{ $deptKey }}" @selected((string)$value===$deptKey)>{{ $t($deptLabels['en'],$deptLabels['ar']) }}</option>
 @endforeach
</select>
@elseif($resource==='employees' && $name==='job_title')
<select id="field-job-title" name="job_title" required data-selected="{{ $value==='__custom__'?old('custom_job_title'):$value }}">
 <option value="">{{ $t('Select job title after choosing department','اختر القسم أولاً ثم المسمى الوظيفي') }}</option>
</select>
<div id="hr-custom-job-box" class="hr-custom-job-box" hidden>
 <label for="field-custom-job">{{ $t('Custom job title','مسمى وظيفي آخر') }}</label>
 <input id="field-custom-job" type="text" name="custom_job_title" value="{{ old('custom_job_title') }}" maxlength="200" placeholder="{{ $t('Type the position','اكتب المسمى الوظيفي') }}" disabled>
</div>
@elseif($employeeIntake && $name==='company_branch')
    <select id="field-company_branch" name="company_branch" required>
        <option value="">{{ $t('Select a branch','اختر الفرع') }}</option>
        @foreach($employeeBranches as $branch)
            <option value="{{ $branch }}" @selected($value===$branch)>{{ $branch }}</option>
        @endforeach
        <option value="__custom__" @selected($value==='__custom__')>{{ $t('Add a branch','إضافة فرع') }}</option>
    </select>
    <div id="employee-custom-branch" @if($value!=='__custom__') hidden @endif>
        <label for="field-custom-branch">{{ $t('New branch name','اسم الفرع الجديد') }}</label>
        <input id="field-custom-branch" name="custom_company_branch" value="{{ old('custom_company_branch') }}" maxlength="150" @disabled($value!=='__custom__') @required($value==='__custom__')>
    </div>
@elseif($employeeIntake && $name==='height_cm')
    <div class="employee-intake-height">
        <select id="field-height-feet" name="height_feet" aria-label="{{ $t('Height in feet','الطول بالقدم') }}">
            <option value="">{{ $t('Feet','قدم') }}</option>
            @foreach(range(0,9) as $feet)
                <option value="{{ $feet }}" @selected((string) old('height_feet')===(string) $feet)>{{ $feet }} {{ $t('ft','قدم') }}</option>
            @endforeach
        </select>
        <select name="height_inches" aria-label="{{ $t('Height in inches','الطول بالبوصة') }}">
            <option value="">{{ $t('Inches','بوصة') }}</option>
            @foreach(range(0,11) as $inches)
                <option value="{{ $inches }}" @selected((string) old('height_inches')===(string) $inches)>{{ $inches }} {{ $t('in','بوصة') }}</option>
            @endforeach
        </select>
    </div>
@elseif($employeeIntake && isset($intakeChoices[$name]))
    <select id="field-{{ $name }}" name="{{ $name }}">
        <option value="">{{ $t('Select…','اختر…') }}</option>
        @foreach($intakeChoices[$name] as $choice=>$choiceLabel)
            <option value="{{ $choice }}" @selected((string) $value===(string) $choice)>{{ $choiceLabel }}</option>
        @endforeach
    </select>
@elseif($type==='relation')<select id="field-{{ $name }}" name="{{ $name }}" {{ !empty($field['required'])?'required':'' }}><option value="">{{ $t('Select...','اختر...') }}</option>@foreach($refs[$name]??[] as $ref)<option value="{{ $ref['id'] }}" {{ (string)$value===(string)$ref['id']?'selected':'' }}>{{ $ref['label'] }} (#{{ $ref['id'] }})</option>@endforeach</select>
@elseif($type==='select')<select id="field-{{ $name }}" name="{{ $name }}" {{ !empty($field['required'])?'required':'' }}><option value="">{{ $t('Select...','اختر...') }}</option>@foreach($field['options'] as $option)<option value="{{ $option }}" {{ (string)$value===$option?'selected':'' }}>{{ str_replace('_',' ',ucfirst($option)) }}</option>@endforeach</select>
@elseif($type==='textarea')<textarea id="field-{{ $name }}" name="{{ $name }}" rows="{{ $employeeIntake ? 2 : 3 }}" @required($employeeIntake && !empty($field['required']))>{{ $value }}</textarea>
@else
@php $inputType=match($type){'money','number','integer'=>'number','email'=>'email','phone'=>'tel','date'=>'date','datetime'=>'datetime-local','time'=>'time',default=>'text'};if($type==='datetime'&&$value)$value=str_replace(' ','T',substr((string)$value,0,16)); @endphp<input id="field-{{ $name }}" type="{{ $inputType }}" name="{{ $name }}" value="{{ $value }}" @if(!empty($field['required'])) required @endif @if(in_array($type,['money','number'])) min="0" step="0.01" @elseif($type==='integer') min="0" step="1" @endif>
@endif
@if($employeeIntake && $name==='employee_code')<small class="field-help">{{ $t('Suggested automatically. You may change it. Duplicate numbers are blocked, including archived employees.','مقترح تلقائيًا ويمكن تغييره. يمنع تكرار الرقم حتى مع الموظفين المؤرشفين.') }}</small>@endif
</div>
