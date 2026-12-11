@if(count($values) > 1)
    <ul class="employee-listing-values" role="list">
        @foreach($values as $entry)
            <li>{{ \App\Support\Crm::reportValue($field, $entry) }}</li>
        @endforeach
    </ul>
@else
    {{ \App\Support\Crm::reportValue($field, $values[0]) }}
@endif
