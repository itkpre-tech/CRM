<bdi>{{ \App\Support\Crm::date($visit->work_date) }}
@if(!empty($visit->time_from))
    {{ substr($visit->time_from,0,5) }} – {{ \App\Support\Crm::date($visit->end_date) }} {{ substr($visit->time_to,0,5) }}
@else
    · {{ \App\Http\Controllers\RemsHrController::PERIODS[$visit->period] ?? $visit->period }} {{ substr((string)$visit->adjusted_time,0,5) }}
@endif
</bdi>
