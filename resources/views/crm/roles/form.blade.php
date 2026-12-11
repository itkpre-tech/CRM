@extends('crm.layout')
@section('title',\App\Support\Crm::t('Edit Access Role','إعداد الدور والصلاحيات'))
@section('content')
@php $t=fn($en,$ar)=>\App\Support\Crm::t($en,$ar);$editing=$record!==null;$selected=old('permissions',$record->permissions??[]); @endphp
<div class="page-header"><div><p class="eyebrow">ADMIN TOOLS / SECURITY</p><h1>{{ $editing?$t('Edit role','تعديل الدور'):$t('New role','دور جديد') }}</h1><p class="subtext">{{ $t('Permissions are enforced by Laravel even when an employee opens a URL directly.','الصلاحيات محمية من Laravel حتى لو فتح الموظف الرابط مباشرة.') }}</p></div><a href="{{ route('crm.roles') }}" class="btn">← {{ $t('Roles','الأدوار') }}</a></div>
<form method="post" action="{{ $editing?route('crm.roles.update',$record->id):route('crm.roles.store') }}">@csrf @if($editing)@method('PUT')@endif
<div class="card"><div class="card-body"><div class="form-grid">
<div class="form-field"><label>{{ $t('Role name (English)','اسم الدور بالإنجليزية') }} *</label><input name="name" required maxlength="100" value="{{ old('name',$record->name??'') }}" placeholder="e.g. Leasing Supervisor"></div>
<div class="form-field"><label>{{ $t('Role name (Arabic)','اسم الدور بالعربية') }}</label><input name="name_ar" maxlength="100" value="{{ old('name_ar',$record->name_ar??'') }}"></div>
<div class="form-field"><label>{{ $t('Description','الوصف') }}</label><input name="description" maxlength="500" value="{{ old('description',$record->description??'') }}"></div>
<div class="form-field"><label>{{ $t('Status','حالة الدور') }}</label><select name="active"><option value="1" @selected((string)old('active',(int)($record->active??true))==='1')>{{ $t('Active','نشط') }}</option><option value="0" @selected((string)old('active',(int)($record->active??true))==='0')>{{ $t('Disabled','موقوف') }}</option></select></div>
</div></div></div>
<div class="permission-toolbar"><h2>{{ $t('Permission Matrix','مصفوفة الصلاحيات') }}</h2><span class="muted">{{ $t('Check only what this job needs. Expand departments below.','فعّل فقط ما تحتاجه هذه الوظيفة. افتح الأقسام أدناه.') }}</span></div>
@foreach($catalog as $section)
<details class="card permissions-group" {{ $loop->first?'open':'' }}><summary class="perm-summary"><b>{{ $t($section['en'],$section['ar']) }}</b><small>{{ count($section['resources']) }} {{ $t('screens','شاشات') }}</small></summary>
<div class="table-wrap"><table class="data-table permission-table"><thead><tr><th>{{ $t('Screen','الشاشة') }}</th>@foreach($actions as $action=>$names)<th>{{ $t($names[0],$names[1]) }}</th>@endforeach</tr></thead><tbody>
@foreach($section['resources'] as $resource)
<tr><td class="primary-cell">{{ $t($resource['en'],$resource['ar']) }}</td>@foreach($actions as $action=>$names)@php $key=$resource['key'].'.'.$action;$locked=$resource['locked']&&in_array($action,['edit','delete'],true);@endphp
<td><label class="permission-cell"><input type="checkbox" name="permissions[]" value="{{ $key }}" @checked(in_array($key,$selected,true)) @disabled($locked) aria-label="{{ $t($resource['en'],$resource['ar']) }}: {{ $t($names[0],$names[1]) }}"><span>{{ $locked?'—':'' }}</span></label></td>
@endforeach</tr>@endforeach</tbody></table></div></details>
@endforeach
<div class="card permissions-group"><div class="card-head"><h2>{{ $t('Special department permissions','صلاحيات الإجراءات داخل الأقسام') }}</h2></div><div class="card-body"><div class="check-grid">@foreach($extras as $key=>$names)<label><input type="checkbox" name="permissions[]" value="{{ $key }}" @checked(in_array($key,$selected,true))>{{ $t($names[0],$names[1]) }}</label>@endforeach</div></div></div>
<div class="form-actions"><a class="btn" href="{{ route('crm.roles') }}">{{ $t('Cancel','إلغاء') }}</a><button class="btn primary" type="submit">✓ {{ $t('Save role','حفظ الدور') }}</button></div></form>
@endsection
