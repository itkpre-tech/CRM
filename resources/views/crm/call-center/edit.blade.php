@extends('crm.layout')
@section('title','Edit inquiry')
@section('content')
<div class="page-header"><div><p class="eyebrow">CALL CENTRE / {{ $item->reference }}</p><h1>Edit inquiry</h1><p class="subtext">Update inquiry information. Use Contacts for shared client details and Transfer Calls for assignment changes.</p></div><a class="btn" href="{{ route('crm.inquiries.show',$item->id) }}">Back</a></div>
<form method="post" action="{{ route('crm.inquiries.update',$item->id) }}" class="card">
    @csrf
    @method('PUT')
    <div class="card-body"><div class="form-grid">
        <div class="form-field"><label>Source</label><select name="source" required>
            @foreach($sources as $source)
                <option value="{{ $source }}" @selected(old('source',$item->source)===$source)>{{ ucfirst(str_replace('_',' ',$source)) }}</option>
            @endforeach
        </select></div>
        <div class="form-field"><label>Priority</label><select name="priority" required>
            @foreach(['normal','high','urgent'] as $priority)
                <option value="{{ $priority }}" @selected(old('priority',$item->priority)===$priority)>{{ ucfirst($priority) }}</option>
            @endforeach
        </select></div>
        <div class="form-field"><label>Budget</label><input name="budget" type="number" min="0" max="999999999999" step="0.01" value="{{ old('budget',$item->budget) }}"></div>
        @foreach(\App\Support\CallCenter::META as $key=>$label)
            <div class="form-field"><label for="cc-edit-{{ $key }}">{{ $label }}</label><input id="cc-edit-{{ $key }}" name="{{ $key }}" maxlength="190" value="{{ old($key,$item->$key??'') }}"></div>
        @endforeach
        <div class="form-field full"><label>Requirements</label><textarea required maxlength="10000" name="requirements" rows="5">{{ old('requirements',$item->requirements) }}</textarea></div>
    </div><div class="form-actions"><button type="submit" class="btn primary">Save changes</button><a href="{{ route('crm.inquiries.show',$item->id) }}" class="btn">Cancel</a></div></div>
</form>
@endsection
