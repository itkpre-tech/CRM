@php
    $todayDate = $today->toDateString();
    $yesterday = $today->subDay()->toDateString();
    $tomorrow = $today->addDay();
    $ranges = [
        [$t('Today', 'اليوم'), $todayDate, $todayDate],
        [$t('Yesterday', 'أمس'), $yesterday, $yesterday],
        [$t('7 Days', '٧ أيام'), $today->subDays(6)->toDateString(), $todayDate],
        [$t('1 Month', 'شهر واحد'), $tomorrow->subMonthNoOverflow()->toDateString(), $todayDate],
        [$t('3 Months', '٣ أشهر'), $tomorrow->subMonthsNoOverflow(3)->toDateString(), $todayDate],
        [$t('6 Months', '٦ أشهر'), $tomorrow->subMonthsNoOverflow(6)->toDateString(), $todayDate],
        [$t('1 Year', 'سنة واحدة'), $tomorrow->subYearNoOverflow()->toDateString(), $todayDate],
    ];
@endphp
<div class="attendance-date-ranges" role="group" aria-label="{{ $t('Quick date ranges', 'نطاقات تاريخ سريعة') }}">
    @foreach($ranges as [$label, $from, $to])
        <button class="btn" type="button" data-range-start="{{ $from }}" data-range-end="{{ $to }}" aria-pressed="false">{{ $label }}</button>
    @endforeach
</div>
