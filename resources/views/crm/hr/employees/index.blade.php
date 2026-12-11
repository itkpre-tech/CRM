@extends('crm.layout')
@section('title', $inactive ? \App\Support\Crm::t('Inactive Users','المستخدمون غير النشطين') : \App\Support\Crm::t('Employees','الموظفون'))
@section('content')
@php
    $t=fn($en,$ar)=>\App\Support\Crm::t($en,$ar);
    $departmentLabel=\App\Support\HrCatalog::employeeDepartmentLabel(...);
    $departmentIcon=\App\Support\HrCatalog::employeeDepartmentIcon(...);
    $activeUrl=route('crm.resource.index','employees');
    $inactiveUrl=route('crm.resource.employees.inactive');
    $directoryUrl=$inactive?$inactiveUrl:$activeUrl;
    $directoryRoute=$inactive?'crm.resource.employees.inactive':'crm.resource.index';
    $exportRoute=$inactive?'crm.resource.employees.inactive.export':'crm.resource.export';
    $routeParams=$inactive?[]:['resource'=>'employees'];
    $sortLink=fn($column)=>route($directoryRoute,$routeParams+['q'=>$search,'department'=>$department,'sort'=>$column,'direction'=>$sort===$column&&$direction==='asc'?'desc':'asc']);
    $sortState=fn($column)=>$sort===$column?($direction==='asc'?'ascending':'descending'):'none';
    $departmentKey=fn($person)=>\App\Support\HrCatalog::employeeDepartmentKey($person->department);
    $groups=$items->groupBy($departmentKey);
    $canCreate=auth()->user()->canResource('employees','create');
    $canExport=auth()->user()->canResource('employees','export');
    $canEdit=auth()->user()->canResource('employees','edit');
    $canDelete=auth()->user()->canResource('employees','delete');
    $canSeePhotos=auth()->user()->canPermission('hr.employee_files_view');
    $actionFilters=['q'=>$search,'department'=>$department,'sort'=>$sort,'direction'=>$direction];
    $statusAction=$inactive?$t('Activate','تنشيط'):$t('Inactivate','إلغاء التنشيط');
