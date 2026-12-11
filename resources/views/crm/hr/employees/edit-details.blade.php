@php
    $sections = [
        'identity' => [
            'title' => $t('Employee Identity','هوية الموظف'),
            'icon' => 'users',
        ],
        'work' => [
            'title' => $t('Work Information','معلومات العمل'),
            'icon' => 'briefcase',
        ],
    ];
    $fieldsByName = array_column($spec['fields'], null, 'name');
    $sectionFields = \App\Support\HrCatalog::employeeEditSections($spec['fields']);
    $editChoices = \App\Support\HrCatalog::employeeEditChoices();
    $recordSections = \App\Support\EmployeeProfileRecords::sections();
    $sectionOrder = \App\Support\HrCatalog::employeeProfileSectionOrder();
    $photoUrl = $canViewEmployeePhoto && !empty($profilePhotoId) ? route('crm.hr.employee.files.download', [$record->id, $profilePhotoId]) : null;
    $showPhoto = $canUploadEmployeePhoto || $photoUrl;
    $openSection = old('employee_section');
    $savedSection = session('employee_edit_open.employee_id') === (int)$record->id ? session('employee_edit_open.section') : null;
    $showPhotoResult = session('employee_photo_saved') === (int)$record->id || $errors->has('file');
    $openIdentityByDefault = !$openSection && !$savedSection && !old('profile_type');
@endphp
    @foreach($sectionOrder as $sectionKey)
        @isset($recordSections[$sectionKey])
            @include('crm.hr.employees.profile-records', ['editable' => true, 'profileSections' => [$sectionKey => $recordSections[$sectionKey]]])
            @continue
        @endisset
        @php
            $section = $sections[$sectionKey];
            $isIdentity = $sectionKey === 'identity';
        @endphp
        <details id="employee-{{ $sectionKey }}" class="card employee-edit-section" @if($openSection === $sectionKey || $savedSection === 'employee-'.$sectionKey || ($isIdentity && ($openIdentityByDefault || $showPhotoResult))) open @endif>
            <summary>
                <h2 class="employee-intake-section-heading employee-edit-section-heading">
                    <svg class="kp-ui-icon" aria-hidden="true"><use href="#kp-ico-{{ $section['icon'] }}"/></svg>
                    {{ $section['title'] }}
                    <svg class="kp-ui-icon employee-edit-chevron" aria-hidden="true"><use href="#kp-ico-chevron"/></svg>
                </h2>
            </summary>
            <form method="post" class="employee-section-form" action="{{ route('crm.resource.update',['employees',$record->id]) }}">
                @csrf
                @method('PUT')
                <input type="hidden" name="employee_section" value="{{ $sectionKey }}">
            @if($isIdentity)
                <div @class(['employee-edit-identity', 'employee-edit-identity-with-photo' => $showPhoto])>
                @if($showPhoto)
                    <div class="employee-edit-photo">
                        @if($canUploadEmployeePhoto)
                            <input class="employee-sr-only" id="employee-photo" type="file" name="file" form="employee-edit-photo-form" accept="image/jpeg,image/png,image/webp" aria-describedby="employee-photo-help" required>
                            <label @class(['employee-intake-photo-placeholder', 'has-photo' => $photoUrl]) for="employee-photo">
                                <svg class="kp-ui-icon" aria-hidden="true"><use href="#kp-ico-users"/></svg>
                                <img id="employee-photo-preview" @if($photoUrl) src="{{ $photoUrl }}" @else hidden @endif alt="">
                                <strong>{{ $photoUrl ? $t('Update Photo','تحديث الصورة') : $t('Upload Photo','رفع الصورة') }}</strong>
                                <small id="employee-photo-help">{{ $t('JPG, PNG, WebP (max 10 MB)','JPG، PNG، WebP (حتى 10 ميغابايت)') }}</small>
                            </label>
                        @else
                            <a class="employee-intake-photo-placeholder has-photo" href="{{ $photoUrl }}">
                                <img src="{{ $photoUrl }}" alt="{{ $t('Employee photo','صورة الموظف') }}">
                                <strong>{{ $t('View Photo','عرض الصورة') }}</strong>
                            </a>
                        @endif
                        @if($canUploadEmployeePhoto)
                            <div class="employee-edit-photo-actions">
                                @if($photoUrl)
                                    <a class="btn tiny" href="{{ $photoUrl }}">{{ $t('View Photo','عرض الصورة') }}</a>
                                @endif
                                <button class="btn tiny primary" form="employee-edit-photo-form" type="submit">{{ $t('Save Photo','حفظ الصورة') }}</button>
                            </div>
                        @endif
                    </div>
                @endif
                <div class="employee-edit-identity-fields">
            @endif
                @foreach($sectionFields[$sectionKey] as $fieldRow)
                    <div class="employee-edit-fields">
                        @foreach($fieldRow as $fieldName)
                            @isset($fieldsByName[$fieldName])
                                @include('crm.resource.form-field', ['field' => $fieldsByName[$fieldName]])
                            @endisset
                        @endforeach
                    </div>
                @endforeach
            @if($isIdentity)
                </div>
                </div>
            @endif
                <div class="form-actions employee-section-actions">
                    <button class="btn employee-intake-cancel" type="reset">{{ $t('Cancel','إلغاء') }}</button>
                    <button class="btn primary employee-intake-save" type="submit">{{ $t('Save Changes','حفظ التغييرات') }}</button>
                </div>
            </form>
        </details>
    @endforeach
