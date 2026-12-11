@if(in_array($page,['add-project','new-project','create-project'],true) && $can($edit?'edit':'create'))
<div class="card com-card com-no-print"><h2>{{ $edit?'Edit maintenance project':'Create maintenance project' }}</h2><p class="com-muted">All three legacy entry points use the same maintenance project register shared with Medco.</p>
<form method="post" action="{{ $edit?route('crm.complaints.project.update',$edit->id):route('crm.complaints.project.store') }}" class="com-grid">
    @csrf
    @if($edit)
        @method('PUT')
    @endif
    @foreach(['project_code'=>'Project number','quotation_no'=>'Quotation number','name'=>'Project name','project_site'=>'Project site','project_location'=>'Location','clients_name'=>'Client name'] as $key=>$label)
        <div><label>{{ $label }}<input name="{{ $key }}" value="{{ $value($key) }}" @required(in_array($key,['project_code','name','clients_name'],true)) maxlength="{{ in_array($key,['project_code','quotation_no'])?100:255 }}"></label></div>
    @endforeach
    <div><label>Estimated starting date<input type="date" name="est_starting_date" value="{{ $value('est_starting_date',$edit?->start_date??$today) }}" required></label></div>
    <div><label>Estimated completion date<input type="date" name="due_date" value="{{ $value('due_date',$today) }}" required></label></div>
    @if($properties->isNotEmpty())
        <div><label>Linked CRM property<select name="property_id"><option value="">None</option>
        @foreach($properties as $prop)
            <option value="{{ $prop->id }}" @selected((string)$value('property_id')===(string)$prop->id)>{{ $prop->title }}</option>
        @endforeach
        </select></label></div>
    @endif
    <div><label>Status<select name="status">
    @foreach($statusOptions as $state)
        <option value="{{ $state }}" @selected($value('status','planning')===$state)>{{ str_replace('_',' ',$state) }}</option>
    @endforeach
    </select></label></div>
    <div class="com-wide"><label>Project details<textarea name="project_details" rows="4">{{ $value('project_details') }}</textarea></label></div>
    <div class="com-actions"><button class="btn primary">Save project</button><a class="btn" href="{{ route('crm.complaints.index','projects') }}">Cancel</a></div>
</form></div>
@elseif($page==='projects' && $can('create'))
<div class="com-actions com-no-print"><a class="btn primary" href="{{ route('crm.complaints.index','new-project') }}">New maintenance project</a></div>
@endif
@if($project)
<div class="card com-card"><h2>{{ $project->project_code }} — {{ $project->name }}</h2><p>{{ $project->project_details??$project->description }}</p><p>{{ $project->clients_name }} · {{ $project->project_site }} · {{ $project->project_location }} · {{ $project->status }}</p>
    @if($user->canPermission('accounting.medco_overhead_view'))
        <div class="com-actions com-no-print"><a class="btn primary" href="{{ route('crm.accounts.medco-overhead',['project_id'=>$project->id]) }}">Manage project labour and materials</a></div>
        <h3>Project labour</h3><div class="table-wrap"><table class="data-table"><thead><tr><th>Date</th><th>Staff ID</th><th>Designation</th><th>Hours</th><th>Labour cost</th></tr></thead><tbody>
        @forelse($labor as $entry)
            <tr><td>{{ \App\Support\Crm::date($entry->AttendanceDate) }}</td><td>{{ $entry->StaffID }}</td><td>{{ $entry->Designation }}</td><td>{{ $entry->HrsWork }}</td><td>{{ $money($entry->LaborCost) }}</td></tr>
        @empty
            <tr><td colspan="5">No labour records.</td></tr>
        @endforelse
        </tbody></table></div><h3 class="com-section">Materials</h3><div class="table-wrap"><table class="data-table"><thead><tr><th>Date</th><th>Item</th><th>Quantity</th><th>Unit price</th><th>Total</th></tr></thead><tbody>
        @forelse($parts as $part)
            <tr><td>{{ \App\Support\Crm::date($part->DateInserted) }}</td><td>{{ $part->Item }}</td><td>{{ $part->quantity }}</td><td>{{ $money($part->unitprice) }}</td><td>{{ $money($part->totalprice) }}</td></tr>
        @empty
            <tr><td colspan="5">No material records.</td></tr>
        @endforelse
        </tbody></table></div><p><strong>Total recorded costs: {{ $money($labor->sum('LaborCost')+$parts->sum('totalprice')) }}</strong></p>
    @else
        <p class="com-muted">Project cost information requires the Medco overhead viewing permission.</p>
    @endif
</div>
@endif
