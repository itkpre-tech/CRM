@extends('crm.layout')
@section('title',\App\Support\Crm::t('Petty Cash','العهدة النقدية'))
@section('content')
@php $t=fn($a,$b)=>\App\Support\Crm::t($a,$b);$me=auth()->user(); @endphp
<div class="page-header"><div><p class="eyebrow">ACCOUNTING / CASH CONTROL</p><h1>{{ $t('Petty Cash','العهدة النقدية') }}</h1><p class="subtext">{{ $t('Submit requests → accounting reviews → balances and ledger update only after approval.','طلب تغذية أو مصروف ← اعتماد المحاسبة ← تحديث الرصيد والقيد بعد الموافقة فقط.') }}</p></div><a href="{{ route('crm.accounting.workspace') }}" class="btn">← {{ $t('Accounting','المحاسبة') }}</a></div>
<div class="fin-kpis">
 @forelse($funds as $fund)
 <div class="fin-kpi"><small>{{ $fund->name }} · AED</small><strong>{{ number_format((float)($balances[$fund->id]??0),2) }}</strong><small>{{ $t('Approved available balance','الرصيد المتاح المعتمد') }}</small></div>
 @empty<div class="fin-kpi"><small>{{ $t('No petty cash funds configured yet','لا توجد صناديق عهدة نقدية بعد') }}</small></div>@endforelse
