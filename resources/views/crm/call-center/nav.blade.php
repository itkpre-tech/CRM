@if($u->canPermission('call_center.inquiries_view'))
    <a class="department-panel-link {{ request()->routeIs('crm.inquiries.*') ? 'is-active' : '' }}" href="{{ route('crm.inquiries.index') }}">◈ {{ $T('Call Centre Inquiries','استفسارات مركز الاتصال') }}</a>
@endif
@php
    $ccDispatcher=$u->canPermission('call_center.inquiries_view');
    $ccNav=[
        'consultants'=>$ccDispatcher || $u->canPermission('leasing.inquiries_view') || $u->canPermission('selling.inquiries_view'),
        'departments'=>$ccDispatcher || $u->canPermission('call_center.department_review'),
        'followups'=>$ccDispatcher,
        'transfers'=>$ccDispatcher && $u->canPermission('call_center.inquiries_assign'),
        'extensions'=>$u->canPermission('call_center.pbx_view'),
        'reports'=>$ccDispatcher && $u->canPermission('call_center.reports'),
    ];
@endphp
@foreach(\App\Support\CallCenter::PAGES as $key=>$label)
    @if($ccNav[$key])
        <a class="department-panel-link {{ request()->routeIs('crm.call-center.index') && request()->route('page')===$key ? 'is-active' : '' }}" href="{{ route('crm.call-center.index',$key) }}"><span class="panel-link-dot" aria-hidden="true"></span>{{ $label }}</a>
    @endif
@endforeach
