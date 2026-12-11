<section class="{{ empty($subsection) ? 'employee-print-section' : 'employee-print-subsection' }}">
    @if(empty($subsection))
        <h3>{{ $title }}</h3>
    @else
        <h4>{{ $title }}</h4>
    @endif
    @if($rows->isNotEmpty())
        <div class="employee-print-table-wrap">
            <table class="employee-print-table" aria-label="{{ $title }}">
                <thead>
                    <tr>
                        @foreach($headings as $heading)
                            <th scope="col">{{ $heading }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach($rows as $cells)
                        <tr>
                            @foreach($cells as $value)
                                <td>{{ $value }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @else
        <p>{{ $t('No records added.', 'لم تتم إضافة سجلات.') }}</p>
    @endif
</section>
