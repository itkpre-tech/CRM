@extends('crm.layout')
@section('title',$title)
@section('content')
@php
    $u=auth()->user();
    $isTable=in_array($page,['extensions','reports'],true);
    $pbx=$page==='extensions' || ($page==='reports' && in_array($report,['extensions','pbx'],true));
    $toolsReport=request()->routeIs('crm.tools.reports');
    $sellingReport=request()->routeIs('crm.selling.reports');
    $marketingReport=request()->routeIs('crm.marketing.call-reports');
    $assetReport=request()->routeIs('crm.assets.call-reports');
    $reportUrl=fn(array $args=[])=>$toolsReport?route('crm.tools.reports',$args):($sellingReport?route('crm.selling.reports',$args):($assetReport?route('crm.assets.call-reports',$args):($marketingReport?route('crm.marketing.call-reports',$args):route('crm.call-center.index',['page'=>$page]+$args))));
    $exportUrl=$reportUrl(array_merge($filters,['export'=>'csv']));
@endphp
<style>
.cc-tools{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:16px}.cc-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(165px,1fr));gap:12px;align-items:end}.cc-panel{padding:16px;margin-bottom:16px}.cc-inline{display:flex;align-items:center;gap:10px;flex-wrap:wrap}.cc-chip{display:inline-block;padding:3px 7px;border-radius:5px;background:#f0e4cf;color:#553b19;font-size:12px;white-space:nowrap}.cc-complete{background:#dcefe0;color:#13562b}.cc-wait{background:#f9e4cf;color:#7b3d0c}.cc-stats{display:flex;gap:12px;flex-wrap:wrap;margin-bottom:16px}.cc-stat{flex:1 1 130px;padding:12px}.cc-stat strong{display:block;font-size:1.5rem}.cc-table a{white-space:nowrap}.cc-checks{display:flex;flex-wrap:wrap;gap:8px 16px}.cc-checks label{white-space:nowrap}@media print{.cc-no-print,.department-navigation,.department-panel,.page-header .btn,.topbar,.sidebar,.main-header,.pagination{display:none!important}.card{box-shadow:none!important}.table-wrap{overflow:visible!important}.data-table{font-size:10px!important}.data-table td,.data-table th{white-space:normal!important}body{background:white!important;color:black!important}}
</style>
<div class="page-header"><div><p class="eyebrow">{{ $toolsReport ? 'TOOLS / SHARED CALL CENTRE REPORTS' : ($sellingReport ? 'SELLING / SHARED CALL CENTRE REPORTS' : ($assetReport ? 'ASSETS / SHARED CALL CENTRE REPORTS' : ($marketingReport ? 'MARKETING / SHARED CALL CENTRE REPORTS' : 'CALL CENTRE / REMS WORKSPACE'))) }}</p><h1>{{ $title }}</h1>
    @if($page==='consultants')<p class="subtext">Assigned client inquiries and consultant reports.</p>
    @elseif($page==='departments')<p class="subtext">Department queues and manager follow-up reports.</p>
    @elseif($page==='followups')<p class="subtext">First and second customer follow-up reviews, based on the inquiry received date.</p>
    @elseif($page==='transfers')<p class="subtext">Select up to 100 open inquiries and transfer them to an eligible active consultant. All changes are audited.</p>
    @elseif($page==='extensions')<p class="subtext">Telephone billing and extension records imported from the PBX source, independent of CRM inquiries.</p>
    @else<p class="subtext">Database-backed inquiry, review, communication and telephone billing reports.</p>
    @endif
</div>
<div class="cc-inline cc-no-print">
    @if($marketingReport)<a class="btn" href="{{ route('crm.marketing.index','reports') }}">Marketing reports</a>@endif
    @if($page==='reports' && $u->canResource('assets','view'))<a class="btn" href="{{ route('crm.assets.index','reports') }}">Asset reports</a>@endif
    @if($u->canPermission('call_center.inquiries_view'))<a class="btn" href="{{ route('crm.inquiries.index') }}">All inquiries</a>@endif
    @if($u->canPermission('call_center.inquiries_create'))<a class="btn primary" href="{{ route('crm.inquiries.create') }}">New inquiry</a>@endif
    @if($isTable)<a class="btn" href="{{ $exportUrl }}">Export CSV / Excel</a><button class="btn" type="button" onclick="window.print()">Print</button>@endif
</div></div>
@if($page==='extensions' && $u->canPermission('call_center.pbx_import'))
    <section class="card cc-panel cc-no-print">
        <h2>Import telephone billing records</h2><p class="subtext">Use the normalized UTF-8 CSV template. Source call IDs must remain stable. Re-importing identical calls will not create duplicates.</p>
        <form method="post" enctype="multipart/form-data" action="{{ route('crm.call-center.pbx.import') }}" class="cc-inline">
            @csrf
            <input type="file" name="file" accept=".csv,.txt" required>
            <button class="btn primary" type="submit">Upload PBX CSV</button>
            <a class="btn" href="{{ asset('samples/pbx-calls-template.csv') }}" download>CSV template</a>
        </form>
    </section>
@endif
@if($totals)
    <div class="cc-stats">
        @foreach(['total'=>'All calls','inbound'=>'Incoming','outbound'=>'Outgoing','missed'=>'Missed / zero duration','charge'=>'Total charge'] as $key=>$label)
            <div class="card cc-stat"><small>{{ $label }}</small><strong>{{ number_format((float)($totals->$key??0),$key==='charge'?2:0) }}</strong></div>
        @endforeach
    </div>
@endif
<section class="card cc-panel cc-no-print">
    <form method="get" action="{{ $reportUrl() }}">
        <div class="cc-grid">
            @if($page==='reports')
                <div class="form-field"><label for="cc-report">Report</label><select name="report" id="cc-report">
                    @foreach(\App\Support\CallCenter::REPORTS as $key=>$label)
                        @if(!in_array($key,['extensions','pbx'],true) || $u->canPermission('call_center.pbx_view'))
                            <option value="{{ $key }}" @selected($report===$key)>{{ $label }}</option>
                        @endif
                    @endforeach
                </select></div>
            @endif
            @if($page==='followups')
                <div class="form-field"><label for="cc-stage">CRM review</label><select name="stage" id="cc-stage"><option value="crm_first" @selected($stage==='crm_first')>2nd day</option><option value="crm_second" @selected($stage==='crm_second')>15th day</option></select></div>
                <div class="form-field"><label for="cc-state">Review state</label><select name="state" id="cc-state">
                    @foreach(['due'=>'Due','pending'=>'Pending (including future)','completed'=>'Completed','all'=>'All'] as $key=>$label)
                        <option value="{{ $key }}" @selected($state===$key)>{{ $label }}</option>
                    @endforeach
                </select></div>
            @endif
            <div class="form-field"><label for="cc-from">From date</label><input type="date" id="cc-from" name="from" value="{{ $filters['from']??'' }}"></div>
            <div class="form-field"><label for="cc-to">To date</label><input type="date" id="cc-to" name="to" value="{{ $filters['to']??'' }}"></div>
            @if($pbx)
                <div class="form-field"><label for="cc-dept">Department (PBX label)</label><input id="cc-dept" name="department" value="{{ $filters['department']??'' }}" maxlength="190"></div>
                <div class="form-field"><label for="cc-ext">Extension</label><input id="cc-ext" name="extension" value="{{ $filters['extension']??'' }}" maxlength="40"></div>
            @else
                <div class="form-field"><label for="cc-dept">Department</label><select id="cc-dept" name="department"><option value="">All</option>
                    @foreach(\App\Support\CallCenter::DEPARTMENTS as $key=>$label)
                        <option value="{{ $key }}" @selected(($filters['department']??'')===$key)>{{ $label }}</option>
                    @endforeach
                </select></div>
                <div class="form-field"><label for="cc-status">Inquiry status</label><select name="status" id="cc-status"><option value="">All</option>
                    @foreach(['new','assigned','contacted','qualified','viewing','negotiation','won','lost','closed'] as $status)
                        <option value="{{ $status }}" @selected(($filters['status']??'')===$status)>{{ ucfirst($status) }}</option>
                    @endforeach
                </select></div>
                <div class="form-field"><label for="cc-priority">Priority</label><select name="priority" id="cc-priority"><option value="">All</option>
                    @foreach(['normal','high','urgent'] as $priority)
                        <option value="{{ $priority }}" @selected(($filters['priority']??'')===$priority)>{{ ucfirst($priority) }}</option>
                    @endforeach
                </select></div>
                <div class="form-field"><label for="cc-due">Scheduled follow-up</label><select name="followup" id="cc-due"><option value="all">All</option><option value="due" @selected(($filters['followup']??'')==='due')>Due</option></select></div>
                <div class="form-field"><label for="cc-emp">Consultant employee ID (internal)</label><input type="number" min="1" id="cc-emp" name="employee_id" value="{{ $filters['employee_id']??'' }}"></div>
            @endif
            @if($page==='reports' && $report==='followups')
                <div class="form-field"><label>Follow-up stage</label><select name="stage"><option value="">All</option>
                    @foreach(\App\Support\CallCenter::STAGES as $key=>$label)
                        <option value="{{ $key }}" @selected(($filters['stage']??'')===$key)>{{ $label }}</option>
                    @endforeach
                </select></div>
            @endif
            <div class="form-field"><label for="cc-search">Search</label><input id="cc-search" name="q" maxlength="100" value="{{ $filters['q']??'' }}" placeholder="{{ $pbx?'Number, extension, name':'Reference, client, phone' }}"></div>
            <div class="cc-inline"><button class="btn primary" type="submit">Apply filters</button><a class="btn" href="{{ $reportUrl() }}">Reset</a></div>
        </div>
        @if($page==='reports' && $report==='custom')
            <p class="subtext" style="margin-top:12px">Choose report columns (none selected means all).</p>
            <div class="cc-checks">
                @foreach(['reference'=>'Reference','created_at'=>'Received','client'=>'Client','phone'=>'Phone','email'=>'Email','department'=>'Department','employee'=>'Consultant','source'=>'Source','status'=>'Status','priority'=>'Priority','budget'=>'Budget','requirements'=>'Requirements','next_follow_up'=>'Next follow-up']+\App\Support\CallCenter::META as $key=>$label)
                    <label><input type="checkbox" name="fields[]" value="{{ $key }}" @checked(in_array($key,$filters['fields']??[],true))> {{ $label }}</label>
                @endforeach
            </div>
        @endif
    </form>
</section>
@if($page==='reports')<h2 style="margin-bottom:12px">{{ \App\Support\CallCenter::REPORTS[$report] }}</h2>@endif
@if($isTable)
    <section class="card">
        <div class="table-wrap"><table class="data-table cc-table"><thead><tr>
            @foreach($columns as $label)<th>{{ $label }}</th>@endforeach
        </tr></thead><tbody>
            @forelse($rows as $row)
                <tr>
                    @foreach($columns as $key=>$label)
                        <td>
                            @if($page==='extensions' && $key==='extension')
                                <a href="{{ route('crm.call-center.index',['page'=>'extensions']+array_merge($filters,['extension'=>$row->extension])) }}">{{ $row->extension }}</a>
                            @else
                                {{ \App\Support\Crm::reportValue($key, $row->$key ?? '—') }}
                            @endif
                        </td>
                    @endforeach
                </tr>
            @empty
                <tr><td colspan="{{ count($columns) }}" class="empty">No matching records.</td></tr>
            @endforelse
        </tbody></table></div>
        <div class="card-body cc-no-print">{{ $rows->links() }}</div>
    </section>
@else
    @if($page==='transfers')
        <form id="cc-transfer" method="post" action="{{ route('crm.call-center.transfer') }}" class="card cc-panel cc-no-print">
            @csrf
            <div class="cc-grid">
                <div class="form-field"><label for="cc-destination">Destination department</label><select required id="cc-destination" name="department">
                    @foreach(\App\Support\CallCenter::DEPARTMENTS as $key=>$label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
                </select></div>
                <div class="form-field"><label for="cc-agent">Destination consultant</label><select required id="cc-agent" name="assigned_employee_id"><option value="">Choose consultant</option>
                    @foreach($agents as $dept=>$people)
                        @foreach($people as $person)
                            <option data-department="{{ $dept }}" value="{{ $person['id'] }}">{{ $person['name'] }}</option>
                        @endforeach
                    @endforeach
                </select></div>
                <div class="form-field"><label for="cc-note">Transfer reason</label><input required id="cc-note" name="note" maxlength="2500"></div>
                <button type="submit" class="btn primary">Transfer selected inquiries</button>
            </div>
        </form>
    @endif
    <section class="card"><div class="card-head"><h2>{{ $rows->total() }} inquiries</h2></div>
        <div class="table-wrap"><table class="data-table cc-table"><thead><tr>
            @if($page==='transfers')<th><input type="checkbox" id="cc-select-all" aria-label="Select all visible inquiries"></th>@endif
            <th>Reference / date</th><th>Client / phone</th><th>Department</th><th>Consultant</th><th>Status</th>
            @foreach(\App\Support\CallCenter::STAGES as $key=>$label)<th>{{ $label }}</th>@endforeach
            <th>Action</th>
        </tr></thead><tbody>
            @forelse($rows as $row)
                <tr>
                    @if($page==='transfers')<td><input type="checkbox" form="cc-transfer" name="ids[]" value="{{ $row->id }}" aria-label="Select {{ $row->reference }}"></td>@endif
                    <td><strong>{{ $row->reference }}</strong><small class="inq-subtext">{{ \App\Support\Crm::date($row->created_at) }}</small></td>
                    <td>{{ $row->client_name }}<small class="inq-subtext">{{ $row->client_phone }}</small></td>
                    <td>{{ \App\Support\CallCenter::DEPARTMENTS[$row->department]??$row->department }}</td><td>{{ $row->employee_name??'Unassigned' }}</td><td>{{ ucfirst($row->status) }}</td>
                    @foreach(\App\Support\CallCenter::STAGES as $key=>$label)
                        @php $completed=$row->{$key.'_at'}??null; @endphp
                        <td><span class="cc-chip {{ $completed?'cc-complete':'cc-wait' }}">{{ $completed?'Reported':'Pending' }}</span></td>
                    @endforeach
                    <td><a class="btn tiny" href="{{ route('crm.inquiries.show',$row->id) }}#rems-reviews">Open / review</a></td>
                </tr>
            @empty
                <tr><td colspan="{{ $page==='transfers'?11:10 }}" class="empty">No inquiries match your filters.</td></tr>
            @endforelse
        </tbody></table></div>
        <div class="card-body">{{ $rows->links() }}</div>
    </section>
@endif
@if($page==='transfers')
    @push('scripts')
        <script>
        (()=>{const dept=document.getElementById('cc-destination'),agent=document.getElementById('cc-agent'),all=document.getElementById('cc-select-all'),form=document.getElementById('cc-transfer');const sync=()=>{for(const option of agent.options){if(!option.value)continue;option.disabled=option.dataset.department!==dept.value;option.hidden=option.disabled;}if(agent.selectedOptions[0]?.disabled)agent.value='';};dept.addEventListener('change',sync);sync();all.addEventListener('change',()=>document.querySelectorAll('input[name="ids[]"]').forEach(el=>el.checked=all.checked));form.addEventListener('submit',e=>{if(!document.querySelector('input[name="ids[]"]:checked')){e.preventDefault();alert('Select at least one inquiry.');}else if(!confirm('Transfer the selected inquiries?'))e.preventDefault();});})();
        </script>
    @endpush
@endif
@endsection
