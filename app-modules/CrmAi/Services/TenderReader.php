<?php

namespace AppModules\CrmAi\Services;

use AppModules\Crm\Support\CrmSettings;
use AppModules\Crm\Support\Options;
use AppModules\CrmTenders\Services\BidWork;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Tender document reader (phase 5, 2026-12-17): from the tender PDF or pasted text, the eligibility criteria checked
 * against the company profile (met / not met / unclear), the documents to submit (matched to the checklist list) and
 * the key dates. Only a reading: it is kept on the tender, and the bid owner picks which documents become bid tasks.
 */
class TenderReader
{
    public const STATES = ['met' => 'Met', 'not_met' => 'Not met', 'unclear' => 'Check'];

    public static function read(object $t, string $text, ?array $file): array
    {
        $ai = Ai::make();
        if ($why = $ai->why('reader')) {
            throw new RuntimeException(__('Reading tender documents needs AI.') . ' ' . __($why));
        }
        if (trim($text) === '' && !$file) {
            throw new RuntimeException(__('Upload the tender PDF or paste its text.'));
        }

        $docs = Options::pairs('tender_document');
        $profile = trim((string) CrmSettings::get('ai.company_profile', ''));
        $str = ['type' => 'string'];
        $schema = ['type' => 'object', 'additionalProperties' => false, 'required' => ['eligibility', 'documents', 'dates', 'summary'], 'properties' => [
            'eligibility' => ['type' => 'array', 'items' => ['type' => 'object', 'additionalProperties' => false, 'required' => ['criterion', 'state', 'why'],
                'properties' => ['criterion' => $str, 'state' => ['type' => 'string', 'enum' => array_keys(self::STATES)], 'why' => $str]]],
            'documents' => ['type' => 'array', 'items' => ['type' => 'object', 'additionalProperties' => false, 'required' => ['name', 'code'],
                'properties' => ['name' => $str, 'code' => ['type' => ['string', 'null']]]]],
            'dates' => ['type' => 'array', 'items' => ['type' => 'object', 'additionalProperties' => false, 'required' => ['what', 'date'],
                'properties' => ['what' => $str, 'date' => ['type' => ['string', 'null']]]]],
            'summary' => $str,
        ]];
        $lang = ['te' => 'Telugu', 'hi' => 'Hindi'][app()->getLocale()] ?? 'English';
        $input = 'Tender: ' . $t->title . ($t->authority ? ' (' . $t->authority . ')' : '')
            . "\n\nOur company profile:\n" . ($profile !== '' ? mb_substr($profile, 0, 4000) : '(not given: every criterion is unclear)')
            . "\n\nChecklist document codes:\n" . collect($docs)->map(fn ($l, $k) => $k . ' = ' . $l)->implode("\n")
            . (trim($text) !== '' ? "\n\nTender text:\n" . mb_substr($text, 0, 25000) : '');

        $d = $ai->json('reader', 'You read a tender for a bid team. eligibility: every pre-qualification criterion (turnover, similar work, years, certificates, '
            . 'registrations, staff), each with state met / not_met / unclear judged ONLY from the company profile, and why in one short ' . $lang . ' sentence. '
            . 'documents: every document to submit, name as written; code = the checklist code it matches, else null. dates: key dates (pre-bid, queries, '
            . 'submission, opening, validity) as YYYY-MM-DD, null when not given. summary: two sentences in ' . $lang . '. Never invent anything.', $input, $schema, $file, 3000);

        $reading = [
            'eligibility' => collect($d['eligibility'] ?? [])->map(fn ($e) => ['criterion' => mb_substr(trim((string) ($e['criterion'] ?? '')), 0, 300),
                'state' => isset(self::STATES[$e['state'] ?? '']) ? $e['state'] : 'unclear', 'why' => mb_substr(trim((string) ($e['why'] ?? '')), 0, 300)])
                ->filter(fn ($e) => $e['criterion'] !== '')->take(40)->values()->all(),
            'documents' => collect($d['documents'] ?? [])->map(fn ($x) => ['name' => mb_substr(trim((string) ($x['name'] ?? '')), 0, 180),
                'code' => isset($docs[$x['code'] ?? '']) ? $x['code'] : null])->filter(fn ($x) => $x['name'] !== '')->take(40)->values()->all(),
            'dates' => collect($d['dates'] ?? [])->map(fn ($x) => ['what' => mb_substr(trim((string) ($x['what'] ?? '')), 0, 120), 'date' => Fill::anyDate($x['date'] ?? null)])
                ->filter(fn ($x) => $x['what'] !== '')->take(15)->values()->all(),
            'summary' => mb_substr(trim((string) ($d['summary'] ?? '')), 0, 600),
            'read_at' => now()->toDateTimeString(), 'read_by' => user()?->id, 'profile' => $profile !== '',
        ];
        DB::table('crm_tenders')->where('id', $t->id)->update(['ai_reading' => json_encode($reading, JSON_UNESCAPED_UNICODE)]);

        return $reading;
    }

    public static function last(object $t): ?array
    {
        return isset($t->ai_reading) && $t->ai_reading ? json_decode($t->ai_reading, true) : null;
    }

    /** The picked documents become bid tasks for one person (by the date, else two days before the deadline). Returns [made, problems]. */
    public static function makeTasks(object $t, array $picked, int $assignee, ?string $due): array
    {
        $reading = self::last($t);
        $docs = $reading['documents'] ?? [];
        $have = DB::table('crm_tender_tasks')->where('tender_id', $t->id)->get(['title', 'document']);
        $tz = company()->timezone;
        $deadline = $t->deadline_at ? Carbon::parse($t->deadline_at)->timezone($tz)->startOfDay() : null;
        $due = $due ?: ($deadline && $deadline->copy()->subDays(2)->gte(now($tz)->startOfDay()) ? $deadline->copy()->subDays(2)->toDateString() : null);
        $made = 0;
        $problems = [];

        foreach (array_unique(array_map('intval', $picked)) as $i) {
            if (!isset($docs[$i])) {
                continue;
            }
            $doc = $docs[$i];
            $title = 'Prepare: ' . $doc['name'];
            if ($have->contains(fn ($h) => ($doc['code'] && $h->document === $doc['code']) || $h->title === $title)) {
                continue;   // already a task
            }
            $e = BidWork::saveTask($t, ['title' => $title, 'document' => $doc['code'] ?? '', 'assignee_id' => $assignee, 'due_date' => $due]);
            $e ? $problems[] = implode(' ', $e) : $made++;
        }

        return [$made, array_values(array_unique($problems))];
    }
}
