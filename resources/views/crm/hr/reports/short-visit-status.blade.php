@php
    [$class, $label] = match ($status) {
        'approved' => ['visit-status-approved', $t('Approved', 'معتمد')],
        'pending' => ['employee-status-on_leave', $t('Pending', 'قيد المراجعة')],
        'rejected' => ['employee-status-inactive', $t('Rejected', 'مرفوض')],
        default => ['', $status],
    };
@endphp
<span class="employee-status {{ $class }}"><i aria-hidden="true"></i>{{ $label }}</span>
