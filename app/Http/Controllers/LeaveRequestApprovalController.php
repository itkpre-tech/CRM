<?php

namespace App\Http\Controllers;

use App\Support\Crm;
use App\Support\LeaveReport;
use App\Support\LeaveRequestReview;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class LeaveRequestApprovalController extends Controller
{
    private const STATUSES = ['requested', 'approved', 'rejected', 'cancelled'];

    private function filters(Request $request): array
    {
        return array_filter($request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', Rule::in(['all', ...self::STATUSES])],
            'page' => ['nullable', 'integer', 'min:1'],
        ]), fn ($value) => $value !== null && $value !== '');
    }

    private function requests(): Builder
    {
        return DB::table('leave_requests as l')
            ->leftJoin('employees as e', 'e.id', '=', 'l.employee_id')
            ->whereNull('l.deleted_at')
            ->select('l.*');
    }

    public function index(Request $request)
    {
        abort_unless($request->user()->canResource('leave_requests', 'view'), 403);
        $filters = $this->filters($request);
        $state = $filters['state'] ?? 'requested';
        $query = $this->requests();
        if ($state !== 'all') {
            $query->where('l.status', $state);
        }

        $search = $filters['q'] ?? '';
        if ($search !== '') {
            $query->where(function (Builder $query) use ($search) {
                $term = '%'.$search.'%';
                $query->where('e.name', 'like', $term)
                    ->orWhere('e.employee_code', 'like', $term)
                    ->orWhere('l.reason', 'like', $term);
            });
        }

        $items = $query->orderByDesc('l.id')->paginate(25)->appends($filters);
        $canReview = LeaveRequestReview::allowed($request->user());
        $reviewId = $request->validate(['review' => ['nullable', 'integer', 'min:1']])['review'] ?? null;
        $dialogs = collect($items->items());
        if ($reviewId !== null && !$dialogs->contains('id', $reviewId)) {
            $selected = $this->requests()->where('l.id', $reviewId)->first();
            abort_unless($selected, 404);
            $dialogs->push($selected);
        }
        $profiles = LeaveReport::employeeProfiles($dialogs, $request->user());

        return view('crm.hr.leave-approval.index', compact('items', 'filters', 'state', 'search', 'canReview', 'reviewId', 'dialogs', 'profiles') + [
            'statuses' => self::STATUSES,
        ]);
    }

    public function show(Request $request, int $id)
    {
        abort_unless($request->user()->canResource('leave_requests', 'view'), 403);

        return redirect()->route('crm.hr.leave-approval.index', ['review' => $id] + $this->filters($request));
    }

    public function update(Request $request, int $id)
    {
        abort_unless(LeaveRequestReview::allowed($request->user()), 403);
        $filters = $this->filters($request);
        try {
            LeaveRequestReview::save($request, $id);
        } catch (ValidationException $exception) {
            throw $exception->errorBag('leaveApproval')->redirectTo(route('crm.hr.leave-approval.index', ['review' => $id] + $filters));
        }

        return redirect()->route('crm.hr.leave-approval.index', $filters)
            ->with('success', Crm::t('Leave review saved.', 'تم حفظ مراجعة الإجازة.'));
    }
}
