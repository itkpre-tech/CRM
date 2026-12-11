<!doctype html>
@php
    $ar = \App\Support\Crm::ar();
    $T = fn ($en, $arText) => \App\Support\Crm::t($en, $arText);
    $u = auth()->user();
    // V13: icons are local inline SVG symbols; no external icon service or JS dependency.
    $navIcons = [
        'admin'=>'shield', 'accounting'=>'calculator', 'hr'=>'users',
        'assets'=>'package', 'call_center'=>'headphones', 'pm'=>'building',
        'instalments'=>'receipt', 'complaints'=>'message', 'leasing'=>'key',
        'selling'=>'home', 'marketing'=>'megaphone', 'medco'=>'hardhat', 'tools'=>'layers',
    ];
    // V12: presentation-only grouping. Keep the original resource modules and RBAC unchanged.
    $availableSections = collect(config('crm.sections', []))
        ->filter(fn ($section) => $u->canModule($section['key']))->values();
    $adminResources = $availableSections
        ->filter(fn ($section) => $section['key'] === 'admin')
        ->flatMap(fn ($section) => $section['resources'])->unique()->values()->all();
    $sections = $availableSections
        ->map(fn ($section) => $section['key'] === 'admin'
            ? array_replace($section, ['resources' => $adminResources]) : $section)->values();
    // Operations and departmental reports are already available to authenticated staff.
    // Group these under Admin Tools without granting additional access to admin-only screens.
    if (!$sections->contains('key', 'admin')) {
        $adminDefinition = collect(config('crm.sections', []))->firstWhere('key', 'admin');
        if ($adminDefinition) $sections->prepend(array_replace($adminDefinition, ['resources' => $adminResources]));
    }
    $navigationAliases = \Illuminate\Support\Facades\DB::table('rems_admin_aliases')->where('active',true)->get()->keyBy('target');
    $navLabel = fn($key,$default) => $navigationAliases->get($key)?->alias ?? $default;
    $navDescription = fn($key) => $navigationAliases->get($key)?->description ?? '';
    $currentResource = request()->route('resource');
    $employeeUi = $currentResource === 'employees';
    $employeeDirectory = $employeeUi && request()->routeIs('crm.resource.index', 'crm.resource.employees.inactive');
    $shortVisitApprovals = request()->routeIs('crm.hr.workflow') && request()->route('page') === 'approvals' && (request()->query('kind') ?? 'short') === 'short';
    $useEmployeeTheme = $shortVisitApprovals || $employeeUi || $currentResource === 'leave_requests' || request()->routeIs('crm.hr.overview', 'crm.hr.attendance.index', 'crm.hr.reports.attendance-summary', 'crm.hr.reports.attendance-details', 'crm.hr.reports.daily', 'crm.hr.attendance.print.preview', 'crm.hr.attendance.employee-month', 'crm.hr.reports.employees', 'crm.hr.reports.alerts', 'crm.hr.reports.performance', 'crm.hr.reports.register-summary', 'crm.hr.reports.leave-summary', 'crm.hr.reports.employee-leave-details', 'crm.hr.leave-approval.*');
    $useHrContentSpacing = $useEmployeeTheme || request()->routeIs('crm.hr.reports.index', 'crm.hr.reports.employee-details', 'crm.hr.reports.employees');
    $currentSection = $sections->first(function ($section) use ($currentResource, $u) {
        return ($currentResource && in_array($currentResource, $section['resources']))
            || ($section['key'] === 'admin' && request()->routeIs('crm.users*', 'crm.documents*', 'crm.audit', 'crm.roles*', 'crm.operations', 'crm.reports', 'crm.rems-admin.*'))
            || ($section['key'] === 'accounting' && request()->routeIs('crm.finance.*','crm.petty.*','crm.accounting.*','crm.pdc.*','crm.accounts.*'))
            || ($section['key'] === 'call_center' && (request()->routeIs('crm.call-center.*') || (request()->routeIs('crm.inquiries.*') && ($u->canPermission('call_center.inquiries_view') || $u->canPermission('call_center.department_review')))))
            || ($section['key'] === 'leasing' && (request()->routeIs('crm.deals.*') || (request()->routeIs('crm.inquiries.*') && !$u->canPermission('call_center.inquiries_view') && $u->canPermission('leasing.inquiries_view'))))
            || ($section['key'] === 'tools' && request()->routeIs('crm.tools.*'))
            || ($section['key'] === 'selling' && request()->routeIs('crm.selling.*'))
            || ($section['key'] === 'selling' && request()->routeIs('crm.inquiries.*') && !$u->canPermission('call_center.inquiries_view') && $u->canPermission('selling.inquiries_view'))
            || ($section['key'] === 'marketing' && request()->routeIs('crm.marketing.*'))
            || ($section['key'] === 'complaints' && request()->routeIs('crm.complaints.*'))
            || ($section['key'] === 'instalments' && request()->routeIs('crm.installments.*'))
            || ($section['key'] === 'assets' && request()->routeIs('crm.assets.*'))
            || ($section['key'] === 'hr' && request()->routeIs('crm.hr.*'))
            || ($section['key'] === 'pm' && request()->routeIs('crm.pm.*','crm.property.overview'));
    });
    $isDashboard = request()->routeIs('crm.dashboard');
    $isReports = request()->routeIs('crm.reports');
    $isOperations = request()->routeIs('crm.operations');
    $alerts = \App\Services\AttentionAlerts::forUser($u);
    $alertsTotal = array_sum(array_column($alerts, 'count'));
