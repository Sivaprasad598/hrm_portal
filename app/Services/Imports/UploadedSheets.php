<?php

namespace App\Services\Imports;

use App\Support\SchemaCache;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The sheets uploaded to Attendance Import and Payroll Import, kept so the upload history can hand
 * them back. A sheet is kept when it is read (preview) - in storage/app/import-sheets/<kind>/<year>/,
 * never public - and tied to its upload when that is saved. A sheet read but never saved is removed
 * by sweep() after a day.
 */
class UploadedSheets
{
    public const DIR = 'import-sheets';

    /** Keep an uploaded sheet; the path (relative to storage/app) to carry in the preview, or null. */
    public static function keep(?UploadedFile $file, string $kind): ?string
    {
        if (!$file || !$file->isValid()) {
            return null;
        }

        try {
            self::sweep();
            $ext = strtolower($file->getClientOriginalExtension() ?: 'xlsx');
            $ext = in_array($ext, ['xlsx', 'xls', 'csv', 'txt'], true) ? $ext : 'xlsx';
            $dir = self::DIR . '/' . $kind . '/' . now()->format('Y');
            $name = now()->format('Ymd_His') . '_' . Str::random(8) . '.' . $ext;
            // storage/app itself (the "local" disk here is the public uploads folder: never for these)
            $full = storage_path('app/' . $dir);
            if (!is_dir($full) && !mkdir($full, 0775, true) && !is_dir($full)) {
                return null;
            }

            return copy($file->getRealPath(), $full . '/' . $name) ? $dir . '/' . $name : null;
        } catch (\Throwable $e) {
            report($e);

            return null;   // the import goes on; only the copy is missing
        }
    }

    /** Tie a kept sheet to its saved upload row. */
    public static function attach(string $table, ?int $id, ?string $path): void
    {
        if (!$id || !$path || !SchemaCache::hasColumn($table, 'stored_file')) {
            return;
        }

        DB::table($table)->where('id', $id)->update(['stored_file' => $path]);
    }

    /** The full path of a kept sheet that is still there, or null. */
    public static function path(?string $stored): ?string
    {
        if (!$stored || str_contains($stored, '..')) {
            return null;
        }

        $full = storage_path('app/' . $stored);

        return is_file($full) ? $full : null;
    }

    /** Sheets read a day ago or more and never saved with an upload. */
    public static function sweep(): void
    {
        static $done = false;

        if ($done) {
            return;
        }

        $done = true;
        $root = storage_path('app/' . self::DIR);

        if (!is_dir($root)) {
            return;
        }

        $kept = [];
        foreach (['attendance_imports', 'payroll_imports'] as $table) {
            if (SchemaCache::hasColumn($table, 'stored_file')) {
                $kept = array_merge($kept, DB::table($table)->whereNotNull('stored_file')->pluck('stored_file')->all());
            }
        }
        $kept = array_flip($kept);
        $cutoff = time() - 86400;

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) as $f) {
            $relative = self::DIR . '/' . str_replace('\\', '/', substr($f->getPathname(), strlen($root) + 1));

            if ($f->isFile() && $f->getMTime() < $cutoff && !isset($kept[$relative])) {
                @unlink($f->getPathname());
            }
        }
    }
}
