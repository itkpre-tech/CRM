@extends('crm.layout')
@section('title',\App\Support\Crm::t('Biometric Attendance Import','استيراد حضور البصمة'))
@section('content')
@php $t=fn($en,$ar)=>\App\Support\Crm::t($en,$ar);$r=session('import_result'); @endphp
<div class="page-header"><div><p class="eyebrow">HR / TIME & ATTENDANCE</p><h1>{{ $t('Biometric Attendance Import','استيراد الحضور من جهاز البصمة') }}</h1><p class="subtext">{{ $t('Use Update to read your attendance machine directly. CSV import is an optional backup method.','اضغط تحديث لجلب الحضور من جهاز البصمة مباشرة. ملف CSV مجرد خيار احتياطي.') }}</p></div><a class="btn" href="{{ route('crm.hr.reports.attendance-summary') }}">← {{ $t('Monthly register','كشف الحضور الشهري') }}</a></div>
@if($r)<div class="card" style="margin-bottom:18px"><div class="card-body"><h3>{{ $t('Import results','نتيجة الاستيراد') }}</h3><p>{{ $t('Added','تمت الإضافة') }}: <b>{{ $r['created'] }}</b> &nbsp; {{ $t('Updated','تم التحديث') }}: <b>{{ $r['updated'] }}</b> &nbsp; {{ $t('Skipped','تم التخطي') }}: <b>{{ $r['skipped'] }}</b></p>@if(count($r['invalid']))<p>{{ $t('Invalid CSV rows','صفوف غير صالحة') }}: {{ implode(', ',$r['invalid']) }}</p>@endif @if(count($r['unknown']))<p>{{ $t('Unknown employee codes','أرقام وظيفية غير موجودة') }}: {{ implode(', ',$r['unknown']) }}</p>@endif</div></div>@endif

<div class="card" style="margin:16px 0"><div class="card-head"><h2>Attendance Management System — read-only pull</h2></div><div class="card-body">
<p>For the legacy MS Access attendance database (USERINFO / CHECKINOUT). Configure a read-only ODBC DSN on the CRM server. The application database remains MySQL.</p>
@if(session('ams_sync_error'))
<div class="alert bad">{{ session('ams_sync_error') }}</div>
@endif
@if(session('ams_sync_result'))
@php $ams=session('ams_sync_result'); @endphp
<p>Created: {{ $ams['created'] }} · Updated: {{ $ams['updated'] }} · Skipped: {{ $ams['skipped'] }} · Unmatched staff: {{ $ams['unknown_count'] }}</p>
@if(count($ams['unknown']))
<p>Unmatched employee codes: {{ implode(', ',$ams['unknown']) }}</p>
@endif
@endif
@if(config('biometric.ams_odbc_dsn') && auth()->user()->canResource('attendance','create'))
<form method="post" action="{{ route('crm.hr.attendance.system.sync') }}" class="header-actions" style="flex-wrap:wrap">
@csrf
<label>From <input type="date" name="date_from" required value="{{ old('date_from',now()->startOfMonth()->toDateString()) }}" max="{{ now()->toDateString() }}"></label>
<label>To <input type="date" name="date_to" required value="{{ old('date_to',now()->toDateString()) }}" max="{{ now()->toDateString() }}"></label>
<button class="btn primary">Pull attendance from system</button></form>
@else
<p class="muted">Not configured, or your role cannot import attendance. Use the device or CSV import below if appropriate.</p>
@endif
</div></div>
<div class="card kp21-device-card" style="margin-top:16px">
  <div class="card-head"><h2>{{ $t('Live fingerprint attendance — one click','الحضور من جهاز البصمة — بضغطة واحدة') }}</h2></div>
  <div class="card-body">
    <div class="kp22-device-nav no-print"><a class="btn" href="{{ route('crm.hr.reports.attendance-summary') }}">{{ $t('Attendance Summary','ملخص الحضور') }}</a><span class="muted">{{ $t('First use on this PC? Run SETUP_FINGERPRINT_V22_WINDOWS.bat once.','أول تشغيل على هذا الكمبيوتر؟ شغّل SETUP_FINGERPRINT_V22_WINDOWS.bat مرة واحدة.') }}</span></div>
    <p>{{ $t('Configured device:','الجهاز المحدد:') }} <strong dir="ltr">{{ config('biometric.ip') }}:{{ config('biometric.port') }}</strong> &middot; {{ $t('Local network connection','اتصال الشبكة الداخلية') }}</p>
    <p class="muted">{{ $t('Employee ID on the machine must match Employee Code in HR. The sync can fill a missing punch and preserves saved manual times. No fingerprint templates are retrieved.','يجب أن يتطابق رقم الموظف على الجهاز مع الرقم الوظيفي في HR. يمكن للمزامنة تعبئة وقت مفقود مع الحفاظ على الأوقات المدخلة يدويًا. لا يتم جلب قوالب البصمات.') }}</p>
    @if(session('device_sync_result'))
      @php $sync=session('device_sync_result'); @endphp
      <div class="hr-bulk-alert success" role="status">{{ $t('Imported','أضيف') }}: <strong>{{ $sync['created'] }}</strong> · {{ $t('Updated','تحدّث') }}: <strong>{{ $sync['updated'] }}</strong> · {{ $t('Skipped','تُخطي') }}: <strong>{{ $sync['skipped'] }}</strong> · {{ $t('Unknown staff','أرقام غير معروفة') }}: <strong>{{ $sync['unknown_count'] }}</strong>
      @if(!empty($sync['unknown']))<div>{{ $t('Unknown machine IDs (first 10):','أرقام بصمة غير مرتبطة (أول 10):') }} {{ implode(', ', $sync['unknown']) }}</div>@endif
      </div>
    @endif
    @if(session('device_sync_error'))
      @php $e=session('device_sync_error');$messages=[
       'PYTHON_NOT_FOUND'=>['Python 3 was not found on the Laravel PC. Run SETUP_FINGERPRINT_V22_WINDOWS.bat; the installer will explain how to resolve this.','لم يعثر CRM على Python 3. شغّل SETUP_FINGERPRINT_V22_WINDOWS.bat وسيعرض سبب المشكلة وطريقة معالجتها.'],
       'PYZK_NOT_INSTALLED'=>['Fingerprint driver is missing for the Python interpreter used by CRM. Run SETUP_FINGERPRINT_V22_WINDOWS.bat once in the Laravel project folder, then click Update again.','مكتبة البصمة غير متوفرة لنسخة Python التي يستخدمها CRM. شغّل SETUP_FINGERPRINT_V22_WINDOWS.bat مرة واحدة من مجلد المشروع، ثم اضغط تحديث.'],
       'DEVICE_UNREACHABLE'=>['Could not connect. Disconnect the old T-Supervisor program, confirm 10.0.0.8:4370 and verify this PC is on the same LAN.','تعذر الاتصال. افصل الاتصال من برنامج T-Supervisor القديم، وتأكد من 10.0.0.8:4370 وأن كمبيوتر Laravel على نفس الشبكة.'],
       'DEVICE_READ_FAILED'=>['Device connected, but reading punches failed. Verify the model/protocol and communication password.','تم الاتصال لكن تعذرت قراءة الحركات. تحقق من نوع الجهاز والبروتوكول وكلمة مرور الاتصال.'],
       'TOO_MANY_DAYS'=>['Too many records. Reduce BIOMETRIC_SYNC_DAYS in .env.','السجلات كثيرة جدًا. قلّل BIOMETRIC_SYNC_DAYS في .env.'],
       'BAD_CONFIGURATION'=>['Device settings are invalid.','إعدادات الجهاز غير صالحة.'],
      ]; @endphp
      <div class="hr-bulk-alert error" role="alert">{{ isset($messages[$e]) ? $t($messages[$e][0],$messages[$e][1]) : $t('Fingerprint sync failed. Check storage/logs/laravel.log.','تعذر تحديث البصمة. راجع storage/logs/laravel.log.') }}</div>
    @endif
    @if(auth()->user()->canResource('attendance','create') && auth()->user()->canPermission('hr.attendance_import'))
      <form action="{{ route('crm.hr.attendance.device.sync') }}" method="post" onsubmit="this.querySelector('button').disabled=true;this.querySelector('button').textContent='{{ $t('Connecting…','جار الاتصال…') }}';">@csrf
        <button type="submit" class="btn primary">⟳ {{ $t('Update from fingerprint machine','تحديث من جهاز البصمة') }}</button>
      </form>
    @endif
    <p class="kp21-device-hint">{{ $t('If the old attendance program is connected to the device, click Disconnect there before pressing Update here. On cPanel hosting this local IP needs a secure on-site bridge.','إذا كان برنامج الحضور القديم متصلًا بالبصمة، اضغط Disconnect فيه قبل تحديث CRM. على استضافة cPanel يحتاج العنوان الداخلي إلى موصل محلي آمن.') }}</p>
    <p class="muted">{{ $t('The CRM server (not just your browser) must be on the same LAN or connected by VPN. A cloud/cPanel server cannot normally reach 10.0.0.8. Run TEST_FINGERPRINT_V22_WINDOWS.bat to diagnose the network connection.','يجب أن يكون سيرفر CRM نفسه على شبكة الجهاز أو متصلاً عبر VPN. الاستضافة الخارجية لا تستطيع عادةً الاتصال بالعنوان 10.0.0.8. شغّل TEST_FINGERPRINT_V22_WINDOWS.bat لفحص الاتصال.') }}</p>
  </div>
