@php
    $time = $cell['effective_'.$punch];
    $flag = $punch === 'in' ? $cell['late_in'] : $cell['early_out'];
    $status = $cell['status'];
    $arrivalStatusOnExit = $punch === 'out' && in_array($status, ['late', 'ignore_late', 'time_in_not_required'], true);
    if ($arrivalStatusOnExit) {
        $status = 'present';
    }
    $type = \App\Support\HrAttendancePolicy::EDIT_TYPES[$status] ?? null;
    $manual = in_array($cell['source'] ?? null, [\App\Support\HrAttendancePolicy::EDIT_SOURCE, \App\Support\HrAttendancePolicy::AUTO_LATE_SOURCE], true);
    $label = $type ? $t($type[0], $type[1]) : match ($status) {
        'field_work' => $t('Field Work', 'عمل خارجي'),
        'remote' => $t('Remote', 'عن بعد'),
        default => '',
    };
    if ($punch === 'out' && $flag && $status === 'present') {
        $label = $t('Early departure', 'انصراف مبكر');
    }
    $showLabel = $label && ($status !== 'present' || ($manual && !$arrivalStatusOnExit && !$cell['effective_in'] && !$cell['effective_out']));
    $useTypeColor = $type && (!$flag || $status !== 'present');
    $value = $time
        ? ($compact ? substr($time, 0, 5) : \Carbon\CarbonImmutable::parse($time)->format('g:i A'))
        : ($compact ? ($showLabel ? $cell['code'] : '') : ($showLabel ? $label : '—'));
@endphp
<span class="attendance-punch attendance-punch-{{ $status }}{{ $flag && !$useTypeColor ? ' attendance-punch-warning' : '' }}"
    @if($useTypeColor) data-attendance-type="{{ $status }}" style="--attendance-type-color:{{ $type[2] }};--attendance-type-text:{{ $type[3] }}" @endif
    @if($label || $cell['adjustments']) title="{{ implode(' · ', array_filter([$label, ...$cell['adjustments']])) }}" @endif>{{ $value }}</span>
