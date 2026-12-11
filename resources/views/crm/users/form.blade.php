@extends('crm.layout')
@section('title',\App\Support\Crm::t('Employee Access','حسابات الموظفين'))
@section('content')
@php $t=fn($a,$b)=>\App\Support\Crm::t($a,$b);$editing=$record!==null; @endphp
<div class="page-header"><div><p class="eyebrow">ADMIN TOOLS / EMPLOYEE ACCESS</p><h1>{{ $editing?$t('Edit Login','تعديل حساب الدخول'):$t('New Employee Login','حساب دخول موظف جديد') }}</h1><p class="subtext">{{ $t('Link a system account to an HR employee, with personal login credentials and department permissions.','اربط حساب النظام بملف الموظف مع اسم دخول وكلمة مرور وصلاحيات الأقسام.') }}</p></div><a class="btn" href="{{ route('crm.users') }}">← {{ $t('Back','عودة') }}</a></div>
<div class="card"><form method="post" action="{{ $editing?route('crm.users.update',$record->id):route('crm.users.store') }}">@csrf @if($editing)@method('PUT')@endif
<div class="card-body">
 <h3>{{ $t('Login Information','معلومات الدخول') }}</h3>
 <div class="form-grid">
  <div class="form-field"><label>{{ $t('Full Name','الاسم الكامل') }} *</label><input name="name" required maxlength="190" value="{{ old('name',$record->name??'') }}"></div>
  <div class="form-field"><label>{{ $t('Username','اسم المستخدم') }}</label><input name="username" maxlength="60" autocomplete="off" value="{{ old('username',$record->username??'') }}" placeholder="e.g. mohammad.suwaidi"><small class="field-help">{{ $t('Letters, numbers, dots, underscore and dash. Login with username or email.','حروف وأرقام ونقطة وشرطة. يمكن الدخول بالاسم أو البريد.') }}</small></div>
  <div class="form-field"><label>{{ $t('Company Email (optional if username exists)','البريد الإلكتروني (اختياري عند إدخال اسم المستخدم)') }}</label><input name="email" type="email" value="{{ old('email', (isset($record) && str_ends_with((string)$record->email,'.invalid'))?'':($record->email??'')) }}"></div>
  <div class="form-field"><label>{{ $editing?$t('New Password (empty = unchanged)','كلمة مرور جديدة (فارغ = دون تغيير)'):$t('Password','كلمة المرور') }}</label><input name="password" type="password" {{ $editing?'':'required' }} autocomplete="new-password"><small class="field-help">{{ $t('You choose the password; no minimum length is enforced. Use a strong unique password for security.','اختر كلمة المرور التي تريدها دون حد أدنى مفروض. نوصي بكلمة قوية وفريدة.') }}</small></div>
  <div class="form-field"><label>{{ $t('Linked Employee HR Record','ملف الموظف المرتبط') }}</label><select name="employee_id"><option value="">{{ $t('Not linked yet','غير مرتبط بعد') }}</option>@foreach($employees as $employee)<option value="{{ $employee->id }}" {{ (string)old('employee_id',$record->employee_id??$chosenEmployee)===(string)$employee->id?'selected':'' }}>{{ $employee->employee_code }} — {{ $employee->name }}</option>@endforeach</select></div>
  <div class="form-field"><label>{{ $t('Role','الصلاحية') }}</label><select name="role" required>@foreach(['owner','admin','manager','staff','viewer'] as $role)<option value="{{ $role }}" {{ old('role',$record->role??'staff')===$role?'selected':'' }}>{{ ucfirst($role) }}</option>@endforeach</select></div>
  <div class="form-field"><label>{{ $t('Account Status','حالة الحساب') }}</label><select name="active"><option value="1" {{ old('active',$record->active??true)?'selected':'' }}>{{ $t('Active','نشط') }}</option><option value="0" {{ !old('active',$record->active??true)?'selected':'' }}>{{ $t('Disabled','معطل') }}</option></select></div>
 </div>
 <div class="permission-toolbar"><h3>{{ $t('Detailed employee permissions','صلاحيات الموظف التفصيلية') }}</h3><a class="btn tiny" href="{{ route('crm.roles') }}">{{ $t('Manage roles','إدارة الأدوار') }} ↗</a></div>
 <div class="form-field"><label>{{ $t('Assign an access role','تعيين دور الصلاحيات') }}</label>
 <select name="access_role_id" id="crm-user-access-role"><option value="">{{ $t('Legacy access (current departments)','الصلاحيات القديمة بحسب الأقسام') }}</option>
 @foreach($roles as $accessRole)<option value="{{ $accessRole->id }}" @selected((string)old('access_role_id',$record->access_role_id??'')===(string)$accessRole->id)>{{ $t($accessRole->name,$accessRole->name_ar?:$accessRole->name) }}{{ !$accessRole->active?' (disabled)':'' }}</option>@endforeach</select>
 <small class="field-help">{{ $t('The role defines screen-specific rights. Owner and Admin keep full system access.','الدور يحدد صلاحيات كل شاشة، وحسابات Owner وAdmin تحتفظ بكامل الوصول.') }}</small></div>
 <details class="permissions-group" style="margin-top:18px" open><summary class="perm-summary"><b>{{ $t('Optional: individual permission overrides','اختياري: استثناءات صلاحيات الموظف') }}</b><small>{{ $t('Inherit / Allow / Deny','توريث / سماح / منع') }}</small></summary>
 <p class="muted" style="padding:12px 16px">{{ $t('Leave Inherit for the normal role. Choose Allow or Deny for exceptions on this employee only. Overrides apply when a role is assigned.','اترك توريث لتطبيق صلاحيات الدور، أو اختر سماح أو منع لاستثناء هذا الموظف فقط. الاستثناءات تُطبق عند تعيين دور.') }}</p>
 @foreach($catalog as $section)
 <details class="permissions-group permission-subsection"><summary class="perm-summary"><b>{{ $t($section['en'],$section['ar']) }}</b></summary>
 <div class="table-wrap"><table class="data-table permission-table"><thead><tr><th>{{ $t('Screen','الشاشة') }}</th>@foreach($actions as $action=>$names)<th>{{ $t($names[0],$names[1]) }}</th>@endforeach</tr></thead><tbody>
 @foreach($section['resources'] as $res)<tr><td class="primary-cell">{{ $t($res['en'],$res['ar']) }}</td>@foreach($actions as $action=>$names)
 @php $key=$res['key'].'.'.$action;$encoded=str_replace('.','__',$key);$mode=old('permission_overrides.'.$encoded,isset($record)?((($record->permission_overrides??[])[$key]??null)===true?'allow':((($record->permission_overrides??[])[$key]??null)===false?'deny':'inherit')):'inherit'); @endphp
 <td>@if($res['locked'] && in_array($action,['edit','delete'],true))—@else<select class="perm-select" name="permission_overrides[{{ $encoded }}]" aria-label="{{ $t($res['en'],$res['ar']) }} {{ $t($names[0],$names[1]) }}"><option value="inherit" @selected($mode==='inherit')>—</option><option value="allow" @selected($mode==='allow')>{{ $t('Allow','سماح') }}</option><option value="deny" @selected($mode==='deny')>{{ $t('Deny','منع') }}</option></select>@endif</td>
 @endforeach</tr>@endforeach</tbody></table></div></details>
 @endforeach
 <div class="card-body"><strong>{{ $t('Special permissions','صلاحيات خاصة') }}</strong><div class="form-grid">@foreach($extras as $key=>$names)@php $encoded=str_replace('.','__',$key);$mode=old('permission_overrides.'.$encoded,isset($record)?((($record->permission_overrides??[])[$key]??null)===true?'allow':((($record->permission_overrides??[])[$key]??null)===false?'deny':'inherit')):'inherit');@endphp
 <div class="form-field"><label>{{ $t($names[0],$names[1]) }}</label><select name="permission_overrides[{{ $encoded }}]"><option value="inherit" @selected($mode==='inherit')>— {{ $t('Inherit','توريث') }}</option><option value="allow" @selected($mode==='allow')>{{ $t('Allow','سماح') }}</option><option value="deny" @selected($mode==='deny')>{{ $t('Deny','منع') }}</option></select></div>@endforeach</div></div>
 </details>
 <details class="permissions-group" style="margin-top:16px"><summary class="perm-summary"><b>{{ $t('Previous department permissions (legacy accounts)','صلاحيات الأقسام القديمة (للحسابات السابقة)') }}</b></summary>
 <p class="muted">{{ $t('These checkboxes apply only when no access role is assigned.','تعمل هذه الخيارات فقط إذا لم يتم تعيين دور صلاحيات.') }}</p>
 <div class="check-grid">@foreach(config('crm.sections') as $section)@if($section['key']!=='admin')<label><input type="checkbox" name="modules[]" value="{{ $section['key'] }}" {{ in_array($section['key'],old('modules',$record->modules??[]))?'checked':'' }}>{{ $t($section['name'],$section['ar']) }}</label>@endif @endforeach</div>
 </details>
</div><div class="form-actions"><a href="{{ route('crm.users') }}" class="btn">{{ $t('Cancel','إلغاء') }}</a><button class="btn primary">{{ $t('Save Login','حفظ الحساب') }}</button></div></form></div>
@endsection