@endphp
<html lang="{{ $ar ? 'ar' : 'en' }}" dir="{{ $ar ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Dashboard') | Kings Palace CRM</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;500;600;700;800&family=DM+Sans:wght@400;500;600;700;800&family=Playfair+Display:wght@500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('assets/css/crm.css') }}?v=roles8">
    <link rel="stylesheet" href="{{ asset('assets/css/accounting-v10.css') }}?v=1">
    <link rel="stylesheet" href="{{ asset('assets/css/inquiries-v11.css') }}?v=1">
    <link rel="stylesheet" href="{{ asset('assets/css/nav-v12.css') }}?v=12.1">
    <link rel="stylesheet" href="{{ asset('assets/css/premium-v13.css') }}?v=13.0">
    @if(request()->routeIs('crm.hr.*'))<link rel="stylesheet" href="{{ asset('assets/css/hr-v21.css') }}?v=21.0">@endif
    @if($useHrContentSpacing)
        <link rel="stylesheet" href="{{ asset('assets/css/employees-phase114.css') }}?v=12.14">
    @endif
    <link rel="stylesheet" href="{{ asset('assets/css/navigation-phase114.css') }}?v=11.7">
    <link rel="stylesheet" href="{{ asset('assets/css/crm-date-fields.css') }}?v=1">
    <script src="{{ asset('assets/js/crm-date-fields.js') }}?v=1" defer></script>
</head>
<body class="{{ $useEmployeeTheme ? 'employees-ui' : '' }}">
<a class="kp-skip-link" href="#main-content">{{ $T('Skip to main content', 'تجاوز إلى المحتوى الرئيسي') }}</a>
<svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" class="kp-symbols" width="0" height="0" focusable="false">
 <symbol id="kp-ico-dashboard" viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="9" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="16" width="7" height="5" rx="1.5"/></symbol>
 <symbol id="kp-ico-shield" viewBox="0 0 24 24"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10Z"/><path d="m9 12 2 2 4-4"/></symbol>
 <symbol id="kp-ico-calculator" viewBox="0 0 24 24"><rect x="4" y="2" width="16" height="20" rx="2"/><path d="M8 6h8M8 11h2m4 0h2M8 15h2m4 0h2M8 19h2m4 0h2"/></symbol>
 <symbol id="kp-ico-users" viewBox="0 0 24 24"><circle cx="9" cy="8" r="3"/><path d="M3 20v-2a6 6 0 0 1 12 0v2H3Zm14-15a3 3 0 0 1 0 6m1 3a5 5 0 0 1 3 4v2h-4"/></symbol>
 <symbol id="kp-ico-headphones" viewBox="0 0 24 24"><path d="M4 13V11a8 8 0 0 1 16 0v2"/><rect x="3" y="12" width="4" height="7" rx="2"/><rect x="17" y="12" width="4" height="7" rx="2"/><path d="M19 19a5 5 0 0 1-5 3h-2"/></symbol>
 <symbol id="kp-ico-building" viewBox="0 0 24 24"><rect x="4" y="3" width="16" height="18" rx="1.5"/><path d="M9 21v-5h6v5M8 7h2m4 0h2M8 11h2m4 0h2"/></symbol>
 <symbol id="kp-ico-package" viewBox="0 0 24 24"><path d="m12 2 9 5-9 5-9-5 9-5ZM3 7v10l9 5 9-5V7M12 12v10"/></symbol>
 <symbol id="kp-ico-receipt" viewBox="0 0 24 24"><path d="M5 3h14v19l-3-2-4 2-4-2-3 2V3ZM9 8h6M9 12h6M9 16h3"/></symbol>
 <symbol id="kp-ico-message" viewBox="0 0 24 24"><path d="M21 11.5a8.5 8.5 0 0 1-8.5 8.5 9 9 0 0 1-4-.9L3 21l1.9-5.5a9 9 0 0 1-.9-4A8.5 8.5 0 1 1 21 11.5Z"/><path d="M8 11.5h9M8 15h6"/></symbol>
 <symbol id="kp-ico-key" viewBox="0 0 24 24"><circle cx="8" cy="15" r="4"/><path d="m11 12 9-9 2 2-3 3 2 2-3 3-2-2-3 3"/></symbol>
 <symbol id="kp-ico-home" viewBox="0 0 24 24"><path d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1h-5v-7H9v7H4a1 1 0 0 1-1-1V10Z"/></symbol>
 <symbol id="kp-ico-megaphone" viewBox="0 0 24 24"><path d="M3 11v3a2 2 0 0 0 2 2h3l2 5h3l-2-5 9 4V5L8 9H5a2 2 0 0 0-2 2Z"/></symbol>
 <symbol id="kp-ico-hardhat" viewBox="0 0 24 24"><path d="M4 15a8 8 0 0 1 16 0m-11 0V8m6 7V8M2 16h20v2H2v-2Z"/></symbol>
 <symbol id="kp-ico-layers" viewBox="0 0 24 24"><path d="m12 2 9 5-9 5-9-5 9-5Zm-9 10 9 5 9-5M3 17l9 5 9-5"/></symbol>
 <symbol id="kp-ico-search" viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="m16 16 5 5"/></symbol>
 <symbol id="kp-ico-bell" viewBox="0 0 24 24"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9Zm-8 13h4"/></symbol>
 <symbol id="kp-ico-rows" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="4" rx="1"/><rect x="3" y="10" width="18" height="4" rx="1"/><rect x="3" y="16" width="18" height="4" rx="1"/></symbol>
 <symbol id="kp-ico-chevron" viewBox="0 0 24 24"><path d="m6 9 6 6 6-6"/></symbol>
 <symbol id="kp-ico-arrow" viewBox="0 0 24 24"><path d="M5 12h14m-7-7 7 7-7 7"/></symbol>
 <symbol id="kp-ico-file" viewBox="0 0 24 24"><path d="M6 2h8l5 5v15H6a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2Zm8 0v5h5M8 12h8M8 16h8"/></symbol>
 <symbol id="kp-ico-briefcase" viewBox="0 0 24 24"><rect x="3" y="7" width="18" height="14" rx="2"/><path d="M8 7V5a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2M3 13h18"/></symbol>
 <symbol id="kp-ico-chart" viewBox="0 0 24 24"><path d="M4 20V4M4 20h17M8 16l4-5 4 3 4-8"/></symbol>
 <symbol id="kp-ico-phone" viewBox="0 0 24 24"><path d="M5 3h4l2 5-3 2a15 15 0 0 0 6 6l2-3 5 2v4c0 1-1 2-2 2C10 21 3 14 3 5c0-1 1-2 2-2Z"/></symbol>
 <symbol id="kp-ico-mail" viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 6 9 7 9-7"/></symbol>
 <symbol id="kp-ico-calendar" viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4m10-4v4M3 10h18m-13 5 3 3 5-5"/></symbol>
 <symbol id="kp-ico-clock" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></symbol>
