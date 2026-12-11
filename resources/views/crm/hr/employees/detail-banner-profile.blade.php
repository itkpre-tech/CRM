@php
    $name = $employee->name ?? $fallbackName ?? '—';
    $department = \App\Support\HrCatalog::employeeEditValue('department', $employee->department ?? null);
    $designation = \App\Support\HrCatalog::employeeEditValue('job_title', $employee->job_title ?? null);
    $status = ($employee->status ?? null) ?: 'active';
    $statusLabels = \App\Support\HrCatalog::employeeStatusLabels();
    $departmentChoices = $choices['department'] ?? \App\Support\HrCatalog::employeeEditChoices()['department'];
@endphp
<div class="employee-detail-person-name">
    <div class="employee-detail-avatar">
        @if($photoId)
            <img src="{{ route('crm.hr.employee.files.download', [$employee->id, $photoId]) }}" alt="{{ $t('Employee photo', 'صورة الموظف') }}">
        @elseif($employee)
            <span aria-hidden="true">{{ mb_substr((string) $name, 0, 1) }}</span>
        @else
            <svg class="kp-ui-icon" aria-hidden="true"><use href="#kp-ico-calendar"/></svg>
        @endif
    </div>
    <div class="employee-detail-name">
        <h2>{{ $name }}</h2>
        @if($employee)
            <p>{{ $t('Staff ID', 'الرقم الوظيفي') }} <strong dir="auto">{{ $employee->employee_code }}</strong></p>
        @endif
    </div>
</div>
@if($employee)
    <div class="employee-detail-banner-facts">
        <div class="employee-detail-banner-fact">
            <svg class="kp-ui-icon" aria-hidden="true"><use href="#kp-ico-layers"/></svg>
            <div>
                <small>{{ $t('Department', 'القسم') }}</small>
                <strong>{{ filled($department) ? ($departmentChoices[$department] ?? $department) : '—' }}</strong>
            </div>
        </div>
        <div class="employee-detail-banner-fact">
            <svg class="kp-ui-icon" aria-hidden="true"><use href="#kp-ico-briefcase"/></svg>
            <div>
                <small>{{ $t('Designation', 'المسمى الوظيفي') }}</small>
                <strong>{{ $designation ?: '—' }}</strong>
            </div>
        </div>
        <div class="employee-detail-banner-fact">
            <svg class="kp-ui-icon" aria-hidden="true"><use href="#kp-ico-shield"/></svg>
            <div>
                <small>{{ $t('Status', 'الحالة') }}</small>
                <span class="employee-detail-status employee-detail-status-{{ $status }}">{{ $statusLabels[$status] ?? $status }}</span>
            </div>
        </div>
    </div>
@endif
