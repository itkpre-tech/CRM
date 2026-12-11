@extends('crm.layout')
@section('title',\App\Support\Crm::t('Inquiries & Distribution','الاستفسارات والتوزيع'))
@section('content')
@php $t=fn($en,$ar)=>\App\Support\Crm::t($en,$ar); $isDispatcher=$dispatcher; @endphp
<div class="page-header inquiry-heading"><div><p class="eyebrow">CALL CENTER / CLIENT INTAKE</p><h1>{{ $isDispatcher?$t('Call Centre Inquiries','استفسارات مركز الاتصال'):($managerDepartment?'Department and assigned inquiries':$t('My Assigned Clients','العملاء المحوّلون إليّ')) }}</h1><p class="subtext">{{ $isDispatcher?$t('Receive, distribute and track every client request from one workspace.','استقبال الاستفسارات وتوزيعها ومتابعتها من شاشة واحدة.'):($managerDepartment?'Your department and your own authorized assignments.':$t('Only inquiries assigned to your employee account are displayed.','تظهر هنا فقط الاستفسارات المخصصة لحسابك الوظيفي.')) }}</p></div>
@if(auth()->user()->canPermission('call_center.inquiries_create'))<a href="{{ route('crm.inquiries.create') }}" class="btn primary">＋ {{ $t('New inquiry','استفسار جديد') }}</a>@endif</div>
@if($isDispatcher && auth()->user()->canPermission('call_center.reports'))
<div class="cc-tools" style="display:flex;gap:8px;margin-bottom:12px;flex-wrap:wrap"><a class="btn" href="{{ route('crm.call-center.index',['page'=>'reports','report'=>'details']+array_intersect_key($filter,array_flip(['department','q','status','priority','followup']))) }}">Inquiry reports / export</a><a class="btn" href="{{ route('crm.call-center.index',['page'=>'reports','report'=>'details','export'=>'csv']+array_intersect_key($filter,array_flip(['department','q','status','priority','followup']))) }}">Export inquiries CSV</a></div>
@endif
<div class="inq-stats">
 <a href="{{ route('crm.inquiries.index') }}" class="inq-stat"><span>{{ $t('Visible inquiries','الاستفسارات المتاحة') }}</span><strong>{{ number_format($counts['all']) }}</strong></a>
 @if($isDispatcher)<a href="{{ route('crm.inquiries.index',['status'=>'new']) }}" class="inq-stat"><span>{{ $t('Awaiting assignment','بانتظار التوزيع') }}</span><strong>{{ number_format($counts['unassigned']) }}</strong></a>@endif
 <a href="{{ route('crm.inquiries.index',['followup'=>'due']) }}" class="inq-stat"><span>{{ $t('Follow-ups due','متابعات مستحقة') }}</span><strong>{{ number_format($counts['due']) }}</strong></a>
</div>
<section class="card inq-box"><div class="card-head"><div><h2>{{ $t('Client queue','قائمة الاستفسارات') }}</h2><small>{{ $t('Search and filter by department, status and priority','ابحث حسب القسم والحالة والأولوية') }}</small></div></div>
 <form method="get" action="{{ route('crm.inquiries.index') }}" class="inq-filters card-body">
  <div class="form-field"><label>{{ $t('Search','بحث') }}</label><input name="q" value="{{ $filter['q']??'' }}" maxlength="100" placeholder="{{ $t('Client name, phone, reference','اسم العميل أو الهاتف أو المرجع') }}"></div>
  <div class="form-field"><label>{{ $t('Department','القسم') }}</label><select name="department"><option value="">{{ $t('All departments','جميع الأقسام') }}</option><option value="leasing" @selected(($filter['department']??'')==='leasing')>Leasing / التأجير</option><option value="selling" @selected(($filter['department']??'')==='selling')>Local Sales / المبيعات المحلية</option></select></div>
  <div class="form-field"><label>{{ $t('Status','الحالة') }}</label><select name="status"><option value="">{{ $t('All statuses','جميع الحالات') }}</option>@foreach(['new','assigned','contacted','qualified','viewing','negotiation','won','lost','closed'] as $st)<option value="{{ $st }}" @selected(($filter['status']??'')===$st)>{{ str_replace('_',' ',ucfirst($st)) }}</option>@endforeach</select></div>
  <div class="form-field"><label>{{ $t('Priority','الأولوية') }}</label><select name="priority"><option value="">{{ $t('All','الكل') }}</option>@foreach(['normal','high','urgent'] as $p)<option value="{{ $p }}" @selected(($filter['priority']??'')===$p)>{{ ucfirst($p) }}</option>@endforeach</select></div>
  <div class="inq-filter-actions"><button class="btn primary" type="submit">⌕ {{ $t('Apply','تطبيق') }}</button><a class="btn" href="{{ route('crm.inquiries.index') }}">{{ $t('Reset','إلغاء') }}</a></div>
 </form>
 <div class="table-wrap"><table class="data-table"><thead><tr><th>{{ $t('Inquiry','الاستفسار') }}</th><th>{{ $t('Client','العميل') }}</th><th>{{ $t('Department','القسم') }}</th><th>{{ $t('Assigned staff','الموظف') }}</th><th>{{ $t('Status / Priority','الحالة / الأولوية') }}</th><th>{{ $t('Next follow-up','المتابعة التالية') }}</th><th></th></tr></thead><tbody>
 @forelse($list as $item)
  <tr><td><strong>{{ $item->reference }}</strong><small class="inq-subtext">{{ \Illuminate\Support\Carbon::parse($item->created_at)->format('d-m-Y') }}</small></td><td><b>{{ $item->client_name }}</b><small class="inq-subtext" dir="ltr">{{ $item->client_phone?:'—' }}</small></td><td>{{ $item->department==='leasing'?$t('Leasing','التأجير'):$t('Local Sales','المبيعات المحلية') }}</td><td>{{ $item->employee_name??$t('Unassigned','لم يوزّع') }}</td><td><span class="inq-pill">{{ ucfirst($item->status) }}</span><span class="inq-priority inq-{{ $item->priority }}">{{ ucfirst($item->priority) }}</span></td><td>{{ $item->next_follow_up?\Illuminate\Support\Carbon::parse($item->next_follow_up)->format('d-m-Y H:i'):'—' }}</td><td><a class="btn tiny" href="{{ route('crm.inquiries.show',$item->id) }}">{{ $t('Open','فتح') }} ↗</a></td></tr>
 @empty<tr><td colspan="7" class="empty">{{ $t('No inquiries matched the filters.','لا توجد استفسارات مطابقة.') }}</td></tr>@endforelse
 </tbody></table></div>
 @if($list->hasPages())<div class="inq-pagination">{{ $list->links() }}</div>@endif
</section>
@endsection
