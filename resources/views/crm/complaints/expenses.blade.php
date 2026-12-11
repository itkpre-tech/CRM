@if($can($edit?'edit':'create') && (!$edit || in_array($edit->status,['pending',null],true)))
<div class="card com-card com-no-print"><h2>{{ $edit?'Edit maintenance expense':'Register maintenance expense' }}</h2><p class="com-muted">Expenses are stored in the existing Accounting expense register as pending. Approval and payment remain Accounting operations.</p>
<form method="post" action="{{ $edit?route('crm.complaints.expense.update',$edit->id):route('crm.complaints.expense.store') }}" class="com-grid">@csrf
    @if($edit)
        @method('PUT')
    @endif
    <div><label>Reference<input name="reference" value="{{ $value('reference') }}" required maxlength="100"></label></div>
    <div><label>Property<select name="property_id" id="com-exp-property" required><option value="">Select property</option>
    @foreach($properties as $prop)
        <option value="{{ $prop->id }}" @selected((string)$value('property_id')===(string)$prop->id)>{{ $prop->title }}</option>
    @endforeach
    </select></label></div>
    <div><label>Unit / common area<select name="complaint_unit_id" id="com-exp-unit"><option value="">Common area / property</option>
    @foreach($units as $unit)
        <option data-property="{{ $unit->property_id }}" value="{{ $unit->id }}" @selected((string)$value('complaint_unit_id')===(string)$unit->id)>{{ $unit->unit_number }} — {{ $properties->firstWhere('id',$unit->property_id)?->title??'Property' }}</option>
    @endforeach
    </select></label></div>
    <div><label>Related complaint<select name="complaint_id"><option value="">No linked complaint</option>
    @foreach($tickets as $item)
        <option value="{{ $item->id }}" @selected((string)$value('complaint_id')===(string)$item->id)>{{ $item->ticket_no }} — {{ $item->subject }}</option>
    @endforeach
    </select></label></div>
    <div><label>Expense date<input type="date" name="expense_date" value="{{ $value('expense_date',$today) }}" required></label></div>
    <div><label>Expense name<input name="complaint_expense_name" value="{{ $value('complaint_expense_name') }}" maxlength="255" required></label></div>
    <div><label>Expense type<input name="complaint_expense_type" value="{{ $value('complaint_expense_type') }}" maxlength="100" required></label></div>
    <div><label>Amount (AED)<input type="number" name="amount" min="0.01" max="999999999.99" step="0.01" value="{{ $value('amount') }}" required></label></div>
    <div class="com-wide"><label>Description<textarea name="description" rows="4">{{ $value('description') }}</textarea></label></div>
    <div class="com-actions"><button class="btn primary">Save expense</button><a class="btn" href="{{ $url() }}">Cancel</a></div>
</form></div>
<script>(function(){const p=document.getElementById('com-exp-property'),u=document.getElementById('com-exp-unit');if(!p||!u)return;function sync(){for(const o of u.options){o.disabled=!!o.value&&o.dataset.property!==p.value;o.hidden=o.disabled;}if(u.selectedOptions[0]?.disabled)u.value='';}p.addEventListener('change',sync);sync();})();</script>
@endif
@if($edit)
<div class="card com-card"><h2>Expense {{ $edit->reference }}</h2><p>{{ $edit->complaint_expense_name??$edit->description }} · {{ \App\Support\Crm::date($edit->expense_date) }} · {{ $money($edit->amount) }} · {{ $edit->status }}</p><p>{{ $edit->description }}</p>
    @if($can('delete') && in_array($edit->status,['pending',null],true))
        <form method="post" action="{{ route('crm.complaints.expense.cancel',$edit->id) }}" onsubmit="return confirm('Cancel this pending expense?')">@csrf<button class="btn">Cancel expense</button></form>
    @endif
    <a class="btn com-no-print" href="{{ route('crm.resource.show',['expenses',$edit->id]) }}">View in Accounting</a>
</div>
@endif
