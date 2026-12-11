@extends('crm.layout')
@section('title',$title)
@section('content')
@php
    $u=auth()->user();
    $canEdit=\App\Support\Marketing::can($u,$page,'edit');
    $canEditRecord=$canEdit && !($page==='direct' && !empty($delivery));
    $canDelete=\App\Support\Marketing::can($u,$page,'delete');
@endphp
@include('crm.marketing.style')
<div class="page-header"><div><p class="eyebrow">MARKETING / REMS WORKSPACE</p><h1>{{ $title }}</h1>
@if(\App\Support\Marketing::isContract($page))
<p class="subtext">{{ $record->end_date < now()->toDateString() ? 'Expired' : ($record->start_date > now()->toDateString() ? 'Upcoming' : 'Within contract term') }} · Contract register</p>
@endif
</div><div class="mk-actions mk-no-print"><a class="btn" href="{{ route('crm.marketing.index',$page) }}">Back to list</a>
@if($canEditRecord)
<a class="btn primary" href="{{ route('crm.marketing.edit',[$page,$record->id]) }}">Edit record</a>
@endif
<button type="button" class="btn" onclick="window.print()">Print</button>
@if($canDelete)
<form method="post" action="{{ route('crm.marketing.archive',[$page,$record->id]) }}" onsubmit="return confirm('Archive this record from Marketing?')">
@csrf
@method('DELETE')
<button class="btn" type="submit">Archive</button></form>
@endif
</div></div>
<section class="card mk-panel"><h2>Record details</h2><dl class="mk-detail">
@foreach($fields as $key=>$f)
@php
    $value=$record->$key??null;
    if($f[1]==='relation' && $value!==null) $value=collect($refs[$key]??[])->firstWhere('id',$value)?->label??('#'.$value);
    if($f[1]==='checkbox') $value=$value?'Yes':'No';
