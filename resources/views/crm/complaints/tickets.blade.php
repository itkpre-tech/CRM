@if($can($edit?'edit':'create') && (!$edit || !in_array($edit->status,['closed','resolved'],true)))
<div class="card com-card com-no-print"><h2>{{ $edit?'Edit complaint '.$edit->ticket_no:'Register complaint' }}</h2><p class="com-muted">Select a property and optional unit. Leave unit blank for a common-area complaint. A selected active lease supplies its tenant automatically.</p>
<form method="post" action="{{ $edit?route('crm.complaints.ticket.update',$edit->id):route('crm.complaints.ticket.store') }}" class="com-grid">
    @csrf
    @if($edit)
        @method('PUT')
    @endif
    <div><label>Property<select name="property_id" id="com-property" required><option value="">Select property</option>
    @foreach($properties as $prop)
        <option value="{{ $prop->id }}" @selected((string)$value('property_id',$edit?->unit_id?$units->firstWhere('id',$edit->unit_id)?->property_id:'')===(string)$prop->id)>{{ $prop->title }}</option>
    @endforeach
    </select></label></div>
    <div><label>Unit / common area<select name="unit_id" id="com-unit"><option value="">Common area / property</option>
    @foreach($units as $unit)
        <option data-property="{{ $unit->property_id }}" value="{{ $unit->id }}" @selected((string)$value('unit_id')===(string)$unit->id)>{{ $unit->unit_number }} — {{ $properties->firstWhere('id',$unit->property_id)?->title??'Property' }}</option>
    @endforeach
    </select></label></div>
    <div><label>Active lease<select name="lease_id" id="com-lease"><option value="">No lease selected</option>
    @foreach($leases as $lease)
        <option data-unit="{{ $lease->unit_id }}" data-contact="{{ $lease->tenant_contact_id }}" value="{{ $lease->id }}" @selected((string)$value('lease_id')===(string)$lease->id)>{{ $lease->contract_no }} ({{ \App\Support\Crm::date($lease->start_date) }} – {{ \App\Support\Crm::date($lease->end_date) }})</option>
    @endforeach
    </select></label></div>
    <div><label>Tenant / reporting contact<select name="contact_id" id="com-contact"><option value="">Not specified</option>
    @foreach($contacts as $contact)
        <option value="{{ $contact->id }}" @selected((string)$value('contact_id')===(string)$contact->id)>{{ $contact->name }}</option>
    @endforeach
    </select></label></div>
    <div><label>Complaint date<input name="opened_at" type="date" value="{{ old('opened_at',substr((string)($edit?->opened_at??$today),0,10)) }}" required></label></div>
    <div><label>Complaint type<input name="complaint_type" list="com-types" value="{{ $value('complaint_type') }}" maxlength="150" required></label><datalist id="com-types">
    @foreach($types as $type)
        <option value="{{ $type }}"></option>
    @endforeach
    </datalist></div>
    <div><label>Priority<select name="priority">
    @foreach(['low','normal','high','urgent'] as $priority)
        <option value="{{ $priority }}" @selected($value('priority','normal')===$priority)>{{ ucfirst($priority) }}</option>
    @endforeach
    </select></label></div>
    <div><label>Annual maintenance contract<select name="amc"><option value="0" @selected(!(bool)$value('amc',false))>No</option><option value="1" @selected((bool)$value('amc',false))>Yes</option></select></label></div>
    <div class="com-wide"><label>Subject<input name="subject" value="{{ $value('subject') }}" required maxlength="255"></label></div>
    <div class="com-wide"><label>Complaint description<textarea name="details" rows="4" required>{{ $value('details') }}</textarea></label></div>
    <div class="com-wide"><label>Assigned employees (select multiple)<select name="employees[]" multiple size="5">
    @foreach($employees as $person)
        <option value="{{ $person->id }}" @selected(in_array((string)$person->id,array_map('strval',array_filter((array)old('employees',$assigned),'is_scalar')),true))>{{ $person->name }} — {{ $person->department }}</option>
    @endforeach
    </select></label></div>
    <div class="com-actions"><button class="btn primary">Save complaint</button><a class="btn" href="{{ $url() }}">Cancel</a></div>
