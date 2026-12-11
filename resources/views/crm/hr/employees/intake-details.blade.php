@php
    $fieldsByName = array_column($spec['fields'], null, 'name');
    $canCreateLogin = in_array(auth()->user()->role, ['owner','admin'], true);
    $hasProfileAccess = $canUploadPhoto || $canCreateLogin;
    $personalColumns = [
        ['employee_code', 'first_name', 'middle_name', 'last_name'],
        ['date_of_birth', 'gender', 'blood_group', 'civil_status', 'height_cm'],
    ];
    $employmentColumns = [
        ['department', 'job_title'],
        ['company_branch', 'joining_date'],
        ['nationality', 'country_of_origin'],
    ];
@endphp
<div class="card-body employee-intake-layout">
    <div @class(['employee-intake-top', 'employee-intake-top-with-access' => $hasProfileAccess])>
        @if($hasProfileAccess)
            <section class="employee-intake-access" aria-labelledby="employee-access-heading">
                <h2 class="employee-intake-section-heading" id="employee-access-heading">
                    <svg class="kp-ui-icon" aria-hidden="true"><use href="#kp-ico-users"/></svg>
                    {{ $t('Profile & Access','الملف الشخصي والوصول') }}
                </h2>
                @include('crm.hr.employees.intake-account')
            </section>
        @endif
        <section aria-labelledby="employee-personal-heading">
            <h2 class="employee-intake-section-heading" id="employee-personal-heading">
                <svg class="kp-ui-icon" viewBox="0 0 24 24" aria-hidden="true"><rect x="2" y="5" width="20" height="15" rx="2"/><path d="M9 5V3m6 2V3m0 8h3m-3 4h3M5 16a3.5 3.5 0 0 1 7 0"/><circle cx="8.5" cy="10.5" r="1.5"/></svg>
                {{ $t('Personal Details','البيانات الشخصية') }}
            </h2>
            <div class="employee-intake-personal">
                @foreach($personalColumns as $column)
                    <div class="employee-intake-fields">
                        @foreach($column as $fieldName)
                            @include('crm.resource.form-field', ['field' => $fieldsByName[$fieldName]])
                        @endforeach
                    </div>
                @endforeach
            </div>
        </section>
    </div>

    <section class="employee-intake-section" aria-labelledby="employee-employment-heading">
        <h2 class="employee-intake-section-heading" id="employee-employment-heading">
            <svg class="kp-ui-icon" aria-hidden="true"><use href="#kp-ico-briefcase"/></svg>
            {{ $t('Employment Details','بيانات التوظيف') }}
        </h2>
        <div class="employee-intake-employment">
            @foreach($employmentColumns as $column)
                <div class="employee-intake-fields">
                    @foreach($column as $fieldName)
                        @include('crm.resource.form-field', ['field' => $fieldsByName[$fieldName]])
                    @endforeach
                </div>
            @endforeach
        </div>
    </section>

    <section class="employee-intake-section" aria-labelledby="employee-address-heading">
        <h2 class="employee-intake-section-heading" id="employee-address-heading">
            <svg class="kp-ui-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M20 10c0 6-8 12-8 12S4 16 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="2.5"/></svg>
            {{ $t('Address & Notes','العنوان والملاحظات') }}
        </h2>
        <div class="employee-intake-address">
            @foreach(['originating_address', 'residential_address', 'personnel_remarks'] as $fieldName)
                @include('crm.resource.form-field', ['field' => $fieldsByName[$fieldName]])
            @endforeach
        </div>
    </section>
</div>
