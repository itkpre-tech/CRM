@extends('crm.layout')
@section('title', \App\Support\Complaints::PAGES[$page])
@section('content')
@php
    $user=auth()->user();
    $can=fn($action='view')=>\App\Support\Complaints::can($user,$page,$action);
    $isProject=in_array($page,\App\Support\Complaints::PROJECT_PAGES,true);
    $url=fn($args=[])=>route('crm.complaints.index',['page'=>$page]+$args);
    $value=fn($key,$default='')=>old($key,$edit?->{$key}??$default);
    $today=now()->toDateString();
    $statusOptions=$isProject?['planning','active','on_hold','completed','cancelled']:($page==='complaints'?\App\Support\Complaints::STATUSES:($page==='invoice'?['issued','void']:['pending','approved','paid','cancelled']));
    $money=fn($value)=>number_format((float)$value,2).' AED';
    $labels=['property_id'=>$properties->pluck('title','id'),'unit_id'=>$units->pluck('unit_number','id'),'complaint_unit_id'=>$units->pluck('unit_number','id'),'complaint_id'=>$tickets->pluck('ticket_no','id')];
@endphp
<style>
.com-card{padding:18px;margin-bottom:16px}.com-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:14px;align-items:end}.com-grid label{display:block;font-weight:600;margin-bottom:5px}.com-grid input,.com-grid select,.com-grid textarea{width:100%;min-width:0}.com-actions{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin:12px 0}.com-wide{grid-column:1/-1}.com-table td{white-space:normal;overflow-wrap:anywhere}.com-table th{white-space:nowrap}.com-muted{color:var(--muted,#756d70);font-size:13px}.com-tag{border-radius:5px;padding:4px 7px;background:#efe6d7;color:#542039}.com-tag[data-state=closed],.com-tag[data-state=completed],.com-tag[data-state=issued],.com-tag[data-state=paid]{background:#dbf1df;color:#205b34}.com-tag[data-state=void],.com-tag[data-state=cancelled]{background:#fbe1e1;color:#842626}.com-tag[data-state=in_progress]{background:#fff1cc;color:#765400}.com-line input{width:100%;min-width:80px}.com-section{margin:18px 0 10px}.com-history{margin:8px 0;padding:8px;border-bottom:1px solid #d9ced2}.com-card h2{margin-bottom:12px}@media print{.com-no-print,.global-header,.department-panels,.pagination,.global-footer{display:none!important}.card{box-shadow:none!important}.table-wrap{overflow:visible!important}.com-table{font-size:10px!important}body{background:#fff!important;color:#111!important}.com-invoice-detail{break-inside:avoid}}
</style>
<div class="page-header"><div><p class="eyebrow">COMPLAINTS / REMS WORKSPACE</p><h1>{{ \App\Support\Complaints::PAGES[$page] }}</h1><p class="subtext">Maintenance projects, service tickets, complaint invoicing and property expenses.</p></div><div class="com-actions com-no-print"><button class="btn" type="button" onclick="window.print()">Print current view</button></div></div>
<div class="com-actions com-no-print">
@foreach(\App\Support\Complaints::PAGES as $key=>$label)
    @if(\App\Support\Complaints::can($user,$key))
        <a class="btn {{ $key===$page?'primary':'' }}" href="{{ route('crm.complaints.index',$key) }}">{{ $label }}</a>
    @endif
@endforeach
</div>
@if($errors->any())
    <div class="card com-card" role="alert"><strong>Correct the following:</strong><ul>@foreach($errors->all() as $error)
        <li>{{ $error }}</li>
    @endforeach</ul></div>
@endif
@if($isProject)
    @include('crm.complaints.projects')
@elseif($page==='complaints')
    @include('crm.complaints.tickets')
@elseif($page==='invoice')
    @include('crm.complaints.invoices')
@elseif($page==='expenses')
    @include('crm.complaints.expenses')
@endif
<div class="card com-card com-no-print">
    <h2>{{ $isProject?'Project register':($page==='invoice'?'Invoice register':($page==='expenses'?'Expense register':'Complaint register')) }}</h2>
    <form method="get" action="{{ $url() }}" class="com-grid">
        <div><label>Search<input name="q" value="{{ $filters['q']??'' }}" placeholder="Reference, name or description"></label></div>
        <div><label>Status<select name="status"><option value="">All</option>
        @foreach($statusOptions as $status)
            <option value="{{ $status }}" @selected(($filters['status']??'')===$status)>{{ str_replace('_',' ',$status) }}</option>
        @endforeach
        </select></label></div>
        @if($page!=='invoice' && $properties->isNotEmpty())
            <div><label>Property<select name="property_id"><option value="">All properties</option>
            @foreach($properties as $prop)
                <option value="{{ $prop->id }}" @selected((string)($filters['property_id']??'')===(string)$prop->id)>{{ $prop->title }}</option>
            @endforeach
            </select></label></div>
        @endif
        <div><label>From<input type="date" name="from" value="{{ $filters['from']??'' }}"></label></div>
        <div><label>To<input type="date" name="to" value="{{ $filters['to']??'' }}"></label></div>
        <div class="com-actions"><button class="btn primary">Filter</button><a class="btn" href="{{ $url() }}">Reset</a></div>
    </form>
    @if($can($page==='invoice'?'manage':'export'))
        <a class="btn" href="{{ $url(array_merge(array_intersect_key($filters,array_flip(['q','status','property_id','from','to'])),['export'=>'csv'])) }}">Export CSV (Excel)</a>
    @endif
</div>
<div class="card com-card {{ $invoice?'com-no-print':'' }}"><h2>{{ $rows->total() }} record(s)</h2><div class="table-wrap"><table class="data-table com-table"><thead><tr>
    @foreach($columns as $column=>$label)
        <th>{{ $label }}</th>
    @endforeach
    <th class="com-no-print">Actions</th></tr></thead><tbody>
    @forelse($rows as $record)
        <tr>
        @foreach($columns as $column=>$label)
            <td>
            @if($column==='status')
                <span class="com-tag" data-state="{{ $record->$column }}">{{ str_replace('_',' ',(string)$record->$column) }}</span>
            @elseif($column==='received')
                {{ $record->received?'Yes':'No' }}
            @elseif(isset($labels[$column]))
                {{ $record->$column ? ($labels[$column][$record->$column]??('#'.$record->$column)) : '—' }}
            @else
                {{ \App\Support\Crm::reportValue($column, $record->$column??'—') }}
            @endif
            </td>
        @endforeach
        <td class="com-no-print">
            @if($isProject)
                <a class="btn tiny" href="{{ route('crm.complaints.index',['page'=>'projects','project'=>$record->id]) }}">Details</a>
                @if($can('edit'))
                    <a class="btn tiny" href="{{ route('crm.complaints.index',['page'=>'new-project','edit'=>$record->id]) }}">Edit</a>
                @endif
            @elseif($page==='invoice')
                <a class="btn tiny" href="{{ $url(['invoice'=>$record->id]) }}">View / Print</a>
            @else
                <a class="btn tiny" href="{{ $url(['edit'=>$record->id]) }}">View / Edit</a>
            @endif
        </td></tr>
    @empty
        <tr><td colspan="{{ count($columns)+1 }}">No records found.</td></tr>
    @endforelse
    </tbody></table></div>{{ $rows->links() }}</div>
@endsection