</div>

<details class="kp21-csv-fallback no-print"><summary>{{ $t('Optional: import a CSV backup instead','اختياري: استيراد ملف CSV احتياطيًا') }}</summary><div class="card"><div class="card-head"><h2>{{ $t('Upload fingerprint attendance CSV','رفع ملف الحضور CSV') }}</h2><a class="btn" href="{{ route('crm.hr.attendance.template') }}">↓ {{ $t('Download sample CSV','تحميل نموذج CSV') }}</a></div>
 <form action="{{ route('crm.hr.attendance.import.submit') }}" method="post" enctype="multipart/form-data">@csrf<div class="card-body"><div class="form-grid"><div class="form-field"><label>{{ $t('CSV file (up to 2 MB)','ملف CSV حتى 2 ميجابايت') }}</label><input required name="file" type="file" accept=".csv,.txt"></div><div class="form-field"><label>{{ $t('Existing manual records','السجلات اليدوية الموجودة') }}</label><label style="display:flex;gap:8px;align-items:center"><input type="checkbox" name="overwrite" value="1"> {{ $t('Replace existing manual entries when the file has the same employee and date','استبدال الحضور اليدوي إذا كان نفس الموظف والتاريخ') }}</label></div></div><p class="muted">{{ $t('Required columns: employee_code, date, check_in, check_out. Example: EMP001,2026-10-25,08:30,17:00. Multiple rows for the same day are combined. Original manual entries are preserved unless replacement is enabled.','الأعمدة: employee_code, date, check_in, check_out. مثال: EMP001,2026-10-25,08:30,17:00. تُجمع سجلات اليوم نفسه. الإدخالات اليدوية تبقى كما هي ما لم تختر استبدالها.') }}</p></div><div class="form-actions"><button class="btn primary">{{ $t('Import attendance','استيراد الحضور') }}</button></div></form>
</div>
</details>
@endsection
