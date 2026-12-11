<div class="record-document-list">
    @forelse($documents as $document)
        <a class="record-document-link" href="{{ route('crm.documents.download', $document->id) }}"><span>▤ {{ $document->title }}</span><small>{{ $document->original_name }} · {{ \App\Support\Crm::date($document->created_at) }}</small></a>
    @empty
        <p class="record-document-empty">{{ $t('No documents attached to this record yet.', 'لا توجد مستندات مرفقة بهذا السجل.') }}</p>
    @endforelse
</div>
<form method="post" action="{{ route('crm.documents.store') }}" enctype="multipart/form-data" class="record-upload-form">
    @csrf
    <input type="hidden" name="related_resource" value="{{ $resource }}">
    <input type="hidden" name="related_id" value="{{ $record->id }}">
    <div><label for="record-document-title">{{ $t('Document title', 'عنوان المستند') }}</label><input id="record-document-title" type="text" name="title" maxlength="255" required placeholder="{{ $t('e.g. Signed contract', 'مثال: عقد موقّع') }}"></div>
    <div><label for="record-document-file">{{ $t('Select a file (10 MB max)', 'اختر ملفًا (حتى 10 ميجابايت)') }}</label><input id="record-document-file" type="file" name="file" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx,.xls,.xlsx,.txt" required></div>
    <button class="btn primary" type="submit">＋ {{ $t('Attach document', 'إرفاق المستند') }}</button>
</form>
