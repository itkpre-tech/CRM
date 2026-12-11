@php
    $color = match ($status) {
        'approved' => 'employee-status-active',
        'requested' => 'employee-status-on_leave',
        'rejected' => 'employee-status-inactive',
        default => '',
    };
@endphp
<span @class(['employee-status', $color])><i aria-hidden="true"></i>{{ \App\Support\HrCatalog::leaveRequestLabel($status) }}</span>
