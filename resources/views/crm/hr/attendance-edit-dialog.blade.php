@php
    $editErrors = $errors->getBag('attendanceEdit');
    $maxDate = $today->toDateString();
    $editDay = min($day, $maxDate);
    $editMode = $editErrors->any() && old('edit_mode') === 'bulk' ? 'bulk' : 'single';
    $editInput = fn ($field, $default = '') => $editErrors->any() && is_string($value = old($field)) ? $value : $default;
@endphp
<dialog id="attendance-edit-dialog" class="attendance-print-dialog" aria-labelledby="attendance-edit-title" closedby="none" @if($editErrors->any()) data-reopen @endif>
    <form method="post" action="{{ route('crm.hr.attendance.update') }}">
        @csrf
        <input type="hidden" name="selection" value="[]">
        <input type="hidden" name="edit_mode" value="{{ $editMode }}">
        @foreach($tableFilters + compact('sort', 'direction') as $field => $value)
            <input type="hidden" name="{{ $field }}" value="{{ $value }}">
        @endforeach
        <h2 id="attendance-edit-title">{{ $editMode === 'bulk' ? $t('Bulk Edit', 'تعديل جماعي') : $t('Single Edit', 'تعديل فردي') }}</h2>
        <p class="attendance-edit-selection">{{ $t('Selected employees', 'الموظفون المحددون') }} <output></output></p>
        @if($editErrors->any())
            <ul class="attendance-form-errors" role="alert">
                @foreach($editErrors->all() as $message)<li>{{ $message }}</li>@endforeach
            </ul>
        @endif
        @include('crm.hr.attendance-date-ranges')
        <div class="attendance-print-fields">
            <label for="attendance-edit-from">{{ $t('From Date', 'من تاريخ') }}</label>
            <input type="date" name="date_from" id="attendance-edit-from" required autofocus min="2000-01-01" max="{{ $maxDate }}" value="{{ $editInput('date_from', $editDay) }}">
            <label for="attendance-edit-to">{{ $t('To Date', 'إلى تاريخ') }}</label>
            <input type="date" name="date_to" id="attendance-edit-to" required min="2000-01-01" max="{{ $maxDate }}" value="{{ $editInput('date_to', $editDay) }}">
            <label class="attendance-punch-option">
                <input type="checkbox" data-apply-punch="check_in" @checked($editInput('check_in') !== '')>
                {{ $t('Update Time In', 'تحديث وقت الدخول') }}
            </label>
            <input type="time" name="check_in" id="attendance-edit-check-in" aria-label="{{ $t('Time In', 'وقت الدخول') }}" value="{{ $editInput('check_in', '08:00') }}">
            <label class="attendance-punch-option">
                <input type="checkbox" data-apply-punch="check_out" @checked($editInput('check_out') !== '')>
                {{ $t('Update Time Out', 'تحديث وقت الخروج') }}
            </label>
            <input type="time" name="check_out" id="attendance-edit-check-out" aria-label="{{ $t('Time Out', 'وقت الخروج') }}" value="{{ $editInput('check_out', '18:00') }}">
        </div>
        <fieldset class="attendance-edit-types">
            <legend>{{ $t('Attendance Type', 'نوع الحضور') }}</legend>
            @foreach(\App\Support\HrAttendancePolicy::EDIT_TYPES as $status => [$en, $ar, $color])
                <label>
                    <input type="radio" name="attendance_type" value="{{ $status }}" required @checked($editInput('attendance_type', 'present') === $status)>
                    <span class="attendance-type-swatch" style="--attendance-type-color:{{ $color }}" aria-hidden="true"></span>
                    {{ $t($en, $ar) }}
                </label>
            @endforeach
        </fieldset>
        <div class="attendance-print-fields">
            <label for="attendance-edit-reason">{{ $t('Reason (optional)', 'السبب (اختياري)') }}</label>
            <textarea name="reason" id="attendance-edit-reason" rows="2" maxlength="500">{{ $editInput('reason') }}</textarea>
        </div>
        <div class="attendance-print-actions">
            <button class="btn employee-action" type="submit">{{ $t('Update', 'تحديث') }}</button>
            <button class="btn employee-action" type="button" data-close-attendance-edit>{{ $t('Close', 'إغلاق') }}</button>
        </div>
    </form>
</dialog>
