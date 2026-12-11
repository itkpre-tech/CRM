<?php

namespace App\Support;

use App\Models\User;
use App\Services\EmployeeFiles;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class LeaveReport
{
    public static function employeeProfiles(iterable $requests, User $user): Collection
    {
        $ids = collect($requests)->pluck('employee_id')->filter()->unique();
        if ($ids->isEmpty()) {
            return collect();
        }

        $profiles = DB::table('employees')->whereIn('id', $ids)
            ->select(['id', 'name', 'employee_code', 'joining_date', 'deleted_at']);
        if ($user->canResource('employees', 'view') && $user->canPermission('hr.employee_files_view')) {
            EmployeeFiles::addProfilePhotoId($profiles);
        }

        return $profiles->get()->keyBy('id');
    }

    public static function types(): array
    {
        $fields = array_column(config('crm.resources.leave_requests.fields'), null, 'name');

        return $fields['leave_type']['options'];
    }

    public static function requests(string $from, string $to): Builder
    {
        return DB::table('leave_requests as l')
            ->whereNull('l.deleted_at')
            ->where('l.start_date', '<=', $to)
            ->where('l.end_date', '>=', $from)
            ->whereColumn('l.end_date', '>=', 'l.start_date')
            ->select([
                'l.id as request_id', 'l.employee_id', 'l.leave_type', 'l.status', 'l.start_date', 'l.end_date',
                'l.review_remarks', 'l.proposed_start_date', 'l.proposed_end_date',
            ]);
    }

    public static function withDays(Collection $requests, string $from, string $to): Collection
    {
        foreach ($requests as $request) {
            $request->period_start = max($from, $request->start_date);
            $request->period_end = min($to, $request->end_date);
            $request->days = self::calendarDays($request->period_start, $request->period_end);
        }

        return $requests;
    }

    public static function approvedDaysByEmployee(Collection $requests): Collection
    {
        return $requests->where('status', 'approved')->groupBy('employee_id')->map(function (Collection $employeeRequests): int {
            $days = 0;
            $coveredThrough = null;
            foreach ($employeeRequests->sortBy('period_start') as $request) {
                if ($coveredThrough !== null && $request->period_end <= $coveredThrough) {
                    continue;
                }

                $start = $request->period_start;
                if ($coveredThrough !== null && $start <= $coveredThrough) {
                    $start = CarbonImmutable::parse($coveredThrough)->addDay()->toDateString();
                }
                $days += self::calendarDays($start, $request->period_end);
                $coveredThrough = $request->period_end;
            }

            return $days;
        });
    }

    private static function calendarDays(string $from, string $to): int
    {
        return (int) CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($to)) + 1;
    }
}
