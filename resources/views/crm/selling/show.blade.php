@extends('crm.layout')
@section('title',$title)
@section('content')
@include('crm.marketing.style')
@php
    $u=auth()->user();
    $edit=!$shared&&\App\Support\Selling::can($u,$page,'edit');
    $addProperty=!$shared&&\App\Support\Selling::can($u,'properties','create')&&\App\Support\Selling::can($u,'clients');
    $kinds=$page==='clients'?['phone','address','contact_person']:['facing','specification','facility'];
@endphp
<div class="page-header"><div><p class="eyebrow">SELLING / {{ $shared?'SHARED PROPERTY':'RECORD DETAILS' }}</p><h1>{{ $title }}</h1></div><div class="mk-actions mk-no-print"><a class="btn" href="{{ route('crm.selling.index',['page'=>$page,'scope'=>$shared?'shared':'mine']) }}">Back to list</a>
@if($edit && ($page==='clients'||\App\Support\Selling::can($u,'clients')))
<a class="btn primary" href="{{ route('crm.selling.edit',[$page,$record->id]) }}">Edit</a>
@endif
<button type="button" class="btn" onclick="window.print()">Print</button></div></div>
<section class="card mk-panel"><div class="mk-grid">
@foreach($fields as $key=>$field)
@if($field[1]==='relation'&&!isset($refs[$key]))
@continue
@endif
<div><small>{{ $field[0] }}</small><p>
@if($field[1]==='checkbox')
{{ $record->$key?'Yes':'No' }}
@elseif($field[1]==='relation')
{{ $refs[$key]->firstWhere('id',$record->$key)?->label??'—' }}
@else
{{ \App\Support\Crm::reportValue($key, $record->$key??'—') }}
@endif
</p></div>
@endforeach
</div></section>
@if(!$shared)
<section class="card mk-panel"><h3>{{ $page==='clients'?'Additional phone numbers, addresses & contact persons':'Facing, specifications & facilities' }}</h3>
@forelse($details as $detail)
<div class="mk-panel"><strong>{{ ucfirst(str_replace('_',' ',$detail->kind)) }} — {{ $detail->label }}</strong><p>{{ $detail->value }}</p>
@if($edit)
<details class="mk-no-print"><summary>Edit detail</summary><form method="post" action="{{ route('crm.selling.detail.change',[$page,$record->id,$detail->id]) }}" class="mk-grid">
@csrf
@method('PUT')
<div class="form-field"><label>Type</label><select name="kind" required>
@foreach($kinds as $kind)
<option value="{{ $kind }}" @selected($detail->kind===$kind)>{{ ucfirst(str_replace('_',' ',$kind)) }}</option>
@endforeach
</select></div><div class="form-field"><label>Label</label><input name="label" required maxlength="190" value="{{ $detail->label }}"></div><div class="form-field"><label>Value</label><textarea name="value" required maxlength="5000">{{ $detail->value }}</textarea></div><button class="btn">Save detail</button></form></details>
<form method="post" class="mk-no-print" action="{{ route('crm.selling.detail.change',[$page,$record->id,$detail->id]) }}" onsubmit="return confirm('Remove this detail?')">
@csrf
@method('DELETE')
<button class="btn tiny">Remove</button></form>
@endif
</div>
@empty
<p>No additional details.</p>
@endforelse
@if($edit)
<form method="post" action="{{ route('crm.selling.detail.store',[$page,$record->id]) }}" class="mk-grid mk-no-print">
@csrf
<div class="form-field"><label>Type</label><select name="kind" required>
@foreach($kinds as $kind)
<option value="{{ $kind }}">{{ ucfirst(str_replace('_',' ',$kind)) }}</option>
@endforeach
</select></div><div class="form-field"><label>Label</label><input name="label" required maxlength="190"></div><div class="form-field"><label>Value</label><textarea name="value" required maxlength="5000"></textarea></div><div><button class="btn primary">Add detail</button></div></form>
@endif
</section>
@if(\App\Support\Selling::can($u,'properties'))
<section class="card mk-panel"><h3>{{ $page==='clients'?'Client properties':'Child properties' }}</h3>
@if($addProperty)
<a class="btn primary mk-no-print" href="{{ route('crm.selling.create',['page'=>'properties',($page==='clients'?'client':'parent')=>$record->id]) }}">{{ $page==='clients'?'Add property':'Add child property' }}</a>
@endif
<div class="table-wrap"><table class="data-table"><thead><tr><th>Reference</th><th>Property</th><th>Price (AED)</th><th>Status</th></tr></thead><tbody>
@forelse($related as $property)
<tr><td>{{ $property->reference }}</td><td><a href="{{ route('crm.selling.show',['properties',$property->id]) }}">{{ $property->title }}</a></td><td>{{ $property->asking_price }}</td><td>{{ $property->selling_listing_status }}</td></tr>
@empty
<tr><td colspan="4">No properties.</td></tr>
@endforelse
</tbody></table></div></section>
@endif
@if($u->canResource('sales','view'))
<section class="card mk-panel"><h3>Sales history</h3><p class="subtext">Existing sale contracts linked through CRM buyers and property units.</p><div class="table-wrap"><table class="data-table"><thead><tr><th>Contract</th><th>Date</th><th>Agreed price (AED)</th><th>Status</th></tr></thead><tbody>
@forelse($sales??collect() as $sale)
<tr><td><a href="{{ route('crm.resource.show',['sales',$sale->id]) }}">{{ $sale->contract_no }}</a></td><td>{{ \App\Support\Crm::date($sale->sale_date) }}</td><td>{{ $sale->agreed_price }}</td><td>{{ $sale->status }}</td></tr>
@empty
<tr><td colspan="4">No linked sale contracts.</td></tr>
@endforelse
</tbody></table></div></section>
@endif
@if($page==='properties')
<section class="card mk-panel"><h3>Price history & charges (AED)</h3><div class="table-wrap"><table class="data-table"><thead><tr><th>Date</th><th>Category / type</th><th>Price</th><th>Premium</th><th>Commission</th><th>Transfer fee</th><th>Other charges</th><th>Security deposit</th><th>Total</th></tr></thead><tbody>
@forelse($prices as $price)
<tr><td>{{ \App\Support\Crm::date($price->created_at) }}</td><td>{{ $price->category }} / {{ $price->price_type }}</td>
@foreach(['price','premium','commission','transfer_fee','other_charges','security_deposit','total'] as $key)
<td>{{ $price->$key }}</td>
@endforeach
</tr>
@empty
<tr><td colspan="9">No price history.</td></tr>
@endforelse
</tbody></table></div>
@if($edit)
<form class="mk-grid mk-no-print" method="post" action="{{ route('crm.selling.price.store',$record->id) }}">
@csrf
<div class="form-field"><label>Price category</label><input name="category" maxlength="100"></div><div class="form-field"><label>Price type</label><input name="price_type" maxlength="100"></div>
@foreach(['price','premium','commission','transfer_fee','other_charges','security_deposit'] as $key)
<div class="form-field"><label>{{ ucfirst(str_replace('_',' ',$key)) }}</label><input type="number" name="{{ $key }}" min="0" max="99999999999999.99" step="0.01" value="{{ $key==='price'?($record->asking_price??'0'):'0' }}" @required($key==='price')></div>
@endforeach
<button class="btn primary">Record price</button></form>
@endif
</section>
@endif
@endif
@if($page==='properties')
<section class="card mk-panel"><h3>Property pictures</h3><p class="subtext">Pictures are visible to authorized users who can see this listing. Do not upload confidential documents.</p><div class="mk-grid">
@forelse($images as $image)
<div><a href="{{ route('crm.selling.image',[$record->id,$image->id]) }}" target="_blank" rel="noopener"><img src="{{ route('crm.selling.image',[$record->id,$image->id]) }}" alt="Property picture" loading="lazy" style="width:100%;max-height:240px;object-fit:contain"></a>
@if($edit)
<form method="post" action="{{ route('crm.selling.image.delete',[$record->id,$image->id]) }}" class="mk-no-print" onsubmit="return confirm('Remove this picture?')">
@csrf
@method('DELETE')
<button class="btn tiny">Remove</button></form>
@endif
</div>
@empty
<p>No pictures.</p>
@endforelse
</div>
@if($edit)
<form method="post" action="{{ route('crm.selling.image.upload',$record->id) }}" enctype="multipart/form-data" class="mk-actions mk-no-print">
@csrf
<input type="file" name="file" accept="image/jpeg,image/png,image/webp" required><button class="btn primary">Upload picture</button></form>
@endif
</section>
@endif
@endsection
