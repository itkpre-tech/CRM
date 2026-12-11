@extends('crm.layout')
@section('title','Create '.$m['title'])
@section('content')
<div class="page-header"><div><p class="eyebrow">KINGS PALACE / ACCOUNTS</p><h1>Create: {{ $m['title'] }}</h1></div></div>
<form method="post" action="{{ route('crm.accounts.legacy.store',$module) }}" class="card" style="padding:22px;max-width:900px">@csrf<div class="form-grid">
@foreach($m['fields'] as $key=>$field)<label style="display:flex;flex-direction:column;gap:6px"><span>{{ $field[0] }} @if($field[2]) * @endif</span>
@if($key==='employee_id')<select name="{{ $key }}"><option value="">Select employee…</option>@foreach($employees as $employee)<option value="{{ $employee->id }}" @selected(old($key)==$employee->id)>{{ $employee->name }} {{ $employee->employee_code?'· '.$employee->employee_code:'' }}</option>@endforeach</select>
@elseif($key==='rems_deal_id')<select name="{{ $key }}"><option value="">Select REMS deal…</option>@foreach($remsDeals as $deal)<option value="{{ $deal->id }}" @selected(old($key,request($key))==$deal->id)>{{ $deal->deal_no }}</option>@endforeach</select>
@elseif($key==='leasing_deal_id')<select name="{{ $key }}"><option value="">Select deal…</option>@foreach($deals as $deal)<option value="{{ $deal->id }}" @selected(old($key,request($key))==$deal->id)>{{ $deal->deal_no }}</option>@endforeach</select>
@elseif($key==='plan_id')<select name="{{ $key }}"><option value="">Select commission plan…</option>@foreach($plans as $plan)<option value="{{ $plan->id }}" @selected(old($key)==$plan->id)>{{ $plan->name }}</option>@endforeach</select>
@elseif($key==='disbursement_account_id')<select name="{{ $key }}" required><option value="">Select bank / cash account…</option>@foreach($bankAccounts as $account)<option value="{{ $account->id }}" @selected(old($key)==$account->id)>{{ $account->code }} · {{ $account->name }}</option>@endforeach</select>
@elseif($key==='cheque_book_id')<select name="{{ $key }}"><option value="">Manual / no book selected</option>@foreach($chequeBooks as $book)<option value="{{ $book->id }}" @selected(old($key)==$book->id)>{{ $book->bank_name }} · {{ $book->book_reference }} · next {{ $book->next_cheque_no }}</option>@endforeach</select>
@elseif($field[1]==='textarea')<textarea name="{{ $key }}" rows="3">{{ old($key) }}</textarea>
@elseif($field[1]==='select')<select name="{{ $key }}"><option value="">Select…</option>@foreach($field[3] as $v=>$label)<option value="{{ $v }}" @selected(old($key)===$v)>{{ $label }}</option>@endforeach</select>
@else<input type="{{ $field[1]==='number'?'number':$field[1] }}" @if($field[1]==='number')step="0.01" min="0"@endif name="{{ $key }}" value="{{ old($key) }}" @if($field[2])required @endif>@endif
@error($key)<small style="color:#b42318">{{ $message }}</small>@enderror</label>@endforeach
</div><div style="display:flex;gap:8px;margin-top:18px"><button class="btn btn-primary" type="submit">Save record</button><a class="btn" href="{{ route('crm.accounts.legacy.index',$module) }}">Cancel</a></div></form>
@endsection