</svg>
<div class="shell global-shell" id="shell">
    <header class="global-header" id="global-header">
        <div class="global-topline{{ $employeeDirectory ? ' global-topline-directory' : '' }}">
            <a class="brand global-brand" href="{{ route('crm.dashboard') }}" aria-label="Kings Palace CRM - Dashboard">
                <img src="{{ asset('assets/images/logo.svg') }}" alt="">
                <span><strong>KINGS PALACE</strong><small>REAL ESTATE · PRIVATE CRM</small></span>
            </a>
            <div class="global-header-actions">
                <button class="header-search" type="button" id="openQuickSearch" aria-label="{{ $T('Find a page, Ctrl+K', 'البحث عن صفحة') }}" aria-haspopup="dialog" aria-controls="quickSearchDialog">
                    <svg class="kp-ui-icon" aria-hidden="true"><use href="#kp-ico-search"/></svg><span class="header-search-label">{{ $T('Search modules', 'بحث في الأقسام') }}</span><kbd>Ctrl K</kbd>
                </button>
                <details class="alert-menu" id="alertMenu">
                    <summary class="alert-toggle" aria-label="{{ $T('Operational reminders', 'تنبيهات العمل') }}" title="{{ $T('Operational reminders', 'تنبيهات العمل') }}">
                        <svg class="kp-ui-icon" aria-hidden="true"><use href="#kp-ico-bell"/></svg>
                        @if($alertsTotal > 0)<span class="alert-counter">{{ $alertsTotal > 99 ? '99+' : $alertsTotal }}</span>@endif
                    </summary>
                    <div class="alert-popover">
                        <div class="alert-popover-title"><b>{{ $T('Needs attention', 'بحاجة إلى متابعة') }}</b><small>{{ $T('Live from CRM records', 'حسب سجلات النظام') }}</small></div>
                        @forelse($alerts as $alert)
                          <a class="alert-popover-row" href="{{ $alert['url']??route('crm.resource.index',['resource'=>$alert['resource'],'focus'=>$alert['focus']]) }}">
                            <span>{{ $T($alert['english'],$alert['arabic']) }}</span><b>{{ number_format($alert['count']) }}</b>
                          </a>
                        @empty
                          <p class="alert-popover-empty">{{ $T('No urgent follow-ups in your permitted sections.', 'لا توجد متابعات عاجلة ضمن الأقسام المسموحة لك.') }}</p>
                        @endforelse
                        <a class="alert-popover-footer" href="{{ route('crm.operations') }}">{{ $T('Open operations center', 'فتح مركز العمليات') }} ↗</a>
                    </div>
                </details>
                @if($employeeDirectory)
                    <a class="header-profile" href="{{ route('crm.profile') }}">{{ $T('Profile & Security', 'الملف الشخصي والأمان') }}</a>
                    <form method="post" action="{{ route('logout') }}">
                        @csrf
                        <button class="header-logout" type="submit">{{ $T('Sign out', 'تسجيل الخروج') }}</button>
                    </form>
                    <span class="header-user-role">{{ \Illuminate\Support\Str::headline($u->role) }}</span>
                @else
                    <span class="header-system-status"><i></i>{{ $T('Private workspace', 'نظام الشركة الداخلي') }}</span>
                    <button class="kp-density-control" id="kpDensityControl" type="button" aria-pressed="false" aria-label="{{ $T('Compact table rows', 'تصغير ارتفاع صفوف الجداول') }}" title="{{ $T('Compact table rows', 'صفوف جداول مدمجة') }}"><svg class="kp-ui-icon" aria-hidden="true"><use href="#kp-ico-rows"/></svg></button>
                    <a class="header-language" href="{{ route('locale', $ar ? 'en' : 'ar') }}" aria-label="{{ $T('Switch language', 'تبديل اللغة') }}">{{ $ar ? 'EN' : 'عربي' }}</a>
                    <details class="account-menu" id="accountMenu">
                        <summary class="account-toggle" aria-label="{{ $T('Account options', 'خيارات الحساب') }}">
                            <span class="avatar account-avatar">{{ mb_substr($u->name, 0, 1) }}</span>
                            <span class="account-identity"><b>{{ $u->name }}</b><small>{{ strtoupper($u->role) }}</small></span>
                            <svg class="kp-ui-icon account-angle" aria-hidden="true"><use href="#kp-ico-chevron"/></svg>
                        </summary>
                        <div class="account-popover">
                            <a href="{{ route('crm.profile') }}">⚙ {{ $T('Profile & Security', 'الملف الشخصي والأمان') }}</a>
                            <form method="post" action="{{ route('logout') }}">@csrf<button type="submit">↪ {{ $T('Sign out', 'تسجيل الخروج') }}</button></form>
                        </div>
                    </details>
                @endif
            </div>
        </div>

        <nav class="department-nav" aria-label="{{ $T('Company departments', 'أقسام الشركة') }}" id="departmentNav">
            <div class="department-nav-scroll" id="departmentNavScroll">
                <a class="department-nav-link {{ $isDashboard ? 'is-current' : '' }}" href="{{ route('crm.dashboard') }}" @if($isDashboard)aria-current="page"@endif><svg class="kp-ui-icon" aria-hidden="true"><use href="#kp-ico-dashboard"/></svg> {{ $T('Dashboard', 'الرئيسية') }}</a>
                @foreach($sections as $section)
                    @include('crm.hr.employees.nav-trigger')
                @endforeach
            </div>
            {{-- Second horizontal navigation row: shown beneath the primary departments, never as a dropdown. --}}
            <div class="department-panels" id="departmentPanels" @if(!$currentSection)hidden @endif>
                @foreach($sections as $section)
                    @php $panelCurrent = $currentSection && $currentSection['key'] === $section['key']; @endphp
                    <section class="department-panel" id="nav-panel-{{ $section['key'] }}" data-nav-panel="{{ $section['key'] }}" aria-label="{{ $navLabel('section:'.$section['key'],$T($section['name'], $section['ar'])) }}" @if(!$panelCurrent)hidden @endif>
                        <div class="department-panel-links" tabindex="0" aria-label="{{ $T('Subsections: ', 'أقسام فرعية: ') . $T($section['name'], $section['ar']) }}">
                            @if($section['key'] === 'admin')
                                <a class="department-panel-link {{ $isOperations ? 'is-active' : '' }}" href="{{ route('crm.operations') }}" @if($isOperations)aria-current="page"@endif><span class="panel-link-dot" aria-hidden="true"></span>{{ $T('Daily Operations', 'العمليات اليومية') }}</a>
                                <a class="department-panel-link {{ $isReports ? 'is-active' : '' }}" href="{{ route('crm.reports') }}" @if($isReports)aria-current="page"@endif><span class="panel-link-dot" aria-hidden="true"></span>{{ $T('Department Reports', 'تقارير الأقسام') }}</a>
                                @if(in_array($u->role,['owner','admin'],true))
                                  @foreach(\App\Support\RemsAdmin::PAGES as $adminPage=>$adminLabel)
                                    <a class="department-panel-link {{ request()->routeIs('crm.rems-admin.index') && request()->route('page')===$adminPage ? 'is-active' : '' }}" title="{{ $navDescription('admin:'.$adminPage) }}" href="{{ route('crm.rems-admin.index',$adminPage) }}"><span class="panel-link-dot" aria-hidden="true"></span>{{ $navLabel('admin:'.$adminPage,$adminLabel) }}</a>
                                  @endforeach
                                @endif
                            @endif
                            @if($section['key']==='pm' && $u->canResource('properties','view'))
                               <a class="department-panel-link {{ request()->routeIs('crm.pm.*') ? 'is-active' : '' }}" href="{{ route('crm.pm.index') }}"><span class="panel-link-dot" aria-hidden="true"></span><strong>{{ $T('Property Workspace · Owner → Lease','مركز العقارات · من المالك للعقد') }}</strong><span class="panel-link-arrow" aria-hidden="true">↗</span></a>
                            @endif
                            @if($section['key'] === 'hr')
                                @include('crm.hr.employees.hr-nav')
                            @elseif($section['key']==='complaints')
                                @foreach(\App\Support\Complaints::PAGES as $complaintPage=>$complaintLabel)
                                    @if(\App\Support\Complaints::can($u,$complaintPage))
                                        <a class="department-panel-link {{ request()->routeIs('crm.complaints.*') && request()->route('page')===$complaintPage ? 'is-active' : '' }}" href="{{ route('crm.complaints.index',$complaintPage) }}" title="{{ $navDescription('complaints:'.$complaintPage) }}"><span class="panel-link-dot" aria-hidden="true"></span>{{ $navLabel('complaints:'.$complaintPage,$complaintLabel) }}</a>
                                    @endif
                                @endforeach
                            @elseif($section['key']==='instalments')
                                @foreach(\App\Support\Installments::PAGES as $installmentPage=>$installmentLabel)
                                    @if(\App\Support\Installments::can($u, in_array($installmentPage,['settlements','received'],true)?$installmentPage:'view'))
                                        <a class="department-panel-link {{ request()->routeIs('crm.installments.*') && request()->route('page')===$installmentPage ? 'is-active' : '' }}" href="{{ route('crm.installments.index',$installmentPage) }}" title="{{ $navDescription('installments:'.$installmentPage) }}"><span class="panel-link-dot" aria-hidden="true"></span>{{ $navLabel('installments:'.$installmentPage,$installmentLabel) }}</a>
                                    @endif
                                @endforeach
                                @if($u->canResource('installments','view'))
                                    <a class="department-panel-link {{ request()->route('resource')==='installments'?'is-active':'' }}" href="{{ route('crm.resource.index','installments') }}">Installment Schedule</a>
                                @endif
                            @elseif($section['key']==='assets')
                                @if($u->canResource('assets','view'))
                                    @foreach(\App\Support\Assets::PAGES as $assetPage=>$assetLabel)
                                        <a class="department-panel-link {{ request()->routeIs('crm.assets.*') && (request()->route('page')===$assetPage || ($assetPage==='reports' && request()->routeIs('crm.assets.call-reports'))) ? 'is-active' : '' }}" href="{{ route('crm.assets.index',$assetPage) }}" title="{{ $navDescription('assets:'.$assetPage) }}"><span class="panel-link-dot" aria-hidden="true"></span>{{ $navLabel('assets:'.$assetPage,$assetLabel) }}</a>
                                    @endforeach
                                @endif
                                @if($u->canResource('asset_maintenance','view'))
                                    <a class="department-panel-link {{ request()->route('resource')==='asset_maintenance'?'is-active':'' }}" href="{{ route('crm.resource.index','asset_maintenance') }}">Asset Maintenance</a>
                                @endif
                            @elseif($section['key']==='tools')
                                @foreach(\App\Support\Tools::PAGES as $toolPage=>$toolLabel)
                                    @if(\App\Support\Tools::can($u,$toolPage))
                                        <a class="department-panel-link {{ request()->routeIs('crm.tools.*') && (request()->route('page')===$toolPage || ($toolPage==='reports' && request()->routeIs('crm.tools.reports'))) ? 'is-active' : '' }}" href="{{ $toolPage==='reports'?route('crm.tools.reports'):route('crm.tools.index',$toolPage) }}" title="{{ $navDescription('tools:'.$toolPage) }}"><span class="panel-link-dot" aria-hidden="true"></span>{{ $navLabel('tools:'.$toolPage,$toolLabel) }}</a>
                                    @endif
                                @endforeach
                            @elseif($section['key']==='selling')
                                @foreach(\App\Support\Selling::PAGES as $sellingPage=>$sellingLabel)
                                    @if(\App\Support\Selling::can($u,$sellingPage))
                                        <a class="department-panel-link {{ request()->routeIs('crm.selling.*') && (request()->route('page')===$sellingPage || ($sellingPage==='reports' && request()->routeIs('crm.selling.reports'))) ? 'is-active' : '' }}" href="{{ $sellingPage==='reports'?route('crm.selling.reports'):route('crm.selling.index',$sellingPage) }}" title="{{ $navDescription('selling:'.$sellingPage) }}"><span class="panel-link-dot" aria-hidden="true"></span>{{ $navLabel('selling:'.$sellingPage,$sellingLabel) }}</a>
                                    @endif
                                @endforeach
                                @foreach($section['resources'] as $res)
                                    @if($u->canResource($res,'view'))
                                        <a class="department-panel-link {{ request()->route('resource')===$res?'is-active':'' }}" href="{{ route('crm.resource.index',$res) }}">{{ $navLabel('resource:'.$res,config('crm.resources.'.$res.'.title')) }}</a>
                                    @endif
                                @endforeach
                            @elseif($section['key']==='marketing')
                                @foreach(\App\Support\Marketing::PAGES as $marketingPage=>$marketingLabel)
                                    @if(\App\Support\Marketing::can($u,$marketingPage))
                                        <a class="department-panel-link {{ request()->routeIs('crm.marketing.*') && (request()->route('page')===$marketingPage || ($marketingPage==='reports' && request()->routeIs('crm.marketing.call-reports'))) ? 'is-active' : '' }}" href="{{ route('crm.marketing.index',$marketingPage) }}" title="{{ $navDescription('marketing:'.$marketingPage) }}"><span class="panel-link-dot" aria-hidden="true"></span>{{ $navLabel('marketing:'.$marketingPage,$marketingLabel) }}</a>
                                    @endif
                                @endforeach
                            @else
                            @foreach($section['resources'] as $res)
                                @if(($res==='users'||$res==='documents') ? in_array($u->role,['owner','admin'],true) : $u->canResource($res,'view'))
                                @php
                                    $def = config('crm.resources.' . $res);
                                    $routeName = $res === 'users' ? 'crm.users' : ($res === 'documents' ? 'crm.documents' : ($res === 'attendance' ? 'crm.hr.attendance.index' : 'crm.resource.index'));
                                    $routeArgs = in_array($res, ['users', 'documents', 'attendance']) ? [] : [$res];
                                    $isResourceCurrent = request()->route('resource') === $res || ($res === 'attendance' && request()->routeIs('crm.hr.attendance.*')) || ($res === 'users' && request()->routeIs('crm.users*')) || ($res === 'documents' && request()->routeIs('crm.documents*'));
                                @endphp
                                <a class="department-panel-link {{ $isResourceCurrent ? 'is-active' : '' }}" title="{{ $navDescription('resource:'.$res) }}" href="{{ route($routeName, $routeArgs) }}" @if($isResourceCurrent)aria-current="page"@endif>
                                    <span class="panel-link-dot" aria-hidden="true"></span><span>{{ $navLabel('resource:'.$res,$T($def['title'], $def['ar'])) }}</span><span class="panel-link-arrow" aria-hidden="true">↗</span>
                                </a>
                                @endif
                            @endforeach
                            @endif
                            @if($section['key'] === 'accounting' && ($u->canPermission('accounting.financial_reports') || $u->canPermission('accounting.petty_view') || $u->canPermission('accounting.deals_view') || $u->canPermission('accounting.pdc_view') || $u->canResource('payroll','view')))
                                <a class="department-panel-link" href="{{ route('crm.accounting.workspace') }}">▦ {{ $T('Accounting Overview','مركز المحاسبة') }} ↗</a>
                            @endif
                            @if($section['key'] === 'accounting' && ($u->canPermission('accounting.periods_view') || $u->canPermission('accounting.commission_view') || $u->canPermission('accounting.cheques_view') || $u->canPermission('accounting.payroll_view') || $u->canPermission('accounting.services_view') || $u->canPermission('accounting.rems_reports') || $u->canPermission('accounting.deals_hod_review') || $u->canPermission('accounting.deals_accounts_review') || $u->canPermission('accounting.medco_overhead_view')))
                                <a class="department-panel-link {{ request()->routeIs('crm.accounts.*') ? 'is-active' : '' }}" href="{{ route('crm.accounts.legacy.workspace') }}">▦ {{ $T('Accounts Department / REMS','قسم الحسابات / REMS') }} ↗</a>
                            @endif
                            @if($section['key'] === 'accounting' && $u->canPermission('accounting.rems_deals_view'))
                                <a class="department-panel-link {{ request()->routeIs('crm.accounts.rems-deals.*') ? 'is-active' : '' }}" href="{{ route('crm.accounts.rems-deals.index') }}">◇ {{ $T('REMS Deal Register','سجل صفقات REMS') }} ↗</a>
                            @elseif($section['key'] === 'accounting' && $u->canPermission('accounting.rems_deals_create'))
                                <a class="department-panel-link" href="{{ route('crm.accounts.rems-deals.create') }}">＋ {{ $T('Submit REMS Deal','إضافة صفقة REMS') }} ↗</a>
                            @endif
                            @if($section['key'] === 'accounting' && ($u->canPermission('accounting.rems_reports') || $u->canPermission('accounting.financial_reports')))
                                <a class="department-panel-link {{ request()->routeIs('crm.accounts.rems-reports*') ? 'is-active' : '' }}" href="{{ route('crm.accounts.rems-reports') }}">▤ {{ $T('REMS Accounts Reports','تقارير حسابات REMS') }} ↗</a>
                            @endif
                @if($section['key'] === 'accounting' && $u->canPermission('accounting.pdc_view'))
                                <a class="department-panel-link" href="{{ route('crm.pdc.index') }}">▣ {{ $T('PDC Cheques','الشيكات المؤجلة') }} ↗</a>
                            @endif
                            @if($section['key'] === 'accounting' && ($u->canPermission('accounting.financial_reports')||$u->canPermission('accounting.deals_view')||$u->canResource('payroll','view')))
                                <a class="department-panel-link" href="{{ route('crm.accounting.reports') }}">▥ {{ $T('Accounting Reports','تقارير المحاسبة') }} ↗</a>
                            @endif
                            @if($section['key'] === 'accounting' && $u->canPermission('accounting.petty_view'))
                                <a class="department-panel-link" href="{{ route('crm.petty.index') }}">▤ {{ $T('Petty Cash','العهدة النقدية') }} ↗</a>
                            @endif
                            @if($section['key'] === 'accounting' && $u->canPermission('accounting.deals_view'))
                                <a class="department-panel-link" href="{{ route('crm.deals.index') }}">◇ {{ $T('Leasing Commissions','عمولات التأجير') }} ↗</a>
                            @endif
                            @if($section['key'] === 'call_center')
                                @include('crm.call-center.nav')
                            @endif
                            @if($section['key'] === 'leasing' && $u->canPermission('leasing.inquiries_view'))
                                <a class="department-panel-link" href="{{ route('crm.inquiries.index') }}">◈ {{ $T('My Rental Inquiries','عملاء التأجير المحوّلون إليّ') }} ↗</a>
                            @endif
                @if($section['key'] === 'selling' && $u->canPermission('selling.inquiries_view'))
                                <a class="department-panel-link" href="{{ route('crm.inquiries.index') }}">◈ {{ $T('My Local Sales Inquiries','عملاء المبيعات المحلية') }} ↗</a>
                            @endif
                            @if($section['key'] === 'leasing' && ($u->canPermission('leasing.deals_view') || $u->canPermission('leasing.deals_create')))
                                <a class="department-panel-link" href="{{ route('crm.deals.index') }}">◇ {{ $T('Leasing Deals & Commissions','صفقات وعمولات التأجير') }} ↗</a>
                            @endif
                            @if($section['key'] === 'accounting' && $u->canPermission('accounting.financial_reports'))
                                <a class="department-panel-link {{ request()->routeIs('crm.finance.trial') ? 'is-active' : '' }}" href="{{ route('crm.finance.trial') }}"><span class="panel-link-dot" aria-hidden="true"></span>{{ $T('Trial Balance', 'ميزان المراجعة') }}<span class="panel-link-arrow" aria-hidden="true">↗</span></a>
                                <a class="department-panel-link {{ request()->routeIs('crm.finance.ageing') ? 'is-active' : '' }}" href="{{ route('crm.finance.ageing') }}"><span class="panel-link-dot" aria-hidden="true"></span>{{ $T('Receivables Ageing', 'أعمار الذمم المدينة') }}<span class="panel-link-arrow" aria-hidden="true">↗</span></a>
                            @endif
                            @if($section['key'] === 'admin' && in_array($u->role,['owner','admin'],true))
                                <a class="department-panel-link {{ request()->routeIs('crm.audit') ? 'is-active' : '' }}" href="{{ route('crm.audit') }}"><span class="panel-link-dot" aria-hidden="true"></span>{{ $T('Activity Audit', 'سجل العمليات') }}<span class="panel-link-arrow" aria-hidden="true">↗</span></a>
                                <a class="department-panel-link {{ request()->routeIs('crm.roles*') ? 'is-active' : '' }}" href="{{ route('crm.roles') }}"><span class="panel-link-dot" aria-hidden="true"></span>{{ $T('Roles & Permissions','الأدوار والصلاحيات') }} ↗</a>
                            @endif
                        </div>
                    </section>
                @endforeach
            </div>
        </nav>
    </header>

    <div class="workspace main-workspace">
        @if(!$useHrContentSpacing)
        <div class="page-context-strip">
            <div class="context-path">
                <span class="context-label"><svg class="kp-ui-icon" aria-hidden="true"><use href="#kp-ico-layers"/></svg>{{ $T('WORKSPACE', 'مساحة العمل') }}</span>
                <span aria-hidden="true">/</span>
                <span>{{ $currentSection ? $T($currentSection['name'], $currentSection['ar']) : $T('Company Overview', 'نظرة عامة للشركة') }}</span>
            </div>
            <span class="context-date">{{ now()->format('d-m-Y') }}</span>
        </div>
        @endif
        <main id="main-content" class="content{{ $useHrContentSpacing ? ' hr-content-spacing' : '' }}">
            @if(session('success'))<div class="alert good" role="status">✓ {{ session('success') }}</div>@endif
            @if($errors->any())
                <div class="alert bad" role="alert"><strong>{{ $T('Please correct the following:', 'يرجى مراجعة البيانات:') }}</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
            @endif
            @yield('content')
        </main>
        <footer class="footer">Kings Palace Real Estate CRM · {{ date('Y') }} · {{ $T('Standalone private operations platform', 'منصة عمليات مستقلة وخاصة') }}</footer>
    </div>
