<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

final class EmployeeFiles
{
    public static function addProfilePhotoId(Builder $employees): void
    {
        $employees->addSelect(['photo_id' => DB::table('employee_files')->selectRaw('MAX(id)')
            ->whereColumn('employee_id', 'employees.id')->where('document_type', 'photo')
            ->whereIn('mime_type', ['image/jpeg', 'image/png', 'image/webp'])]);
    }

    public static function store(Request $request, int $employee, string $type, UploadedFile $file, string $field = 'file', ?string $title = null): string
    {
        $stored = $file->store('employee-secure/'.$employee, 'local');
        if ($stored === false) {
            throw ValidationException::withMessages([$field => 'The employee file could not be saved.']);
        }

        try {
            DB::transaction(function () use ($request, $employee, $type, $file, $stored, $title) {
                $now = now();
                $id = DB::table('employee_files')->insertGetId([
                    'employee_id' => $employee,
                    'document_type' => $type,
                    'original_name' => mb_substr(basename(str_replace('\\', '/', $file->getClientOriginalName())), 0, 250),
                    'stored_path' => $stored,
                    'mime_type' => $file->getMimeType(),
                    'size_bytes' => $file->getSize(),
                    'uploaded_by' => $request->user()->id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ] + ($title === null ? [] : ['title'=>$title]));
                DB::table('audit_logs')->insert([
                    'user_id' => $request->user()->id,
                    'resource' => 'employee_files',
                    'record_id' => $id,
                    'action' => 'created',
                    'details' => json_encode(['employee_id' => $employee, 'type' => $type]),
                    'ip' => $request->ip(),
                    'created_at' => $now,
                ]);
            });
        } catch (\Throwable $error) {
            Storage::disk('local')->delete($stored);
            throw $error;
        }

        return $stored;
    }
}
