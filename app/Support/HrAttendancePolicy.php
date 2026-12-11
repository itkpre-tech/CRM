<?php
namespace App\Support;

/** Display-only HR policy: never modifies punches or applies salary deductions. */
final class HrAttendancePolicy
{
    public const EDIT_SOURCE = 'hr_edit';
    public const AUTO_LATE_SOURCE = 'hr_edit_auto';
    private const SHIFT_START = '08:35:00';

    public const EDIT_TYPES = [
        'absent' => ['Absent', 'غائب', '#000000', '#ffffff', 'A'],
        'leave' => ['On Leave', 'في إجازة', '#12346e', '#ffffff', 'V'],
        'ignore_late' => ['Appointment or Ignore Late', 'موعد أو تجاهل التأخير', '#27923f', '#ffffff', 'I'],
        'sick' => ['Sick', 'إجازة مرضية', '#a8dcff', '#172b42', 'S'],
        'half_day' => ['Half Day', 'نصف يوم', '#703ba0', '#ffffff', '½'],
        'late' => ['Late', 'متأخر', '#cb1731', '#ffffff', 'L'],
        'time_in_not_required' => ['Time In Not Required', 'وقت الدخول غير مطلوب', '#f6a9cb', '#431229', 'N'],
        'overtime' => ['Overtime', 'عمل إضافي', '#ffad48', '#3f2104', 'O'],
        'holiday' => ['Holiday', 'عطلة', '#ffe65a', '#433605', 'H'],
        'present' => ['Present', 'حاضر', 'transparent', '#241b20', 'P'],
    ];

    public static function shift(string $name): array
    {
        return $name === 'extended'
            ? ['name'=>'extended', 'start'=>self::SHIFT_START, 'end'=>'20:00:00']
            : ['name'=>'morning', 'start'=>self::SHIFT_START, 'end'=>'18:00:00'];
    }

    public static function isLateArrival(?string $time): bool
    {
        return $time !== null && substr($time, 0, 8) > self::SHIFT_START;
    }

    public static function flag(?string $in, ?string $out, string $shift = 'morning', string $status='present'): array
    {
        $schedule = self::shift($shift);
        // Explicitly authorised half-day / field-work / leave statuses are excluded from early-exit checks.
        $exempt = in_array($status, ['half_day','field_work','remote','leave','sick','holiday','absent'], true);
        $late = !$exempt && !in_array($status, ['ignore_late','time_in_not_required'], true) && self::isLateArrival($in);
        $early = !$exempt && $out !== null && substr($out,0,8) < $schedule['end'];
        return [
            'late_in'=>$late,
            'early_out'=>$early,
            'shift'=>$schedule['name'],
            'start'=>$schedule['start'],
            'end'=>$schedule['end'],
        ];
    }
}
