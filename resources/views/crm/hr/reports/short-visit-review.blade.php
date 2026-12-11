@php
    $id = 'visit-review-'.$visit->id;
    $restore = $errors->any() && (string)old('visit_id') === (string)$visit->id;
@endphp
<dialog id="{{ $id }}" class="attendance-print-dialog employee-report-picker leave-approval-dialog no-print" aria-labelledby="{{ $id }}-title" @if($restore) data-open-leave-review @endif>
    <header class="employee-report-picker-header">
        <h2 id="{{ $id }}-title">{{ $t('Short Visit Review', 'مراجعة الزيارة القصيرة') }}</h2>
        <button type="button" class="btn" command="close" commandfor="{{ $id }}">{{ $t('Close', 'إغلاق') }}</button>
    </header>
    <div class="leave-approval-dialog-grid">
        <section class="leave-approval-dialog-section">
            <h3>{{ $t('Request Information', 'بيانات الطلب') }}</h3>
            @if($person)
                @include('crm.hr.employees.person-cell', ['personUrl'=>route('crm.resource.show',['employees',$visit->employee_id])])
            @else
                <strong>{{ $visit->name }}</strong>
            @endif
            <dl class="leave-approval-request-facts">
                <div><dt>{{ $t('Staff ID','الرقم الوظيفي') }}</dt><dd>{{ $visit->employee_code }}</dd></div>
                <div><dt>{{ $t('Department','القسم') }}</dt><dd>{{ \App\Support\HrCatalog::employeeDepartmentLabel(\App\Support\HrCatalog::employeeDepartmentKey($visit->department)) }}</dd></div>
                <div><dt>{{ $t('Visit dates and times','مواعيد الزيارة') }}</dt><dd>@include('crm.hr.reports.short-visit-dates')</dd></div>
                <div><dt>{{ $t('Location','الموقع') }}</dt><dd>{{ $visit->location ?? '—' }}</dd></div>
                <div><dt>{{ $t('Note','ملاحظة') }}</dt><dd>{{ $visit->remarks }}</dd></div>
                <div><dt>{{ $t('Status','الحالة') }}</dt><dd>@include('crm.hr.reports.short-visit-status', ['status'=>$visit->status])</dd></div>
            </dl>
            @if($user->canResource('attendance','edit') && ($visit->status === 'pending' || $canReview))
                <a class="btn tiny" href="{{ route('crm.hr.workflow',['page'=>'short-visits','edit'=>$visit->id,'employee_id'=>$visit->employee_id,'month'=>substr($visit->work_date,0,7)]) }}">{{ $t('Edit adjustment', 'تعديل الطلب') }}</a>
            @endif
        </section>
        <section class="leave-approval-dialog-section">
            <h3>{{ $t('CM Review', 'مراجعة المدير') }}</h3>
            @if($canReview)
                <form method="post" action="{{ route('crm.hr.approvals.review',['short',$visit->id]) }}" class="leave-approval-form">
                    @csrf
                    <input type="hidden" name="visit_id" value="{{ $visit->id }}">
                    <div class="form-field">
                        <label for="{{ $id }}-notes">{{ $t('CM Notes','ملاحظات المدير') }}</label>
                        <textarea required maxlength="2000" rows="4" id="{{ $id }}-notes" name="review_remarks" dir="auto">{{ $restore ? old('review_remarks') : '' }}</textarea>
                        @if($restore)
                            @foreach($errors->all() as $message)
                                <small role="alert">{{ $message }}</small>
                            @endforeach
                        @endif
                    </div>
                    <div class="employee-filter-actions">
                        @if($visit->status === 'pending')
                            <button class="btn primary" name="decision" value="approved">{{ $t('Approve','اعتماد') }}</button>
                            <button class="btn danger" name="decision" value="rejected">{{ $t('Reject','رفض') }}</button>
                        @else
                            <button class="btn primary" name="decision" value="reopen">{{ $t('Reopen','إعادة فتح') }}</button>
                        @endif
                    </div>
                </form>
            @endif
            @if(!$canReview || filled($visit->review_remarks))
                <dl class="leave-approval-request-facts">
                    <div><dt>{{ $t('CM Notes','ملاحظات المدير') }}</dt><dd>{{ $visit->review_remarks ?? '—' }}</dd></div>
                    @if($visit->reviewed_at)
                        <div><dt>{{ $t('Reviewed on','تاريخ المراجعة') }}</dt><dd>{{ \App\Support\Crm::date($visit->reviewed_at) }}</dd></div>
                    @endif
                </dl>
            @endif
        </section>
    </div>
</dialog>