</div>

<div class="quick-search-backdrop" id="quickSearchDialog" data-lookup-url="{{ route('crm.quick-search') }}" role="dialog" aria-modal="true" aria-labelledby="quickSearchTitle" hidden>
    <div class="quick-search-panel">
        <div class="quick-search-heading"><h2 id="quickSearchTitle">{{ $T('Go to a page', 'الانتقال إلى صفحة') }}</h2><button type="button" id="closeQuickSearch" aria-label="{{ $T('Close search', 'إغلاق البحث') }}">×</button></div>
        <div class="quick-search-input-wrap"><span aria-hidden="true">⌕</span><input type="search" id="quickSearchInput" autocomplete="off" placeholder="{{ $T('Find a module or record (minimum 2 letters)...', 'ابحث عن صفحة أو سجل (حرفان على الأقل)...') }}" aria-label="{{ $T('Search navigation pages', 'ابحث في صفحات النظام') }}"></div>
        <div class="quick-search-results" id="quickSearchResults">
            <a href="{{ route('crm.dashboard') }}" data-quick-entry><span>▣</span><strong>{{ $T('Executive Dashboard', 'لوحة القيادة') }}</strong><small>Dashboard / الرئيسية</small></a>
            @foreach($sections as $section)
                @foreach($section['resources'] as $res)
                    @if(in_array($res, ['users','documents'], true) ? in_array($u->role, ['owner','admin'], true) : $u->canResource($res, 'view'))
                    @php
                        $def = config('crm.resources.' . $res);
                        $routeName = $res === 'users' ? 'crm.users' : ($res === 'documents' ? 'crm.documents' : 'crm.resource.index');
                        $routeArgs = in_array($res, ['users', 'documents']) ? [] : [$res];
                    @endphp
                    <a href="{{ route($routeName, $routeArgs) }}" data-quick-entry data-quick-term="{{ $section['name'] }} {{ $section['ar'] }} {{ $def['title'] }} {{ $def['ar'] }}"><svg class="kp-ui-icon" aria-hidden="true"><use href="#kp-ico-{{ $navIcons[$section['key']] ?? 'layers' }}"/></svg><strong>{{ $navLabel('resource:'.$res,$T($def['title'], $def['ar'])) }}</strong><small>{{ $navLabel('section:'.$section['key'],$T($section['name'], $section['ar'])) }}</small></a>
                    @endif
                @endforeach
                @if($section['key'] === 'call_center' && $u->canPermission('call_center.inquiries_view'))<a href="{{ route('crm.inquiries.index') }}" data-quick-entry data-quick-term="inquiry dispatch inquiries call center استفسارات توزيع العملاء"><span>◈</span><strong>{{ $T('Inquiries & Dispatch','الاستفسارات وتوزيع العملاء') }}</strong><small>Call Center</small></a>@endif
                @if($section['key'] === 'leasing' && $u->canPermission('leasing.inquiries_view'))<a href="{{ route('crm.inquiries.index') }}" data-quick-entry data-quick-term="rental inquiries عملائي التأجير"><span>◈</span><strong>{{ $T('My Inquiries','استفساراتي') }}</strong><small>Leasing</small></a>@endif
                @if($section['key']==='tools')
                    @foreach(\App\Support\Tools::PAGES as $toolPage=>$toolLabel)
                        @if(\App\Support\Tools::can($u,$toolPage))
                            <a href="{{ $toolPage==='reports'?route('crm.tools.reports'):route('crm.tools.index',$toolPage) }}" data-quick-entry data-quick-term="tools {{ $toolLabel }}"><span>◈</span><strong>{{ $toolLabel }}</strong><small>Tools</small></a>
                        @endif
                    @endforeach
                @endif
                @if($section['key']==='selling')
                    @foreach(\App\Support\Selling::PAGES as $sellingPage=>$sellingLabel)
                        @if(\App\Support\Selling::can($u,$sellingPage))
                            <a href="{{ $sellingPage==='reports'?route('crm.selling.reports'):route('crm.selling.index',$sellingPage) }}" data-quick-entry data-quick-term="selling {{ $sellingLabel }}"><span>◈</span><strong>{{ $sellingLabel }}</strong><small>Selling</small></a>
                        @endif
                    @endforeach
                @endif
                @if($section['key'] === 'selling' && $u->canPermission('selling.inquiries_view'))<a href="{{ route('crm.inquiries.index') }}" data-quick-entry data-quick-term="local sales inquiries مبيعات عملائي"><span>◈</span><strong>{{ $T('My Inquiries','استفساراتي') }}</strong><small>Local Sales</small></a>@endif
                @if($section['key'] === 'accounting' && $u->canPermission('accounting.petty_view'))<a href="{{ route('crm.petty.index') }}" data-quick-entry data-quick-term="petty cash عهدة نقدية مصروف"><span>▣</span><strong>{{ $T('Petty Cash','العهدة النقدية') }}</strong><small>Accounting</small></a>@endif
                @if($section['key'] === 'accounting' && ($u->canPermission('accounting.periods_view') || $u->canPermission('accounting.commission_view') || $u->canPermission('accounting.cheques_view') || $u->canPermission('accounting.payroll_view') || $u->canPermission('accounting.services_view') || $u->canPermission('accounting.rems_reports') || $u->canPermission('accounting.deals_hod_review') || $u->canPermission('accounting.deals_accounts_review') || $u->canPermission('accounting.medco_overhead_view')))<a href="{{ route('crm.accounts.legacy.workspace') }}" data-quick-entry data-quick-term="Accounts Department REMS commission cheques payroll loans services business periods"><span>▦</span><strong>{{ $T('Accounts Department','قسم الحسابات') }}</strong><small>REMS / Finance</small></a>@endif
                @if($section['key'] === 'accounting' && $u->canPermission('accounting.rems_deals_view'))<a href="{{ route('crm.accounts.rems-deals.index') }}" data-quick-entry data-quick-term="REMS deal register sales rental approval commission"><span>◇</span><strong>{{ $T('REMS Deal Register','سجل صفقات REMS') }}</strong><small>Accounts</small></a>@elseif($section['key'] === 'accounting' && $u->canPermission('accounting.rems_deals_create'))<a href="{{ route('crm.accounts.rems-deals.create') }}" data-quick-entry><span>＋</span><strong>{{ $T('Submit REMS Deal','إضافة صفقة REMS') }}</strong><small>Accounts</small></a>@endif
                @if($section['key'] === 'leasing' && ($u->canPermission('leasing.deals_view') || $u->canPermission('leasing.deals_create')))<a href="{{ route('crm.deals.index') }}" data-quick-entry data-quick-term="leasing deals commission صفقة عمولة تأجير"><span>◇</span><strong>{{ $T('Leasing Deals','صفقات التأجير') }}</strong><small>Leasing</small></a>@endif
                @if($section['key'] === 'pm' && $u->canResource('properties','view'))<a href="{{ route('crm.pm.index') }}" data-quick-entry data-quick-term="property owner unit tenant leasing workspace عقار مالك وحدة مستأجر عقد"><span>▦</span><strong>{{ $T('Property Workspace','مركز إدارة العقارات') }}</strong><small>Property Management / PM</small></a>@endif
                @if($section['key'] === 'admin' && in_array($u->role,['owner','admin'],true))<a href="{{ route('crm.audit') }}" data-quick-entry data-quick-term="Audit Activity سجل العمليات Admin"><span>⚙</span><strong>{{ $T('Activity Audit', 'سجل العمليات') }}</strong><small>{{ $T('Admin Tools', 'أدوات الإدارة') }}</small></a>@endif
                @if($section['key'] === 'accounting' && $u->canPermission('accounting.financial_reports'))
                    <a href="{{ route('crm.finance.trial') }}" data-quick-entry data-quick-term="Accounting Trial Balance ميزان المراجعة"><span>▥</span><strong>{{ $T('Trial Balance', 'ميزان المراجعة') }}</strong><small>{{ $T('Accounting', 'المحاسبة') }}</small></a>
                    <a href="{{ route('crm.finance.ageing') }}" data-quick-entry data-quick-term="Accounting Receivables Ageing أعمار الذمم المدينة"><span>▥</span><strong>{{ $T('Receivables Ageing', 'أعمار الذمم المدينة') }}</strong><small>{{ $T('Accounting', 'المحاسبة') }}</small></a>
                @endif
            @endforeach
            <a href="{{ route('crm.operations') }}" data-quick-entry data-quick-term="Daily operations follow-ups renewal overdue tasks maintenance العمليات اليومية التجديد أقساط"><span>◈</span><strong>{{ $T('Daily Operations Center','مركز العمليات اليومية') }}</strong><small>{{ $T('Admin Tools', 'أدوات الإدارة') }}</small></a>
            <a href="{{ route('crm.reports') }}" data-quick-entry><span>▥</span><strong>{{ $T('Department Reports', 'تقارير الأقسام') }}</strong><small>{{ $T('Admin Tools', 'أدوات الإدارة') }}</small></a>
            <a href="{{ route('crm.profile') }}" data-quick-entry><span>⚙</span><strong>{{ $T('Profile & Security', 'الملف الشخصي والأمان') }}</strong><small>Account / الحساب</small></a>
        </div>
        <div class="quick-records" id="quickRecordResults" aria-live="polite" hidden><p class="quick-records-heading">{{ $T('Matching CRM records','سجلات النظام المطابقة') }}</p><div id="quickRecordItems"></div><p id="quickRecordStatus" class="quick-records-status"></p></div>
        <p id="quickSearchEmpty" class="quick-search-empty" hidden>{{ $T('No matching pages found', 'لا توجد صفحات مطابقة') }}</p>
        <div class="quick-search-footer"><span>{{ $T('Only modules available to your account are shown.', 'تظهر فقط الأقسام المسموحة لحسابك.') }}</span><kbd>ESC</kbd></div>
    </div>
</div>
<script src="{{ asset('assets/js/crm.js') }}?v=nav11.4" defer></script>
<script src="{{ asset('assets/js/premium-v13.js') }}?v=13.0" defer></script>
<script src="{{ asset('assets/js/hr-v16.js') }}?v=16.1" defer></script>
@stack('scripts')
@if($useEmployeeTheme)
<script src="{{ asset('assets/js/employees-phase11.js') }}?v=11.10" defer></script>
@endif
</body>
</html>
