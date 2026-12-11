<div class="employee-person">
    @include('crm.hr.employees.person-avatar')
    <div>
        @if($personUrl)
            <a class="employee-name" href="{{ $personUrl }}">{{ $person->name }}</a>
        @else
            <strong class="employee-name">{{ $person->name }}</strong>
        @endif
        <small>{{ $t('Joined:', 'الانضمام:') }} {{ \App\Support\Crm::date($person->joining_date) }}</small>
    </div>
</div>
