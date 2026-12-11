@php
    $isAdmin = in_array(auth()->user()->role,['owner','admin'],true);
    $documentTypes = [
        'emirates_id'=>$t('Emirates ID','الهوية الإماراتية'),
        'passport'=>$t('Passport','جواز السفر'),
        'visa'=>$t('Visa','التأشيرة'),
        'contract'=>$t('Employment contract','عقد العمل'),
        'other'=>$t('Other','أخرى'),
    ];
    if($isAdmin) $documentTypes['private'] = $t('Private document (administrators only)','مستند خاص (للمديرين فقط)');
    $files = $canSeeFiles ? ($employeeFiles ?? collect())->where('document_type','!=','photo')->map(fn($file) => [
        'title'=>$file->title ?? $file->original_name,
        'original_name'=>$file->original_name,
        'type'=>$documentTypes[$file->document_type] ?? ucfirst(str_replace('_',' ',$file->document_type)),
        'date'=>$file->created_at,
        'url'=>route('crm.hr.employee.files.download',[$record->id,$file->id]),
    ]) : collect();
    if($isAdmin) {
        $files = $files->concat(($documents ?? collect())->map(fn($file) => [
            'title'=>$file->title,
            'original_name'=>$file->original_name,
            'type'=>$documentTypes['private'],
            'date'=>$file->created_at,
            'url'=>route('crm.documents.download',$file->id),
        ]));
    }
@endphp
@if($canSeeFiles || $isAdmin)
    <section class="employee-detail-card employee-detail-documents" id="kp18-employee-files">
        <h2><svg class="kp-ui-icon" aria-hidden="true"><use href="#kp-ico-file"/></svg>{{ $t('Secured Files','المستندات المحمية') }}</h2>
        @if($files->isNotEmpty())
            <dl>
                @foreach($files->sortByDesc('date') as $file)
                    <div>
                        <dt><a href="{{ $file['url'] }}">{{ $file['title'] }}</a></dt>
                        <dd>
                            {{ $file['type'] }} · {{ \App\Support\Crm::date($file['date']) }}
                            @if($file['original_name'] !== $file['title'])
                                <small>{{ $file['original_name'] }}</small>
                            @endif
                        </dd>
                    </div>
                @endforeach
            </dl>
        @else
            <p class="employee-detail-empty">{{ $t('No documents added.','لا توجد ملفات مرفقة بعد.') }}</p>
        @endif
        @if($canSeeFiles && $canUploadFiles)
            <form class="employee-detail-document-form no-print" method="post" enctype="multipart/form-data" action="{{ route('crm.hr.employee.files.upload',$record->id) }}">
                @csrf
                <input type="hidden" name="employee_details_upload" value="1">
                <div class="employee-detail-grid">
                    <div class="form-field">
                        <label for="employee-document-title">{{ $t('Document Title','عنوان المستند') }}</label>
                        <input id="employee-document-title" name="document_title" type="text" maxlength="255" value="{{ old('document_title') }}" required>
                    </div>
                    <div class="form-field">
                        <label for="employee-document-type">{{ $t('Document Type','نوع المستند') }}</label>
                        <select id="employee-document-type" name="document_type" required>
                            <option value="">{{ $t('Select…','اختر…') }}</option>
                            @foreach($documentTypes as $value=>$label)
                                <option value="{{ $value }}" @selected(old('document_type') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-field">
                        <label for="employee-document-file">{{ $t('Upload File','رفع الملف') }}</label>
                        <input id="employee-document-file" name="file" type="file" required accept=".jpg,.jpeg,.png,.webp,.pdf,.doc,.docx{{ $isAdmin ? ',.xls,.xlsx,.txt' : '' }}">
                    </div>
                </div>
                <button class="btn primary" type="submit">{{ $t('Upload Document','رفع المستند') }}</button>
            </form>
        @endif
    </section>
@endif
