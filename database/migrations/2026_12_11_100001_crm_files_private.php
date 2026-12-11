<?php

use Illuminate\Database\Migrations\Migration;

/**
 * CRM record documents and lead-import sheets were written to the app's 'local' disk, which is public/user-uploads -
 * reachable by URL. They now go to storage/app/crm (private, served only through the download route). This moves any
 * file already under public/user-uploads/crm to the same relative path under storage/app/crm; the crm_files.path values
 * stay valid as they are (relative to the disk root).
 *
 * Safe to run more than once: a file already moved is skipped; one file at a time (memory-flat).
 * down() leaves the files where they are (private is the right place).
 */
return new class extends Migration {

    public function up(): void
    {
        $from = public_path('user-uploads/crm');
        $to = storage_path('app/crm');

        if (!is_dir($from)) {
            return;
        }

        $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($from, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);

        foreach ($items as $item) {
            $relative = substr($item->getPathname(), strlen($from) + 1);

            if ($item->isDir()) {
                @rmdir($item->getPathname());   // only empty folders go
                continue;
            }

            $target = $to . DIRECTORY_SEPARATOR . $relative;

            if (!is_dir(dirname($target))) {
                @mkdir(dirname($target), 0755, true);
            }

            if (is_file($target)) {
                continue;   // already moved; keep the public copy for a person to check
            }

            if (!@rename($item->getPathname(), $target) && @copy($item->getPathname(), $target)) {
                @unlink($item->getPathname());
            }
        }

        @rmdir($from);
    }

    public function down(): void
    {
    }
};
