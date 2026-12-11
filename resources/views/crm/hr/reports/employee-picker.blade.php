@php
    $leaveRequest = $leaveRequest ?? false;
    $register = $register ?? null;
    $hasStatusFilter = $listing || $leaveRequest || $register;
    if ($leaveRequest) {
        $pickerId = 'leave-request-dialog';
        $pickerTitle = $t('New Leave Request', 'طلب إجازة جديد');
        $action = route('crm.resource.store', ['resource' => $resource, 'dialog' => '1'] + $listQuery);
        $openPicker = $formErrors->any();
        $leaveFields = array_column($spec['fields'], null, 'name');
        $statusOptions = [
            '' => $t('All statuses', 'جميع الحالات'),
            'active' => $t('Active', 'نشط'),
            'inactive' => $t('Inactive', 'غير نشط'),
            'on_leave' => $t('On Leave', 'في إجازة'),
        ];
    } elseif ($register) {
        $pickerId = $register.'-picker';
        $pickerTitle = $register === 'overtime' ? $t('Overtime Register', 'سجل العمل الإضافي') : $t('Short Visit Register', 'سجل الزيارات القصيرة');
        $action = route('crm.hr.reports.register-store', $register);
        $formErrors = $errors->getBag($register);
        $openPicker = $formErrors->any() && request()->query('picker') === $register;
        $selection = $openPicker && is_string(old('selection')) ? json_decode(old('selection'), true) : [request()->query('employee_id')];
        $selectedIds = $employeeGroups->flatten(1)->whereIn('id', is_array($selection) ? $selection : [])->pluck('id')->map(fn ($id) => (int) $id)->all();
        $selectedDepartment = $employeeGroups->has(request()->query('department') ?? '') ? request()->query('department') : null;
        $initialStatus = $selectedIds ? '' : 'active';
        $statusOptions = ['' => $t('All statuses', 'جميع الحالات')] + \App\Support\HrCatalog::employeeStatusLabels();
    } else {
        $pickerId = $listing ? 'employee-listing-picker' : 'employee-report-picker';
        $pickerTitle = $listing ? $t('Employee Listing', 'كشف الموظفين') : $t('Employee Details', 'تفاصيل الموظف');
        $action = route($listing ? 'crm.hr.reports.employees' : 'crm.hr.reports.employee-details');
        $openPicker = $listing && request()->query('picker') === 'listing';
        $requestedId = filter_var(request()->query('employee_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $requestedDepartment = request()->query('department');
        $selectedDepartment = $requestedId ? $employeeGroups->search(fn ($group) => $group->contains('id', $requestedId)) : false;
        $selectedIds = $selectedDepartment === false ? [] : [$requestedId];
        if ($selectedDepartment === false) {
            $selectedDepartment = is_string($requestedDepartment) && $employeeGroups->has($requestedDepartment)
                ? $requestedDepartment
                : null;
        }
        $initialStatus = $listing && $selectedIds && $employeeGroups->get($selectedDepartment)->firstWhere('id', $requestedId)->status === 'inactive'
            ? 'inactive' : 'active';
        $statusOptions = ['active' => $t('Active', 'نشط'), 'inactive' => $t('Inactive', 'غير نشط')];
    }
    $departmentLabel = \App\Support\HrCatalog::employeeDepartmentLabel(...);
    $canSeePhotos = auth()->user()->canPermission('hr.employee_files_view');
    $reportOptions = $listing ? \App\Support\EmployeeListingReport::columns() : [];
@endphp

<dialog id="{{ $pickerId }}" @class(['attendance-print-dialog', 'employee-report-picker', 'employee-listing-picker' => $hasStatusFilter, 'leave-request-dialog no-print' => $leaveRequest || $register, 'work-register-picker' => $register])
    aria-labelledby="{{ $pickerId }}-title" @if($openPicker) data-open-picker @endif>
    <form method="post" action="{{ $action }}" @unless($leaveRequest || $register) target="_blank" rel="noopener" @endunless>
        @csrf
        <input type="hidden" name="selection" value="{{ json_encode($selectedIds) }}">
        <header class="employee-report-picker-header">
            <h2 id="{{ $pickerId }}-title">
                <svg class="kp-ui-icon" aria-hidden="true"><use href="#kp-ico-{{ $leaveRequest ? 'calendar' : 'users' }}"/></svg>
                {{ $pickerTitle }}
            </h2>
            <button type="button" class="btn" command="close" commandfor="{{ $pickerId }}" data-picker-exit>
                <span aria-hidden="true">×</span> {{ $t('Exit', 'خروج') }}
            </button>
        </header>

        <div class="employee-report-picker-columns" style="--department-list-rows: {{ $employeeGroups->count() + 1 }}">
            <section class="employee-report-departments" aria-labelledby="{{ $pickerId }}-departments">
                <h3 id="{{ $pickerId }}-departments">{{ $t('Departments', 'الأقسام') }}</h3>
                <div class="employee-report-picker-controls">
                    <div class="employee-report-picker-filters employee-report-picker-search">
                        <input type="search" data-department-search aria-label="{{ $t('Search departments', 'البحث عن الأقسام') }}" placeholder="{{ $t('Search departments…', 'ابحث عن الأقسام…') }}">
                    </div>
                    <div class="employee-report-picker-count">
                        <span role="status">{{ $t('Departments found', 'الأقسام المطابقة') }} <output data-department-count>{{ $employeeGroups->count() }}</output></span>
                    </div>
                </div>
                <ul class="employee-report-options" aria-labelledby="{{ $pickerId }}-departments">
                    <li>
                        <button type="button" class="employee-report-option" data-all-departments aria-pressed="{{ $selectedDepartment === null ? 'true' : 'false' }}">
                            <svg class="kp-ui-icon" aria-hidden="true"><use href="#kp-ico-layers"/></svg>
                            <span>{{ $t('All Departments', 'جميع الأقسام') }}</span>
                            <small class="employee-report-department-count">{{ $employeeGroups->sum(fn ($group) => $group->count()) }}</small>
                        </button>
                    </li>
                    @foreach($employeeGroups as $department => $group)
                        <li>
                            <button type="button" class="employee-report-option" data-department="{{ $department }}"
                                aria-pressed="{{ $department === $selectedDepartment ? 'true' : 'false' }}">
                                <svg class="kp-ui-icon" aria-hidden="true"><use href="#kp-ico-{{ \App\Support\HrCatalog::employeeDepartmentIcon($department) }}"/></svg>
                                <span data-department-name>{{ $departmentLabel($department) }}</span>
                                <small class="employee-report-department-count">{{ $group->count() }}</small>
                            </button>
                        </li>
                    @endforeach
                    <li data-department-empty hidden>{{ $t('No departments match your filters.', 'لا توجد أقسام مطابقة لعوامل التصفية.') }}</li>
                </ul>
            </section>

            <section aria-labelledby="{{ $pickerId }}-employees">
                <h3 id="{{ $pickerId }}-employees">{{ $hasStatusFilter ? $t('Employees', 'الموظفون') : $t('Employees in selected department', 'موظفو القسم المحدد') }}</h3>
                <div class="employee-report-picker-controls">
                  <div @class(['employee-report-picker-filters', 'employee-report-picker-search' => !$hasStatusFilter, 'employee-listing-search-row' => $hasStatusFilter])>
                    <input type="search" autocomplete="off" data-employee-search aria-label="{{ $t('Search employees', 'البحث عن الموظفين') }}" placeholder="{{ $t('Search employees…', 'ابحث عن الموظفين…') }}" autofocus>
                    @if($hasStatusFilter)
                        <select data-picker-status aria-label="{{ $t('Employee status', 'حالة الموظف') }}">
                            @foreach($statusOptions as $status => $label)
                                <option value="{{ $status }}" @selected($initialStatus === $status)>{{ $label }}</option>
                            @endforeach
                        </select>
                    @endif
                  </div>
                  <div class="employee-report-picker-count">
                    <span role="status">{{ $t('Employees found', 'الموظفون المطابقون') }} <output data-found-count></output></span>
                    <button type="button" class="btn" data-select-all
                        data-select-label="{{ $t('Select All', 'تحديد الكل') }}" data-deselect-label="{{ $t('Deselect All', 'إلغاء تحديد الكل') }}"
                        aria-pressed="false">{{ $t('Select All', 'تحديد الكل') }}</button>
                  </div>
                </div>
                <ul class="employee-report-options employee-report-scroll" aria-labelledby="{{ $pickerId }}-employees">
                    @foreach($employeeGroups as $department => $group)
                        @foreach($group as $person)
                            <li data-employee-department="{{ $department }}" data-directory-status="{{ $person->status }}"
                                @if(($selectedDepartment !== null && $department !== $selectedDepartment) || ($hasStatusFilter && $initialStatus !== '' && $person->status !== $initialStatus)) hidden @endif>
                                <button type="button" class="employee-report-option" data-employee-id="{{ $person->id }}" aria-pressed="{{ in_array((int) $person->id, $selectedIds, true) ? 'true' : 'false' }}">
                                    @include('crm.hr.employees.person-avatar', ['avatarClass' => 'employee-report-avatar'])
                                    <span class="employee-report-person">
                                        <strong data-person-name title="{{ $person->name }}">{{ $person->name }}</strong>
                                        <small>{{ $t('Staff ID', 'الرقم الوظيفي') }} <b data-person-code>{{ filled($person->employee_code) ? $person->employee_code : '—' }}</b></small>
                                        <small>{{ $t('Joined:', 'الانضمام:') }} {{ \App\Support\Crm::date($person->joining_date) }}</small>
                                    </span>
                                </button>
                            </li>
                        @endforeach
                    @endforeach
                    <li data-employee-empty hidden>{{ $t('No employees match your selection.', 'لا يوجد موظفون مطابقون للاختيار.') }}</li>
                </ul>
            </section>

            @if($listing)
                <section aria-labelledby="{{ $pickerId }}-reports">
                    <h3 id="{{ $pickerId }}-reports">{{ $t('Details to Include in Report', 'التفاصيل المطلوب تضمينها في التقرير') }}</h3>
                    <div class="employee-report-picker-controls">
                        <div class="employee-report-picker-filters employee-report-picker-search">
                            <input type="search" data-report-search aria-label="{{ $t('Search report details', 'البحث في تفاصيل التقرير') }}" placeholder="{{ $t('Search report details…', 'ابحث في تفاصيل التقرير…') }}">
                        </div>
                        <div class="employee-report-picker-count">
                            <span role="status">{{ $t('Fields selected', 'الحقول المحددة') }} <output data-report-count>0</output></span>
                            <button type="button" class="btn" data-select-reports
                                data-select-label="{{ $t('Select All', 'تحديد الكل') }}"
                                data-deselect-label="{{ $t('Deselect All', 'إلغاء تحديد الكل') }}">{{ $t('Select All', 'تحديد الكل') }}</button>
                        </div>
                    </div>
                    <ul class="employee-report-options employee-report-scroll" aria-labelledby="{{ $pickerId }}-reports">
                        @foreach($reportOptions as $key => $option)
                            <li data-report-option>
                                <label class="employee-report-option">
                                    <input type="checkbox" name="reports[]" value="{{ $key }}">
                                    <span>{{ $option['title'] }}</span>
                                </label>
                            </li>
                        @endforeach
                        <li data-report-empty hidden>{{ $t('No reports match your search.', 'لا توجد تقارير مطابقة للبحث.') }}</li>
                    </ul>
                </section>
            @endif

            <section aria-labelledby="{{ $pickerId }}-selected">
                <h3 id="{{ $pickerId }}-selected">{{ $t('Selected Employees', 'الموظفون المحددون') }}</h3>
                <div class="employee-report-picker-controls">
                    <div class="employee-report-picker-filters">
                        <input type="search" data-selected-search aria-label="{{ $t('Search selected employees', 'البحث عن الموظفين المحددين') }}" placeholder="{{ $t('Search selected…', 'ابحث ضمن المحددين…') }}">
                        <select data-selected-filter aria-label="{{ $t('Filter selected employees by department', 'تصفية الموظفين المحددين حسب القسم') }}">
                            <option value="">{{ $t('All Departments', 'جميع الأقسام') }}</option>
                            @foreach($employeeGroups->keys() as $department)
                                <option value="{{ $department }}">{{ $departmentLabel($department) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="employee-report-picker-count">
                        <span role="status">{{ $t('Selected', 'المحددون') }} <output data-selected-count>{{ count($selectedIds) }}</output></span>
                        <button type="button" class="btn" data-clear-all disabled>{{ $t('Clear All', 'مسح الكل') }}</button>
                    </div>
                </div>
                <ul class="employee-report-options employee-report-scroll" aria-labelledby="{{ $pickerId }}-selected" data-selected-list
                    data-remove-label="{{ $t('Remove', 'إزالة') }}">
                    <li data-selected-empty>{{ $t('No employees selected.', 'لم يتم تحديد موظفين.') }}</li>
                    <li data-selected-no-matches hidden>{{ $t('No selected employees match your filters.', 'لا يوجد موظفون محددون مطابقون لعوامل التصفية.') }}</li>
                </ul>
            </section>
            @if($register)
                @include('crm.hr.reports.register-fields')
            @elseif($leaveRequest)
                <section class="leave-request-fields" aria-labelledby="{{ $pickerId }}-fields">
                    <h3 id="{{ $pickerId }}-fields">{{ $t('Request Details', 'تفاصيل الطلب') }}</h3>
                    @if($formErrors->any())
                        <ul class="leave-request-errors" role="alert" tabindex="-1" data-picker-error>
                            @foreach($formErrors->all() as $message)<li>{{ $message }}</li>@endforeach
                        </ul>
                    @endif
                    <div class="form-grid leave-request-form-grid">
                        @foreach(['leave_type', 'status', 'start_date', 'end_date', 'reason'] as $fieldName)
                            @include('crm.resource.form-field', ['field' => $leaveFields[$fieldName], 'record' => null, 'editing' => false, 'employeeIntake' => false, 'hideLeaveApprovalHelp' => true])
                        @endforeach
                    </div>
                </section>
            @endif
        </div>

        @unless($register)
        <footer class="employee-report-picker-footer">
            @if($leaveRequest)
                <button type="button" class="btn" command="close" commandfor="{{ $pickerId }}" data-picker-exit>{{ $t('Cancel', 'إلغاء') }}</button>
            @elseif($listing)
                <button type="button" class="btn" data-picker-reset>{{ $t('Reset', 'إعادة تعيين') }}</button>
            @endif
            <button type="submit" class="btn" data-picker-submit @disabled(!$selectedIds)>
                @if($leaveRequest)
                    {{ $t('Save Leave Requests', 'حفظ طلبات الإجازة') }}
                @else
                    {{ $listing ? $t('Print Employee Listing', 'طباعة كشف الموظفين') : $t('Print Employee Details', 'طباعة تفاصيل الموظف') }}
                @endif
            </button>
        </footer>
        @endunless
    </form>
</dialog>
