@extends('crm.layout')
@section('title',$title)
@section('content')
@php
    $u=auth()->user();
    $isReport=$page==='reports';
    $canCreate=!$isReport && \App\Support\Marketing::can($u,$page,'create');
    $canExport=$target && \App\Support\Marketing::can($u,$target,'export');
@endphp
@include('crm.marketing.style')
<div class="page-header"><div><p class="eyebrow">MARKETING / REMS WORKSPACE</p><h1>{{ $title }}</h1>
@if($page==='contacts')
<p class="subtext">Marketing contacts shared with the CRM. Add existing contacts without duplicating their details.</p>
@elseif($page==='properties')
<p class="subtext">Marketing properties, parent/child listings, availability, price history and images.</p>
@elseif($page==='developer-contracts')
<p class="subtext">Developer agreements with contract dates, commission terms, payment plans and witnesses.</p>
@elseif($page==='partnership-contracts')
<p class="subtext">Partnership agreements and expiry dates, with witness records and printable detail.</p>
@elseif($page==='advertisement')
<p class="subtext">Plan advertisements by campaign, media, schedule and cost. Record actual execution and results.</p>
@elseif($page==='direct')
<p class="subtext">Plan and record contact-specific marketing. Authorized staff may explicitly send consented email or SMS; changing status never sends a message.</p>
@elseif($page==='campaigns')
<p class="subtext">Campaign schedules, budgets, spend, activity and status.</p>
@else
<p class="subtext">Marketing registers and shared Call Centre reporting. Export the selected records or print the current page.</p>
@endif
</div><div class="mk-actions mk-no-print">
@if($canCreate)
<a class="btn primary" href="{{ route('crm.marketing.create',$page) }}">Add new</a>
@endif
@if($canExport)
<a class="btn" href="{{ route('crm.marketing.index',['page'=>$page]+array_merge($filters,['export'=>'csv'])) }}">Export CSV / Excel</a>
@endif
<button type="button" class="btn" onclick="window.print()">Print current page</button>
</div></div>
@if($isReport)
<section class="card mk-panel mk-no-print"><h2>Report centres</h2><div class="mk-actions">
@if($u->canResource('assets','view'))
<a class="btn" href="{{ route('crm.assets.index','reports') }}">Asset reports</a>
@endif
@if($u->canPermission('call_center.inquiries_view') && $u->canPermission('call_center.reports'))
@foreach(\App\Support\CallCenter::REPORTS as $reportKey=>$reportLabel)
@if(!in_array($reportKey,['extensions','pbx'],true) || $u->canPermission('call_center.pbx_view'))
<a class="btn" href="{{ route('crm.marketing.call-reports',['report'=>$reportKey]) }}">{{ $reportLabel }}</a>
@endif
@endforeach
@else
<p class="subtext">Shared Call Centre reports require the existing Call Centre inquiry and reports permissions.</p>
@endif
</div></section>
@endif
@if($canCreate && in_array($page,['contacts','properties'],true) && $u->canResource($page,'view') && $u->canResource($page,'edit'))
<section class="card mk-panel mk-no-print"><h2>Add an existing CRM record</h2><p class="subtext">Use the existing record's internal ID. For a property, first add its owner to Marketing.</p>
<form class="mk-actions" method="post" action="{{ route('crm.marketing.attach',$page) }}">
@csrf
<div class="form-field"><label for="existing_id">Existing CRM ID</label><input type="number" min="1" id="existing_id" name="existing_id" required></div>
@if($page==='contacts')
<div class="form-field"><label for="client_type">Marketing contact type</label><select id="client_type" name="client_type">
@foreach(['developer','partner','owner','buyer','seller','other'] as $type)
<option value="{{ $type }}">{{ ucfirst($type) }}</option>
@endforeach
</select></div>
@endif
<button class="btn" type="submit">Add to Marketing</button><a class="btn" href="{{ route('crm.resource.index',$page) }}">Find existing record</a></form></section>
@endif
@if($target)
<section class="card mk-panel mk-no-print"><form method="get" action="{{ route('crm.marketing.index',$page) }}"><div class="mk-grid">
@if($isReport)
<div class="form-field"><label for="mk-report">Marketing report</label><select id="mk-report" name="report">
@foreach(\App\Support\Marketing::REPORTS as $key=>$label)
@if(\App\Support\Marketing::can($u,$key))
<option value="{{ $key }}" @selected($target===$key)>{{ $label }}</option>
@endif
@endforeach
</select></div>
@endif
<div class="form-field"><label for="mk-search">Search</label><input id="mk-search" name="q" maxlength="100" value="{{ $filters['q']??'' }}"></div>
<div class="form-field"><label for="mk-from">From</label><input type="date" id="mk-from" name="from" value="{{ $filters['from']??'' }}"></div>
<div class="form-field"><label for="mk-to">To</label><input type="date" id="mk-to" name="to" value="{{ $filters['to']??'' }}"></div>
@if(in_array($target,['contacts','properties','developer-contracts','partnership-contracts','direct','advertisement'],true))
<div class="form-field"><label for="mk-contact">Contact ID (optional)</label><input type="number" min="1" id="mk-contact" name="contact" value="{{ $filters['contact']??'' }}"></div>
@endif
@if(in_array($target,['direct','advertisement'],true))
<div class="form-field"><label for="mk-campaign">Campaign ID (optional)</label><input type="number" min="1" id="mk-campaign" name="campaign" value="{{ $filters['campaign']??'' }}"></div>
@endif
</div>
@if($isReport)
<details class="mk-panel"><summary>Choose report fields (for current report)</summary><div class="mk-checks">
@foreach(\App\Support\Marketing::fields($target) as $key=>$f)
<label><input type="checkbox" name="fields[]" value="{{ $key }}" @checked(in_array($key,$filters['fields']??[],true))> {{ $f[0] }}</label>
@endforeach
</div></details>
@endif
<div class="mk-actions"><button class="btn primary" type="submit">Filter</button><a class="btn" href="{{ route('crm.marketing.index',$page) }}">Reset</a></div></form></section>
<section class="card"><div class="card-head"><h2>{{ $isReport?\App\Support\Marketing::REPORTS[$target]:$title }}</h2><small>{{ $rows->total() }} records</small></div><div class="table-wrap"><table class="data-table mk-table"><thead><tr><th>ID</th>
@foreach($columns as $key=>$label)
<th>{{ $label }}</th>
@endforeach
<th class="mk-no-print">Actions</th></tr></thead><tbody>
@forelse($rows as $row)
<tr><td>{{ $row->id }}</td>
@foreach($columns as $key=>$label)
@php $value=$row->{'label_'.$key}??$row->$key??null; @endphp
<td>{{ is_bool($value)?($value?'Yes':'No'):\App\Support\Crm::reportValue($key, $value??'—') }}</td>
@endforeach
<td class="mk-no-print"><a class="btn tiny" href="{{ route('crm.marketing.show',[$target,$row->id]) }}">View</a>
@if(!$isReport && \App\Support\Marketing::can($u,$target,'edit'))
<a class="btn tiny" href="{{ route('crm.marketing.edit',[$target,$row->id]) }}">Edit</a>
@endif
</td></tr>
@empty
<tr><td colspan="{{ count($columns)+2 }}">No records found.</td></tr>
@endforelse
</tbody></table></div><div class="mk-panel mk-no-print">{{ $rows->links() }}</div></section>
@else
<p>No Marketing register permissions assigned. Shared reports may be available above.</p>
@endif
@endsection
