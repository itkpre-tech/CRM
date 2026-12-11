@extends('crm.layout')
@section('title', ['short-visits'=>'Short Visit','overtime'=>'Overtime','approvals'=>'Approvals'][$page])
@section('content')
@php
 $u=auth()->user();
 $title=['short-visits'=>'Short Visit','overtime'=>'Overtime','approvals'=>'Approvals'][$page];
 $canSave=$u->canResource('attendance',$edit?'edit':'create');
 $canReview=$u->canPermission('hr.cm_approval');
 $isOvertime=$page==='overtime';
 $isLeave=$page==='approvals' && $kind==='leave';
 $isFinancial=$page==='approvals' && in_array($kind,['loan','payment-plan'],true);
 $args=array_filter(['employee_id'=>$f['employee_id']??null,'month'=>$month,'department'=>$f['department']??null]);
@endphp
<style>
 .rems-hr-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:14px;align-items:end}.rems-hr-card{padding:18px;margin-bottom:16px}.rems-hr-actions{display:flex;gap:8px;flex-wrap:wrap;align-items:center}.rems-hr-review{display:grid;gap:6px;min-width:200px}.rems-hr-status{display:inline-block;padding:4px 8px;border-radius:6px;background:#eee;color:#333}.rems-hr-status.approved{background:#dcfce7;color:#166534}.rems-hr-status.rejected{background:#fee2e2;color:#991b1b}.rems-hr-status.pending,.rems-hr-status.requested{background:#fef3c7;color:#92400e}@media print{.rems-hr-no-print{display:none!important}.rems-hr-card{padding:0;border:0;box-shadow:none}.table-wrap{overflow:visible!important}.data-table{font-size:10px}}
</style>
<div class="page-header"><div><p class="eyebrow">HR / REMS WORKFLOWS</p><h1>{{ $title }}</h1><p class="subtext">{{ $isOvertime?'Record and report additional hours.':($page==='approvals'?'Review pending applications and retain an audit trail.':'Submit attendance adjustments for CM approval without changing original punches.') }}</p></div><div class="header-actions rems-hr-no-print">@if(request()->boolean('print'))
<button class="btn primary" type="button" onclick="window.print()">Print report</button>
@else
<a class="btn" href="{{ route('crm.hr.workflow',['page'=>$page,'kind'=>$kind,'state'=>$state,'print'=>1]+$args) }}">Printable register</a>
@endif
@if(!empty($f['employee_id']))
<a class="btn" href="{{ route('crm.resource.show',['employees',$f['employee_id']]) }}">← Employee Details</a>
@endif
<a class="btn" href="{{ route('crm.hr.reports.attendance-summary',$args) }}">Attendance register</a><a class="btn" href="{{ route('crm.hr.reports.index',$args) }}">HR Reports</a></div></div>
@if($errors->any())
 <div class="alert bad"><ul>
 @foreach($errors->all() as $error)
 <li>{{ $error }}</li>
 @endforeach
 </ul></div>
@endif
<div class="card rems-hr-card rems-hr-no-print"><form method="get" class="rems-hr-grid" action="{{ route('crm.hr.workflow',$page) }}">
 <div class="form-field"><label>Month<input type="month" name="month" value="{{ $month }}" required></label></div>
 <div class="form-field"><label>Department<select name="department"><option value="">All departments</option>
 @foreach($departments as $key=>$labels)
 <option value="{{ $key }}" @selected(($f['department']??'')===$key)>{{ $labels['en'] }}</option>
 @endforeach
 </select></label></div>
 <div class="form-field"><label>Employee<select name="employee_id"><option value="">All employees</option>
 @foreach($employees as $person)
 <option value="{{ $person->id }}" @selected((string)($f['employee_id']??'')===(string)$person->id)>{{ $person->department }} · {{ $person->name }} ({{ $person->employee_code }})</option>
 @endforeach
 </select></label></div>
 @if($page==='approvals')
 <div class="form-field"><label>Application<select name="kind"><option value="short" @selected($kind==='short')>Short visit</option>
 @if($u->canResource('leave_requests','view'))
 <option value="leave" @selected($kind==='leave')>Leave application</option>
 @endif
 @if($u->canPermission('hr.financial_applications'))
 <option value="loan" @selected($kind==='loan')>Loan application</option>
 <option value="payment-plan" @selected($kind==='payment-plan')>Payment plan application</option>
 @endif
 </select></label></div>
 @endif
 @unless($isOvertime)
 <div class="form-field"><label>Status<select name="state">
 @foreach(['all','pending','approved','rejected'] as $s)
 <option value="{{ $s }}" @selected($state===$s)>{{ ucfirst($s) }}</option>
 @endforeach
 </select></label></div>
 @endunless
 <div class="rems-hr-actions"><button class="btn primary">Filter</button><a class="btn" href="{{ route('crm.hr.workflow',['page'=>$page,'employee_id'=>$f['employee_id']??null]) }}">Reset</a></div>
 </form></div>
@if($page==='approvals')
 <div class="card rems-hr-card rems-hr-no-print"><p>CM approval requires the dedicated HR permission. Reviewed requests can be reopened with a reason. Loan disbursement and payment-plan posting remain in Accounting.</p>
 @if($u->canResource('leave_requests','view'))
 <a class="btn" href="{{ route('crm.resource.index','leave_requests') }}">Leave applications</a>
 @endif
 </div>
 @if($isFinancial && $canSave)
 <div class="card rems-hr-card rems-hr-no-print"><h2>Submit {{ $kind==='loan'?'loan':'payment plan' }} application</h2><p>HR approval is recorded here. Accounting must separately verify and post any loan or repayment. No payroll or ledger records are created by this form.</p>
 <form method="post" action="{{ route('crm.hr.financial.save',$kind) }}">
 @csrf
 <div class="rems-hr-grid"><div class="form-field"><label>Employee<select name="employee_id" required><option value="">Select employee</option>
 @foreach($employees as $person)
 <option value="{{ $person->id }}" @selected((string)old('employee_id',$f['employee_id']??'')===(string)$person->id)>{{ $person->name }} ({{ $person->employee_code }})</option>
 @endforeach
 </select></label></div>
 <div class="form-field"><label>Application date<input type="date" name="work_date" required value="{{ old('work_date',now()->toDateString()) }}"></label></div>
 @if($kind==='payment-plan')
 <div class="form-field"><label>Existing loan<select name="loan_id" required><option value="">Select existing loan</option>
 @foreach($loans as $loan)
 <option value="{{ $loan->id }}" @selected((string)old('loan_id')===(string)$loan->id)>{{ $loan->loan_no }} · Staff record #{{ $loan->employee_id }} · AED {{ $loan->balance }}</option>
 @endforeach
 </select></label></div>
 @endif
 <div class="form-field"><label>Amount (AED)<input type="number" name="amount" min="0.01" step="0.01" required value="{{ old('amount') }}"></label></div>
 <div class="form-field"><label>Proposed payment date<input type="date" name="proposed_payment_date" @required($kind==='payment-plan') value="{{ old('proposed_payment_date') }}"></label></div>
 <div class="form-field"><label>Purpose / Remarks<textarea name="remarks" required maxlength="2000">{{ old('remarks') }}</textarea></label></div>
 </div><button class="btn primary">Submit application</button></form></div>
 @endif
@elseif($canSave)
 <div class="card rems-hr-card rems-hr-no-print"><h2>{{ $edit?'Edit':'Add' }} {{ $isOvertime?'overtime':'short visit request' }}</h2>
 @if($edit && !$isOvertime && $edit->status!=='pending')
 <p>Saving a reviewed request returns it to pending and requires a new CM decision.</p>
 @endif
 <form method="post" action="{{ route($isOvertime?'crm.hr.overtime.save':'crm.hr.visits.save',$edit?['id'=>$edit->id]:[]) }}">
 @csrf
 <div class="rems-hr-grid">
 <div class="form-field"><label>Employee<select name="employee_id" required><option value="">Select employee</option>
 @foreach($employees as $person)
 @if(!$edit || (int)$edit->employee_id===(int)$person->id)
 <option value="{{ $person->id }}" @selected((string)old('employee_id',$edit->employee_id??($f['employee_id']??''))===(string)$person->id)>{{ $person->department }} · {{ $person->name }} ({{ $person->employee_code }})</option>
 @endif
 @endforeach
 </select></label></div>
 <div class="form-field"><label>Date<input name="work_date" type="date" required value="{{ old('work_date',$edit->work_date??now()->toDateString()) }}"></label></div>
 @if($edit && !empty($edit->end_date))
 <div class="form-field"><label>End date<input name="end_date" type="date" required value="{{ old('end_date',$edit->end_date) }}"></label></div>
 @endif
 @if($isOvertime)
 <div class="form-field"><label>Time from<input name="time_from" type="time" required value="{{ old('time_from',substr((string)($edit->time_from??''),0,5)) }}"></label></div>
 <div class="form-field"><label>Time to<input name="time_to" type="time" required value="{{ old('time_to',substr((string)($edit->time_to??''),0,5)) }}"></label></div>
 <div class="form-field"><label>Location<input name="location" required maxlength="255" value="{{ old('location',$edit->location??'') }}"></label></div>
 <div class="form-field"><label>Work done<input name="work_done" required maxlength="500" value="{{ old('work_done',$edit->work_done??'') }}"></label></div>
 @else
 @if($edit && !empty($edit->time_from))
 <input type="hidden" name="adjustment_type" value="short_visit"><input type="hidden" name="period" value="{{ $edit->period }}">
 <div class="form-field"><label>Time from<input type="time" required name="time_from" value="{{ old('time_from',substr($edit->time_from,0,5)) }}"></label></div>
 <div class="form-field"><label>Time to<input type="time" required name="time_to" value="{{ old('time_to',substr($edit->time_to,0,5)) }}"></label></div>
 <div class="form-field"><label>Location<input name="location" maxlength="255" value="{{ old('location',$edit->location) }}"></label></div>
 @else
 <div class="form-field"><label>Adjustment type<select name="adjustment_type" required><option value="">Select type</option>
 @foreach($types as $key=>$label)
 <option value="{{ $key }}" @selected(old('adjustment_type',$edit->adjustment_type??'')===$key)>{{ $label }}</option>
 @endforeach
 </select></label></div>
 <div class="form-field"><label>Adjustment applies to<select name="period" required><option value="">Select period</option>
 @foreach($periods as $key=>$label)
 <option value="{{ $key }}" @selected(old('period',$edit->period??'')===$key)>{{ $label }}</option>
 @endforeach
 </select></label></div>
 <div class="form-field"><label>Corrected time (time correction only)<input type="time" name="adjusted_time" value="{{ old('adjusted_time',substr((string)($edit->adjusted_time??''),0,5)) }}"></label></div>
 @endif
 @endif
 <div class="form-field"><label>Remarks<textarea name="remarks" rows="3" maxlength="2000" @required(!$isOvertime)>{{ old('remarks',$edit->remarks??'') }}</textarea></label></div>
 </div><div class="rems-hr-actions"><button class="btn primary">{{ $isOvertime?'Save overtime':'Save for CM approval' }}</button><a class="btn" href="{{ route('crm.hr.workflow',['page'=>$page]+$args) }}">Cancel</a></div></form></div>
@endif
<div class="card rems-hr-card"><h2>{{ $title }} register · {{ \App\Support\Crm::date($month) }}</h2><p>{{ $rows->total() }} records · {{ $isOvertime?'Overnight overtime ends on the following day.':'Approved adjustments are displayed separately from raw punches.' }}</p>
@if($isOvertime)
<p><strong>Total filtered overtime: {{ intdiv($totalMinutes,60) }}h {{ $totalMinutes%60 }}m</strong></p>
@endif
@if(request()->boolean('print') && $rows->hasPages())
<p>Print is limited to 5,000 records per page. Narrow your filters or print each page separately.</p>
@endif
<div class="table-wrap"><table class="data-table"><thead><tr><th>Department</th><th>Employee</th><th>Date</th>
@if($isOvertime)
<th>From / To</th><th>Duration</th><th>Location / Work</th>
@elseif($isLeave)
<th>Leave type</th><th>Status</th>
@elseif($isFinancial)
<th>Amount</th><th>Proposed payment / Loan</th><th>Status</th>
@else
<th>Adjustment</th><th>Period / Time</th><th>Status</th>
@endif
<th>Remarks</th><th class="rems-hr-no-print">Actions</th></tr></thead><tbody>
@forelse($rows as $row)
<tr><td>{{ $row->department }}</td><td><a href="{{ route('crm.hr.reports.attendance-summary',['employee_id'=>$row->employee_id,'month'=>$month,'employment'=>'all']) }}">{{ $row->name }}</a><br><small>{{ $row->employee_code }}</small></td><td>{{ $isLeave ? (\App\Support\Crm::date($row->start_date) . ' – ' . \App\Support\Crm::date($row->end_date)) : \App\Support\Crm::date($row->work_date) }}</td>
@if($isOvertime)
<td>{{ substr($row->time_from,0,5) }} – {{ substr($row->time_to,0,5) }}</td><td>{{ intdiv($row->minutes,60) }}h {{ $row->minutes%60 }}m</td><td>{{ $row->location }}<br>{{ $row->work_done }}</td>
@elseif($isLeave)
<td>{{ $row->leave_type }}</td><td><span class="rems-hr-status {{ $row->status }}">{{ ucfirst($row->status) }}</span></td>
@elseif($isFinancial)
<td>AED {{ number_format((float)$row->amount,2) }}</td><td>{{ \App\Support\Crm::date($row->proposed_payment_date?:'—') }} / {{ $row->loan_id?:'—' }}</td><td><span class="rems-hr-status {{ $row->status }}">{{ ucfirst($row->status) }}</span></td>
@else
<td>{{ $types[$row->adjustment_type]??$row->adjustment_type }}</td><td>@if(!empty($row->time_from)){{ \App\Support\Crm::date($row->work_date) }} {{ substr($row->time_from,0,5) }} – {{ \App\Support\Crm::date($row->end_date) }} {{ substr($row->time_to,0,5) }}@else{{ $periods[$row->period]??$row->period }} {{ $row->adjusted_time }}@endif</td><td><span class="rems-hr-status {{ $row->status }}">{{ ucfirst($row->status) }}</span><br><small>{{ \App\Support\Crm::date($row->reviewed_at) }}</small></td>
@endif
<td>{{ $isLeave?$row->reason:$row->remarks }}
@if($isLeave && $row->status === 'requested' && !empty($row->proposed_start_date) && !empty($row->proposed_end_date))
<br><small>Suggested dates {{ \App\Support\Crm::date($row->proposed_start_date) }} – {{ \App\Support\Crm::date($row->proposed_end_date) }}</small>
@endif
@if(!$isOvertime && !$isLeave && $row->review_remarks)
<br><small>CM: {{ $row->review_remarks }}</small>
@endif
</td><td class="rems-hr-no-print">
@if($page==='approvals' && !$isLeave && !$isFinancial && $u->canResource('attendance','edit') && ($row->status==='pending' || $canReview))
<a class="btn tiny" href="{{ route('crm.hr.workflow',['page'=>'short-visits','edit'=>$row->id,'employee_id'=>$row->employee_id,'month'=>substr($row->work_date,0,7)]) }}">Edit adjustment</a>
@endif
@if($page!=='approvals' && $u->canResource('attendance','edit') && ($isOvertime || $row->status==='pending' || $canReview))
<a class="btn tiny" href="{{ route('crm.hr.workflow',['page'=>$page,'edit'=>$row->id]+$args) }}">Edit</a>
@endif
@if($isOvertime && $u->canResource('attendance','delete'))
<form method="post" action="{{ route('crm.hr.overtime.delete',$row->id) }}" onsubmit="return confirm('Archive this overtime entry?')">
@csrf
@method('DELETE')
<button class="btn tiny">Archive</button></form>
@endif
@if(!$isOvertime && $canReview && (!$isLeave || ($row->status !== 'cancelled' && $u->canResource('leave_requests','edit'))))
<form method="post" class="rems-hr-review" action="{{ route('crm.hr.approvals.review',[$isLeave?'leave':($isFinancial?$kind:'short'),$row->id]) }}">
@csrf
@if($isLeave)
<input type="hidden" name="revision" value="{{ \App\Support\LeaveRequestReview::revision($row) }}">
@endif
<label>Decision<select name="decision" required>
@if(in_array($row->status,['pending','requested'],true))
<option value="approved">{{ $isLeave && !empty($row->proposed_start_date) ? 'Approve original dates' : 'Approve' }}</option><option value="rejected">Reject</option>
@else
<option value="reopen">Reopen</option>
@endif
</select></label><label>Review reason<input name="review_remarks" maxlength="2000" required></label><button class="btn tiny">Save decision</button></form>
@endif
@if($isLeave)
<a class="btn tiny" href="{{ route('crm.hr.leave-approval.show', $row->id) }}">Review leave</a>
@endif
</td></tr>
@empty
<tr><td colspan="9">No matching records.</td></tr>
@endforelse
</tbody></table></div><div class="rems-hr-no-print">{{ $rows->links() }}</div></div>
@endsection
