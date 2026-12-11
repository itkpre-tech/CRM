@php
    $employeeName = $leaveEmployee->name ?? $labels['employee_id'][$record->employee_id] ?? '#'.$record->employee_id;
    $title = $t('Leave Request Details', 'تفاصيل طلب الإجازة');
@endphp
<link rel="stylesheet" href="{{ asset('assets/css/employee-details.css') }}?v=9">
<link rel="stylesheet" href="{{ asset('assets/css/employee-print-brand.css') }}?v=1" media="print">
<link rel="stylesheet" href="{{ asset('assets/css/leave-requests.css') }}?v=4">

<article class="employee-detail-page leave-request-detail">
    <header class="employee-heading no-print">
        <div class="employee-heading-title">
            <svg class="kp-ui-icon employee-heading-icon" aria-hidden="true"><use href="#kp-ico-calendar"/></svg>
            <h1>{{ $title }}</h1>
        </div>
    </header>
    <div class="leave-request-print-heading">
        @include('crm.hr.reports.employee-print-brand', ['reportTitle' => $title])
    </div>
    <div class="employee-detail-banner leave-request-banner">
        @include('crm.hr.employees.detail-banner-profile', [
            'employee' => $leaveEmployee ?? null,
            'fallbackName' => $employeeName,
            'photoId' => $leaveEmployee->photo_id ?? null,
        ])
        <nav class="employee-detail-actions no-print" aria-label="{{ $t('Leave request actions', 'إجراءات طلب الإجازة') }}">
            <div class="employee-detail-action-row">
                <a class="btn" href="{{ route('crm.resource.index', $resource) }}">{{ $t('Back to Leave Requests', 'العودة إلى طلبات الإجازة') }}</a>
                <button class="btn" type="button" onclick="window.print()">{{ $t('Print Record', 'طباعة السجل') }}</button>
                @if(\App\Support\LeaveRequestReview::allowed(auth()->user()))
                    <a class="btn" href="{{ route('crm.hr.leave-approval.show', $record->id) }}">{{ $t('Review Request', 'مراجعة الطلب') }}</a>
                @endif
                @if($canEdit && $record->status === 'requested')
                    <a class="btn" href="{{ route('crm.resource.edit', [$resource, $record->id]) }}">{{ $t('Edit Request', 'تعديل الطلب') }}</a>
                @endif
            </div>
        </nav>
    </div>
    <div class="employee-detail-grid employee-detail-grid-pair">
        <section class="employee-detail-card">
            <h2><svg class="kp-ui-icon" aria-hidden="true"><use href="#kp-ico-calendar"/></svg>{{ $t('Request Information', 'بيانات الطلب') }}</h2>
            <dl>
                <div>
                    <dt>{{ $t('Employee', 'الموظف') }}</dt>
                    <dd dir="auto">@if(isset($leaveEmployee))<a class="employee-name" href="{{ route('crm.resource.show', ['employees', $leaveEmployee->id]) }}">{{ $employeeName }}</a>@else{{ $employeeName }}@endif</dd>
                </div>
                <div><dt>{{ $t('Request ID', 'رقم الطلب') }}</dt><dd>#{{ $record->id }}</dd></div>
                <div><dt>{{ $t('Leave Type', 'نوع الإجازة') }}</dt><dd>{{ \App\Support\HrCatalog::leaveRequestLabel($record->leave_type) }}</dd></div>
                <div><dt>{{ $t('Start Date', 'تاريخ البداية') }}</dt><dd>{{ \App\Support\Crm::date($record->start_date) }}</dd></div>
                <div><dt>{{ $t('End Date', 'تاريخ الانتهاء') }}</dt><dd>{{ \App\Support\Crm::date($record->end_date) }}</dd></div>
                <div><dt>{{ $t('Status', 'الحالة') }}</dt><dd>@include('crm.hr.reports.leave-request-status', ['status' => $record->status])</dd></div>
                @if(!empty($record->proposed_start_date) && !empty($record->proposed_end_date))
                    <div><dt>{{ $t('Suggested Dates', 'التواريخ المقترحة') }}</dt><dd>@include('crm.hr.reports.leave-suggested-dates', ['reviewedLeave' => $record])</dd></div>
                @endif
                <div><dt>{{ $t('Created', 'تاريخ الإنشاء') }}</dt><dd>{{ \App\Support\Crm::date($record->created_at ?? '—') }}</dd></div>
            </dl>
        </section>
        <div class="employee-detail-overview-column">
            <section class="employee-detail-card">
                <h2><svg class="kp-ui-icon" aria-hidden="true"><use href="#kp-ico-file"/></svg>{{ $t('Reason', 'السبب') }}</h2>
                <p class="leave-request-reason">{{ filled($record->reason) ? $record->reason : '—' }}</p>
            </section>
            @if(filled($record->review_remarks ?? null))
                <section class="employee-detail-card">
                    <h2>{{ $t('Latest HR Note', 'آخر ملاحظة للموارد البشرية') }}</h2>
                    <p dir="auto" class="leave-request-reason">{{ $record->review_remarks }}</p>
                </section>
            @endif
            @if($canManageAttachments)
                <section class="employee-detail-card record-attachments">
                    <h2><svg class="kp-ui-icon" aria-hidden="true"><use href="#kp-ico-file"/></svg>{{ $t('Private documents', 'المستندات الخاصة') }}</h2>
                    <div class="leave-request-attachments-body">
                        <small>{{ $t('Only owners and administrators can access attachments', 'المرفقات متاحة للمديرين فقط') }}</small>
                        @include('crm.resource.attachments')
                    </div>
                </section>
            @endif
        </div>
    </div>
</article>