@endphp
<div><dt>{{ $f[0] }}</dt><dd>{{ \App\Support\Crm::reportValue($key, $value??'—') }}</dd></div>
@endforeach
</dl></section>
@if(in_array($page,['contacts','properties'],true))
<section class="card mk-panel"><h2>{{ $page==='contacts'?'Additional phone numbers, addresses and contact persons':'Facing, specifications and facilities' }}</h2>
<div class="table-wrap"><table class="data-table mk-table"><thead><tr><th>Type</th><th>Label</th><th>Value</th><th>Remarks</th><th class="mk-no-print">Actions</th></tr></thead><tbody>
@forelse($attributes??[] as $attribute)
<tr><td>{{ ucfirst(str_replace('_',' ',$attribute->kind)) }}</td><td>{{ $attribute->label }}</td><td>{{ $attribute->value }}</td><td>{{ $attribute->remarks??'—' }}</td><td class="mk-no-print">
@if($canEdit)
<details><summary>Edit</summary>
@include('crm.marketing.attribute-form',['attribute'=>$attribute])
</details>
@endif
</td></tr>
@empty
<tr><td colspan="5">No additional records.</td></tr>
@endforelse
</tbody></table></div>
@if($canEdit)
<details class="mk-no-print mk-subcard"><summary>Add detail</summary>
@include('crm.marketing.attribute-form',['attribute'=>null])
</details>
@endif
</section>
@endif
@if($page==='direct')
<section class="card mk-panel"><h2>Direct delivery</h2>
@if(!empty($delivery))
<p>Attempt status: <strong>{{ ucfirst($delivery->status) }}</strong> · {{ $delivery->channel }} · {{ \App\Support\Crm::date($delivery->created_at) }}</p><p class="subtext">Accepted means the transport accepted the request, not confirmed delivery. Pending or unknown attempts must be checked with the provider. This activity cannot be resent automatically.</p>
@elseif($canEdit && $u->canPermission('marketing.send') && in_array($record->activity_type,['email','sms'],true) && $record->execution_status==='planned')
<p class="subtext">Send only to the selected contact, using recorded channel consent. Message body comes from Content / remarks. For marketing communications, include the applicable opt-out instructions.</p>
<form method="post" class="mk-no-print" action="{{ route('crm.marketing.send',$record->id) }}">
@csrf
<label><input type="checkbox" name="confirm" value="1" required> I confirm the message, recipient, consent and applicable opt-out requirements.</label><div class="mk-actions"><button class="btn primary" type="submit">Send {{ strtoupper($record->activity_type) }} once</button></div></form>
@else
<p class="subtext">No direct delivery attempt. Planned email and SMS activities require a contact with recorded consent, configured transport and explicit sending permission. Other activity types are recorded manually.</p>
@endif
</section>
@endif
@if($page==='contacts' && \App\Support\Marketing::can($u,'properties'))
<section class="card mk-panel"><h2>Contact properties</h2><div class="mk-actions mk-no-print"><a class="btn" href="{{ route('crm.marketing.index',['page'=>'properties','contact'=>$record->id]) }}">View all properties for this contact</a>
@if(\App\Support\Marketing::can($u,'properties','create'))
<a class="btn primary" href="{{ route('crm.marketing.create',['page'=>'properties','owner'=>$record->id]) }}">Add property</a>
@endif
</div><ul>
@forelse($properties as $property)
<li><a href="{{ route('crm.marketing.show',['properties',$property->id]) }}">{{ $property->reference }} · {{ $property->title }}</a></li>
@empty
<li>No properties registered.</li>
@endforelse
</ul></section>
@endif
@if($page==='properties')
<section class="card mk-panel"><h2>Child properties</h2>
@if(\App\Support\Marketing::can($u,'properties','create'))
<a class="btn mk-no-print" href="{{ route('crm.marketing.create',['page'=>'properties','owner'=>$record->owner_contact_id,'parent'=>$record->id]) }}">Add child property</a>
@endif
<ul>
@forelse($children as $childProperty)
<li><a href="{{ route('crm.marketing.show',['properties',$childProperty->id]) }}">{{ $childProperty->reference }} · {{ $childProperty->title }}</a></li>
@empty
<li>No child properties.</li>
@endforelse
</ul></section>
<section class="card mk-panel"><h2>Price history (latest 100 changes)</h2><div class="table-wrap"><table class="data-table"><thead><tr><th>Changed at</th><th>Asking price (AED)</th></tr></thead><tbody>
@forelse($prices as $price)
<tr><td>{{ \App\Support\Crm::date($price->created_at) }}</td><td>{{ $price->price??'Cleared' }}</td></tr>
@empty
<tr><td colspan="2">No recorded Marketing price changes.</td></tr>
@endforelse
</tbody></table></div></section>
<section class="card mk-panel"><h2>Property images</h2>
@if($canEdit)
<form class="mk-actions mk-no-print" action="{{ route('crm.marketing.image.upload',$record->id) }}" method="post" enctype="multipart/form-data">
@csrf
<input type="file" name="image" accept="image/jpeg,image/png,image/webp" required><button class="btn primary" type="submit">Upload image (max 5 MB)</button></form>
@endif
<div class="mk-img">
@forelse($images as $image)
<div><a href="{{ route('crm.marketing.image',[$record->id,$image->id]) }}"><img alt="{{ $image->original_name }}" src="{{ route('crm.marketing.image',[$record->id,$image->id]) }}" loading="lazy"></a>
@if($canEdit)
<form class="mk-no-print" method="post" action="{{ route('crm.marketing.image.delete',[$record->id,$image->id]) }}" onsubmit="return confirm('Remove this image?')">
@csrf
@method('DELETE')
<button class="btn tiny" type="submit">Remove</button></form>
@endif
</div>
@empty
<p>No images uploaded.</p>
@endforelse
</div></section>
@endif
@if(\App\Support\Marketing::isContract($page))
@if($page==='developer-contracts')
<section class="card mk-panel"><h2>Payment plans</h2><p class="subtext">Installment timing is recorded as days, with fixed or percentage amounts and commissions. This is a contract schedule, not an Accounting posting.</p>
@foreach($plans as $plan)
<div class="mk-subcard"><h3>{{ $plan->description }}</h3>
@if($canEdit)
<details class="mk-no-print"><summary>Edit payment plan</summary>
@include('crm.marketing.child-form',['type'=>'plan','detail'=>$plan,'planId'=>null])
</details>
@endif
<div class="table-wrap"><table class="data-table mk-table"><thead><tr><th>Installment</th><th>Days</th><th>Amount</th><th>Commission</th><th class="mk-no-print">Actions</th></tr></thead><tbody>
@forelse($installments->get($plan->id,collect()) as $item)
<tr><td>{{ $item->description }}</td><td>{{ $item->days }}</td><td>{{ $item->amount }} {{ $item->amount_mode==='percent'?'%':'AED' }}</td><td>{{ $item->commission }} {{ $item->commission_mode==='percent'?'%':'AED' }}</td><td class="mk-no-print">
@if($canEdit)
<details><summary>Edit</summary>
@include('crm.marketing.child-form',['type'=>'installment','detail'=>$item,'planId'=>$plan->id])
</details>
@endif
</td></tr>
@empty
<tr><td colspan="5">No installments.</td></tr>
@endforelse
</tbody></table></div>
@if($canEdit)
<details class="mk-no-print"><summary>Add installment</summary>
@include('crm.marketing.child-form',['type'=>'installment','detail'=>null,'planId'=>$plan->id])
</details>
@endif
</div>
@endforeach
@if($canEdit)
<details class="mk-subcard mk-no-print" open><summary>Add payment plan</summary>
@include('crm.marketing.child-form',['type'=>'plan','detail'=>null,'planId'=>null])
</details>
@endif
</section>
@endif
<section class="card mk-panel"><h2>Contract witnesses</h2><p class="subtext">Passport numbers are stored encrypted and are not exposed in the report or print view.</p><div class="table-wrap"><table class="data-table mk-table"><thead><tr><th>Name</th><th>Passport recorded</th><th>Expiry</th><th>Employer</th><th>Description</th><th class="mk-no-print">Actions</th></tr></thead><tbody>
@forelse($witnesses as $witness)
<tr><td>{{ $witness->name }}</td><td>{{ $witness->passport_no?'Yes':'No' }}</td><td>{{ \App\Support\Crm::date($witness->passport_expiry??'—') }}</td><td>{{ $witness->employer??'—' }}</td><td>{{ $witness->description??'—' }}</td><td class="mk-no-print">
@if($canEdit)
<details><summary>Edit</summary>
@include('crm.marketing.child-form',['type'=>'witness','detail'=>$witness,'planId'=>null])
</details>
@endif
</td></tr>
@empty
<tr><td colspan="6">No witnesses registered.</td></tr>
@endforelse
</tbody></table></div>
@if($canEdit)
<details class="mk-subcard mk-no-print"><summary>Add witness</summary>
@include('crm.marketing.child-form',['type'=>'witness','detail'=>null,'planId'=>null])
</details>
@endif
</section>
@endif
@if($page==='campaigns' && \App\Support\Marketing::can($u,'advertisement'))
<section class="card mk-panel"><h2>Campaign activities (latest 100)</h2><div class="mk-actions mk-no-print"><a class="btn" href="{{ route('crm.marketing.index',['page'=>'advertisement','campaign'=>$record->id]) }}">Advertisements</a><a class="btn" href="{{ route('crm.marketing.index',['page'=>'direct','campaign'=>$record->id]) }}">Direct marketing</a>
@if(\App\Support\Marketing::can($u,'advertisement','create'))
<a class="btn primary" href="{{ route('crm.marketing.create',['page'=>'advertisement','campaign'=>$record->id]) }}">Add advertisement</a><a class="btn primary" href="{{ route('crm.marketing.create',['page'=>'direct','campaign'=>$record->id]) }}">Add direct activity</a>
@endif
</div><div class="table-wrap"><table class="data-table"><thead><tr><th>Date</th><th>Subject</th><th>Type</th><th>Cost (AED)</th><th>Status</th><th class="mk-no-print">Actions</th></tr></thead><tbody>
@forelse($activities as $activity)
<tr><td>{{ \App\Support\Crm::date($activity->activity_date) }}</td><td>{{ $activity->subject??$activity->notes }}</td><td>{{ $activity->activity_type }}</td><td>{{ $activity->cost??'—' }}</td><td>{{ $activity->execution_status??'—' }}</td><td class="mk-no-print"><a class="btn tiny" href="{{ route('crm.marketing.show',[$activity->activity_type==='advertising'?'advertisement':'direct',$activity->id]) }}">View</a></td></tr>
@empty
<tr><td colspan="6">No activities yet.</td></tr>
@endforelse
</tbody></table></div></section>
@endif
@endsection
