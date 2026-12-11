@extends('crm.layout')
@section('title',\App\Support\Crm::t('Roles & Permissions','الأدوار والصلاحيات'))
@section('content')
@php $t=fn($en,$ar)=>\App\Support\Crm::t($en,$ar); @endphp
<div class="page-header"><div><p class="eyebrow">ADMIN TOOLS / ACCESS CONTROL</p><h1>{{ $t('Roles & Permissions','الأدوار والصلاحيات') }}</h1><p class="subtext">{{ $t('Create job roles and control what employees may view, add, edit, archive or export.','أنشئ دورًا لكل وظيفة وحدد العرض والإضافة والتعديل والأرشفة والتصدير لكل شاشة.') }}</p></div><a class="btn primary" href="{{ route('crm.roles.create') }}">＋ {{ $t('Create role','دور جديد') }}</a></div>
<div class="notice wide-spaced">{{ $t('Owner and Admin accounts retain full access. Existing employee logins keep their old department permissions until a custom role is assigned.','حسابات Owner وAdmin لها كامل الصلاحيات. حسابات الموظفين الحالية تحتفظ بصلاحياتها السابقة إلى أن تربطها بدور جديد.') }}</div>
<div class="card"><div class="table-wrap"><table class="data-table"><thead><tr><th>{{ $t('Role','الدور') }}</th><th>{{ $t('Description','الوصف') }}</th><th>{{ $t('Permissions','الصلاحيات') }}</th><th>{{ $t('Employees','الموظفون') }}</th><th>{{ $t('Status','الحالة') }}</th><th></th></tr></thead><tbody>
@forelse($roles as $role)<tr><td class="primary-cell">{{ $t($role->name,$role->name_ar?:$role->name) }}</td><td>{{ $role->description?:'—' }}</td><td>{{ count($role->permissions??[]) }}</td><td>{{ $role->users_count }}</td><td><span class="badge {{ $role->active?'ok':'' }}">{{ $role->active?$t('Active','نشط'):$t('Disabled','موقوف') }}</span></td><td><a class="btn tiny" href="{{ route('crm.roles.edit',$role->id) }}">{{ $t('Edit permissions','تعديل الصلاحيات') }}</a></td></tr>
@empty<tr><td colspan="6" class="empty">{{ $t('No roles yet. Create the first role.','لا توجد أدوار. أنشئ الدور الأول.') }}</td></tr>@endforelse
</tbody></table></div></div>
<div style="margin-top:20px"><a href="{{ route('crm.users') }}" class="btn">{{ $t('Manage employee accounts','إدارة حسابات الموظفين') }} ↗</a></div>
@endsection
