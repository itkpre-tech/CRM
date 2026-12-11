<dl class="employee-print-fields">
    @foreach($pairs as [$label, $value])
        <div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
    @endforeach
</dl>
