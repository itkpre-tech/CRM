<span class="{{ $avatarClass ?? 'employee-avatar' }}" aria-hidden="true">
    <span>{{ mb_strtoupper(mb_substr((string) $person->name, 0, 1)) }}</span>
    @if($canSeePhotos && empty($person->deleted_at) && !empty($person->photo_id))
        <img loading="{{ $photoLoading ?? 'lazy' }}" src="{{ route('crm.hr.employee.files.download', [$person->id, $person->photo_id]) }}" alt="" data-employee-photo>
    @endif
</span>
