@extends('crm.layout')
@section('title',$title)
@section('content')
@php
    $u=auth()->user();
    $canWrite=\App\Support\Tools::write($u,$page);
    $isDoc=in_array($page,\App\Support\Tools::DOCS,true);
    $isCorr=in_array($page,\App\Support\Tools::CORRESPONDENCE,true);
    $isSearch=in_array($page,\App\Support\Tools::SEARCH,true);
    $isTransfer=$isSearch && str_ends_with($page,'transfer');
    $url=fn(array $args=[])=>route('crm.tools.index',['page'=>$page]+$args);
    $v=fn($key,$default='')=>old($key,$edit?->$key??$default);
    $mine=fn($row)=>(int)($row->created_by??0)===(int)$u->id;
@endphp
<style>
.tools-card{padding:18px;margin:0 0 18px}.tools-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:14px;align-items:start}.tools-grid .form-field{margin:0}.tools-grid textarea{min-height:80px}.tools-actions{display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin:12px 0}.tools-actions form{display:inline-block}.tools-wide{grid-column:1/-1}.tools-text{white-space:pre-wrap;overflow-wrap:anywhere}.tools-table td{max-width:350px;white-space:normal;overflow-wrap:anywhere}.tools-table .tools-actions{margin:0}.tools-badge{display:inline-block;border:1px solid #bcaa86;border-radius:4px;padding:3px 8px}.tools-overdue{color:#a92121;font-weight:700}.tools-small{font-size:12px}.tools-month{display:grid;grid-template-columns:repeat(7,minmax(70px,1fr));gap:5px}.tools-day{padding:6px;border:1px solid #d8c9b8;min-height:75px;border-radius:4px}.tools-day a{display:block;font-size:12px;margin:3px 0;overflow-wrap:anywhere}@media(max-width:700px){.tools-month{grid-template-columns:repeat(2,minmax(100px,1fr))}}@media print{.tools-no-print,.department-navigation,.department-panel,.topbar,.main-header,.pagination,.sidebar{display:none!important}.tools-card{box-shadow:none!important}.table-wrap{overflow:visible!important}.tools-table{font-size:10px}body{background:white!important;color:black!important}}
</style>
<div class="page-header"><div><p class="eyebrow">TOOLS / REMS WORKSPACE</p><h1>{{ $title }}</h1>
    @if($isDoc)<p class="subtext">Create a numbered reference, then attach the final document. Reuploads preserve file history.</p>
    @elseif($isCorr)<p class="subtext">Internal correspondence with To / CC recipients, approval and read tracking.</p>
    @elseif($isTransfer)<p class="subtext">Transfer selected client or property assignments without changing the original creator. All changes are audited.</p>
    @elseif($page==='planner')<p class="subtext">Personal and shared events, dates, venues and attendees.</p>
    @elseif($page==='reminders')<p class="subtext">Personal and shared reminders. Each recipient tracks their own completion.</p>
    @elseif($page==='sms')<p class="subtext">Send a single SMS to an authorized recipient through the configured gateway. Accepted does not mean delivered.</p>
    @endif
</div></div>
<div class="tools-actions tools-no-print">
    @foreach(\App\Support\Tools::PAGES as $key=>$label)
        @if(\App\Support\Tools::can($u,$key))
            <a class="btn tiny {{ $key===$page?'primary':'' }}" href="{{ $key==='reports'?route('crm.tools.reports'):route('crm.tools.index',$key) }}">{{ $label }}</a>
        @endif
    @endforeach
</div>
@if($page==='web-mail')
    <section class="card tools-card"><h2>Company Web Mail</h2><p>Open the company's verified webmail service in a separate tab. Sign in directly with your email provider. CRM does not collect email passwords.</p>
        @if($webmail)
            <a class="btn primary" href="{{ $webmail }}" target="_blank" rel="noopener noreferrer">Open Web Mail</a>
        @else
            <p class="subtext">Web Mail is not configured. Ask your administrator to set TOOLS_WEBMAIL_URL to the verified HTTPS service URL and clear the configuration cache.</p>
        @endif
    </section>
@else
    @if($detail && $isDoc)
        <section class="card tools-card"><h2>{{ \App\Support\Tools::reference($detail) }} — {{ $detail->title }}</h2>
            <p>Date: {{ \App\Support\Crm::date($detail->document_date) }} · Status: {{ $detail->status }} · Type: {{ $detail->document_type }}</p>
            <p>To: {{ $detail->recipient }} {{ $detail->recipient_number }}</p>
            <p class="tools-text">{{ $detail->recipient_details }}</p><p class="tools-text">{{ $detail->description }}</p>
            <h3>Uploaded file versions</h3>
            @forelse($files as $file)
                <div class="tools-actions"><a class="btn" href="{{ route('crm.tools.document.download',[$page,$detail->id,$file->id]) }}">Download {{ $file->original_name }}</a><span>{{ \App\Support\Crm::date($file->created_at) }}</span></div>
            @empty
                <p>No file uploaded. This reference is a draft.</p>
            @endforelse
            @if($canWrite && $detail->status!=='archived')
                <form class="tools-actions tools-no-print" method="post" enctype="multipart/form-data" action="{{ route('crm.tools.document.upload',[$page,$detail->id]) }}">
                    @csrf
                    <label>Final file (max 10 MB) <input type="file" name="file" accept=".pdf,.doc,.docx,.xls,.xlsx,.txt,.png,.jpg,.jpeg" required></label><button type="submit" class="btn primary">Upload / Reupload</button>
                </form>
            @endif
            <div class="tools-actions tools-no-print"><button type="button" class="btn" onclick="window.print()">Print reference</button><a class="btn" href="{{ $url() }}">Back</a></div>
        </section>
    @elseif($detail && $isCorr)
        <section class="card tools-card"><h2>{{ $detail->title }}</h2><p>{{ \App\Support\Crm::date($detail->document_date) }} · From user #{{ $detail->created_by }} · {{ $detail->status }}</p><p class="tools-text">{{ $detail->body }}</p>
            @if($detail->review_note)<p class="tools-text">Review: {{ $detail->review_note }}</p>@endif
            <div class="table-wrap"><table class="data-table"><thead><tr><th>Recipient</th><th>Type</th><th>Read at</th></tr></thead><tbody>
            @foreach($recipients as $person)
                <tr><td>{{ $person->name }}</td><td>{{ $person->recipient_type }}</td><td>{{ \App\Support\Crm::date($person->read_at??'Unread') }}</td></tr>
            @endforeach
            </tbody></table></div>
            @if($detail->status==='pending' && !$mine($detail) && $u->canPermission('tools.correspondence_review'))
                <form method="post" class="tools-grid tools-no-print" action="{{ route('crm.tools.correspondence.review',[$page,$detail->id]) }}">
                    @csrf
                    <div class="form-field"><label>Decision<select name="decision" required><option value="approved">Approve</option><option value="rejected">Reject</option></select></label></div>
                    <div class="form-field"><label>Review remarks (required for rejection)<textarea name="note" maxlength="4000"></textarea></label></div><div><button class="btn primary">Save decision</button></div>
                </form>
            @endif
            @if($detail->status==='approved' && $recipients->contains(fn($p)=>(int)$p->user_id===(int)$u->id && !$p->read_at))
                <form class="tools-no-print" method="post" action="{{ route('crm.tools.correspondence.read',[$page,$detail->id]) }}">@csrf <button class="btn primary">Mark as read</button></form>
            @endif
            <div class="tools-actions tools-no-print"><button class="btn" type="button" onclick="window.print()">Print</button><a class="btn" href="{{ $url() }}">Back</a></div>
        </section>
    @endif
    @if($canWrite && !$isSearch && $page!=='sms' && !$detail)
        <section class="card tools-card tools-no-print"><h2>{{ $edit?'Edit':'Create' }} {{ $title }}</h2>
            @php
                $formAction=$isDoc?($edit?route('crm.tools.document.update',[$page,$edit->id]):route('crm.tools.document.store',$page)):
                    ($isCorr?($edit?route('crm.tools.correspondence.update',[$page,$edit->id]):route('crm.tools.correspondence.store',$page)):
                    ($page==='daily-report'?($edit?route('crm.tools.daily.update',$edit->id):route('crm.tools.daily.store')):
                    ($edit?route('crm.tools.personal.update',[$page,$edit->id]):route('crm.tools.personal.store',$page))));
            @endphp
            <form method="post" action="{{ $formAction }}" class="tools-grid">
                @csrf
                @if($edit)
                    @method('PUT')
                @endif
                @if($isDoc || $isCorr)
                    <div class="form-field"><label>Document date<input type="date" name="document_date" value="{{ $v('document_date',now()->toDateString()) }}" required></label></div>
                @elseif($page==='daily-report')
                    <div class="form-field"><label>Report date<input type="date" name="report_date" value="{{ $v('report_date',now()->toDateString()) }}" required></label></div>
                    <div class="form-field"><label>Client (optional)<select name="contact_id"><option value="">None</option>
                        @foreach($contacts as $contact)
                            <option value="{{ $contact->id }}" @selected((string)$v('contact_id')===(string)$contact->id)>{{ $contact->name }} (#{{ $contact->id }})</option>
                        @endforeach
                    </select></label></div>
                @else
                    @php($timeKey=$page==='reminders'?'due_at':'starts_at')
                    <div class="form-field"><label>{{ $page==='reminders'?'Due date / time':'Event date / time' }} (Dubai)<input type="datetime-local" name="{{ $timeKey }}" value="{{ old($timeKey,$edit?str_replace(' ','T',substr($edit->$timeKey,0,16)):now()->addHour()->format('Y-m-d\TH:i')) }}" required></label></div>
                @endif
                @if($page!=='reminders')
                    <div class="form-field"><label>Subject / heading<input name="title" maxlength="255" value="{{ $v('title') }}" required></label></div>
                @endif
                @if($isDoc)
                    <div class="form-field"><label>Document type<input name="document_type" maxlength="100" value="{{ $v('document_type',$page==='my-documents'?'':$title) }}"></label></div>
                    <div class="form-field"><label>To name<input name="recipient" maxlength="190" value="{{ $v('recipient') }}"></label></div>
                    <div class="form-field"><label>To contact / reference number<input name="recipient_number" maxlength="100" value="{{ $v('recipient_number') }}"></label></div>
                    <div class="form-field"><label>Recipient details<textarea name="recipient_details" maxlength="4000">{{ $v('recipient_details') }}</textarea></label></div>
                    <div class="form-field tools-wide"><label>Description<textarea name="description" maxlength="10000">{{ $v('description') }}</textarea></label></div>
                @else
                    @if($page==='planner')
                        <div class="form-field"><label>Event type<input name="event_type" maxlength="100" value="{{ $v('event_type','Meeting') }}" required></label></div>
                        <div class="form-field"><label>Venue<input name="venue" maxlength="255" value="{{ $v('venue') }}"></label></div>
                        <div class="form-field"><label>Priority<select name="priority" required>
                            @foreach(['low','normal','high','urgent'] as $priority)
                                <option value="{{ $priority }}" @selected($v('priority','normal')===$priority)>{{ ucfirst($priority) }}</option>
                            @endforeach
                        </select></label><input type="hidden" name="private" value="0"><label><input type="checkbox" name="private" value="1" @checked((bool)$v('private',true))> Private — only organizer and attendees</label></div>
                        @if(!$edit)
                            <div class="form-field"><label>Repeat until (optional)<input type="date" name="repeat_until" value="{{ old('repeat_until') }}"></label><label>Repeat every N days<input type="number" name="repeat_days" min="1" max="365" value="{{ old('repeat_days',1) }}"></label></div>
                        @endif
                    @endif
                    <div class="form-field tools-wide"><label>{{ $page==='reminders'?'Reminder description':'Details' }}<textarea name="body" rows="4" maxlength="{{ $isCorr?20000:10000 }}" @required($page!=='planner')>{{ $v('body') }}</textarea></label></div>
                    @if($isCorr || in_array($page,['planner','reminders'],true))
                        @include('crm.tools.recipients',['prefix'=>'','picked'=>$selected,'recipientLabel'=>$isCorr?'To recipients':'Share with users'])
                        @if($isCorr)
                            @include('crm.tools.recipients',['prefix'=>'cc_','picked'=>$selectedCc,'recipientLabel'=>'CC recipients'])
                        @endif
                    @endif
                @endif
                <div class="tools-actions tools-wide"><button class="btn primary" type="submit">{{ $isDoc?'Save draft':($isCorr?'Submit for approval':'Save') }}</button><a class="btn" href="{{ $url() }}">Cancel / Reset</a></div>
            </form>
        </section>
    @endif
    @if($page==='sms')
        <section class="card tools-card tools-no-print"><h2>Compose SMS</h2>
            @if(!config('call_center.sms_url') || !config('call_center.sms_success'))
                <p>Gateway is not configured. Configure CALL_CENTER_SMS_URL and CALL_CENTER_SMS_SUCCESS before sending.</p>
            @else
                <form method="post" action="{{ route('crm.tools.sms.send') }}" class="tools-grid">
                    @csrf
                    <input type="hidden" name="request_token" value="{{ old('request_token',(string)\Illuminate\Support\Str::uuid()) }}">
                    <div class="form-field"><label>Recipient type<select name="recipient_type" required>
                        <option value="contact" @selected(old('recipient_type','contact')==='contact')>Consented client</option>
                        @if($u->canPermission('tools.sms_staff'))
                            <option value="employee" @selected(old('recipient_type')==='employee')>Staff member</option>
                        @endif
                        @if($u->canPermission('tools.sms_external'))
                            <option value="manual" @selected(old('recipient_type')==='manual')>Manual number</option>
                        @endif
                    </select></label></div>
                    <div class="form-field"><label>Contact (if selected)<select name="contact_id"><option value="">Select</option>
                        @foreach($contacts as $contact)
                            <option value="{{ $contact->id }}" @selected((string)old('contact_id')===(string)$contact->id)>{{ $contact->name }} — {{ $contact->phone }}</option>
                        @endforeach
                    </select></label></div>
                    @if($u->canPermission('tools.sms_staff'))
                        <div class="form-field"><label>Employee (if selected)<select name="employee_id"><option value="">Select</option>
                            @foreach($staff as $person)
                                <option value="{{ $person->id }}" @selected((string)old('employee_id')===(string)$person->id)>{{ $person->name }} — {{ $person->department }}</option>
                            @endforeach
                        </select></label></div>
                    @endif
                    @if($u->canPermission('tools.sms_external'))
                        <div class="form-field"><label>Manual phone (if selected)<input name="phone" maxlength="40" value="{{ old('phone') }}"></label></div>
                        <div class="form-field"><label>Manual recipient consent / authorization evidence<textarea name="consent_note" maxlength="1000">{{ old('consent_note') }}</textarea></label></div>
                    @endif
                    <div class="form-field"><label>Message<textarea name="body" maxlength="1000" required>{{ old('body') }}</textarea></label></div>
                    <div class="tools-wide"><label><input type="checkbox" name="confirm" value="1" required> Confirm this single message, correct recipient and required consent / staff authorization.</label><div class="tools-actions"><button class="btn primary">Send SMS</button></div></div>
                </form>
            @endif
        </section>
    @endif
    @if($page==='planner')
        <section class="card tools-card"><h2>Company / personal calendar — {{ $month->format('F Y') }}</h2>
            <div class="tools-actions tools-no-print"><a class="btn" href="{{ $url(['month'=>$month->copy()->subMonth()->format('Y-m')]) }}">Previous</a><a class="btn" href="{{ $url(['month'=>now()->format('Y-m')]) }}">Today</a><a class="btn" href="{{ $url(['month'=>$month->copy()->addMonth()->format('Y-m')]) }}">Next</a></div>
            <div class="tools-month">
                @foreach(['Mon','Tue','Wed','Thu','Fri','Sat','Sun'] as $dayName)
                    <strong class="tools-small">{{ $dayName }}</strong>
                @endforeach
                @for($blank=1;$blank<$month->dayOfWeekIso;$blank++)
                    <div class="tools-day" aria-hidden="true"></div>
                @endfor
                @for($day=1;$day<=$month->daysInMonth;$day++)
                    @php($dayDate=$month->copy()->day($day)->toDateString())
                    <div class="tools-day"><a href="{{ $url(['month'=>$month->format('Y-m'),'from'=>$dayDate,'to'=>$dayDate]) }}"><strong>{{ $day }}</strong></a>
                        @if($calendar->get($dayDate))
                            <a href="{{ $url(['month'=>$month->format('Y-m'),'from'=>$dayDate,'to'=>$dayDate]) }}">{{ $calendar->get($dayDate) }} event(s)</a>
                        @endif
                    </div>
                @endfor
            </div>
        </section>
    @endif
    <section class="card tools-card">
        <div class="tools-no-print"><h2>{{ $title }} register</h2>
            <form method="get" action="{{ $url() }}" class="tools-grid">
                @if($page==='planner')<input type="hidden" name="month" value="{{ $month->format('Y-m') }}">@endif
                <div class="form-field"><label>Search<input name="q" value="{{ $f['q']??'' }}" maxlength="150"></label></div>
                @if($isSearch)
                    <div class="form-field"><label>Assigned user<select name="owner"><option value="">All</option>
                        @foreach($users as $person)
                            <option value="{{ $person->id }}" @selected((string)($f['owner']??'')===(string)$person->id)>{{ $person->name }}</option>
                        @endforeach
                    </select></label></div>
                    <div class="form-field"><label>Type<input name="kind" value="{{ $f['kind']??'' }}" maxlength="100"></label></div>
                    @if(str_starts_with($page,'property'))
                        <div class="form-field"><label>Country<input name="country" value="{{ $f['country']??'' }}" maxlength="190"></label></div>
                        <div class="form-field"><label>City<input name="city" value="{{ $f['city']??'' }}" maxlength="190"></label></div>
                        <div class="form-field"><label>Class<input name="property_class" value="{{ $f['property_class']??'' }}" maxlength="190"></label></div>
                        <div class="form-field"><label>Project<select name="project_id"><option value="">All</option>
                            @foreach($projects as $project)
                                <option value="{{ $project->id }}" @selected((string)($f['project_id']??'')===(string)$project->id)>{{ $project->name }}</option>
                            @endforeach
                        </select></label></div>
                        <div class="form-field"><label>Available for<select name="availability"><option value="">All</option>
                            @foreach(['sale','lease','both'] as $availability)
                                <option value="{{ $availability }}" @selected(($f['availability']??'')===$availability)>{{ ucfirst($availability) }}</option>
                            @endforeach
                        </select></label></div>
                        <div class="form-field"><label>Status<input name="state" value="{{ $f['state']??'' }}" maxlength="30"></label></div><div class="form-field"><label>Min. price<input type="number" step="0.01" min="0" name="min_price" value="{{ $f['min_price']??'' }}"></label></div><div class="form-field"><label>Max. price<input type="number" step="0.01" min="0" name="max_price" value="{{ $f['max_price']??'' }}"></label></div>
                    @endif
                @else
                    @if($page==='daily-report' && $u->canPermission('tools.daily_review'))
                        <div class="form-field"><label>Author<select name="owner"><option value="">All</option>
                            @foreach($users as $person)
                                <option value="{{ $person->id }}" @selected((string)($f['owner']??'')===(string)$person->id)>{{ $person->name }}</option>
                            @endforeach
                        </select></label></div>
                        <div class="form-field"><label>Department<select name="department"><option value="">All</option>
                            @foreach($departments as $department)
                                <option value="{{ $department }}" @selected(($f['department']??'')===$department)>{{ $department }}</option>
                            @endforeach
                        </select></label></div>
                    @endif
                    <div class="form-field"><label>From<input type="date" name="from" value="{{ $f['from']??'' }}"></label></div><div class="form-field"><label>To<input type="date" name="to" value="{{ $f['to']??'' }}"></label></div>
                    <div class="form-field"><label>Status<select name="state"><option value="">All</option>
                        @foreach($isDoc?['draft','issued','archived']:($isCorr?['pending','approved','rejected']:($page==='sms'?['pending','accepted','unknown']:['active','cancelled','archived'])) as $state)
                            <option value="{{ $state }}" @selected(($f['state']??'')===$state)>{{ ucfirst($state) }}</option>
                        @endforeach
                    </select></label></div>
                @endif
                <div class="tools-actions tools-wide"><button class="btn primary">Filter</button><a class="btn" href="{{ $url() }}">Reset</a><a class="btn" href="{{ $url(array_merge(\Illuminate\Support\Arr::except($f,['view','edit']),['export'=>'csv'])) }}">Export CSV</a><button class="btn" type="button" onclick="window.print()">Print</button></div>
            </form>
        </div>
        @if($isTransfer)
            <form id="tools-transfer" method="post" action="{{ route('crm.tools.transfer',$page) }}" class="tools-grid tools-no-print">
                @csrf
                <div class="form-field"><label>From user<select name="from_user_id"><option value="">Unassigned</option>
                    @foreach($users as $person)
                        <option value="{{ $person->id }}" @selected((string)old('from_user_id',$f['owner']??'')===(string)$person->id)>{{ $person->name }}</option>
                    @endforeach
                </select></label></div>
                <div class="form-field"><label>To user<select name="to_user_id" required><option value="">Select destination</option>
                    @foreach($users as $person)
                        <option value="{{ $person->id }}" @selected((string)old('to_user_id')===(string)$person->id)>{{ $person->name }}</option>
                    @endforeach
                </select></label></div>
                <div class="form-field"><label>Reason<textarea name="reason" maxlength="4000" required>{{ old('reason') }}</textarea></label></div>
                <div class="tools-wide"><p>For Selling clients, all their Selling properties are transferred together. Selling properties must remain assigned to their client's consultant.</p><label><input type="checkbox" name="confirm" value="1" required> Confirm selected records and destination.</label><div class="tools-actions"><button class="btn primary">Transfer checked records</button></div></div>
            </form>
        @endif
        <div class="table-wrap"><table class="data-table tools-table"><thead><tr>
            @if($isTransfer)<th>Select</th>@endif
            @foreach($columns as $label)<th>{{ $label }}</th>@endforeach
            <th class="tools-no-print">Actions</th></tr></thead><tbody>
        @forelse($rows as $row)
            <tr>
                @if($isTransfer)<td><input form="tools-transfer" type="checkbox" name="ids[]" value="{{ $row->id }}" aria-label="Select record {{ $row->id }}"></td>@endif
                @foreach($columns as $key=>$label)
                    <td class="{{ $page==='reminders'&&$key==='due_at'&&$row->status==='active'&&!$row->completed_at&&\Illuminate\Support\Carbon::parse($row->due_at)->isPast()?'tools-overdue':'' }}">
                        @if($key==='reference_display')
                            {{ \App\Support\Tools::reference($row) }}
                        @elseif($key==='custodian_id')
                            {{ $users->firstWhere('id',$row->$key)?->name??($row->$key??'Unassigned') }}
                        @else
                            <span class="tools-text">{{ \App\Support\Crm::reportValue($key, $row->$key ?? '—') }}</span>
                        @endif
                    </td>
                @endforeach
                <td class="tools-no-print"><div class="tools-actions">
                    @if($isSearch && $u->canResource(str_starts_with($page,'client')?'contacts':'properties','view'))
                        <a class="btn tiny" href="{{ route('crm.resource.show',[str_starts_with($page,'client')?'contacts':'properties',$row->id]) }}">View CRM record</a>
                    @endif
                    @if($isDoc || $isCorr)
                        <a class="btn tiny" href="{{ $url(['view'=>$row->id]) }}">View</a>
                    @endif
                    @if($canWrite && (($isDoc&&$row->status==='draft')||($isCorr&&$mine($row)&&in_array($row->status,['pending','rejected'],true))||(in_array($page,['daily-report','reminders','planner'],true)&&$mine($row)&&$row->status==='active')))
                        <a class="btn tiny" href="{{ $url(['edit'=>$row->id]) }}">Edit</a>
                    @endif
                    @if($canWrite && $isDoc && $row->status!=='archived')
                        <form method="post" action="{{ route('crm.tools.document.archive',[$page,$row->id]) }}" onsubmit="return confirm('Archive this reference?')">@csrf <button class="btn tiny">Archive</button></form>
                    @elseif($canWrite && $page==='daily-report' && $mine($row) && $row->status==='active')
                        <form method="post" action="{{ route('crm.tools.daily.archive',$row->id) }}" onsubmit="return confirm('Archive this report?')">@csrf <button class="btn tiny">Archive</button></form>
                    @elseif($canWrite && in_array($page,['planner','reminders'],true) && $row->status==='active')
                        @if($page==='reminders')
                            <form method="post" action="{{ route('crm.tools.personal.action',[$page,$row->id]) }}">@csrf <input type="hidden" name="action" value="{{ $row->completed_at?'reopen':'complete' }}"><button class="btn tiny">{{ $row->completed_at?'Reopen':'Complete' }}</button></form>
                        @endif
                        @if($mine($row))
                            <form method="post" action="{{ route('crm.tools.personal.action',[$page,$row->id]) }}" onsubmit="return confirm('Cancel this record?')">@csrf <input type="hidden" name="action" value="cancel"><button class="btn tiny">Cancel</button></form>
                        @endif
                    @endif
                </div></td>
            </tr>
        @empty
            <tr><td colspan="{{ count($columns)+($isTransfer?2:1) }}">No records found.</td></tr>
        @endforelse
        </tbody></table></div>{{ $rows->links() }}
    </section>
    @if($isTransfer)
        <section class="card tools-card"><h2>Transfer history</h2><div class="table-wrap"><table class="data-table"><thead><tr><th>Record ID</th><th>From user</th><th>To user</th><th>Transferred by</th><th>Reason</th><th>Date</th></tr></thead><tbody>
            @forelse($history as $event)
                <tr><td>{{ $event->record_id }}</td><td>{{ $event->from_user_id??'Unassigned' }}</td><td>{{ $event->to_user_id }}</td><td>{{ $event->created_by }}</td><td>{{ $event->reason }}</td><td>{{ \App\Support\Crm::date($event->created_at) }}</td></tr>
            @empty
                <tr><td colspan="6">No transfers yet.</td></tr>
            @endforelse
        </tbody></table></div>{{ $history->links() }}</section>
    @endif
    @if($page==='my-documents')
        <section class="card tools-card"><h2>My existing CRM uploads</h2><div class="table-wrap"><table class="data-table"><thead><tr><th>Title</th><th>File</th><th>Created</th><th>Download</th></tr></thead><tbody>
            @forelse($existing as $file)
                <tr><td>{{ $file->title }}</td><td>{{ $file->original_name }}</td><td>{{ \App\Support\Crm::date($file->created_at) }}</td><td><a class="btn tiny" href="{{ route('crm.tools.existing.download',$file->id) }}">Download</a></td></tr>
            @empty
                <tr><td colspan="4">No existing uploads.</td></tr>
            @endforelse
        </tbody></table></div>{{ $existing->links() }}</section>
    @endif
@endif
@endsection
