@extends('crm.layout')
@section('title', \App\Support\Installments::PAGES[$page])
@section('content')
@php
    $user=auth()->user();
    $can=fn($action)=>\App\Support\Installments::can($user,$action);
    $url=fn($args=[])=>route('crm.installments.index',array_merge(['page'=>$page],$args));
    $keep=array_diff_key($filters,['edit'=>true,'settlement'=>true]);
    $money=fn($v)=>number_format((float)$v,2).' AED';
    $state=fn($row)=>$row->collection_state==='scheduled'?$row->status:$row->collection_state;
    $today=now()->toDateString();
    $canSelect=($page==='update'&&$can('receive'))||($page==='replace'&&$can('replace'))||($page==='settlements'&&$landlord&&!empty($filters['from'])&&!empty($filters['to'])&&$banks->isNotEmpty());
@endphp
<style>
.inst-card{padding:18px;margin-bottom:16px}.inst-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:14px;align-items:end}.inst-grid label{display:block;font-weight:600;margin-bottom:5px}.inst-grid input,.inst-grid select,.inst-grid textarea{width:100%;min-width:0}.inst-actions{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin:12px 0}.inst-table td{white-space:normal;overflow-wrap:anywhere}.inst-tag{border-radius:5px;padding:4px 7px;font-size:12px;background:#efe6d7;color:#542039}.inst-tag[data-state=paid]{background:#dbf1df;color:#205b34}.inst-tag[data-state=bounced],.inst-tag[data-state=cancelled]{background:#fbe1e1;color:#842626}.inst-tag[data-state=partial]{background:#fff1cc;color:#765400}.inst-section{margin-top:16px}.inst-muted{color:var(--muted,#756d70);font-size:13px}.inst-actions a{white-space:nowrap}.inst-wide{grid-column:1/-1}.inst-warning{padding:10px;border:1px solid #d4b687;border-radius:6px;margin-bottom:12px}.inst-grid small{display:block}.inst-form{margin-top:12px}.inst-table th{white-space:nowrap}@media print{.inst-no-print,.global-header,.department-panels,.pagination,.global-footer{display:none!important}.card{box-shadow:none!important}.table-wrap{overflow:visible!important}.inst-table{font-size:10px!important}body{background:white!important;color:black!important}}
</style>
<div class="page-header"><div><p class="eyebrow">INSTALLMENTS / REMS WORKSPACE</p><h1>{{ \App\Support\Installments::PAGES[$page] }}</h1><p class="subtext">Lease and sale payment schedules, collections, receipt history and landlord settlements.</p></div><div class="inst-actions inst-no-print"><button type="button" class="btn" onclick="window.print()">Print current view</button><a class="btn" href="{{ route('crm.resource.index','installments') }}">Installment Schedule</a></div></div>
<datalist id="inst-paid-as">
@foreach($paidAsOptions as $option)
    <option value="{{ $option }}"></option>
@endforeach
</datalist>
<div class="inst-actions inst-no-print">
@foreach(\App\Support\Installments::PAGES as $key=>$label)
    @if($can(in_array($key,['settlements','received'],true)?$key:'view'))
        <a class="btn {{ $key===$page?'primary':'' }}" href="{{ route('crm.installments.index',$key) }}">{{ $label }}</a>
    @endif
@endforeach
</div>
<div class="card inst-card inst-no-print">
    <form method="get" action="{{ $url() }}" class="inst-grid">
        <div><label for="inst-landlord">Landlord</label><select id="inst-landlord" name="landlord_id"><option value="">All landlords</option>
        @foreach($landlords as $owner)
            <option value="{{ $owner->id }}" @selected((string)($filters['landlord_id']??'')===(string)$owner->id)>{{ $owner->name }}</option>
        @endforeach
        </select></div>
        <div><label for="inst-property">Property</label><select id="inst-property" name="property_id"><option value="">All properties</option>
        @foreach($properties as $property)
            <option value="{{ $property->id }}" @selected((string)($filters['property_id']??'')===(string)$property->id)>{{ $property->title }} · {{ $property->reference }} · {{ $property->landlord_name??'Unassigned' }}</option>
        @endforeach
        </select></div>
        @if($units->isNotEmpty())
            <div><label for="inst-unit">Unit</label><select id="inst-unit" name="unit_id"><option value="">All units</option>
            @foreach($units as $unit)
                <option value="{{ $unit->id }}" @selected((string)($filters['unit_id']??'')===(string)$unit->id)>{{ $unit->unit_number }}</option>
            @endforeach
            </select></div>
        @endif
        <div><label for="inst-contract">Contract number</label><input id="inst-contract" name="contract" value="{{ $filters['contract']??'' }}" placeholder="Exact contract number"></div>
        <div><label for="inst-q">Search</label><input id="inst-q" name="q" value="{{ $filters['q']??'' }}" placeholder="Reference, tenant or property"></div>
        <div><label for="inst-from">{{ in_array($page,['settlements','received'],true)?'Received from':'Due from' }}</label><input id="inst-from" type="date" name="from" value="{{ $filters['from']??'' }}" @required($page==='settlements')></div>
        <div><label for="inst-to">{{ in_array($page,['settlements','received'],true)?'Received to':'Due to' }}</label><input id="inst-to" type="date" name="to" value="{{ $filters['to']??'' }}" @required($page==='settlements')></div>
        @if($page==='update')
            <div><label for="inst-status">Status</label><select id="inst-status" name="status"><option value="">All statuses</option>
            @foreach(['unpaid','partial','paid','bounced','replaced','cancelled'] as $status)
                <option value="{{ $status }}" @selected(($filters['status']??'')===$status)>{{ ucfirst($status) }}</option>
            @endforeach
            </select></div>
        @endif
        <div class="inst-actions"><button class="btn primary">Search / Load</button><a class="btn" href="{{ $url() }}">Reset</a></div>
    </form>
</div>
@if($page==='update')
    <p class="subtext">Select a scheduled payment to update details, record an actual receipt or mark a cheque bounced. Bounced payments are retained in history and replaced with a pending installment.</p>
@elseif($page==='replace')
    <p class="subtext">Select unpaid installments from one contract. The new schedule preserves their total amount to the cent. Original records are retained as replaced.</p>
@elseif($page==='received')
    <p class="subtext">Review received installments and correct a receipt through an audited reversal or reversal and replacement. Settled and invoice-linked receipts cannot be corrected here.</p>
@else
    <p class="subtext">Choose a property and receipt period, then allocate cleared tenancy installments to the landlord's bank accounts. This records a settlement, not an actual bank transfer.</p>
@endif
@if($edit)
<div class="card inst-card">
    <div class="inst-actions"><h2>{{ $edit->reference }}</h2><span class="inst-tag" data-state="{{ $state($edit) }}">{{ ucfirst($state($edit)) }}</span><a class="btn inst-no-print" href="{{ $url($keep) }}">Close details</a></div>
    <p>{{ $edit->property_name??'—' }} · Unit {{ $edit->unit_number??'—' }} · {{ $edit->contract_no??'—' }} · {{ $edit->client_name??'—' }}</p>
    <p>Due: {{ \App\Support\Crm::date($edit->due_date) }} · Amount: {{ $money($edit->amount) }} · Paid: {{ $money($edit->paid_amount) }} · Penalty included: {{ $money($edit->penalty_amount) }}</p>
    @if($page==='update'&&$can('update')&&$edit->collection_state==='scheduled'&&in_array($edit->status,['unpaid','partial'],true))
        <div class="inst-grid inst-no-print">
            <form class="inst-card card" method="post" action="{{ route('crm.installments.update',$edit->id) }}">
                @csrf
                <input type="hidden" name="action" value="details"><input type="hidden" name="expected_paid" value="{{ $edit->paid_amount??'0.00' }}">
                <h3>Payment details</h3>
                @include('crm.installments.payment-meta',['entry'=>$edit])
                <div><label>Remarks<textarea name="notes" rows="3" maxlength="2000">{{ $edit->notes }}</textarea></label></div>
                <button class="btn primary">Save details</button>
            </form>
            @if($can('receive'))
            <form class="inst-card card" method="post" action="{{ route('crm.installments.update',$edit->id) }}">
                @csrf
                <input type="hidden" name="action" value="receive"><input type="hidden" name="expected_paid" value="{{ $edit->paid_amount??'0.00' }}">
                <h3>Record received payment</h3>
                <p class="inst-muted">Only post funds actually received / cleared. An Accounting receipt and journal are created.</p>
                <div><label>Received on<input name="date" type="date" required value="{{ $today }}" max="{{ $today }}"></label></div>
                <div><label>Amount received (AED)<input name="amount" type="number" required min="0.01" max="999999999999.99" step="0.01" value="{{ \App\Support\Installments::decimal(max(0,\App\Support\Installments::cents((string)($edit->amount??0))-\App\Support\Installments::cents((string)($edit->paid_amount??0)))) }}"></label></div>
                <div><label>Additional penalty (AED)<input name="penalty" type="number" min="0" step="0.01" max="999999999999.99" value="0.00"></label><small class="inst-muted">Added to scheduled amount; include it in actual receipt only if received.</small></div>
                @include('crm.installments.payment-meta',['entry'=>$edit,'requireMode'=>true])
                @include('crm.installments.receipt-account')
                <div><label>Remarks<textarea name="notes" rows="3" maxlength="2000">{{ $edit->notes }}</textarea></label></div>
                <button class="btn primary" data-confirm="Post this receipt to Accounting?">Post receipt</button>
            </form>
            @endif
            @if($can('replace')&&(float)$edit->paid_amount===0.0&&in_array($edit->payment_mode,[null,'cheque'],true))
            <form class="inst-card card" method="post" action="{{ route('crm.installments.update',$edit->id) }}">
                @csrf
                <input type="hidden" name="action" value="bounce"><input type="hidden" name="expected_paid" value="{{ $edit->paid_amount??'0.00' }}"><input type="hidden" name="method" value="cheque">
                <h3>Mark cheque bounced</h3><p class="inst-muted">Confirm this installment was paid by cheque and returned unpaid.</p>
                <div><label>Bounce date<input name="date" type="date" required value="{{ $today }}" max="{{ $today }}"></label></div>
                <div><label>New due date<input name="next_due" type="date" required value="{{ $today }}"></label></div>
                <div><label>Additional penalty (AED)<input name="penalty" type="number" min="0" step="0.01" value="0.00" max="999999999999.99"></label></div>
                <div><label>Bank / branch<input name="bank_description" maxlength="190" value="{{ $edit->bank_description }}"></label></div>
                <div><label>Paid as<input name="paid_as" maxlength="100" list="inst-paid-as" value="{{ $edit->paid_as }}"></label></div>
                <div><label>Remarks<textarea name="notes" required rows="3" maxlength="2000">{{ $edit->notes }}</textarea></label></div>
                <button class="btn" data-confirm="Mark this cheque bounced and create a new pending installment?">Bounce and reschedule</button>
            </form>
            @endif
        </div>
    @elseif($page==='received')
        @if($edit->settled)
            <p class="inst-warning">This installment is settled. Receipt corrections are locked.</p>
        @elseif($can('correction')&&$edit->collection_state==='scheduled'&&$edit->status!=='cancelled')
            <form method="post" class="inst-grid inst-form inst-no-print" action="{{ route('crm.installments.received',$edit->id) }}">
                @csrf
                <input type="hidden" name="action" value="notes">
                <div><label>Installment remarks<textarea name="notes" rows="2" maxlength="2000">{{ $edit->notes }}</textarea></label></div>
                <div><label>Reason for edit<textarea name="reason" required rows="2" maxlength="2000"></textarea></label></div>
                <div><button class="btn primary">Save remarks</button></div>
            </form>
        @endif
        <h3>Receipt history</h3>
        <div class="table-wrap"><table class="data-table inst-table"><thead><tr><th>Receipt</th><th>Date</th><th>Amount</th><th>Method</th><th>State</th><th>Reference / Remarks</th></tr></thead><tbody>
        @forelse($payments as $payment)
            <tr><td>{{ $payment->receipt_no }}</td><td>{{ \App\Support\Crm::date($payment->paid_on) }}</td><td>{{ $money($payment->amount) }}</td><td>{{ $payment->method }}</td><td>{{ $payment->deleted_at?'Reversed / archived':'Posted' }}</td><td>{{ $payment->bank_reference }} {{ $payment->notes }} {{ $payment->reason }}</td></tr>
            @if($can('correction')&&!$edit->settled&&!$payment->deleted_at&&!$payment->invoice_id&&$edit->collection_state==='scheduled'&&$edit->status!=='cancelled')
            <tr class="inst-no-print"><td colspan="6"><details><summary>Correct receipt {{ $payment->receipt_no }}</summary>
                <form method="post" class="inst-grid inst-form" action="{{ route('crm.installments.received',$edit->id) }}">
                    @csrf
                    <input type="hidden" name="payment_id" value="{{ $payment->id }}"><input type="hidden" name="action" value="reverse">
                    <div><label>Reason for reversal<textarea required name="reason" maxlength="2000"></textarea></label></div><div><button class="btn" data-confirm="Reverse this posted receipt and reopen its balance?">Reverse only</button></div>
                </form>
                <form method="post" class="inst-grid inst-form" action="{{ route('crm.installments.received',$edit->id) }}">
                    @csrf
                    <input type="hidden" name="payment_id" value="{{ $payment->id }}"><input type="hidden" name="action" value="replace">
                    <div><label>Corrected date<input type="date" required name="date" value="{{ $payment->paid_on }}" max="{{ $today }}"></label></div>
                    <div><label>Corrected amount<input type="number" required name="amount" min="0.01" max="999999999999.99" step="0.01" value="{{ $payment->amount }}"></label></div>
                    <div><label>Payment mode<select name="method" required>
                    @foreach(\App\Support\Installments::MODES as $mode)
                        <option value="{{ $mode }}" @selected($payment->method===$mode)>{{ ucfirst(str_replace('_',' ',$mode)) }}</option>
                    @endforeach
                    </select></label></div>
                    @include('crm.installments.receipt-account',['payment'=>$payment])
                    <div><label>Receipt remarks<textarea name="notes" maxlength="2000">{{ $payment->notes }}</textarea></label></div>
                    <div><label>Reason for correction<textarea name="reason" required maxlength="2000"></textarea></label></div>
                    <div><button class="btn primary" data-confirm="Reverse the original receipt and post a corrected receipt?">Reverse and replace</button></div>
                </form>
            </details></td></tr>
            @endif
        @empty
            <tr><td colspan="6">No receipts recorded.</td></tr>
        @endforelse
        </tbody></table></div>
    @endif
    <h3 class="inst-section">Installment history</h3>
    <div class="table-wrap"><table class="data-table inst-table"><thead><tr><th>Date</th><th>Action</th><th>Details</th></tr></thead><tbody>
    @forelse($history as $event)
        <tr><td>{{ \App\Support\Crm::date($event->created_at) }}</td><td>{{ str_replace('_',' ',$event->action) }}</td><td>{{ $event->details }}</td></tr>
    @empty
        <tr><td colspan="3">No lifecycle events recorded yet.</td></tr>
    @endforelse
    </tbody></table></div>
</div>
@endif
@if($page==='settlements'&&$landlord)
<div class="card inst-card inst-no-print">
    <h3>Landlord: {{ $landlord->name }}</h3>
    <p class="inst-muted">Bank numbers are encrypted at rest. Only the last four characters are shown. Verify actual transfer instructions independently.</p>
    <div class="table-wrap"><table class="data-table"><thead><tr><th>Bank</th><th>Branch</th><th>Code</th><th>Account ending</th></tr></thead><tbody>
    @forelse($banks as $bank)
        <tr><td>{{ $bank->bank_name }}</td><td>{{ $bank->branch }}</td><td>{{ $bank->bank_code }}</td><td>•••• {{ $bank->account_last4 }}</td></tr>
    @empty
        <tr><td colspan="4">No landlord bank accounts configured.</td></tr>
    @endforelse
    </tbody></table></div>
    <details class="inst-section"><summary>Add landlord bank account</summary><form method="post" action="{{ route('crm.installments.bank') }}" class="inst-grid inst-form">
        @csrf
        <input type="hidden" name="property_id" value="{{ $filters['property_id'] }}">
        <div><label>Bank name<input name="bank_name" required maxlength="190"></label></div>
        <div><label>Bank code<input name="bank_code" maxlength="80"></label></div>
        <div><label>Branch<input name="branch" maxlength="190"></label></div>
        <div><label>Account number / IBAN<input name="account_number" required maxlength="80" autocomplete="off"></label></div>
        <div><button class="btn primary">Add account</button></div>
    </form></details>
</div>
@endif
<div class="card inst-card">
@if($canSelect)
    <form method="post" action="{{ route(match($page){'update'=>'crm.installments.bulk','replace'=>'crm.installments.replace',default=>'crm.installments.settle'}) }}" id="inst-batch">
        @csrf
        @if($page==='settlements')
            <input type="hidden" name="property_id" value="{{ $filters['property_id'] }}"><input type="hidden" name="from" value="{{ $filters['from'] }}"><input type="hidden" name="to" value="{{ $filters['to'] }}">
        @endif
@endif
    <div class="table-wrap"><table class="data-table inst-table"><thead><tr>
        @if($canSelect)<th class="inst-no-print">Select</th>@endif
        <th>Reference / Contract</th><th>Property / Unit</th><th>Client</th><th>Due date</th>
        @if(in_array($page,['received','settlements'],true))<th>Last receipt date</th>@endif
        <th>Amount</th><th>Paid</th><th>Penalty included</th><th>Status</th>
        @if(in_array($page,['update','received'],true))<th class="inst-no-print">Actions</th>@endif
    </tr></thead><tbody>
    @forelse($rows as $row)
        <tr>
        @if($canSelect)
            <td class="inst-no-print">
            @if($page!=='update'||($row->collection_state==='scheduled'&&in_array($row->status,['unpaid','partial'],true)&&\App\Support\Installments::cents((string)($row->amount??0))>\App\Support\Installments::cents((string)($row->paid_amount??0))))
                <input type="checkbox" name="ids[]" value="{{ $row->id }}" data-cents="{{ \App\Support\Installments::cents((string)($row->amount??0))-($page==='update'?\App\Support\Installments::cents((string)($row->paid_amount??0)):0) }}" aria-label="Select {{ $row->reference }}">
                @if($page==='update')
                    <input type="hidden" name="expected[{{ $row->id }}]" value="{{ $row->paid_amount??'0.00' }}">
                @endif
            @endif
            </td>
        @endif
        <td>{{ $row->reference }}<br><small>{{ $row->contract_no??'—' }} · {{ $row->payment_description??'' }}</small></td><td>{{ $row->property_name??'—' }}<br><small>{{ $row->unit_number??'—' }}</small></td><td>{{ $row->client_name??'—' }}</td><td>{{ \App\Support\Crm::date($row->due_date) }}</td>
        @if(in_array($page,['received','settlements'],true))<td>{{ \App\Support\Crm::date($row->received_on??'—') }}</td>@endif
        <td>{{ $money($row->amount) }}</td><td>{{ $money($row->paid_amount) }}</td><td>{{ $money($row->penalty_amount) }}</td><td><span class="inst-tag" data-state="{{ $state($row) }}">{{ ucfirst($state($row)) }}</span></td>
        @if(in_array($page,['update','received'],true))<td class="inst-no-print"><a class="btn tiny" href="{{ $url($keep+['edit'=>$row->id]) }}">{{ $page==='received'?'View / Correct':'View / Update' }}</a></td>@endif
        </tr>
    @empty
        <tr><td colspan="11">No matching installments found.</td></tr>
    @endforelse
    </tbody></table></div>
    @if($canSelect)
        <div class="inst-section inst-no-print"><strong>Selected total: <output id="inst-selected">0.00 AED</output></strong><p class="inst-muted">Selection applies to the current page. Server recalculates and validates amounts before saving.</p></div>
        @if($page==='update')
            <h3 class="inst-no-print">Batch receive</h3>
            <p class="inst-muted inst-no-print">Post the full outstanding balance of each selected installment. Use individual Update for penalties, partial payments or bounced cheques.</p>
            <div class="inst-grid inst-no-print">
                <div><label>Receipt date<input type="date" name="date" value="{{ $today }}" required max="{{ $today }}"></label></div>
                <div><label>Payment mode<select name="method" required>
                    @foreach(\App\Support\Installments::MODES as $mode)
                        <option value="{{ $mode }}">{{ ucfirst(str_replace('_',' ',$mode)) }}</option>
                    @endforeach
                </select></label></div>
                @include('crm.installments.receipt-account',['payment'=>null])
                <div><label>Receipt remarks<textarea name="notes" maxlength="2000" rows="2"></textarea></label></div>
                <div><button class="btn primary" data-confirm="Post the full outstanding balances of all selected installments?">Post selected receipts</button></div>
            </div>
        @elseif($page==='replace')
            <div class="inst-grid inst-no-print">
                <div><label>Number of replacements<input name="count" type="number" min="1" max="60" value="1" required></label></div>
                <div><label>First due date<input name="date" type="date" value="{{ $today }}" required></label></div>
                <div><label>Due date interval<select name="interval"><option value="same">Same date (legacy)</option><option value="monthly">Monthly</option></select></label></div>
                @include('crm.installments.payment-meta',['entry'=>null,'requireMode'=>true])
                <div><label>Reason / description<textarea name="notes" required maxlength="2000" rows="2"></textarea></label></div>
                <div><label>Replacement preview</label><output id="inst-split">Select installments</output></div><div><button class="btn primary" data-confirm="Replace selected installments with a new schedule?">Create replacement schedule</button></div>
            </div>
        @else
            <div class="inst-grid inst-no-print">
                @foreach($banks as $bank)
                    <div><label>{{ $bank->bank_name }} · •••• {{ $bank->account_last4 }}<input type="number" name="allocations[{{ $bank->id }}]" min="0" max="999999999999.99" step="0.01" placeholder="0.00"></label></div>
                @endforeach
                <div><label>Settlement remarks<textarea name="notes" maxlength="2000" rows="2"></textarea></label></div>
                <div><button class="btn primary" data-confirm="Record the selected landlord settlement allocation? This does not send funds.">Record settlement</button></div>
            </div>
        @endif
    </form>
    @endif
    <div class="inst-section inst-no-print">{{ $rows->links() }}</div>
</div>
@if($page==='settlements')
<div class="card inst-card"><h2>Settlement history</h2>
    <div class="table-wrap"><table class="data-table inst-table"><thead><tr><th>Reference</th><th>Landlord / Property</th><th>Period</th><th>Recorded on</th><th>Amount</th><th>Details</th></tr></thead><tbody>
    @forelse($settlements as $settlement)
        <tr><td>{{ $settlement->reference }}</td><td>{{ $settlement->landlord_name }} / {{ $settlement->property_name }}</td><td>{{ \App\Support\Crm::date($settlement->period_from) }} – {{ \App\Support\Crm::date($settlement->period_to) }}</td><td>{{ \App\Support\Crm::date($settlement->settled_on) }}</td><td>{{ $money($settlement->amount) }}</td><td><a class="btn tiny" href="{{ $url($keep+['settlement'=>$settlement->id]) }}">View</a></td></tr>
    @empty
        <tr><td colspan="6">No settlements recorded.</td></tr>
    @endforelse
    </tbody></table></div>{{ $settlements->links() }}
    @if($detail)
        <h3 class="inst-section">{{ $detail->reference }}</h3><p>{{ $detail->landlord_name }} · {{ $detail->property_name }} · {{ $detail->notes }}</p>
        <div class="inst-grid"><div><h4>Included installments</h4>
        @foreach($items as $item)
            <p>{{ $item->reference }} · {{ \App\Support\Crm::date($item->received_on) }} · {{ $money($item->amount) }}</p>
        @endforeach
        </div><div><h4>Bank allocations</h4>
        @foreach($allocations as $allocation)
            <p>{{ $allocation->bank_name }} · •••• {{ $allocation->account_last4 }} · {{ $money($allocation->amount) }}</p>
        @endforeach
        </div></div><strong>Total: {{ $money($detail->amount) }}</strong>
    @endif
</div>
@endif
<script>
(function(){const form=document.getElementById('inst-batch'),output=document.getElementById('inst-selected'),preview=document.getElementById('inst-split');if(!form||!output)return;function money(sum){return (sum/100n).toString()+'.'+(sum%100n).toString().padStart(2,'0')+' AED';}function update(){let sum=0n;for(const box of form.querySelectorAll('input[name="ids[]"]:checked'))sum+=BigInt(box.dataset.cents);output.textContent=money(sum);if(preview){const count=Number(form.elements.count.value);if(!Number.isInteger(count)||count<1||count>60||sum<BigInt(count)){preview.textContent='Select a positive total and valid count';return;}const each=sum/BigInt(count),last=each+sum%BigInt(count);preview.textContent=count===1?money(last):(count-1)+' × '+money(each)+' + '+money(last);}}form.addEventListener('change',update);form.addEventListener('input',update);update();})();
</script>
@endsection
