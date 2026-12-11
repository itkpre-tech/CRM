@if(!empty($reviewedLeave->proposed_start_date) && !empty($reviewedLeave->proposed_end_date))
    <bdi><time datetime="{{ $reviewedLeave->proposed_start_date }}">{{ \App\Support\Crm::date($reviewedLeave->proposed_start_date) }}</time> – <time datetime="{{ $reviewedLeave->proposed_end_date }}">{{ \App\Support\Crm::date($reviewedLeave->proposed_end_date) }}</time></bdi>
@else
    —
@endif
