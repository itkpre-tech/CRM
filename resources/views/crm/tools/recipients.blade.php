@php
    $prefix = $prefix ?? '';
    $picked = $picked ?? collect();
    $chosen = array_map('strval', (array)old($prefix.'recipients',$picked->all()));
    $deptChosen = (array)old($prefix.'departments',[]);
@endphp
<div class="form-field">
    <label for="tools-{{ $prefix }}recipients">{{ $recipientLabel ?? 'Recipients / attendees' }} (Ctrl / Cmd to select multiple)</label>
    <select id="tools-{{ $prefix }}recipients" name="{{ $prefix }}recipients[]" multiple size="5">
        @foreach($users as $person)
            <option value="{{ $person->id }}" @selected(in_array((string)$person->id,$chosen,true))>{{ $person->name }}</option>
        @endforeach
    </select>
</div>
<div class="form-field">
    <label for="tools-{{ $prefix }}departments">Select departments (optional)</label>
    <select id="tools-{{ $prefix }}departments" name="{{ $prefix }}departments[]" multiple size="4">
        @foreach($departments as $department)
            <option value="{{ $department }}" @selected(in_array($department,$deptChosen,true))>{{ $department }}</option>
        @endforeach
    </select>
    @if(auth()->user()->canPermission('tools.broadcast'))
        <label><input type="checkbox" name="{{ $prefix }}all_staff" value="1" @checked(old($prefix.'all_staff'))> All active staff accounts</label>
    @endif
</div>