</div>
@if($me->canPermission('accounting.petty_manage'))
<details class="card fin-expand"><summary>＋ {{ $t('Create petty cash fund','إنشاء صندوق عهدة نقدية') }}</summary>
<form method="post" action="{{ route('crm.petty.funds.store') }}" class="fin-form">@csrf
<div class="form-field"><label>{{ $t('Fund name','اسم الصندوق') }}</label><input name="name" maxlength="150" required placeholder="Office Petty Cash" value="{{ old('name') }}"></div>
@if($employees->count())<div class="form-field"><label>{{ $t('Custodian (optional)','الموظف المستلم للعهدة') }}</label><select name="custodian_employee_id"><option value="">—</option>@foreach($employees as $e)<option value="{{ $e->id }}">{{ $e->name }}</option>@endforeach</select></div>@endif
<button class="btn primary">{{ $t('Create fund','إنشاء الصندوق') }}</button></form></details>
@endif
@if($me->canPermission('accounting.petty_create') && $funds->where('active',true)->count())
<details class="card fin-expand" open><summary>＋ {{ $t('New cash request','طلب عهدة نقدية جديد') }}</summary>
<form method="post" enctype="multipart/form-data" action="{{ route('crm.petty.transactions.store') }}" class="fin-form">@csrf
<div class="form-field"><label>{{ $t('Fund','الصندوق') }} *</label><select name="fund_id" required><option value="">{{ $t('Choose','اختر') }}</option>@foreach($funds->where('active',true) as $f)<option value="{{ $f->id }}" @selected(old('fund_id')==$f->id)>{{ $f->name }}</option>@endforeach</select></div>
<div class="form-field"><label>{{ $t('Transaction type','نوع الحركة') }} *</label><select name="kind"><option value="expense">{{ $t('Expense from cash','صرف من العهدة') }}</option><option value="fund">{{ $t('Fund cash from bank','تغذية الصندوق') }}</option><option value="return">{{ $t('Return cash to bank','إرجاع نقدية للبنك') }}</option></select></div>
<div class="form-field"><label>{{ $t('Amount (AED)','المبلغ بالدرهم') }} *</label><input type="number" name="amount" min="0.01" max="100000000" step="0.01" required value="{{ old('amount') }}"></div>
<div class="form-field"><label>{{ $t('Date','التاريخ') }} *</label><input type="date" name="transaction_date" required value="{{ old('transaction_date',now()->toDateString()) }}"></div>
<div class="form-field"><label>{{ $t('Expense category / purpose','بند المصروف / الغرض') }}</label><input name="category" maxlength="100" value="{{ old('category') }}"></div>
<div class="form-field"><label>{{ $t('Receipt / reference','رقم الإيصال أو المرجع') }}</label><input name="reference" maxlength="100" value="{{ old('reference') }}"></div>
@if($properties->count())<div class="form-field"><label>{{ $t('Related property (optional)','العقار المرتبط بالمصروف (اختياري)') }}</label><select name="property_id"><option value="">—</option>@foreach($properties as $prop)<option value="{{ $prop->id }}" @selected(old('property_id')==$prop->id)>{{ $prop->title }}</option>@endforeach</select></div>@endif
<div class="form-field"><label>{{ $t('Receipt / invoice file (optional)','صورة الإيصال أو الفاتورة (اختياري)') }}</label><input type="file" name="receipt_file" accept="application/pdf,image/jpeg,image/png,image/webp"><small>{{ $t('Private PDF or image, up to 6 MB.','ملف PDF أو صورة خاصة حتى 6 ميغابايت.') }}</small></div>
<div class="form-field fin-span"><label>{{ $t('Reason / details','وصف العملية') }} *</label><textarea name="description" maxlength="3000" rows="2" required>{{ old('description') }}</textarea></div>
<div class="fin-span"><button class="btn primary" type="submit">{{ $t('Send for approval','إرسال للاعتماد') }}</button> <small>{{ $t('Your request will remain pending until accounting approves.','يبقى الطلب معلقًا حتى اعتماده من المحاسبة.') }}</small></div>
</form></details>
@endif
<section class="card"><div class="card-head"><h2>{{ $t('Transactions & approvals','الحركات والاعتمادات') }}</h2></div>
<div class="card-body"><form method="get" class="fin-filters"><label>{{ $t('Fund','الصندوق') }} <select name="fund"><option value="">{{ $t('All','الكل') }}</option>@foreach($funds as $fund)<option value="{{ $fund->id }}" @selected(request('fund')==$fund->id)>{{ $fund->name }}</option>@endforeach</select></label><button class="btn" type="submit">{{ $t('Filter','تصفية') }}</button></form></div>
<div class="table-wrap"><table class="data-table"><thead><tr><th>#</th><th>{{ $t('Fund / reference','الصندوق / المرجع') }}</th><th>{{ $t('Type / details','النوع والتفاصيل') }}</th><th>{{ $t('Date','التاريخ') }}</th><th>{{ $t('Amount','المبلغ') }}</th><th>{{ $t('Status','الحالة') }}</th><th>{{ $t('Review','الاعتماد') }}</th></tr></thead><tbody>
@forelse($history as $h)
<tr><td>#{{ $h->id }}</td><td><b>{{ $h->fund_name }}</b><small class="fin-subline">{{ $h->reference ?: '—' }}</small></td><td><b>{{ $t(match($h->kind){'fund'=>'Funding','return'=>'Cash return',default=>'Expense'},match($h->kind){'fund'=>'تغذية','return'=>'إرجاع',default=>'مصروف'}) }}</b><small class="fin-subline">{{ $h->description }}</small><small class="fin-subline">{{ $h->requester }}</small>@if($h->receipt_path)<a class="btn tiny" style="margin-top:6px" href="{{ route('crm.petty.receipt',$h->id) }}">{{ $t('View receipt','فتح الإيصال') }}</a>@endif</td><td>{{ \App\Support\Crm::date($h->transaction_date) }}</td><td class="fin-money">{{ number_format($h->amount,2) }}</td><td><span class="fin-status fin-status-{{ $h->status }}">{{ $h->status }}</span>@if($h->review_note)<small class="fin-subline">{{ $h->review_note }}</small>@endif</td><td>
@if($h->status==='pending' && $me->canPermission('accounting.petty_approve'))
<form method="post" action="{{ route('crm.petty.approve',$h->id) }}" class="fin-mini">@csrf
<select name="account_id" required><option value="">{{ $t('Select GL bank / expense','اختر الحساب البنكي / المصروف') }}</option>
@foreach($accounts as $a)@if($h->kind==='expense'?$a->type==='expense':$a->type==='asset')<option value="{{ $a->id }}">{{ $a->code }} — {{ $a->name }}</option>@endif @endforeach</select>
<button class="btn primary tiny" type="submit" onclick="return confirm('Approve and post this transaction?')">{{ $t('Approve & post','اعتماد وترحيل') }}</button></form>
<form method="post" action="{{ route('crm.petty.reject',$h->id) }}" class="fin-mini">@csrf<input name="review_note" minlength="3" maxlength="500" placeholder="{{ $t('Reason for rejection','سبب الرفض') }}" required><button class="btn tiny">{{ $t('Reject','رفض') }}</button></form>
@elseif($h->journal_entry_id)<small>GL #{{ $h->journal_entry_id }}</small>@else—@endif
</td></tr>
@empty<tr><td colspan="7" class="empty">{{ $t('No petty cash movements yet.','لم تسجل أي حركات نقدية بعد.') }}</td></tr>@endforelse
</tbody></table></div><div class="card-body">{{ $history->links() }}</div></section>
@endsection
