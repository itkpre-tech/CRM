@php
    $t = \App\Support\Crm::t(...);
    $generatedAt = now();
@endphp
<header class="employee-print-brand">
    <img src="{{ asset('assets/images/logo.svg') }}" alt="Kings’ Palace Real Estate">
    <div>
        <span>{{ $t('HR Module', 'قسم الموارد البشرية') }}</span>
        <h2>{{ $reportTitle }}</h2>
    </div>
    <time datetime="{{ $generatedAt->toIso8601String() }}">{{ $t('Generated', 'تاريخ الإصدار') }} {{ $generatedAt->format('d-m-Y, H:i') }}</time>
</header>
