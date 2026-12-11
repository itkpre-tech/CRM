<td class="leave-review-note" dir="auto">{{ filled($reviewedLeave->review_remarks ?? null) ? $reviewedLeave->review_remarks : '—' }}</td>
<td>@include('crm.hr.reports.leave-suggested-dates')</td>
