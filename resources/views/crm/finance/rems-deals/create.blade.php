@extends('crm.layout')
@section('title','New REMS Deal')
@section('content')
<div class="page-header"><div><p class="eyebrow">KINGS PALACE / ACCOUNTS / DEAL SUBMISSION</p><h1>New REMS Deal Submission</h1><p class="subtext">Record deal details, commission basis, payment evidence and sharing for HOD and Accounts review.</p></div><a class="btn" href="{{ route('crm.accounts.rems-deals.index') }}">← Deal register</a></div>
@if($errors->any())<div class="notice" style="color:#a33232">{{ $errors->first() }}</div>@endif
<form method="post" action="{{ route('crm.accounts.rems-deals.store') }}" class="card" style="padding:22px;max-width:1100px">@csrf
<h3 style="margin:0 0 14px">Deal information</h3><div class="form-grid">
<label>Deal type *<select name="deal_type" required><option value="">Select…</option>@foreach(['sale'=>'Property sale','rental'=>'Rental','renewal'=>'Renewal','other'=>'Other'] as $v=>$label)<option value="{{ $v }}" @selected(old('deal_type')===$v)>{{ $label }}</option>@endforeach</select></label>
<label>Transaction date *<input type="date" name="transaction_date" value="{{ old('transaction_date',now()->toDateString()) }}" required></label>
<label>Property<select name="property_id"><option value="">Select property…</option>@foreach($properties as $p)<option value="{{ $p->id }}" @selected(old('property_id')==$p->id)>{{ $p->title }}</option>@endforeach</select></label>
<label>Buyer / Tenant / Client<select name="client_contact_id"><option value="">Select client…</option>@foreach($contacts as $c)<option value="{{ $c->id }}" @selected(old('client_contact_id')==$c->id)>{{ $c->name }} · {{ ucfirst($c->kind??'contact') }}</option>@endforeach</select></label>
<label>Amount paid by<select name="payer_contact_id"><option value="">Select payer…</option>@foreach($contacts as $c)<option value="{{ $c->id }}" @selected(old('payer_contact_id')==$c->id)>{{ $c->name }}</option>@endforeach</select></label>
<label>Deal closed by<select name="employee_id"><option value="">Select employee…</option>@foreach($employees as $e)<option value="{{ $e->id }}" @selected(old('employee_id')==$e->id)>{{ $e->name }} {{ $e->employee_code?'· '.$e->employee_code:'' }}</option>@endforeach</select></label>
<label>Department / Division<input name="department" value="{{ old('department') }}" placeholder="e.g. Local Sales"></label>
<label>Contract amount (AED) *<input type="number" min="0" step="0.01" name="contract_amount" value="{{ old('contract_amount',0) }}" required></label>
</div>
<h3 style="margin:22px 0 14px">Commission details</h3><div class="form-grid">
<label>Commission type *<select name="commission_mode" required><option value="fixed" @selected(old('commission_mode','fixed')==='fixed')>Fixed amount</option><option value="percent" @selected(old('commission_mode')==='percent')>Percentage of contract</option></select></label>
<label>Commission rate (%)<input type="number" min="0" max="100" step="0.0001" name="commission_rate" value="{{ old('commission_rate') }}"></label>
<label>Commission amount (AED)<input type="number" min="0" step="0.01" name="commission_amount" value="{{ old('commission_amount') }}" placeholder="Required for fixed commission"></label>
<label>Proof of payment reference<input name="proof_reference" value="{{ old('proof_reference') }}" placeholder="Cheque / bank receipt / draft reference"></label>
<label style="grid-column:1/-1">Commission sharing (JSON, optional)<textarea name="sharing" rows="3" placeholder='[{"employee_id":12,"share_type":"percent","share":50},{"recipient":"External Agent","share_type":"amount","share":2500}]'>{{ old('sharing') }}</textarea><small>Use recipient-level commission allocations in the Commission Assignments module for tracked approvals and payouts.</small></label>
<label style="grid-column:1/-1">Deal remarks<textarea name="remarks" rows="3">{{ old('remarks') }}</textarea></label>
</div><div style="display:flex;gap:8px;margin-top:18px"><button class="btn btn-primary">Submit deal for approval</button><a class="btn" href="{{ route('crm.accounts.rems-deals.index') }}">Cancel</a></div>
</form>
@endsection
