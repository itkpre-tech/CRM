<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class HrRegisterInterval
{
    /** Older short visits record a period, and older overtime records store elapsed minutes. */
    public static function bounds(object $row): array
    {
        if (!empty($row->time_from)) {
            $start = CarbonImmutable::parse($row->work_date.' '.$row->time_from);
            $end = !empty($row->end_date)
                ? CarbonImmutable::parse($row->end_date.' '.$row->time_to)
                : $start->addMinutes((int) $row->minutes);
        } else {
            $day = CarbonImmutable::parse($row->work_date)->startOfDay();
            $start = $row->period === 'pm' ? $day->addHours(12) : $day;
            $end = $row->period === 'am' ? $day->addHours(12) : $day->addDay();
        }
        return [$start, $end];
    }

    public static function period(CarbonImmutable $start, CarbonImmutable $end): string
    {
        $noon = $start->startOfDay()->addHours(12);
        if ($end <= $noon) return 'am';
        if ($start >= $noon && $end <= $start->startOfDay()->addDay()) return 'pm';
        return 'both';
    }

    /** Call under the employee lock, shared by the register, legacy editing and CM review. */
    public static function checkOverlap(bool $overtime, object $record, ?int $exceptId = null): void
    {
        [$start, $end] = self::bounds($record);
        if ($end <= $start) {
            throw ValidationException::withMessages(['time_to' => Crm::t('The end must be after the start.', 'يجب أن تكون النهاية بعد البداية.')]);
        }
        $query = DB::table($overtime ? 'hr_overtime' : 'hr_short_visits')
            ->where('employee_id', $record->employee_id)->where('work_date', '<=', $end->toDateString())
            ->where(function ($q) use ($start, $overtime) {
                $q->where('end_date', '>=', $start->toDateString())
                    ->orWhere(fn ($q) => $q->whereNull('end_date')->where('work_date', '>=',
                        ($overtime ? $start->subDay() : $start)->toDateString()));
            });
        if ($overtime) $query->whereNull('deleted_at');
        else $query->whereIn('status', ['pending', 'approved']);
        if ($exceptId) $query->where('id', '<>', $exceptId);
        foreach ($query->get() as $row) {
            [$otherStart, $otherEnd] = self::bounds($row);
            if ($start < $otherEnd && $end > $otherStart) {
                throw ValidationException::withMessages(['time_from' => $overtime
                    ? Crm::t('This overtime overlaps another record.', 'يتداخل العمل الإضافي مع سجل آخر.')
                    : Crm::t('A pending or approved adjustment already covers this time.', 'يوجد طلب معلق أو معتمد لهذه الفترة.')]);
            }
        }
    }
}
