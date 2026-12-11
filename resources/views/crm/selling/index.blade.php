@extends('crm.layout')
@section('title',$title)
@section('content')
@include('crm.marketing.style')
@php
    $u=auth()->user();
    $canEdit=\App\Support\Selling::can($u,$page,'edit')&&!$shared;
    $canSelect=!$shared&&($canEdit||\App\Support\Selling::can($u,$page,'export'));
    $canCreate=\App\Support\Selling::can($u,$page,'create')&&($page==='clients'||\App\Support\Selling::can($u,'clients'));
    $canAttach=$canCreate&&$u->canResource($page==='clients'?'contacts':'properties','view')&&$u->canResource($page==='clients'?'contacts':'properties','edit');
@endphp
<div class="page-header"><div><p class="eyebrow">SELLING / REMS WORKSPACE</p><h1>{{ $title }}</h1><p class="subtext">{{ $shared?'Available properties explicitly shared with Selling consultants.':(\App\Support\Selling::manager($u)?'All assigned Selling records (management access).':'Records assigned to your consultant account.') }}</p></div><div class="mk-actions">
@if($canCreate)
<a class="btn primary" href="{{ route('crm.selling.create',$page) }}">{{ $page==='clients'?'Add client':'Add property' }}</a>
@endif
@if(\App\Support\Selling::can($u,$page,'export'))
<a class="btn" href="{{ route('crm.selling.index',['page'=>$page]+array_merge($filters,['export'=>'csv'])) }}">Export CSV / Excel</a>
@endif
<button type="button" class="btn" onclick="window.print()">Print</button></div></div>
@if($page==='properties')
<div class="mk-actions mk-no-print"><a class="btn {{ !$shared?'primary':'' }}" href="{{ route('crm.selling.index',['page'=>'properties','scope'=>'mine']) }}">My Properties</a><a class="btn {{ $shared?'primary':'' }}" href="{{ route('crm.selling.index',['page'=>'properties','scope'=>'shared']) }}">Shared Property Listing</a></div>
@endif
<section class="card mk-panel mk-no-print"><form method="get" action="{{ route('crm.selling.index',$page) }}" class="mk-grid">
<input type="hidden" name="scope" value="{{ $shared?'shared':'mine' }}">
@if(!$shared && $page==='properties' && !empty($filters['client']))
<input type="hidden" name="client" value="{{ $filters['client'] }}">
@endif
<div class="form-field"><label>Search</label><input name="q" value="{{ $filters['q']??'' }}" placeholder="Name, reference, phone or location"></div>
@if($page==='clients')
<div class="form-field"><label>Client ID</label><input type="number" min="1" name="client_id" value="{{ $filters['client_id']??'' }}"></div>
@elseif(!$shared)
<div class="form-field"><label>Include child properties</label><input type="checkbox" name="include_children" value="1" @checked(!empty($filters['include_children']))></div>
@endif
<div class="form-field"><label>Type</label><select name="{{ $page==='clients'?'kind':'property_type' }}"><option value="">All types</option>
@foreach($page==='clients'?\App\Support\Selling::TYPES:\App\Support\Selling::PROPERTY_TYPES as $type)
<option value="{{ $type }}" @selected(($filters[$page==='clients'?'kind':'property_type']??'')===$type)>{{ ucfirst(str_replace('_',' ',$type)) }}</option>
@endforeach
</select></div>
<div class="form-field"><label>Status</label><select name="state"><option value="">All</option>
@foreach($page==='clients'?['active','inactive']:['available','unavailable'] as $state)
<option @selected(($filters['state']??'')===$state)>{{ $state }}</option>
@endforeach
</select></div>
@if($page==='properties')
<div class="form-field"><label>Minimum price</label><input type="number" min="0" step="0.01" name="min_price" value="{{ $filters['min_price']??'' }}"></div><div class="form-field"><label>Maximum price</label><input type="number" min="0" step="0.01" name="max_price" value="{{ $filters['max_price']??'' }}"></div>
@endif
<div class="form-field"><label>Submitted from</label><input type="date" name="from" value="{{ $filters['from']??'' }}"></div><div class="form-field"><label>Submitted to</label><input type="date" name="to" value="{{ $filters['to']??'' }}"></div>
<div class="mk-actions"><button class="btn primary">Apply filters</button><a class="btn" href="{{ route('crm.selling.index',['page'=>$page,'scope'=>$shared?'shared':'mine']) }}">Reset</a></div></form></section>
@if($canAttach&&!$shared)
<section class="card mk-panel mk-no-print"><h3>Add existing CRM record</h3><p class="subtext">Use the ID from the existing CRM record. This links it to Selling without creating another record. A property requires its owner to be in Selling first.</p><form method="post" action="{{ route('crm.selling.attach',$page) }}" class="mk-actions">
@csrf
<input name="existing_id" type="number" min="1" required placeholder="Existing record ID">
@if($page==='clients' && ($consultants??collect())->isNotEmpty())
<select name="consultant_id"><option value="">Assign to my account</option>
@foreach($consultants as $consultant)
<option value="{{ $consultant->id }}">{{ $consultant->name }}</option>
@endforeach
</select>
@endif
<button class="btn">Add to Selling</button></form></section>
@endif
<section class="card mk-panel"><p class="subtext">{{ $rows->total() }} records</p>
@if($canSelect)
<form method="post" action="{{ route('crm.selling.batch',$page) }}" id="selling-batch">
@csrf
<div class="mk-actions mk-no-print"><select name="operation" required><option value="">Selected records: choose action</option>
@if($canEdit)
<option value="enable">{{ $page==='clients'?'Enable':'Make available' }}</option><option value="disable">{{ $page==='clients'?'Disable':'Make unavailable' }}</option>
@if(\App\Support\Selling::can($u,$page,'delete'))
<option value="archive">Archive from Selling</option>
@endif
@endif
@if(\App\Support\Selling::can($u,$page,'export'))
<option value="export">Export selected CSV</option>
@endif
</select><button class="btn">Apply</button></div></form>
@endif
<div class="table-wrap"><table class="data-table"><thead><tr>
@if($canSelect)
<th class="mk-no-print">Select</th>
@endif
@foreach($columns as $label)
<th>{{ $label }}</th>
@endforeach
<th class="mk-no-print">Actions</th></tr></thead><tbody>
@forelse($rows as $row)
<tr>
@if($canSelect)
<td class="mk-no-print"><input type="checkbox" name="ids[]" value="{{ $row->id }}" form="selling-batch" aria-label="Select record {{ $row->id }}"></td>
@endif
@foreach($columns as $key=>$label)
<td>
@if(in_array($key,['name','title'],true))
<a href="{{ route('crm.selling.show',[$page,$row->id]) }}">{{ $row->$key }}</a>
@elseif($key==='selling_active')
{{ $row->$key?'Yes':'No' }}
@else
{{ \App\Support\Crm::reportValue($key, $row->$key??'—') }}
@endif
</td>
@endforeach
<td class="mk-no-print"><a class="btn tiny" href="{{ route('crm.selling.show',[$page,$row->id]) }}">View / Print</a>
@if($canEdit && ($page==='clients'||\App\Support\Selling::can($u,'clients')))
<a class="btn tiny" href="{{ route('crm.selling.edit',[$page,$row->id]) }}">Edit</a>
@endif
</td></tr>
@empty
<tr><td colspan="{{ count($columns)+($canSelect?2:1) }}">No records found.</td></tr>
@endforelse
</tbody></table></div>{{ $rows->links() }}</section>
@endsection
