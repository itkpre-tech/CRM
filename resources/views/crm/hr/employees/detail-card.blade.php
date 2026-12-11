<section class="employee-detail-card">
    <h2><svg class="kp-ui-icon" aria-hidden="true"><use href="#kp-ico-{{ $card[1] }}"/></svg>{{ $card[0] }}</h2>
    @foreach([$card[2], ...($additionalFieldGroups ?? [])] as $group)
        @continue(!$group)
        <dl>
            @foreach($group as $row)
                <div>
                    <dt>{{ $row[0] }}</dt>
                    <dd dir="auto">@isset($row[2])<span class="employee-detail-status employee-detail-status-{{ $row[2] }}">{{ $row[1] }}</span>@else{{ $row[1] }}@endisset</dd>
                </div>
            @endforeach
        </dl>
    @endforeach
    @isset($emptyMessage)<p class="employee-detail-empty">{{ $emptyMessage }}</p>@endisset
</section>
