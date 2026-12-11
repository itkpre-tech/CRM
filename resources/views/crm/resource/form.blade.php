@extends('crm.layout')
@section('title',$resource==='employees' && $record ? \App\Support\Crm::t('Edit Employee','تعديل موظف') : \App\Support\Crm::title($spec))
@section('content')
@php
    $t=fn($a,$b)=>\App\Support\Crm::t($a,$b);
    $editing=(bool)$record;
    $employeeForm=$resource==='employees';
    $leaveForm=$resource==='leave_requests';
    $employeeIntake=$employeeForm && !$editing;
    $canViewEmployee=$employeeForm && auth()->user()->canResource('employees','view');
    $canViewEmployeePhoto=$canViewEmployee && auth()->user()->canPermission('hr.employee_files_view');
    $canUploadEmployeePhoto=$canViewEmployeePhoto && auth()->user()->canPermission('hr.employee_files_upload');
    $canUploadPhoto=$employeeIntake && $canUploadEmployeePhoto;
    if ($employeeIntake) {
        $countries=\Carbon\Language::regions();
        asort($countries, SORT_NATURAL | SORT_FLAG_CASE);
        $countryOptions=array_combine($countries, $countries);
        $bloodTypes=['A+','A-','B+','B-','AB+','AB-','O+','O-'];
        $intakeChoices=[
            'gender'=>['Male'=>$t('Male','ذكر'),'Female'=>$t('Female','أنثى')],
            'blood_group'=>array_combine($bloodTypes, $bloodTypes),
            'civil_status'=>['Single'=>$t('Single','أعزب'),'Married'=>$t('Married','متزوج'),'Divorced'=>$t('Divorced','مطلق'),'Widowed'=>$t('Widowed','أرمل')],
            'nationality'=>$countryOptions + ['Stateless'=>$t('Stateless','عديم الجنسية')],
            'country_of_origin'=>$countryOptions,
        ];
        $oldBranch=old('company_branch');
        if (is_string($oldBranch) && $oldBranch!=='' && $oldBranch!=='__custom__' && !$employeeBranches->contains($oldBranch)) {
            $employeeBranches=$employeeBranches->push($oldBranch);
        }
    }
@endphp
@if($employeeForm)
<div @class(['employee-intake', 'employee-edit' => $editing])>
    <div class="employee-heading">
        <div class="employee-heading-title">
            <svg class="kp-ui-icon employee-heading-icon" aria-hidden="true"><use href="#kp-ico-users"/></svg>
            <h1>{{ $editing ? $t('Edit Employee','تعديل موظف') : $t('Add Employee','إضافة موظف') }}</h1>
        </div>
        @if($editing)
            <div class="controls">
                @if($canViewEmployee)
                    <a href="{{ route('crm.resource.show',[$resource,$record->id]) }}" class="btn primary employee-intake-save employee-edit-nav-button">
                        <svg class="kp-ui-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>
                        {{ $t('View Employee','عرض الموظف') }}
                    </a>
                @endif
                <a href="{{ route('crm.resource.index',$resource) }}" class="btn primary employee-intake-save employee-edit-nav-button">← {{ $t('Back to list','العودة للقائمة') }}</a>
            </div>
        @endif
    </div>
@elseif($leaveForm)
<link rel="stylesheet" href="{{ asset('assets/css/leave-requests.css') }}?v=2">
<header class="employee-heading">
    <div class="employee-heading-title">
        <svg class="kp-ui-icon employee-heading-icon" aria-hidden="true"><use href="#kp-ico-calendar"/></svg>
        <h1>{{ $editing ? $t('Edit Leave Request', 'تعديل طلب الإجازة') : $t('New Leave Request', 'طلب إجازة جديد') }}</h1>
    </div>
    <a class="btn employee-action" href="{{ route('crm.resource.index', $resource) }}">{{ $t('Back to Leave Requests', 'العودة إلى طلبات الإجازة') }}</a>