@endphp
<div class="employee-directory">
    <div class="employee-heading">
        <div class="employee-heading-title">
            <svg class="kp-ui-icon employee-heading-icon" aria-hidden="true"><use href="#kp-ico-users"/></svg>
            <div><h1>@yield('title')</h1></div>
        </div>
    </div>
    <form class="employee-filters no-print" method="get" action="{{ $directoryUrl }}">
        <input type="hidden" name="sort" value="{{ $sort }}">
        <input type="hidden" name="direction" value="{{ $direction }}">
        <div class="employee-search">
            <button type="submit" class="employee-search-icon" aria-label="{{ $t('Search','بحث') }}"><svg class="kp-ui-icon" aria-hidden="true"><use href="#kp-ico-search"/></svg></button>
            <input type="search" name="q" id="employee-search" maxlength="100" value="{{ $search }}" aria-label="{{ $t('Search employees','بحث الموظفين') }}" placeholder="{{ $t('Search by employee name, staff ID, designation, or contact details…','ابحث بالاسم أو الرقم أو المسمى أو بيانات التواصل…') }}">
        </div>
        <select name="department" id="employee-department" aria-label="{{ $t('Department','القسم') }}">
            <option value="">{{ $t('All Departments','جميع الأقسام') }}</option>
            @foreach($departments as $key)
                <option value="{{ $key }}" @selected($department===$key)>{{ $departmentLabel($key) }}</option>
            @endforeach
        </select>
        <div class="employee-filter-actions">
            @if(!$inactive && $canCreate)
                <a class="btn employee-action" href="{{ route('crm.resource.create','employees') }}"><span aria-hidden="true">＋</span> {{ $t('Add Employee','إضافة موظف') }}</a>
            @endif
            <a class="btn employee-action" href="{{ $inactive?$activeUrl:$inactiveUrl }}">{{ $inactive?$t('Active Employees','الموظفون النشطون'):$t('Inactive Users','المستخدمون غير النشطين') }}</a>
            <a class="btn employee-action" href="{{ $directoryUrl }}"><span aria-hidden="true">↻</span> {{ $t('Reset','مسح') }}</a>
            @if($canExport)
                <a class="btn employee-action" href="{{ route($exportRoute,$routeParams+['q'=>$search,'department'=>$department,'sort'=>$sort,'direction'=>$direction]) }}"><span aria-hidden="true">↓</span> {{ $t('Export','تصدير') }}</a>
            @endif
        </div>
    </form>
    <div class="employee-table-card">
        <div class="employee-table-scroll" tabindex="0" aria-label="{{ $t('Employee directory table','جدول الموظفين') }}">
            <table class="employee-table">
                <thead><tr>
                    @foreach([
                        'employee_code' => $t('Staff ID','الرقم الوظيفي'),
                        'name' => $t('Employee','الموظف'),
                        'department' => $t('Department','القسم'),
                        'job_title' => $t('Designation','المسمى الوظيفي'),
                        'status' => $t('Status','الحالة'),
                    ] as $column => $label)
                        @if($column === 'status')
                            <th scope="col">{{ $t('Contact','التواصل') }}</th>
                        @endif
                        <th scope="col" aria-sort="{{ $sortState($column) }}">
                            <a class="employee-sort" href="{{ $sortLink($column) }}">
                                {{ $label }}
                                <svg class="kp-ui-icon" viewBox="0 0 16 16" aria-hidden="true">
                                    <path class="employee-sort-up" d="m4 6 4-4 4 4"/>
                                    <path class="employee-sort-down" d="m4 10 4 4 4-4"/>
                                </svg>
                            </a>
                        </th>
                    @endforeach
                    <th scope="col" class="employee-actions-column no-print">{{ $t('Actions','الإجراءات') }}</th>
                </tr></thead>
                @forelse($groups as $key=>$rows)
                    <tbody class="employee-group">
                        @include('crm.hr.employees.department-heading', ['countLabel' => $rows->count().' '.($rows->count() === 1 ? $t('Employee', 'موظف') : $t('Employees', 'موظفون'))])
                        @foreach($rows as $person)
                            @php
                                $state=$person->status?:'active';
                                $statusLabel=match($state){'active'=>$t('Active','نشط'),'inactive'=>$t('Inactive','غير نشط'),'on_leave'=>$t('On Leave','في إجازة'),default=>ucfirst(str_replace('_',' ',$state))};
                                $statusClass=in_array($state,['active','inactive','on_leave'],true)?$state:'unknown';
                                $employee=['resource'=>'employees','id'=>$person->id];
                            @endphp
                            <tr class="employee-row">
                                <td class="employee-code">{{ $person->employee_code }}</td>
                                <td>@include('crm.hr.employees.person-cell', ['personUrl' => route('crm.resource.show', $employee)])</td>
                                <td><span class="employee-department-badge"><svg class="kp-ui-icon" aria-hidden="true"><use href="#kp-ico-{{ $departmentIcon($key) }}"/></svg>{{ $departmentLabel($key) }}</span></td>
                                <td>{{ $person->job_title?:'—' }}</td>
                                <td><div class="employee-contact">
                                    <span><svg class="kp-ui-icon" aria-hidden="true"><use href="#kp-ico-phone"/></svg><span dir="ltr">{{ $person->phone?:'—' }}</span></span>
                                    <span><svg class="kp-ui-icon" aria-hidden="true"><use href="#kp-ico-mail"/></svg><span dir="ltr">{{ $person->email?:'—' }}</span></span>
                                </div></td>
                                <td><span class="employee-status employee-status-{{ $statusClass }}"><i aria-hidden="true"></i>{{ $statusLabel }}</span></td>
                                <td class="no-print">
                                    <div class="employee-row-actions">
                                        <a class="employee-row-action" href="{{ route('crm.resource.show',$employee) }}" title="{{ $t('View','عرض') }}" aria-label="{{ $t('View','عرض') }} {{ $person->name }}">
                                            <svg class="kp-ui-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>
                                        </a>
                                        @if($canEdit)
                                            <a class="employee-row-action" href="{{ route('crm.resource.edit',$employee) }}" title="{{ $t('Edit','تعديل') }}" aria-label="{{ $t('Edit','تعديل') }} {{ $person->name }}">
                                                <svg class="kp-ui-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="m14 6 4 4M4 20l4.5-1L20 7.5a2.8 2.8 0 0 0-4-4L4.5 15Z"/></svg>
                                            </a>
                                            <form method="post" action="{{ route('crm.resource.employees.status',['id'=>$person->id]+$actionFilters) }}">
                                                @csrf
                                                @method('PATCH')
                                                <button class="employee-row-action" type="submit" name="status" value="{{ $inactive?'active':'inactive' }}" title="{{ $statusAction }}" aria-label="{{ $statusAction }} {{ $person->name }}">
                                                    <svg class="kp-ui-icon" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="{{ $inactive?'m8 12 3 3 5-6':'M8 12h8' }}"/></svg>
                                                </button>
                                            </form>
                                        @endif
                                        @if($canDelete)
                                            <form method="post" action="{{ route('crm.resource.delete',$employee+$actionFilters+['employee_directory'=>$inactive?'inactive':'active']) }}">
                                                @csrf
                                                @method('DELETE')
                                                <button class="employee-row-action employee-row-action-delete" type="submit" title="{{ $t('Delete','حذف') }}" aria-label="{{ $t('Delete','حذف') }} {{ $person->name }}" data-confirm="{{ $t('Delete this employee from the directory? The record will be archived.','هل تريد حذف هذا الموظف من الدليل؟ ستتم أرشفة السجل.') }}">
                                                    <svg class="kp-ui-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 6h18M9 6V3h6v3M6 6l1 14h10l1-14M10 10v6m4-6v6"/></svg>
                                                </button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                @empty
                    <tbody><tr><td colspan="7" class="employee-empty">{{ $t('No employees found.','لم يتم العثور على موظفين.') }}</td></tr></tbody>
                @endforelse
            </table>
        </div>
        <div class="employee-table-footer"><svg class="kp-ui-icon" aria-hidden="true"><use href="#kp-ico-users"/></svg>{{ $t('Showing all','عرض جميع') }} {{ number_format($items->count()) }} {{ $t('employees','الموظفين') }}</div>
    </div>
</div>
@endsection
