@extends('crm.layout')
@section('title','Assets — '.$title)
@section('content')
@php
    $u=auth()->user();
    $canEdit=\App\Support\Assets::can($u,'edit');
    $canCreate=\App\Support\Assets::can($u,'create');
    $canExport=\App\Support\Assets::can($u,'export') && ($target!=='maintenance' || $u->canResource('asset_maintenance','export'));
    $canDelete=\App\Support\Assets::can($u,'delete');
    $url=fn($args=[])=>route('crm.assets.index',['page'=>$page,'tab'=>$tab]+$args);
    $statusChoices=match($target){'assets'=>['active','repair','retired','lost','disposed','issued','unissued'],'issuances'=>['issued','returned'],'disposals'=>['active','cancelled'],'registrations','insurance'=>['active','inactive','expired'],'maintenance'=>['scheduled','in_progress','done','cancelled'],default=>['active','inactive']};
    $isDateFilter=in_array($target,['assets','issuances','disposals','registrations','insurance','invoices','maintenance'],true);
    $isAssetFilter=in_array($target,['assets','issuances','disposals','registrations','insurance','invoices','lines','maintenance'],true);
@endphp
<style>
.as-tools{display:flex;flex-wrap:wrap;gap:8px;align-items:center}.as-panel{padding:18px;margin-bottom:16px}.as-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(185px,1fr));gap:14px;align-items:end}.as-field label{display:block;font-weight:600;margin-bottom:5px}.as-field input:not([type=checkbox]),.as-field select,.as-field textarea{width:100%;min-width:0}.as-field textarea{min-height:65px}.as-actions{display:flex;gap:6px;flex-wrap:wrap;align-items:center}.as-table td{max-width:320px;overflow-wrap:anywhere;white-space:normal}.as-table th{white-space:nowrap}.as-checks{display:flex;gap:8px 14px;flex-wrap:wrap}.as-state{padding:3px 7px;background:#efe3d2;border-radius:5px;display:inline-block;font-size:12px}.as-thumbnail{max-width:110px;max-height:90px;object-fit:contain;border:1px solid #ddd;border-radius:6px}.as-photo{display:flex;gap:10px;flex-wrap:wrap;align-items:center}.as-subtitle{margin:0 0 12px}.as-form-bottom{margin-top:14px}.as-stack{display:grid;gap:10px}.as-tabs{margin-bottom:18px}@media print{.as-no-print,.global-header,.department-panels,.pagination,.global-footer{display:none!important}.card{box-shadow:none!important}.table-wrap{overflow:visible!important}.data-table{font-size:9px!important}.data-table td,.data-table th{white-space:normal!important}body{background:white!important;color:black!important}}
</style>
<div class="page-header"><div><p class="eyebrow">ASSETS / REMS WORKSPACE</p><h1>{{ $title }}</h1><p class="subtext">{{ \App\Support\Assets::TABS[$page][$tab] }} — manage company assets and retain lifecycle history.</p></div><div class="as-tools as-no-print">
@if($canExport)
<a class="btn" href="{{ $url(array_merge(array_diff_key($filters,['edit'=>true]),['export'=>'csv'])) }}">Export CSV / Excel</a>
@endif
<button type="button" class="btn" onclick="window.print()">Print current page</button>
</div></div>
<div class="as-tools as-tabs as-no-print">
@foreach(\App\Support\Assets::TABS[$page] as $key=>$label)
    @if($key!=='maintenance' || $u->canResource('asset_maintenance','view'))
    <a class="btn {{ $key===$tab?'primary':'' }}" href="{{ route('crm.assets.index',['page'=>$page,'tab'=>$key]) }}">{{ $label }}</a>
    @endif
@endforeach
</div>
@if($report)
<section class="card as-panel as-no-print"><h2 class="as-subtitle">Shared report centre</h2><div class="as-tools">
@if(\App\Support\Assets::shared($u))
    @foreach(\App\Support\CallCenter::REPORTS as $key=>$label)
        @if(!in_array($key,['extensions','pbx'],true) || $u->canPermission('call_center.pbx_view'))
        <a class="btn" href="{{ route('crm.assets.call-reports',['report'=>$key]) }}">{{ $label }}</a>
        @endif
    @endforeach
@else
<p class="subtext">Shared Call Centre reports require Call Centre inquiry and reporting permissions.</p>
@endif
@if(\App\Support\Marketing::can($u,'reports'))
<a class="btn" href="{{ route('crm.marketing.index','reports') }}">Marketing reports</a>
@endif
</div></section>
@endif
@if(!$report && ($edit ? $canEdit : $canCreate))
<section class="card as-panel as-no-print"><h2 class="as-subtitle">{{ $edit?'Edit record #'.$edit->id:'Add '.\App\Support\Assets::TABS[$page][$tab] }}</h2>
@if($tab==='assets')
<p class="subtext">Create Asset Master, Brands and Basic Details first. Existing assets may retain an unclassified record. Use Issuance and Disposal to change custody or disposal status. Save before uploading a picture.</p>
@elseif($tab==='issuances')
<p class="subtext">Choose an active employee and match the department and branch. Return existing custody before reissuing. Legacy issue dates may be unknown.</p>
@elseif($tab==='disposals')
<p class="subtext">Return assigned assets before disposal. Cancel a disposal to restore its previous status. No accounting journal is posted automatically.</p>
@elseif(in_array($tab,['registrations','insurance'],true))
<p class="subtext">Deactivate the previous active record before renewal. Expired and inactive records remain available in reports.</p>
@elseif($tab==='lines')
<p class="subtext">Line amount is calculated from quantity × unit price. Invoice header amount is recorded independently.</p>
@endif
@if($edit && (($tab==='assets' && $edit->status==='disposed') || (in_array($tab,['issuances','disposals','registrations','insurance'],true) && !in_array($edit->status,['issued','active'],true))))
<p class="subtext">This record is historical or disposed and cannot be edited here.</p><a class="btn" href="{{ $url() }}">Back</a>
@else
<form method="post" action="{{ $edit?route('crm.assets.update',[$page,$tab,$edit->id]):route('crm.assets.store',[$page,$tab]) }}">
@csrf
@if($edit)
@method('PUT')
@endif
<div class="as-grid">
@if(in_array($tab,['registrations','insurance'],true))
<div class="form-field as-field"><label for="as-issue-group">Select asset group</label><select id="as-issue-group"><option value="">All groups</option>
@foreach($groups as $group)
<option value="{{ $group->id }}">{{ $group->name }}</option>
@endforeach
</select></div>
@endif
@foreach($fields as $field=>$spec)
    @php
        [$label,$type,$required]=$spec;
        $default=match($field){'active'=>1,'depreciated','consumable'=>0,'status'=>'active','category'=>'other','value'=>0,'quantity'=>1,default=>''};
        if(in_array($field,['asset_id','invoice_id'],true) && !$edit)$default=$field==='asset_id'?($filters['asset_id']??''):($filters['invoice_id']??'');
        $value=old($field,$edit ? ($edit->$field??'') : $default);
    @endphp
    @if($field==='property_id' && !$u->canResource('properties','view'))
        @continue
    @endif
    <div class="form-field as-field">
        <label for="as-{{ $field }}">{{ $label }}{{ ($required || ($field==='detail_id' && !$edit))?' *':'' }}</label>
        @if($type==='checkbox')
            <input type="hidden" name="{{ $field }}" value="0">
            <input type="checkbox" id="as-{{ $field }}" name="{{ $field }}" value="1" @checked($value)>
        @elseif($type==='relation')
            <select name="{{ $field }}" id="as-{{ $field }}" @required($required || ($field==='detail_id' && !$edit))>
                <option value="">Select</option>
                @foreach($refs[$field]??[] as $option)
                    <option value="{{ $option->id }}" data-department="{{ $option->department??'' }}" data-branch="{{ $option->company_branch??'' }}" data-group="{{ $option->group_id??'' }}" @selected((string)$value===(string)$option->id)>{{ $option->label }}</option>
                @endforeach
            </select>
        @elseif($type==='select')
            <select name="{{ $field }}" id="as-{{ $field }}" @required($required)>
                @foreach($spec[3] as $option)
                    <option value="{{ $option }}" @selected((string)$value===(string)$option)>{{ ucfirst(str_replace('_',' ',$option)) }}</option>
                @endforeach
            </select>
        @elseif($type==='textarea')
            <textarea name="{{ $field }}" id="as-{{ $field }}" maxlength="5000" @required($required)>{{ $value }}</textarea>
        @else
            <input type="{{ match($type){'date'=>'date','integer','money'=>'number',default=>'text'} }}" name="{{ $field }}" id="as-{{ $field }}" value="{{ $value }}" @if($type==='money') step="0.01" min="0" @elseif($type==='integer') step="1" min="{{ $field==='quantity'?1:0 }}" max="1000000" @else maxlength="150" @endif @required($required)>
        @endif
        @error($field)
            <small class="text-danger">{{ $message }}</small>
        @enderror
    </div>
@endforeach
</div><div class="as-actions as-form-bottom"><button class="btn primary" type="submit">Save</button><a class="btn" href="{{ $url() }}">Cancel</a></div>
</form>
@endif
@if($tab==='assets' && $edit)
<div class="as-form-bottom as-photo">
@if($edit->photo_path)
<a href="{{ route('crm.assets.photo',$edit->id) }}"><img class="as-thumbnail" src="{{ route('crm.assets.photo',$edit->id) }}" alt="Current asset picture"></a>
@endif
<form method="post" action="{{ route('crm.assets.photo',$edit->id) }}" enctype="multipart/form-data" class="as-tools">
@csrf
<label for="as-photo">Asset picture (JPG, PNG, WebP; max 5 MB)</label><input id="as-photo" name="photo" type="file" accept="image/jpeg,image/png,image/webp" required><button type="submit" class="btn">Upload / replace</button>
</form></div>
@endif
</section>
@endif
<section class="card as-panel as-no-print"><form method="get" action="{{ route('crm.assets.index',$page) }}"><input type="hidden" name="tab" value="{{ $tab }}"><div class="as-grid">
<div class="form-field as-field"><label for="as-q">Search</label><input id="as-q" name="q" value="{{ $filters['q']??'' }}" maxlength="100"></div>
@if($isAssetFilter)
<div class="form-field as-field"><label for="as-filter-asset">Asset</label><select id="as-filter-asset" name="asset_id"><option value="">All assets</option>
@foreach($assetOptions as $asset)
<option value="{{ $asset->id }}" @selected((string)($filters['asset_id']??'')===(string)$asset->id)>{{ $asset->asset_code }} — {{ $asset->name }}</option>
@endforeach
</select></div>
@endif
@if($isAssetFilter)
<div class="form-field as-field"><label>Asset group<select name="group_id"><option value="">All groups</option>
@foreach($groups as $group)
<option value="{{ $group->id }}" @selected((string)($filters['group_id']??'')===(string)$group->id)>{{ $group->name }}</option>
@endforeach
</select></label></div>
<div class="form-field as-field"><label>Branch<input name="branch" value="{{ $filters['branch']??'' }}" maxlength="150"></label></div>
@endif
@if($target==='assets')
<div class="form-field as-field"><label>Category<select name="category"><option value="">All categories</option>
@foreach(\App\Support\Assets::CATEGORIES as $category)
<option value="{{ $category }}" @selected(($filters['category']??'')===$category)>{{ ucfirst($category) }}</option>
@endforeach
</select></label></div>
@endif
@if($target==='lines')
<div class="form-field as-field"><label>Invoice<select name="invoice_id"><option value="">All invoices</option>
@foreach($invoiceOptions as $invoice)
<option value="{{ $invoice->id }}" @selected((string)($filters['invoice_id']??'')===(string)$invoice->id)>{{ $invoice->invoice_no }} / Asset #{{ $invoice->asset_id }}</option>
@endforeach
</select></label></div>
@endif
@if(in_array($target,['assets','issuances'],true))
<div class="form-field as-field"><label>Department<input name="department" value="{{ $filters['department']??'' }}" list="as-departments"></label><datalist id="as-departments">
@foreach($employees->pluck('department')->filter()->unique()->sort() as $department)
<option value="{{ $department }}"></option>
@endforeach
</datalist></div>
<div class="form-field as-field"><label>Employee<select name="employee_id"><option value="">All employees</option>
@foreach($employees as $employee)
<option value="{{ $employee->id }}" @selected((string)($filters['employee_id']??'')===(string)$employee->id)>{{ $employee->employee_code }} — {{ $employee->name }}</option>
@endforeach
</select></label></div>
@endif
<div class="form-field as-field"><label>Status<select name="state"><option value="">All statuses</option>
@foreach($statusChoices as $state)
<option value="{{ $state }}" @selected(($filters['state']??'')===$state)>{{ ucfirst($state) }}</option>
@endforeach
</select></label></div>
@if($isDateFilter)
<div class="form-field as-field"><label>{{ in_array($target,['registrations','insurance'],true)?'Expiry from':'Date from' }}<input type="date" name="from" value="{{ $filters['from']??'' }}"></label></div><div class="form-field as-field"><label>{{ in_array($target,['registrations','insurance'],true)?'Expiry to':'Date to' }}<input type="date" name="to" value="{{ $filters['to']??'' }}"></label></div>
@endif
</div>
@if($report)
<details class="as-form-bottom"><summary>Select report columns</summary><div class="as-checks">
@foreach($allColumns as $key=>$label)
<label><input type="checkbox" name="columns[]" value="{{ $key }}" @checked(in_array($key,$filters['columns']??array_keys($allColumns),true))> {{ $label }}</label>
@endforeach
</div></details>
@endif
<div class="as-actions as-form-bottom"><button class="btn primary">Filter</button><a class="btn" href="{{ $url() }}">Reset</a></div></form></section>
<section class="card as-panel"><h2 class="as-subtitle">{{ \App\Support\Assets::TABS[$page][$tab] }} <small>({{ $rows->total() }})</small></h2>
<div class="table-wrap"><table class="data-table as-table"><thead><tr>
@foreach($columns as $label)
<th>{{ $label }}</th>
@endforeach
<th class="as-no-print">Actions</th></tr></thead><tbody>
@forelse($rows as $row)
<tr>
@foreach($columns as $key=>$label)
<td>
@if(in_array($key,['active','depreciated','consumable','legacy'],true))
{{ ($row->$key??false)?'Yes':'No' }}
@elseif($key==='status')
<span class="as-state">{{ ucfirst($row->$key??'Unknown') }}{{ in_array($target,['registrations','insurance'],true) && $row->status==='active' && $row->expiry_date<now()->toDateString()?' / Expired':'' }}</span>
@else
{{ \App\Support\Crm::reportValue($key, $row->$key??'—') }}
@endif
</td>
@endforeach
<td class="as-no-print"><div class="as-actions">
@if($target==='assets')
    @if($row->photo_path??null)
    <a href="{{ route('crm.assets.photo',$row->id) }}"><img class="as-thumbnail" src="{{ route('crm.assets.photo',$row->id) }}" alt="Asset picture" loading="lazy"></a>
    @endif
    <a class="btn tiny" href="{{ route('crm.assets.index',['page'=>'reports','tab'=>'asset-details','asset_id'=>$row->id]) }}">Details</a>
    <a class="btn tiny" href="{{ route('crm.assets.index',['page'=>'issuance','asset_id'=>$row->id]) }}">Custody</a>
    <a class="btn tiny" href="{{ route('crm.assets.index',['page'=>'disposal','asset_id'=>$row->id]) }}">Disposal</a>
    <a class="btn tiny" href="{{ route('crm.assets.index',['page'=>'registration','asset_id'=>$row->id]) }}">Registration</a>
    <a class="btn tiny" href="{{ route('crm.assets.index',['page'=>'registration','tab'=>'insurance','asset_id'=>$row->id]) }}">Insurance</a>
    <a class="btn tiny" href="{{ route('crm.assets.index',['page'=>'management','tab'=>'invoices','asset_id'=>$row->id]) }}">Invoices</a>
@endif
@if($target==='invoices')
<a class="btn tiny" href="{{ route('crm.assets.index',['page'=>$report?'reports':'management','tab'=>'lines','invoice_id'=>$row->id]) }}">Cost details</a>
@endif
@if(!$report && $canEdit)
    @if(!in_array($target,['issuances','disposals','registrations','insurance'],true) || in_array($row->status??'', ['issued','active'],true))
        @if($target!=='assets' || $row->status!=='disposed')
        <a class="btn tiny" href="{{ $url(['edit'=>$row->id]) }}">Edit</a>
        @endif
    @endif
    @if($target==='issuances' && $row->status==='issued')
    <form method="post" action="{{ route('crm.assets.transition',[$page,$tab,$row->id]) }}" class="as-stack">
    @csrf
    <input type="hidden" name="action" value="return"><label>Return date<input type="date" name="returned_on" value="{{ now()->toDateString() }}" required></label><button type="submit" class="btn tiny">Return asset</button></form>
    @elseif($target==='disposals' && $row->status==='active')
    <form method="post" action="{{ route('crm.assets.transition',[$page,$tab,$row->id]) }}">
    @csrf
    <input type="hidden" name="action" value="cancel"><button class="btn tiny" type="submit">Cancel disposal</button></form>
    @elseif(in_array($target,['registrations','insurance'],true) && $row->status==='active')
    <form method="post" action="{{ route('crm.assets.transition',[$page,$tab,$row->id]) }}">
    @csrf
    <input type="hidden" name="action" value="deactivate"><button class="btn tiny" type="submit">Deactivate</button></form>
    @elseif($target==='assets' && $canDelete && !$row->assigned_employee_id && $row->status!=='disposed')
    <form method="post" action="{{ route('crm.assets.transition',[$page,$tab,$row->id]) }}" onsubmit="return confirm('Archive this asset? History-bearing assets must be retired instead.')">
    @csrf
    <input type="hidden" name="action" value="archive"><button type="submit" class="btn tiny">Archive</button></form>
    @endif
@endif
</div></td></tr>
@empty
<tr><td colspan="{{ count($columns)+1 }}">No records found.</td></tr>
@endforelse
</tbody></table></div>{{ $rows->links() }}</section>
@if(in_array($tab,['registrations','insurance'],true))
<script>document.addEventListener('DOMContentLoaded',()=>{const g=document.getElementById('as-issue-group'),a=document.getElementById('as-asset_id');if(!g||!a)return;g.addEventListener('change',()=>{for(const o of a.options){o.hidden=!!(o.value&&g.value&&o.dataset.group!==g.value);o.disabled=o.hidden;}if(a.selectedOptions[0]?.disabled)a.value='';});});</script>
@endif
@if($tab==='issuances')
<script>document.addEventListener('DOMContentLoaded',()=>{const e=document.getElementById('as-employee_id');if(!e)return;e.addEventListener('change',()=>{const o=e.selectedOptions[0];if(!o)return;const d=document.getElementById('as-department'),b=document.getElementById('as-branch');if(d)d.value=o.dataset.department||'';if(b&&o.dataset.branch)b.value=o.dataset.branch;});});</script>
@endif
@endsection
