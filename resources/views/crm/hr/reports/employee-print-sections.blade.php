@foreach($sectionOrder as $type)
    @if(is_array($type))
        @php [$title, $names] = $type; @endphp
        <section class="employee-print-section employee-print-summary">
            <h3>{{ $title }}</h3>
            @include('crm.hr.reports.employee-print-fields', ['pairs' => array_map(null, $labels($names), $values($names))])
        </section>
        @continue
    @endif
    @php $table = $profileTable($type); @endphp
    @if($type === 'salary' || ($sections[$type]['document'] ?? false))
        <section class="employee-print-section">
            <h3>{{ $table['title'] }}</h3>
            @forelse($table['rows'] as $cells)
                @include('crm.hr.reports.employee-print-fields', ['pairs' => array_map(null, $table['headings'], $cells)])
            @empty
                <p>{{ $t('No records added.', 'لم تتم إضافة سجلات.') }}</p>
            @endforelse
        </section>
    @else
        @include('crm.hr.reports.employee-print-table', $table)
    @endif
@endforeach
