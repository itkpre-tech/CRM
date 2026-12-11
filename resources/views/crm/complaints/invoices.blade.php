@if($can('manage'))
<div class="card com-card com-no-print"><h2>Issue complaint invoice</h2><p class="com-muted">For closed complaints only. Totals are calculated on the server. This is a maintenance invoice register, not an Accounting journal or receipt.</p>
<form method="post" action="{{ route('crm.complaints.invoice.store') }}" class="com-grid" id="com-invoice-form">@csrf
    <div><label>Complaint<select name="complaint_id" required><option value="">Select closed complaint</option>
    @foreach($tickets as $item)
        <option value="{{ $item->id }}" @selected((string)old('complaint_id',$ticket?->id)===(string)$item->id)>{{ $item->ticket_no }} — {{ $item->subject }}</option>
    @endforeach
    </select></label></div>
    <div><label>Invoice number<input name="invoice_no" value="{{ old('invoice_no') }}" required maxlength="100"></label></div>
    <div><label>Invoice date<input type="date" name="invoice_date" value="{{ old('invoice_date',$today) }}" required></label></div>
    <div><label>Issued to<input name="issued_to" value="{{ old('issued_to') }}" required maxlength="255"></label></div>
    <div><label>Invoice type<select name="invoice_type">
    @foreach(['cash','credit','debit','cheque','other'] as $type)
        <option value="{{ $type }}" @selected(old('invoice_type','cash')===$type)>{{ ucfirst($type) }}</option>
    @endforeach
    </select></label></div>
    <div><label>Quotation number<input name="quotation_no" value="{{ old('quotation_no') }}" maxlength="100"></label></div>
    <div class="com-wide"><h3>Invoice items</h3><div class="table-wrap"><table class="data-table com-line"><thead><tr><th>Description</th><th>Unit</th><th>Quantity</th><th>Rate (AED)</th><th>Action</th></tr></thead><tbody id="com-lines">
    @php $oldLines=old('lines'); $invoiceInputRows=is_array($oldLines)?array_values(array_filter($oldLines,'is_array')):[]; if(!$invoiceInputRows)$invoiceInputRows=[['description'=>'','unit'=>'','quantity'=>'1','rate'=>'0.00']]; @endphp
    @foreach($invoiceInputRows as $i=>$line)
        <tr><td><input aria-label="Description" name="lines[{{ $i }}][description]" value="{{ $line['description']??'' }}" required maxlength="255"></td><td><input aria-label="Unit" name="lines[{{ $i }}][unit]" value="{{ $line['unit']??'' }}" required maxlength="80"></td><td><input aria-label="Quantity" type="number" min="0.001" max="99999.999" step="0.001" name="lines[{{ $i }}][quantity]" value="{{ $line['quantity']??1 }}" required></td><td><input aria-label="Rate" type="number" min="0" max="999999999.99" step="0.01" name="lines[{{ $i }}][rate]" value="{{ $line['rate']??'0.00' }}" required></td><td><button type="button" class="btn tiny com-remove">Remove</button></td></tr>
    @endforeach
    </tbody></table></div><button class="btn" id="com-add-line" type="button">Add item</button></div>
    @foreach(['admin'=>'Administration charge','discount'=>'Discount'] as $key=>$label)
        <div><label>{{ $label }} type<select name="{{ $key }}_mode">
        @foreach(['none','fixed','percent'] as $mode)
            <option value="{{ $mode }}" @selected(old($key.'_mode','none')===$mode)>{{ ucfirst($mode) }}</option>
        @endforeach
        </select></label></div><div><label>{{ $label }} value<input type="number" name="{{ $key }}_value" min="0" max="999999999.99" step="0.01" value="{{ old($key.'_value','0.00') }}" required></label></div>
    @endforeach
    <div class="com-wide"><label>Remarks<textarea name="remarks" rows="3">{{ old('remarks') }}</textarea></label></div>
    <div class="com-wide"><p id="com-total" aria-live="polite">Estimated total: AED 0.00</p><button class="btn primary" onclick="return confirm('Issue this complaint invoice?')">Issue invoice</button></div>
