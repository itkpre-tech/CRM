@php
    $dialogId = 'leave-approval-dialog-'.$leave->id;
    $openDialog = $reviewId !== null && (int) $reviewId === (int) $leave->id;
    $formErrors = $errors->getBag('leaveApproval');
    $restore = $openDialog && $formErrors->any();
    $actions = $canReview ? \App\Support\LeaveRequestReview::actions($leave) : [];
    $requested = $leave->status === 'requested';
    $from = $requested ? ($leave->proposed_start_date ?? $leave->start_date) : $leave->start_date;
    $to = $requested ? ($leave->proposed_end_date ?? $leave->end_date) : $leave->end_date;
    $buttons = [
        'approved' => $t('Approve', 'اعتماد'),
        'rejected' => $t('Reject', 'رفض'),
        'cancelled' => $t('Cancel', 'إلغاء'),
    ];
@endphp
<dialog id="{{ $dialogId }}" class="attendance-print-dialog employee-report-picker leave-approval-dialog no-print"
    aria-labelledby="{{ $dialogId }}-title" @if($openDialog) data-open-leave-review @endif>
    <header class="employee-report-picker-header">
        <h2 id="{{ $dialogId }}-title">
            <svg class="kp-ui-icon" aria-hidden="true"><use href="#kp-ico-file"/></svg>
            {{ $t('Leave Request Approval', 'اعتماد طلبات الإجازة') }}
        </h2>
        <button type="button" class="btn" command="close" commandfor="{{ $dialogId }}">
            <span aria-hidden="true">×</span> {{ $t('Exit', 'خروج') }}
        </button>
    </header>

    <div class="leave-approval-dialog-grid">
        <section class="leave-approval-dialog-section">
            <h3>{{ $t('Request Information', 'بيانات الطلب') }}</h3>
            @if($person)
                @include('crm.hr.employees.person-cell', ['personUrl' => $canViewEmployees && !$person->deleted_at ? route('crm.resource.show', ['employees', $person->id]) : null])
            @endif
            <dl class="leave-approval-request-facts">
                <div><dt>{{ $t('Staff ID', 'الرقم الوظيفي') }}</dt><dd><bdi>{{ $person->employee_code ?? '—' }}</bdi></dd></div>
                <div><dt>{{ $t('Leave Type', 'نوع الإجازة') }}</dt><dd>{{ $leaveLabel($leave->leave_type) }}</dd></div>
                <div><dt>{{ $t('Leave Dates', 'تواريخ الإجازة') }}</dt><dd><bdi>{{ \App\Support\Crm::date($leave->start_date ?? '—') }} – {{ \App\Support\Crm::date($leave->end_date ?? '—') }}</bdi></dd></div>
                <div><dt>{{ $t('Status', 'الحالة') }}</dt><dd>@include('crm.hr.reports.leave-request-status', ['status' => $leave->status])</dd></div>
                @if(filled($leave->reason))
                    <div><dt>{{ $t('Reason', 'السبب') }}</dt><dd dir="auto">{{ $leave->reason }}</dd></div>
                @endif
            </dl>
        </section>

        <section class="leave-approval-dialog-section">
            <h3>{{ $t('HR Review', 'مراجعة الموارد البشرية') }}</h3>
            @if($restore)
                <ul class="leave-request-errors" role="alert">
                    @foreach($formErrors->all() as $message)
                        <li>{{ $message }}</li>
                    @endforeach
                </ul>
            @endif
            @if($actions)
                <form method="post" action="{{ route('crm.hr.leave-approval.update', ['id' => $leave->id] + $filters) }}" class="leave-approval-form">
                    @csrf
                    <input type="hidden" name="revision" value="{{ \App\Support\LeaveRequestReview::revision($leave) }}">
                    <div class="leave-approval-dates">
                        <div class="form-field">
                            <label for="{{ $dialogId }}-from">{{ $t('Date From', 'من تاريخ') }}</label>
                            <input id="{{ $dialogId }}-from" type="date" name="start_date" value="{{ $restore && $requested ? old('start_date', $from) : $from }}" @if(!$requested && $from) readonly @endif>
                        </div>
                        <div class="form-field">
                            <label for="{{ $dialogId }}-to">{{ $t('Date To', 'إلى تاريخ') }}</label>
                            <input id="{{ $dialogId }}-to" type="date" name="end_date" value="{{ $restore ? old('end_date', $to) : $to }}">
                        </div>
                    </div>
                    <div class="form-field">
                        <label for="{{ $dialogId }}-note">{{ $t('HR Note', 'ملاحظة الموارد البشرية') }}</label>
                        <textarea id="{{ $dialogId }}-note" name="review_remarks" rows="4" maxlength="2000" dir="auto">{{ $restore ? old('review_remarks', $leave->review_remarks) : $leave->review_remarks }}</textarea>
                    </div>
                    <div class="employee-filter-actions">
                        @foreach($actions as $action)
                            <button type="submit" name="decision" value="{{ $action }}" @class(['btn', 'primary' => $action === 'approved', 'danger' => $action !== 'approved'])>{{ $buttons[$action] }}</button>
                        @endforeach
                    </div>
                </form>
            @else
                <dl class="leave-approval-request-facts">
                    <div>
                        <dt>{{ $t('Suggested Dates', 'التواريخ المقترحة') }}</dt>
                        <dd>@include('crm.hr.reports.leave-suggested-dates', ['reviewedLeave' => $leave])</dd>
                    </div>
                    <div><dt>{{ $t('HR Note', 'ملاحظة الموارد البشرية') }}</dt><dd dir="auto">{{ filled($leave->review_remarks) ? $leave->review_remarks : '—' }}</dd></div>
                </dl>
            @endif
        </section>
    </div>
</dialog>
