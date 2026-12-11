<?php

namespace AppModules\Crm\Services;

use AppModules\Crm\Support\CrmSettings;
use AppModules\Crm\Support\Options;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Documents on CRM records, kept privately under storage/app/crm/<type>/<id>/ and downloaded through the app. */
class Files
{
    public const EXTENSIONS = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'jpg', 'jpeg', 'png', 'dwg', 'dxf', 'ifc', 'zip', 'kml', 'kmz', 'txt'];

    /**
     * The private disk: storage/app (not web-reachable). The app's 'local' disk is public/user-uploads, so it is not used
     * for new files; files stored there before 2026-12-11 are moved by migration 2026_12_11_100001 and still read from
     * there as a fallback until moved.
     */
    public static function disk(): \Illuminate\Filesystem\FilesystemAdapter
    {
        static $disk = null;

        return $disk ??= Storage::build(['driver' => 'local', 'root' => storage_path('app')]);
    }

    public static function maxMb(): int
    {
        return max(1, CrmSettings::int('file_max_mb', 15));
    }

    /** @return string|null the problem, or null when the file can be taken */
    public static function problem(?UploadedFile $file, ?string $category): ?string
    {
        if (!$file || !$file->isValid()) {
            return 'Choose a file to upload.';
        }

        if (!in_array(strtolower($file->getClientOriginalExtension()), self::EXTENSIONS, true)) {
            return 'This kind of file is not accepted. Allowed: ' . implode(', ', self::EXTENSIONS) . '.';
        }

        if ($file->getSize() > self::maxMb() * 1024 * 1024) {
            return 'The file is larger than ' . self::maxMb() . ' MB.';
        }

        if (!Options::valid('file_category', (string) $category)) {
            return 'Choose the file category.';
        }

        return null;
    }

    public static function store(string $subjectType, int $subjectId, UploadedFile $file, string $category): int
    {
        $name = mb_substr($file->getClientOriginalName(), 0, 191);
        $stored = self::disk()->putFileAs('crm/' . $subjectType . '/' . $subjectId, $file, Str::random(24) . '.' . strtolower($file->getClientOriginalExtension()));

        $id = (int) DB::table('crm_files')->insertGetId([
            'company_id' => company()->id, 'subject_type' => $subjectType, 'subject_id' => $subjectId, 'category' => $category,
            'name' => $name, 'path' => $stored, 'size' => (int) $file->getSize(), 'mime' => mb_substr((string) $file->getClientMimeType(), 0, 120),
            'uploaded_by' => user()->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        Audit::event($subjectType, $subjectId, 'file_added', $name);

        return $id;
    }

    public static function for(string $subjectType, int $subjectId): \Illuminate\Support\Collection
    {
        return DB::table('crm_files as f')->leftJoin('users as u', 'u.id', '=', 'f.uploaded_by')
            ->where('f.company_id', company()->id)->where('f.subject_type', $subjectType)->where('f.subject_id', $subjectId)->whereNull('f.deleted_at')
            ->orderByDesc('f.id')->get(['f.*', 'u.name as by_name']);
    }

    public static function find(int $id): ?object
    {
        return DB::table('crm_files')->where('company_id', company()->id)->where('id', $id)->whereNull('deleted_at')->first();
    }

    /** Soft delete: the file stays on disk (the record's history keeps it); only Super Admin purges. */
    public static function remove(object $file): void
    {
        DB::table('crm_files')->where('id', $file->id)->update(['deleted_at' => now()]);
        Audit::event($file->subject_type, (int) $file->subject_id, 'file_removed', $file->name);
    }

    public static function download(object $file)
    {
        $disk = self::disk()->exists($file->path) ? self::disk() : Storage::disk('local');   // the public disk: files not yet moved
        abort_if(!$disk->exists($file->path), 404);

        return $disk->download($file->path, $file->name);
    }

    public static function size(int $bytes): string
    {
        return $bytes >= 1048576 ? round($bytes / 1048576, 1) . ' MB' : max(1, round($bytes / 1024)) . ' KB';
    }
}
