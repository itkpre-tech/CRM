@extends('crm.layout')
@section('title','Deal approval stages')
@section('content')
<div class="page-header"><div><p class="eyebrow">KINGS PALACE / ACCOUNTS</p><h1>Deal HOD & Accounts approvals</h1><p class="subtext">HOD review must be completed before Accounts review. Final approval creates the CRM commission invoice and journal posting.</p></div></div>
@if(session('success'))<div class="notice">{{ session('success') }}</div>@endif
<div class="table-wrap"><table class="table"><thead><tr><th>Deal</th><th>Commission</th><th>HOD stage</th><th>Accounts stage</th><th>Review action</th></tr></thead><tbody>
@forelse($deals as $d)<tr><td>{{ $d->deal_no??('#'.$d->id) }}</td><td>{{ number_format((float)$d->commission_amount,2) }} AED</td><td>{{ $d->hod_decision??'Pending' }}</td><td>{{ $d->accounts_decision??'Pending' }}</td><td style="min-width:280px">
@if($canHod&&!$d->hod_decision)<form method="post" action="{{ route('crm.accounts.legacy.deal-review',[$d->id,'hod']) }}" style="display:flex;gap:5px;flex-wrap:wrap">@csrf<input name="remarks" placeholder="HOD remarks"><button class="btn btn-primary" name="decision" value="approved">HOD approve</button><button class="btn" name="decision" value="rejected">Reject</button></form>
@elseif($canAccounts&&$d->hod_decision==='approved'&&!$d->accounts_decision)<form method="post" action="{{ route('crm.accounts.legacy.deal-review',[$d->id,'accounts']) }}" style="display:flex;gap:5px;flex-wrap:wrap">@csrf<input name="remarks" placeholder="Accounts remarks"><button class="btn btn-primary" name="decision" value="approved">Accounts approve</button><button class="btn" name="decision" value="rejected">Reject</button></form>@else — @endif</td></tr>@empty<tr><td colspan="5">No submitted deals are waiting for stage review.</td></tr>@endforelse</tbody></table></div>
@endsection
