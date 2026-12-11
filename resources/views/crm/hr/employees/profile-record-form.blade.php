@php
    $route = $editRecord
        ? route('crm.hr.employee.profile-records.update', [$record->id,$type,$editRecord->id])
        : route('crm.hr.employee.profile-records.store', [$record->id,$type]);
    $inactive = $editRecord && !$editRecord->active;
    $refill = !$inactive && old('profile_type') === $type && (string)old('profile_record') === (string)($editRecord->id ?? '');
    $formKey = $sectionId.'-'.($editRecord->id ?? 'new');
    $statusFormId = $editRecord ? $formKey.'-status' : null;
@endphp
<form method="post" class="employee-profile-record-form" action="{{ $route }}">
    @csrf
    @if($editRecord)
        @method('PUT')
        <input type="hidden" name="profile_record" value="{{ $editRecord->id }}">
    @endif
    <input type="hidden" name="profile_type" value="{{ $type }}">
    @if($inactive)
        <p id="{{ $formKey }}-inactive" class="employee-profile-inactive-note">{{ $t('Inactive record. Activate it to make changes.','السجل غير نشط. نشّطه لإجراء تغييرات.') }}</p>
    @endif
    <fieldset class="employee-edit-fields" @disabled($inactive) @if($inactive) aria-describedby="{{ $formKey }}-inactive" @endif>
        @foreach($section['fields'] as $key => $field)
            @php
                $value = $refill ? old('fields.'.$key) : ($editRecord->data[$key] ?? null);
                $fieldId = $formKey.'-'.$key;
            @endphp
            <div class="form-field">
                <label for="{{ $fieldId }}">{{ $field[0] }} @if($field[3] ?? false)<span aria-hidden="true">*</span>@endif</label>
                @if($field[1] === 'select')
                    @php
                        $options = $field[2];
                        $savedOption = $editRecord->data[$key] ?? null;
                        if(filled($savedOption) && !isset($options[$savedOption])) $options[$savedOption] = $savedOption;
                    @endphp
                    <select id="{{ $fieldId }}" name="fields[{{ $key }}]" @required($field[3] ?? false)>
                        <option value="">{{ $t('Select…','اختر…') }}</option>
                        @foreach($options as $option => $label)
                            <option value="{{ $option }}" @selected((string)$value === (string)$option)>{{ $label }}</option>
                        @endforeach
                    </select>
                @elseif($field[1] === 'textarea')
                    <textarea id="{{ $fieldId }}" name="fields[{{ $key }}]" maxlength="2000" rows="2">{{ $value }}</textarea>
                @elseif($field[1] === 'calculated')
                    <input id="{{ $fieldId }}" value="{{ $editRecord->data[$key] ?? '0.00' }}" data-salary-total readonly>
                @elseif($field[1] === 'money')
                    <input id="{{ $fieldId }}" name="fields[{{ $key }}]" type="number" value="{{ $value }}" min="0" step="0.01">
                @else
                    <input id="{{ $fieldId }}" name="fields[{{ $key }}]" type="{{ $field[1] }}" value="{{ $value }}"
                        @required($field[3] ?? false)
                        @if($field[1] === 'number') min="{{ $key==='age' ? 0 : 1900 }}" max="{{ $key==='age' ? 130 : 2100 }}" step="1" @endif>
                @endif
                @if($refill)
                    @error('fields.'.$key)<small class="employee-profile-field-error">{{ $message }}</small>@enderror
                @endif
            </div>
        @endforeach
    </fieldset>
    <div class="form-actions employee-section-actions">
        @if($statusFormId)
            <button class="btn employee-intake-cancel" form="{{ $statusFormId }}" name="active" value="{{ $editRecord->active ? 0 : 1 }}" type="submit">
                {{ $editRecord->active ? $t('Deactivate','إلغاء التنشيط') : $t('Activate','تنشيط') }}
            </button>
        @endif
        <button class="btn employee-intake-cancel" type="reset" @disabled($inactive)>{{ $t('Cancel','إلغاء') }}</button>
        <button class="btn primary employee-intake-save" type="submit" @disabled($inactive)>{{ $editRecord ? $t('Save Changes','حفظ التغييرات') : $addLabel }}</button>
    </div>
</form>
@if($statusFormId)
    <form id="{{ $statusFormId }}" method="post" action="{{ route('crm.hr.employee.profile-records.status',[$record->id,$type,$editRecord->id]) }}">
        @csrf
        @method('PATCH')
    </form>
@endif