</form></div>
<script>
(function(){const p=document.getElementById('com-property'),u=document.getElementById('com-unit'),l=document.getElementById('com-lease'),c=document.getElementById('com-contact');if(!p||!u||!l||!c)return;function sync(select,key,value){for(const opt of select.options){opt.hidden=!!opt.value&&opt.dataset[key]!==value;opt.disabled=opt.hidden;}if(select.selectedOptions[0]?.disabled)select.value='';}function leases(){sync(l,'unit',u.value);}function units(){sync(u,'property',p.value);leases();}p.addEventListener('change',units);u.addEventListener('change',leases);l.addEventListener('change',()=>{const contact=l.selectedOptions[0]?.dataset.contact;if(contact)c.value=contact;});units();})();
</script>
@endif
@if($edit)
<div class="card com-card"><h2>{{ $edit->ticket_no }} — {{ $edit->subject }}</h2><p>{{ $edit->details }}</p><p><span class="com-tag" data-state="{{ $edit->status }}">{{ $edit->status }}</span> · {{ \App\Support\Crm::date($edit->opened_at) }} · {{ $edit->complaint_type??'Unspecified type' }}</p>
    @if($edit->closure_details)
        <h3>Completion details</h3><p>{{ $edit->closure_details }} · {{ \App\Support\Crm::date($edit->resolved_at) }}</p><p>Job: {{ $edit->job_no??'—' }} · LPO: {{ $edit->lpo_no??'—' }} · Bill: {{ $edit->bill_no??'—' }} · Cost: {{ $money($edit->maintenance_amount) }} · Paid by: {{ $edit->paid_by??'—' }}</p>
    @endif
    <div class="com-actions com-no-print">
    @if($user->canResource('work_orders','view'))
        <a class="btn" href="{{ route('crm.resource.index','work_orders') }}">Work orders</a>
    @endif
    @if($user->canResource('work_orders','create') && !in_array($edit->status,['resolved','closed'],true))
        <a class="btn" href="{{ route('crm.resource.create',['resource'=>'work_orders','prefill_field'=>'complaint_id','prefill_id'=>$edit->id]) }}">Create work order</a>
    @endif
    @if(\App\Support\Complaints::can($user,'invoice') && $edit->status==='closed')
        <a class="btn" href="{{ route('crm.complaints.index',['page'=>'invoice','ticket'=>$edit->id]) }}">Complaint invoice</a>
    @endif
    @if($can('delete'))
        <form method="post" action="{{ route('crm.complaints.ticket.archive',$edit->id) }}" onsubmit="return confirm('Archive this complaint?')">@csrf @method('DELETE')<button class="btn">Archive</button></form>
    @endif
    </div>
</div>
@if($can('edit'))
<div class="card com-card com-no-print"><h2>Follow-up & completion</h2>
<form method="post" action="{{ route('crm.complaints.ticket.transition',$edit->id) }}" class="com-grid">@csrf
    <div><label>Action<select name="action"><option value="note">Record follow-up</option><option value="crm_review">Record CRM customer feedback</option>
    @if(in_array($edit->status,['open','assigned'],true))
        <option value="start">Start work</option>
    @endif
    @if($edit->status!=='closed')
        <option value="close">Close complaint</option>
    @endif
    @if(in_array($edit->status,['closed','resolved'],true))
        <option value="reopen">Reopen complaint</option>
    @endif
    </select></label></div>
    <div><label>Completion date<input type="date" name="completion_date" value="{{ old('completion_date',$today) }}"></label></div>
    @foreach(['job_no'=>'Job number','lpo_no'=>'LPO number','bill_no'=>'Bill number','paid_by'=>'Paid by'] as $key=>$label)
        <div><label>{{ $label }}<input name="{{ $key }}" value="{{ old($key,$edit->$key) }}" maxlength="100"></label></div>
    @endforeach
    <div><label>Maintenance cost (AED)<input name="maintenance_amount" type="number" min="0" step="0.01" value="{{ old('maintenance_amount',$edit->maintenance_amount) }}"></label></div>
    <div class="com-wide"><label>Follow-up / closure / reopening remarks<textarea name="notes" rows="4" required>{{ old('notes') }}</textarea></label></div>
    <div><button class="btn primary">Save follow-up / status</button></div>
</form></div>
@endif
<div class="card com-card"><h2>Before and after pictures</h2>
    @if($can('edit'))
        <form class="com-grid com-no-print" method="post" action="{{ route('crm.complaints.ticket.photo',$edit->id) }}" enctype="multipart/form-data">@csrf<div><label>Stage<select name="stage"><option value="before">Before</option><option value="after">After</option></select></label></div><div><label>Picture<input type="file" name="photo" accept="image/jpeg,image/png,image/webp" required></label></div><div><button class="btn primary">Upload picture</button></div></form>
    @endif
    @forelse($photos as $photo)
        <p>{{ ucfirst($photo->stage) }} · <a href="{{ route('crm.complaints.photo',$photo->id) }}">{{ $photo->original_name }}</a> · {{ \App\Support\Crm::date($photo->created_at) }}</p>
    @empty
        <p>No pictures uploaded.</p>
    @endforelse
</div>
<div class="card com-card"><h2>Complaint activity history</h2>
    @forelse($events as $event)
        <div class="com-history"><strong>{{ str_replace('_',' ',$event->action) }}</strong> · {{ \App\Support\Crm::date($event->created_at) }} · User #{{ $event->user_id??'—' }}<p>{{ $event->notes }}</p></div>
    @empty
        <p>No new workflow activities recorded.</p>
    @endforelse
</div>
@endif
