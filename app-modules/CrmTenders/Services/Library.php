<?php

namespace AppModules\CrmTenders\Services;

use AppModules\Crm\Services\Audit;
use AppModules\Crm\Support\CrmSettings;
use AppModules\Crm\Support\Options;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The company document library: the certificates every bid needs (GST, PAN, MSME / Udyam, ISO, turnover, experience,
 * power of attorney ...), each with its expiry. Attached to a tender in one click, which ticks its checklist item.
 * Files are kept in storage/app/crm-library (not public) and handed out only through the download route.
 */
class Library
{
    public const EXTENSIONS = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'jpg', 'jpeg', 'png', 'zip'];

    public static function query()
    {
        return DB::table('crm_company_documents as d')->leftJoin('users as u', 'u.id', '=', 'd.uploaded_by')
            ->where('d.company_id', company()->id)->select('d.*', 'u.name as by_name');
    }

    /** valid / expiring / expired / none */
    public static function state(object $doc): string
    {
        if (!$doc->expires_on) {
            return 'none';
        }

        $days = (int) floor(now()->startOfDay()->diffInDays(Carbon::parse($doc->expires_on), false));

        return $days < 0 ? 'expired' : ($days <= (int) CrmSettings::get('tender.doc_expiry_days', 30) ? 'expiring' : 'valid');
    }

    public const STATES = ['valid' => ['Valid', '#12b76a'], 'expiring' => ['Expiring soon', '#f79009'], 'expired' => ['Expired', '#d92d20'], 'none' => ['No expiry', '#98a2b3']];

    /** @return array<string, string> errors */
    public static function save(array $in, ?UploadedFile $file, ?object $current = null): array
    {
        $e = [];
        $v = [
            'name' => mb_substr(trim((string) ($in['name'] ?? '')), 0, 191),
            'category' => ($in['category'] ?? '') !== '' && Options::valid('tender_document', $in['category']) ? $in['category'] : null,
            'doc_number' => mb_substr(trim((string) ($in['doc_number'] ?? '')), 0, 120) ?: null,
            'issued_on' => null, 'expires_on' => null,
            'notes' => mb_substr(trim((string) ($in['notes'] ?? '')), 0, 500) ?: null,
            'is_active' => !isset($in['is_active']) || !empty($in['is_active']) ? 1 : 0,
        ];

        foreach (['issued_on', 'expires_on'] as $k) {
            if (trim((string) ($in[$k] ?? '')) !== '') {
                try {
                    $v[$k] = Carbon::parse($in[$k])->toDateString();
                } catch (\Throwable $x) {
                    $e[$k] = 'Not a valid date.';
                }
            }
        }

        if ($v['name'] === '') { $e['name'] = 'Name the document.'; }
        if ($v['issued_on'] && $v['expires_on'] && $v['expires_on'] < $v['issued_on']) { $e['expires_on'] = 'Expires before it was issued.'; }
        if (!$current && !$file) { $e['file'] = 'Choose the file.'; }

        if ($file) {
            if (!$file->isValid() || !in_array(strtolower($file->getClientOriginalExtension()), self::EXTENSIONS, true)) {
                $e['file'] = 'Allowed: ' . implode(', ', self::EXTENSIONS) . '.';
            } elseif ($file->getSize() > max(1, CrmSettings::int('file_max_mb', 15)) * 1048576) {
                $e['file'] = 'The file is larger than ' . CrmSettings::int('file_max_mb', 15) . ' MB.';
            }
        }

        if ($e) {
            return $e;
        }

        if ($file) {
            $dir = storage_path('app/crm-library/' . company()->id);
            @mkdir($dir, 0775, true);
            $stored = Str::random(32) . '.' . strtolower($file->getClientOriginalExtension());
            copy($file->getRealPath(), $dir . '/' . $stored);
            $v += ['file_name' => mb_substr($file->getClientOriginalName(), 0, 191), 'file_path' => 'crm-library/' . company()->id . '/' . $stored, 'file_size' => (int) $file->getSize()];

            if ($current && $current->file_path) {
                @unlink(storage_path('app/' . $current->file_path));
            }
        }

        if ($current) {
            DB::table('crm_company_documents')->where('id', $current->id)->update($v + ['updated_at' => now()]);
        } else {
            DB::table('crm_company_documents')->insert($v + ['company_id' => company()->id, 'uploaded_by' => user()->id, 'created_at' => now(), 'updated_at' => now()]);
        }

        return [];
    }

    /** Attach to a tender; its checklist item is ticked. An expired document is refused. */
    public static function attach(object $tender, object $doc): ?string
    {
        if (self::state($doc) === 'expired') {
            return $doc->name . ' expired on ' . Carbon::parse($doc->expires_on)->format('d M Y') . ' - upload the renewed one first.';
        }

        DB::table('crm_tender_documents')->insertOrIgnore(['tender_id' => $tender->id, 'document_id' => $doc->id, 'attached_by' => user()->id, 'created_at' => now()]);

        if ($doc->category) {
            $ticked = array_filter(explode(',', (string) DB::table('crm_tenders')->where('id', $tender->id)->value('checklist')));

            if (!in_array($doc->category, $ticked, true)) {
                $ticked[] = $doc->category;
                DB::table('crm_tenders')->where('id', $tender->id)->update(['checklist' => implode(',', $ticked), 'updated_at' => now()]);
            }
        }

        Audit::event('tender', (int) $tender->id, 'document_attached', $doc->name);

        return null;
    }

    public static function forTender(int $tenderId): \Illuminate\Support\Collection
    {
        return DB::table('crm_tender_documents as td')->join('crm_company_documents as d', 'd.id', '=', 'td.document_id')
            ->where('td.tender_id', $tenderId)->orderBy('d.name')->get(['d.*', 'td.id as link_id']);
    }
}
