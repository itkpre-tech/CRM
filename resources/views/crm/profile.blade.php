@extends('crm.layout')
@section('title',\App\Support\Crm::t('Security & Profile','الحساب والأمان'))
@section('content')
@php $t=fn($a,$b)=>\App\Support\Crm::t($a,$b);@endphp
<div class="page-header"><div><p class="eyebrow">ACCOUNT / SECURITY</p><h1>{{ $t('Security & Profile','الملف الشخصي والأمان') }}</h1><p class="subtext">{{ auth()->user()->name }} · {{ auth()->user()->email }}</p></div></div>
<div class="card" style="max-width:800px"><div class="card-head"><h2>{{ $t('Change Password','تغيير كلمة المرور') }}</h2><small>{{ $t('Use a unique password','اختر كلمة مرور خاصة بك') }}</small></div><form method="post" action="{{ route('crm.password') }}">@csrf<div class="card-body"><div class="form-grid" style="grid-template-columns:1fr"><div class="form-field"><label>{{ $t('Current Password','كلمة المرور الحالية') }}</label><input type="password" name="current_password" required></div><div class="form-field"><label>{{ $t('New Password','كلمة المرور الجديدة') }}</label><input type="password" name="password" required></div><div class="form-field"><label>{{ $t('Confirm New Password','تأكيد كلمة المرور') }}</label><input type="password" name="password_confirmation" required></div></div></div><div class="form-actions"><button class="btn primary">{{ $t('Update Password','تحديث كلمة المرور') }}</button></div></form></div>
@endsection
