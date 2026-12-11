<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class LeaveRequestReview
{
    public static function allowed(User $user): bool
    {
        return $user->canResource('leave_requests', 'view')
            && $user->canResource('leave_requests', 'edit')
            && $user->canPermission('hr.cm_approval');
    }

    public static function actions(object $leave, bool $legacy = false): array
    {
        if ($legacy) {
            return match ($leave->status) {
                'requested' => ['approved', 'rejected'],
                'approved', 'rejected' => ['reopen'],
                default => [],
            };
        }

        return match ($leave->status) {
            'requested' => ['approved', 'rejected', 'cancelled'],
            'approved' => ['approved', 'cancelled'],
            default => [],
        };
    }

    public static function revision(object $leave): string
    {
        return hash('sha256', serialize([
            $leave->id, $leave->employee_id, $leave->leave_type, $leave->reason, $leave->status,
            $leave->start_date, $leave->end_date, $leave->proposed_start_date, $leave->proposed_end_date,
            $leave->review_remarks, $leave->reviewed_by, $leave->updated_at,
        ]));
    }

    public static function save(Request $request, int $id, bool $legacy = false): void
    {
        abort_unless(self::allowed($request->user()), 403);
        $t = Crm::t(...);
        $data = $request->validate([
            'decision' => ['required', Rule::in($legacy ? ['approved', 'rejected', 'reopen'] : ['approved', 'rejected', 'cancelled'])],
            'revision' => [$legacy ? 'nullable' : 'required', 'string', 'size:64'],
            'review_remarks' => [$legacy ? 'required' : 'nullable', 'string', 'max:2000'],
        ] + ($legacy ? [] : [
            'start_date' => ['nullable', 'required_if:decision,approved', 'required_with:end_date', 'date_format:Y-m-d', 'after_or_equal:1000-01-01'],
            'end_date' => ['nullable', 'required_if:decision,approved', 'required_with:start_date', 'date_format:Y-m-d', 'after_or_equal:start_date'],
        ]));

        DB::transaction(function () use ($request, $id, $data, $t, $legacy) {
            $query = DB::table('leave_requests')->where('id', $id)->whereNull('deleted_at');
            $action = $data['decision'];
            if ($legacy || $action === 'approved') {
                $candidate = (clone $query)->first(['employee_id']) ?? abort(404);
                $employee = DB::table('employees')->where('id', $candidate->employee_id)
                    ->whereNull('deleted_at')->lockForUpdate()->first(['id']);
                if (!$employee) {
                    abort_if($legacy, 404);
                    throw ValidationException::withMessages(['decision' => $t('The employee record is unavailable.', 'سجل الموظف غير متاح.')]);
                }
            }

            $leave = (clone $query)->lockForUpdate()->first() ?? abort(404);
            if ((isset($data['revision']) && $data['revision'] !== self::revision($leave)) || !in_array($action, self::actions($leave, $legacy), true)) {
                $message = $t('This leave request changed. Review the latest details and try again.', 'تغيّر طلب الإجازة. راجع أحدث التفاصيل وحاول مرة أخرى.');
                abort_if($legacy, 409, $message);
                throw ValidationException::withMessages(['decision' => $message]);
            }

            $status = $action === 'reopen' ? 'requested' : $action;
            $values = [
                'status' => $status,
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
                'updated_at' => now(),
            ];

            if (array_key_exists('review_remarks', $data)) {
                $values['review_remarks'] = $data['review_remarks'];
            }

            $from = $data['start_date'] ?? $leave->start_date;
            $to = $data['end_date'] ?? $leave->end_date;
            if (isset($data['start_date'], $data['end_date']) && ($from !== $leave->start_date || $to !== $leave->end_date)) {
                $values += ['proposed_start_date' => $from, 'proposed_end_date' => $to];
            }

            if ($action === 'approved') {
                if (!$from || !$to || $to < $from) {
                    throw ValidationException::withMessages(['end_date' => $t('Approval requires a valid leave period.', 'يتطلب الاعتماد فترة إجازة صالحة.')]);
                }
                if ($leave->status === 'approved' && ($from !== $leave->start_date || $to < $leave->end_date)) {
                    throw ValidationException::withMessages(['end_date' => $t('To extend approved leave, keep the start date and choose a later end date.', 'لتمديد الإجازة المعتمدة، أبقِ تاريخ البداية واختر تاريخ انتهاء لاحقًا.')]);
                }
                $values += ['start_date' => $from, 'end_date' => $to];
            }
            $query->update($values);
            DB::table('audit_logs')->insert([
                'user_id' => $request->user()->id,
                'resource' => 'leave_requests',
                'record_id' => $id,
                'action' => 'reviewed',
                'details' => json_encode([
                    'decision' => $action,
                    'from' => $leave->status,
                    'to' => $status,
                    'remarks' => $data['review_remarks'] ?? null,
                    'previous_dates' => [$leave->start_date, $leave->end_date],
                    'dates' => [$values['start_date'] ?? $leave->start_date, $values['end_date'] ?? $leave->end_date],
                    'previous_proposal' => [$leave->proposed_start_date, $leave->proposed_end_date],
                    'proposal' => [
                        $values['proposed_start_date'] ?? $leave->proposed_start_date,
                        $values['proposed_end_date'] ?? $leave->proposed_end_date,
                    ],
                ], JSON_THROW_ON_ERROR),
                'ip' => $request->ip(),
                'created_at' => now(),
            ]);
        });
    }
}
