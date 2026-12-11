@extends('crm.layout')
@section('title', \App\Support\Crm::t('Employee Listing', 'كشف الموظفين'))
@section('content')
@php
    $t = \App\Support\Crm::t(...);
    $departmentLabel = \App\Support\HrCatalog::employeeDepartmentLabel(...);
    $departmentIcon = \App\Support\HrCatalog::employeeDepartmentIcon(...);
    $groups = $employees->groupBy(fn ($person) => \App\Support\HrCatalog::employeeDepartmentKey($person->department));
@endphp
<link rel="stylesheet" href="{{ asset('assets/css/employee-print-brand.css') }}?v=1" media="print">
<link rel="stylesheet" href="{{ asset('assets/css/employee-listing-print.css') }}?v=8">
<script src="{{ asset('assets/js/employee-listing.js') }}?v=4" defer></script>

<div class="employee-directory employee-listing">
    <header class="employee-heading no-print">
        <div class="employee-heading-title">
            <svg class="kp-ui-icon employee-heading-icon" aria-hidden="true"><use href="#kp-ico-users"/></svg>
            <h1>@yield('title')</h1>
        </div>
    </header>

    <div class="employee-listing-print-only employee-listing-print-heading">
        @include('crm.hr.reports.employee-print-brand', ['reportTitle' => $t('Employee Listing', 'كشف الموظفين')])
    </div>

    <div class="employee-filters employee-listing-filters no-print">
        <div class="employee-search">
            <button type="button" class="employee-search-icon" data-listing-search-button aria-label="{{ $t('Search', 'بحث') }}"><svg class="kp-ui-icon" aria-hidden="true"><use href="#kp-ico-search"/></svg></button>
            <input type="search" data-listing-search aria-label="{{ $t('Search employees', 'البحث عن الموظفين') }}"
                placeholder="{{ $t('Search by name, Staff ID, designation, or contact details…', 'ابحث بالاسم أو الرقم الوظيفي أو المسمى أو بيانات الاتصال…') }}">
        </div>
        <select data-listing-department aria-label="{{ $t('Department', 'القسم') }}">
            <option value="">{{ $t('All Departments', 'جميع الأقسام') }}</option>
            @foreach($groups->keys() as $department)
                <option value="{{ $department }}">{{ $departmentLabel($department) }}</option>
            @endforeach
        </select>
        <div class="employee-filter-actions">
            <button type="button" class="btn employee-action" data-listing-reset><span aria-hidden="true">↻</span> {{ $t('Reset', 'مسح') }}</button>
            <a class="btn employee-action" href="{{ route('crm.hr.reports.index', ['picker' => 'listing']) }}">{{ $t('Back to Picker', 'العودة إلى الاختيار') }}</a>
            <button type="button" class="btn employee-action" onclick="window.print()">{{ $t('Print / Save PDF', 'طباعة / حفظ PDF') }}</button>
        </div>
    </div>

    @php
        $rowValues = [];
        foreach ($employees as $person) {
            $personProfiles = $profiles->get($person->id, collect());
            foreach ($columns as $key => $column) {
                $rowValues[$person->id][$key] = \App\Support\EmployeeListingReport::values($person, $personProfiles, $key, $column);
            }
        }
        $columnWeights = ['staff-id' => .65, 'official-email' => 1.45, 'employee' => 1.6, 'position' => 1.25, 'department' => 1.2, 'contact-details' => 1.35, 'status' => .75];
        $printColumnWeights = array_replace($columnWeights, [
            'official-email' => 1.65, 'employee' => 1.5, 'date-joined' => 1.125, 'department' => 1.35,
            'passport-expiry' => 1.125, 'visa-expiry' => 1.125, 'sponsor-company' => .8,
            'labor-card-expiry' => 1.125, 'contract-end-date' => 1.125, 'contact-details' => 2.4,
            'user-name' => 1.15, 'status' => 1.15,
        ]);
        $totalWeight = array_sum(array_map(fn ($key) => $columnWeights[$key] ?? 1, array_keys($columns)));
        $totalPrintWeight = array_sum(array_map(fn ($key) => $printColumnWeights[$key] ?? 1, array_keys($columns)));
    @endphp

    <div class="employee-table-card">
        <div class="employee-listing-layout">
            <table class="employee-table employee-listing-table">
                <colgroup>
                    @foreach($columns as $key => $column)
                        <col style="--listing-column-width: {{ 100 * ($columnWeights[$key] ?? 1) / $totalWeight }}%; --listing-print-column-width: {{ 100 * ($printColumnWeights[$key] ?? 1) / $totalPrintWeight }}%">
                    @endforeach
                </colgroup>
                <thead>
                    <tr>
                        @foreach($columns as $key => $column)
                            <th scope="col" aria-sort="{{ $key === 'staff-id' ? 'ascending' : 'none' }}">
                                <button type="button" class="employee-sort no-print" data-listing-sort="{{ $key }}">
                                    <span>{{ $column['title'] }}</span>
                                    <svg class="kp-ui-icon" viewBox="0 0 16 16" aria-hidden="true">
                                        <path class="employee-sort-up" d="m4 6 4-4 4 4"/>
                                        <path class="employee-sort-down" d="m4 10 4 4 4-4"/>
                                    </svg>
                                </button>
                                <span class="employee-listing-print-only">{{ $column['title'] }}</span>
                            </th>
                        @endforeach
                    </tr>
                </thead>
                @foreach($groups as $key => $people)
                    <tbody class="employee-group" data-listing-group="{{ $key }}">
                        <tr class="employee-group-heading">
                            <th scope="rowgroup" colspan="{{ count($columns) }}">
                                <button class="employee-group-toggle" type="button" aria-expanded="true" data-listing-group-toggle>
                                    <svg class="kp-ui-icon" aria-hidden="true"><use href="#kp-ico-{{ $departmentIcon($key) }}"/></svg>
                                    <strong>{{ $departmentLabel($key) }}</strong><span>({{ $people->count() }} {{ $people->count() === 1 ? $t('Employee', 'موظف') : $t('Employees', 'موظفون') }})</span>
                                    <svg class="kp-ui-icon employee-group-chevron" aria-hidden="true"><use href="#kp-ico-chevron"/></svg>
                                </button>
                            </th>
                        </tr>
                        @foreach($people as $person)
                            <tr class="employee-row" data-listing-employee="{{ $person->id }}" data-listing-code="{{ $person->employee_code }}">
                                @foreach($rowValues[$person->id] as $key => $values)
                                    @php $value = $values[0]; @endphp
                                    <td data-sort-value="{{ $value }}" data-column-label="{{ $columns[$key]['title'] }}"
                                        @class(['employee-code' => $key === 'staff-id'])>
                                        @if($key === 'status')
                                            <span class="employee-status employee-status-{{ $person->status }}"><i aria-hidden="true"></i>{{ $value }}</span>
                                        @elseif($key === 'employee')
                                            <a class="employee-name" href="{{ route('crm.resource.show', ['employees', $person->id]) }}">{{ $value }}</a>
                                        @elseif($key === 'department')
                                            <span class="employee-department-badge"><svg class="kp-ui-icon" aria-hidden="true"><use href="#kp-ico-{{ $departmentIcon(\App\Support\HrCatalog::employeeDepartmentKey($person->department)) }}"/></svg>{{ $value }}</span>
                                        @elseif(in_array($key, ['official-email', 'contact-details'], true))
                                            <span class="employee-listing-contact"><svg class="kp-ui-icon" aria-hidden="true"><use href="#kp-ico-{{ $key === 'official-email' ? 'mail' : 'phone' }}"/></svg><span dir="ltr">{{ $value }}</span></span>
                                        @else
                                            @include('crm.hr.reports.employee-listing-values', ['field' => $columns[$key]['field'], 'values' => $values])
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                @endforeach
            </table>
        </div>
        <p class="employee-empty no-print" data-listing-empty hidden>{{ $t('No employees match your filters.', 'لا يوجد موظفون مطابقون للبحث.') }}</p>
        <div class="employee-table-footer">
            <span role="status">{{ $t('Employees shown', 'الموظفون المعروضون') }}
                <output class="no-print" data-listing-count>{{ $employees->count() }}</output>
                <span class="employee-listing-print-only">{{ $employees->count() }}</span>
            </span>
        </div>
    </div>
</div>
@endsection
