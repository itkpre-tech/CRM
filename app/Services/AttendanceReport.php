<?php

namespace App\Services;

use App\Support\HrAttendancePolicy;
use App\Support\HrRegisterInterval;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AttendanceReport
{
    public function build(CarbonImmutable $first, CarbonImmutable $last, Collection $employees): array
    {
        $days = (int) $first->diffInDays($last) + 1;
        $today = now()->toDateString();
        $attendance = [];
        $leave = [];
        $adjustments = [];
        foreach (array_chunk($employees->pluck('id')->all(), 400) as $ids) {
            $entries = DB::table('attendance')->whereNull('deleted_at')->whereIn('employee_id', $ids)
                ->whereBetween('work_date', [$first->toDateString(), $last->toDateString()])
                ->orderBy('id')->get(['id','employee_id','work_date','check_in','check_out','status','source']);
            foreach ($entries as $entry) {
                $key = $entry->employee_id.'|'.$entry->work_date;
                if (!isset($attendance[$key])) { $attendance[$key] = $entry; continue; }
                // Merge duplicates for reporting, never write over the source attendance records.
                $r = $attendance[$key];
                if ($entry->check_in && (!$r->check_in || $entry->check_in < $r->check_in)) $r->check_in = $entry->check_in;
                if ($entry->check_out && (!$r->check_out || $entry->check_out > $r->check_out)) $r->check_out = $entry->check_out;
                if (in_array($entry->status, ['late','absent'], true)) $r->status = $entry->status;
            }
            $visits = DB::table('hr_short_visits')->whereIn('employee_id',$ids)->where('status','approved')
                ->where('work_date','<=',$last->toDateString())->whereRaw('COALESCE(end_date, work_date) >= ?', [$first->toDateString()])
                ->orderBy('id')->get(['employee_id','work_date','adjustment_type','period','adjusted_time','end_date','time_from','time_to']);
            foreach ($visits as $visit) {
                if (!$visit->time_from) {
                    $adjustments[$visit->employee_id.'|'.$visit->work_date][]=$visit;
                    continue;
                }
                [$start,$end] = HrRegisterInterval::bounds($visit);
                for ($day = max($first, $start->startOfDay()); $day <= $last && $day < $end; $day = $day->addDay()) {
                    $daily = clone $visit;
                    $daily->period = HrRegisterInterval::period(max($day, $start), min($day->addDay(), $end));
                    $adjustments[$visit->employee_id.'|'.$day->toDateString()][] = $daily;
                }
            }
            $leaves = DB::table('leave_requests')->whereNull('deleted_at')->whereIn('employee_id', $ids)
                ->where('status','approved')->where('start_date', '<=', $last->toDateString())
                ->where('end_date', '>=', $first->toDateString())
                ->get(['employee_id','start_date','end_date','leave_type']);
            foreach ($leaves as $item) {
                $from = max($first->toDateString(), substr((string)$item->start_date,0,10));
                $to = min($last->toDateString(), substr((string)$item->end_date,0,10));
                for ($date = CarbonImmutable::parse($from); $date->toDateString() <= $to; $date = $date->addDay()) {
                    $leave[$item->employee_id.'|'.$date->toDateString()] = $item->leave_type;
                }
            }
        }
        $rows = [];
        $totals = ['present'=>0,'late'=>0,'remote'=>0,'field_work'=>0,'half_day'=>0,'absent'=>0,'holiday'=>0,'leave'=>0,'missing'=>0,'partial'=>0,'minutes'=>0,'early_out'=>0];
        $codes = array_map(fn ($type) => $type[4], HrAttendancePolicy::EDIT_TYPES)
            + ['remote'=>'R','field_work'=>'F','missing'=>'—','not_due'=>'·'];
        foreach ($employees as $employee) {
            $cells = [];
            $sum = array_fill_keys(array_keys($totals), 0);
            $joined = substr((string) ($employee->joining_date ?? ''), 0, 10);
            for ($i = 0; $i < $days; $i++) {
                $day = $first->addDays($i);
                $date = $day->toDateString();
                $entry = $attendance[$employee->id.'|'.$date] ?? null;
                $leaveType = $leave[$employee->id.'|'.$date] ?? null;
                $status = $entry?->status ?? ($entry && ($entry->check_in || $entry->check_out) ? 'present' : ($leaveType !== null ? 'leave' : 'missing'));
                if (!$entry && !$leaveType && ($date > $today || ($joined !== '' && $joined > $date))) $status='not_due';
                if (!isset($codes[$status])) $status = 'missing';
                // Recheck automatic lateness against the effective punch after approved adjustments.
                if ($status === 'late' && $entry?->source === HrAttendancePolicy::AUTO_LATE_SOURCE) $status = 'present';
                $approved=$adjustments[$employee->id.'|'.$date]??[];
                $effectiveIn=$entry?->check_in; $effectiveOut=$entry?->check_out;
                $adjustmentLabels=[];
                foreach($approved as $visit){
                    $label=\App\Http\Controllers\RemsHrController::TYPES[$visit->adjustment_type]??$visit->adjustment_type;
                    $adjustmentLabels[]=$label.' ('.strtoupper($visit->period).($visit->adjusted_time?' '.substr($visit->adjusted_time,0,5):'').')';
                    if($visit->adjustment_type==='time_correction' && $visit->adjusted_time){
                        if($visit->period==='am')$effectiveIn=$visit->adjusted_time;
                        if($visit->period==='pm')$effectiveOut=$visit->adjusted_time;
                    }
                }
                $clock = HrAttendancePolicy::flag($effectiveIn, $effectiveOut, (string)($employee->attendance_shift ?? 'morning'), $status);
                foreach($approved as $visit){
                    if($visit->adjustment_type==='time_correction')continue;
                    if(in_array($visit->period,['am','both'],true))$clock['late_in']=false;
                    if(in_array($visit->period,['pm','both'],true))$clock['early_out']=false;
                }
                // An approval never invents actual punches or converts missing/absent days into present.
                // Explicit time corrections affect the display/flags only; raw recorded hours stay unchanged.

                if ($clock['late_in'] && $status === 'present') $status = 'late';
                if ($clock['early_out']) $sum['early_out']++;
                $minutes = 0;
                if ($entry && $entry->check_in && $entry->check_out) {
                    $in = CarbonImmutable::parse($date.' '.substr((string)$entry->check_in,0,8));
                    $out = CarbonImmutable::parse($date.' '.substr((string)$entry->check_out,0,8));
                    if ($out->lessThan($in)) $out=$out->addDay(); // Overnight shift
                    $minutes = min(1440, (int)$in->diffInMinutes($out));
                }
                if ($status !== 'not_due') {
                    if (array_key_exists($status, $sum)) $sum[$status]++;
                    if ($status === 'sick') $sum['leave']++;
                    if (in_array($status, ['present','late','remote','field_work','ignore_late','time_in_not_required','overtime'], true)) {
                        if ($status !== 'present') $sum['present']++;
                        if (!$entry?->check_in || !$entry?->check_out) $sum['partial']++;
                    }
                }
                $sum['minutes'] += $minutes;
                $cells[] = ['date'=>$date,'day'=>$day->day,'code'=>$codes[$status], 'status'=>$status,
                    'check_in'=>$entry?->check_in, 'check_out'=>$entry?->check_out,
                    'effective_in'=>$effectiveIn, 'effective_out'=>$effectiveOut, 'adjustments'=>$adjustmentLabels,
                    'late_in'=>$clock['late_in'],'early_out'=>$clock['early_out'],
                    'shift'=>$clock['shift'], 'scheduled_out'=>$clock['end'],
                    'hours'=>round($minutes/60,2), 'source'=>$entry?->source, 'leave_type'=>$leaveType,
                    'weekend'=>in_array($day->dayOfWeek, [0,6],true)];
            }
            foreach ($sum as $key=>$value) $totals[$key]+=$value;
            $rows[] = ['employee'=>$employee,'days'=>$cells,'summary'=>$sum];
        }
        return compact('rows', 'totals');
    }
}
