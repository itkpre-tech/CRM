<section class="leave-request-fields" aria-labelledby="{{ $pickerId }}-fields">
    <h3 id="{{ $pickerId }}-fields">{{ $pickerTitle }}</h3>
    @if($formErrors->any())
        <ul class="leave-request-errors" role="alert" tabindex="-1" data-picker-error>
            @foreach($formErrors->all() as $message)<li>{{ $message }}</li>@endforeach
        </ul>
    @endif
    @php
        $overtime = $register === 'overtime';
        $value = fn ($field, $default = '') => $openPicker && is_scalar(old($field)) ? old($field) : $default;
    @endphp
    <div class="form-grid leave-request-form-grid">
        @foreach(['from' => $t('Date from', 'من تاريخ'), 'to' => $t('Date to', 'إلى تاريخ')] as $field => $label)
            <div class="form-field"><label>{{ $label }}
                <input type="date" name="{{ $field }}" required min="2000-01-01" max="{{ $overtime ? today()->toDateString() : '2100-12-31' }}" value="{{ $value($field, today()->toDateString()) }}">
            </label></div>
        @endforeach
        @foreach(['time_from' => $t('Time from', 'من الساعة'), 'time_to' => $t('Time to', 'إلى الساعة')] as $field => $label)
            <div class="form-field"><label>{{ $label }}
                <input type="time" name="{{ $field }}" required value="{{ $value($field) }}">
            </label></div>
        @endforeach
    </div>
    <div class="form-field"><label>{{ $t('Location', 'الموقع') }}
        <input name="location" maxlength="255" @required($overtime) value="{{ $value('location') }}">
    </label></div>
    <div class="form-field"><label>{{ $overtime ? $t('Note', 'ملاحظة') : $t('Time note', 'ملاحظة الوقت') }}
        <textarea name="note" required maxlength="{{ $overtime ? 500 : 2000 }}" rows="3">{{ $value('note') }}</textarea>
    </label></div>
    <div class="employee-report-picker-footer">
        <button type="submit" class="btn" data-picker-submit @disabled(!$selectedIds)>{{ $overtime ? $t('Save overtime', 'حفظ العمل الإضافي') : $t('Request', 'طلب') }}</button>
        <button type="button" class="btn" command="close" commandfor="{{ $pickerId }}" data-picker-exit>{{ $t('Cancel', 'إلغاء') }}</button>
    </div>
</section>