</form></div>
<script>
(function(){const form=document.getElementById('com-invoice-form'),body=document.getElementById('com-lines'),output=document.getElementById('com-total');if(!form||!body)return;let next=body.rows.length;function estimate(){let sub=0;for(const row of body.rows){const inputs=row.querySelectorAll('input');sub+=Math.round(Number(inputs[2].value)*Number(inputs[3].value)*100)/100;}function adj(base,key){const mode=form.elements[key+'_mode'].value,v=Number(form.elements[key+'_value'].value);return mode==='fixed'?v:mode==='percent'?Math.round(base*v)/100:0;}const gross=sub+adj(sub,'admin');output.textContent='Estimated total: AED '+(gross-adj(gross,'discount')).toFixed(2)+' (server calculates final amount)';}document.getElementById('com-add-line').addEventListener('click',()=>{if(body.rows.length>=100)return;const row=body.rows[0].cloneNode(true);for(const input of row.querySelectorAll('input')){input.name=input.name.replace(/lines\[\d+\]/,'lines['+next+']');input.value=input.name.endsWith('[quantity]')?'1':input.name.endsWith('[rate]')?'0.00':'';}next++;body.appendChild(row);estimate();});body.addEventListener('click',e=>{if(e.target.classList.contains('com-remove')&&body.rows.length>1){e.target.closest('tr').remove();estimate();}});form.addEventListener('input',estimate);form.addEventListener('change',estimate);estimate();})();
</script>
@endif
@if($invoice)
<div class="card com-card com-invoice-detail"><h2>Complaint invoice {{ $invoice->invoice_no }}</h2><p>Issued to: {{ $invoice->issued_to }} · Date: {{ \App\Support\Crm::date($invoice->invoice_date) }} · Complaint #{{ $invoice->complaint_id }} · {{ ucfirst($invoice->invoice_type) }}</p><p>Quotation: {{ $invoice->quotation_no??'—' }} · <span class="com-tag" data-state="{{ $invoice->status }}">{{ strtoupper($invoice->status) }}</span></p>
<div class="table-wrap"><table class="data-table"><thead><tr><th>Description</th><th>Unit</th><th>Quantity</th><th>Rate</th><th>Amount</th></tr></thead><tbody>
@foreach($lines as $line)
    <tr><td>{{ $line->description }}</td><td>{{ $line->unit }}</td><td>{{ $line->quantity }}</td><td>{{ $money($line->rate) }}</td><td>{{ $money($line->amount) }}</td></tr>
@endforeach
</tbody></table></div><p>Subtotal: {{ $money($invoice->subtotal) }}</p><p>Administration charge: {{ $money($invoice->admin_amount) }}</p><p>Discount: {{ $money($invoice->discount_amount) }}</p><h3>Total: {{ $money($invoice->total_amount) }}</h3><p>{{ $invoice->remarks }}</p>
<p>Receipt status: {{ $invoice->received?'Received (register only)':'Not received' }} · {{ \App\Support\Crm::date($invoice->received_on??'—') }}</p>
@if($invoice->status==='issued' && $can('receive'))
    <form method="post" action="{{ route('crm.complaints.invoice.receipt',$invoice->id) }}" class="com-grid com-no-print">@csrf
        <div><label>Receipt status<select name="received"><option value="1" @selected($invoice->received)>Received</option><option value="0" @selected(!$invoice->received)>Not received</option></select></label></div>
        <div><label>Received date<input name="received_on" type="date" value="{{ old('received_on',$invoice->received_on??$today) }}"></label></div>
        <div><label>Evidence / correction reason<input name="reason" required maxlength="2000"></label></div>
        <div><button class="btn">Update receipt status</button></div>
        <p class="com-wide com-muted">Status tracking only. Verify actual payment in Accounting; no ledger entry is created here.</p>
    </form>
@endif
@if($invoice->status==='void')
    <p>Void reason: {{ $invoice->void_reason }}</p>
@elseif($can('manage') && !$invoice->received)
    <form method="post" action="{{ route('crm.complaints.invoice.void',$invoice->id) }}" class="com-grid com-no-print" onsubmit="return confirm('Void this invoice?')">@csrf<div><label>Void reason<input name="reason" required maxlength="2000"></label></div><div><button class="btn">Void invoice</button></div></form>
@endif
<button class="btn com-no-print" type="button" onclick="window.print()">Print invoice / save PDF</button></div>
@endif