</header>
@else
<div class="page-header"><div><p class="eyebrow">{{ $t('RECORD EDITOR','محرر السجلات') }} / {{ strtoupper($spec['module']) }}</p><h1>{{ $editing?$t('Edit','تعديل'):$t('New','إضافة') }} {{ \App\Support\Crm::title($spec) }}</h1><p class="subtext">{{ $t('Entries are saved in the private company database and connected to other modules.','تحفظ البيانات في قاعدة بيانات الشركة الخاصة وتربط بالأقسام الأخرى.') }}</p></div><a href="{{ route('crm.resource.index',$resource) }}" class="btn">← {{ $t('Back to list','العودة للقائمة') }}</a></div>
@endif
@if($resource==='employees')<link rel="stylesheet" href="{{ asset('assets/css/hr-employees-v17.css') }}?v=17.1">@endif
@if($employeeForm && $editing)
    @include('crm.hr.employees.edit-details')
@else
<div @class(['card', 'kp17-employee-form' => $employeeForm, 'leave-request-editor' => $leaveForm])>
@unless($employeeForm)
<div class="card-head"><h2>{{ $t('Information','البيانات') }}</h2><small>{{ $t('Required fields marked with *','الحقول المطلوبة عليها *') }}</small></div>
@endunless
<form method="post" @if($canUploadPhoto) enctype="multipart/form-data" @endif action="{{ $editing?route('crm.resource.update',[$resource,$record->id]):route('crm.resource.store',$resource) }}">@csrf
@if($editing)@method('PUT')@endif
@if($employeeIntake)
    @include('crm.hr.employees.intake-details')
    <div class="form-actions">
        <a href="{{ route('crm.resource.index',$resource) }}" class="btn employee-intake-cancel">{{ $t('Cancel','إلغاء') }}</a>
        <button class="btn primary employee-intake-save" type="submit">
            <svg class="kp-ui-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 3h13l4 4v14H3V3h1Zm3 0v7h9V3M7 21v-7h10v7m-4-15v2"/></svg>
            {{ $t('Save Employee','حفظ الموظف') }}
        </button>
    </div>
@else
<div class="card-body">
<div @class(['form-grid', 'leave-request-form-grid' => $leaveForm])>
@foreach($spec['fields'] as $field)
@include('crm.resource.form-field')
@endforeach
</div>
</div><div class="form-actions"><a href="{{ route('crm.resource.index',$resource) }}" class="btn">{{ $t('Cancel','إلغاء') }}</a><button @class(['btn', 'primary' => !$leaveForm, 'employee-action' => $leaveForm]) type="submit">{{ $leaveForm ? $t('Save Leave Request', 'حفظ طلب الإجازة') : '✓ '.$t('Save Record','حفظ السجل') }}</button></div>
@endif
</form>
</div>
@endif
@if($employeeForm && $editing && $canUploadEmployeePhoto)
    <form id="employee-edit-photo-form" method="post" enctype="multipart/form-data" action="{{ route('crm.hr.employee.files.upload',$record->id) }}">
        @csrf
        <input type="hidden" name="document_type" value="photo">
    </form>
@endif
@if($employeeForm)</div>@endif
@if($resource==='employees')
<link rel="stylesheet" href="{{ asset('assets/css/hr-monthly-v14.css') }}?v=14.1">
<script id="hr-job-catalog" type="application/json">@json($editing ? ['all'=>\App\Support\HrCatalog::employeeEditJobTitles()] : \App\Support\HrCatalog::jobTitles())</script>
<script src="{{ asset('assets/js/hr-v14.js') }}?v=14.3" defer></script>
<script src="{{ asset('assets/js/hr-employees-v17.js') }}?v=17.12" defer></script>
@endif
@if($resource==='payments')<p class="notice wide-spaced">{{ $t('A receipt is immutable once posted. It updates the linked invoice/instalment and automatically posts a balanced journal entry.','الإيصال نهائي بعد الترحيل، ويحدّث الفاتورة/القسط ويرحّل قيداً متوازناً تلقائياً.') }}</p>@endif
@endsection
