@php
    $profileSections = $profileSections ?? \App\Support\EmployeeProfileRecords::sections();
    $profileRecords = $profileRecords ?? collect();
    $openProfileType = old('profile_type');
    $savedSection = session('employee_edit_open.employee_id') === (int)$record->id ? session('employee_edit_open.section') : null;
@endphp
@foreach($profileSections as $type => $section)
    @continue(!$editable && $type === 'salary' && !auth()->user()->canResource('payroll','view'))
    @php
        $sectionId = 'employee-profile-'.$type;
        $rows = $profileRecords->get($type, collect());
        $isDocument = $section['document'] ?? false;
        $icon = $section['icon'] ?? ($isDocument ? 'file' : 'users');
    @endphp
    @if($editable)
        <details id="{{ $sectionId }}" class="card employee-profile-records employee-edit-section" @if($openProfileType === $type || $savedSection === $sectionId) open @endif>
            <summary>
                <h2 class="employee-intake-section-heading employee-edit-section-heading">
                    <svg class="kp-ui-icon" aria-hidden="true"><use href="#kp-ico-{{ $icon }}"/></svg>
                    {{ $section['title'] }}
                    <svg class="kp-ui-icon employee-edit-chevron" aria-hidden="true"><use href="#kp-ico-chevron"/></svg>
                </h2>
            </summary>
            @php
                $requested = request()->query('profile_type') === $type ? request()->query('profile_record') : null;
                if(old('profile_type') === $type) $requested = old('profile_record') ?? 'new';
                $selected = is_scalar($requested) ? $rows->first(fn($item) => (string)$item->id === (string)$requested) : null;
                $defaultRecord = $type === 'salary' ? ($rows->firstWhere('active',true) ?? $rows->first()) : $rows->first();
                $editRecord = $requested === 'new' ? null : ($selected ?? $defaultRecord);
                $recordUrl = fn($id) => route('crm.resource.edit', [
                    'resource'=>'employees','id'=>$record->id,'profile_type'=>$type,'profile_record'=>$id,
                ]).'#'.$sectionId;
                $titleField = array_key_first(array_filter($section['fields'], fn($field) => $field[3] ?? false));
                $recordsHeading = $type === 'contacts' ? $t('Contact Persons','جهات الاتصال') : $section['title'].' '.$t('Records','السجلات');
            @endphp
            <div id="{{ $sectionId }}-workspace" class="employee-profile-workspace">
                <div class="employee-profile-sidebar">
                    <div class="employee-profile-sidebar-heading">
                        <strong id="{{ $sectionId }}-records">{{ $recordsHeading }} ({{ $rows->count() }})</strong>
                        <a class="btn primary employee-intake-save" href="{{ $recordUrl('new') }}" data-profile-select="new">
                            <span aria-hidden="true">＋</span>{{ $section['add'] }}
                        </a>
                    </div>
                    @if($rows->isNotEmpty())
                        <ul class="employee-profile-record-list" aria-labelledby="{{ $sectionId }}-records">
                            @foreach($rows as $row)
                                @php
                                    $recordName = $type === 'salary'
                                        ? \App\Support\Crm::displayValue(['type'=>'money'],$row->data['net_salary'] ?? null)
                                        : ($row->data[$titleField] ?? null);
                                @endphp
                                <li>
                                    <a class="employee-profile-record-link" href="{{ $recordUrl($row->id) }}" data-profile-select="record"
                                        @if($editRecord && (int)$editRecord->id === (int)$row->id) aria-current="true" @endif>
                                        <span class="employee-profile-record-icon"><svg class="kp-ui-icon" aria-hidden="true"><use href="#kp-ico-{{ $icon }}"/></svg></span>
                                        <span class="employee-profile-record-info">
                                            <span class="employee-profile-record-name">
                                                <strong>{{ filled($recordName) ? $recordName : $t('Record','السجل').' #'.$row->id }}</strong>
                                                <span class="badge {{ $row->active ? 'ok' : '' }}">{{ $row->active ? $t('Active','نشط') : $t('Inactive','غير نشط') }}</span>
                                            </span>
                                            <small>{{ $t('Created','تاريخ الإنشاء') }} {{ \Illuminate\Support\Carbon::parse($row->created_at)->format('d-m-Y') }}</small>
                                        </span>
                                        <svg class="kp-ui-icon employee-profile-record-chevron" aria-hidden="true"><use href="#kp-ico-chevron"/></svg>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    @else
                        <p class="employee-profile-record-empty muted">{{ $t('No records added.','لم تتم إضافة سجلات.') }}</p>
                    @endif
                </div>
                <div class="employee-profile-editor">
                    @include('crm.hr.employees.profile-record-form', ['addLabel' => $section['add']])
                </div>
            </div>
        </details>
    @else
            @php
                $recordGroups = $rows->map(function($recordRow) use ($section,$t) {
                    $recordFields = [];
                    foreach($section['fields'] as $key => $field) {
                        $value = $recordRow->data[$key] ?? null;
                        $display = match ($field[1]) {
                            'money', 'calculated' => \App\Support\Crm::displayValue(['type'=>'money'],$value),
                            'date' => \App\Support\Crm::date($value),
                            default => filled($value) ? ($field[2][$value] ?? $value) : '—',
                        };
                        $recordFields[] = [$field[0],$display];
                    }
                    $recordFields[] = [$t('Record Created','تاريخ إنشاء السجل'),\Illuminate\Support\Carbon::parse($recordRow->created_at)->format('d-m-Y')];
                    $recordFields[] = [
                        $t('Status','الحالة'),
                        $recordRow->active ? $t('Active','نشط') : $t('Inactive','غير نشط'),
                        $recordRow->active ? 'active' : 'inactive',
                    ];
                    return $recordFields;
                })->all();
                $title = $type === 'salary' ? $t('Salary History','سجل الرواتب') : $section['title'];
            @endphp
        @if(in_array($type, ['contacts','salary'], true))
                @include('crm.hr.employees.detail-card', [
                'card' => [$title,$icon,$type === 'contacts' ? ($contactNotes ?? []) : []],
                    'additionalFieldGroups' => $recordGroups,
                    'emptyMessage' => !$recordGroups ? $t('No records added.','لم تتم إضافة سجلات.') : null,
                ])
            @else
                @forelse($recordGroups as $recordFields)
                    @include('crm.hr.employees.detail-card', ['card' => [$title,$icon,$recordFields]])
                @empty
                    <section class="employee-detail-card">
                        <h2><svg class="kp-ui-icon" aria-hidden="true"><use href="#kp-ico-{{ $icon }}"/></svg>{{ $section['title'] }}</h2>
                        <p class="employee-detail-empty">{{ $t('No records added.','لم تتم إضافة سجلات.') }}</p>
                    </section>
                @endforelse
            @endif
    @endif
@endforeach
