<?php

namespace AppModules\RecruitPlus\Services;

use App\Models\JobPosition;
use App\Models\RecruitInbound;
use App\Services\Recruit\CandidateIntake;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Resumes -> Import: a job board's export sheet and / or resume files, kept privately under storage/app until the
 * import is done (or a day passes). rows() reads them the same way every time, so a row's number on the preview is
 * the row that is imported. Each one goes through CandidateIntake, like the mailbox and the website, and is
 * recorded under Incoming Applications; the same person from the same file is not taken in twice.
 */
class Importer
{
    private const FOLDER = 'recruit-imports';

    public const MAX_RESUMES = 200;

    public function __construct(protected CandidateIntake $intake)
    {
    }

    public static function disk(): Filesystem
    {
        return Storage::build(['driver' => 'local', 'root' => storage_path('app')]);
    }

    public function start(string $source, ?int $positionId, $sheet): string
    {
        $this->cleanUp();
        $token = Str::random(32);
        $disk = self::disk();
        $disk->put($this->path($token) . '/about.json', json_encode(['company' => company()->id, 'user' => user()->id, 'source' => $source, 'position' => $positionId]));

        if ($sheet) {
            $disk->putFileAs($this->path($token), $sheet, 'sheet.' . strtolower($sheet->getClientOriginalExtension()));
        }

        return $token;
    }

    /** What was chosen for this import, only for the person who started it. */
    public function about($token): ?array
    {
        if (!is_string($token) || !preg_match('/^[A-Za-z0-9]{32}$/', $token) || !self::disk()->exists($this->path($token) . '/about.json')) {
            return null;
        }

        $about = json_decode((string) self::disk()->get($this->path($token) . '/about.json'), true);

        return $about && $about['company'] === company()->id && $about['user'] === user()->id ? $about + ['token' => $token] : null;
    }

    /** Keep one resume for this import. @return string|null why not */
    public function addResume(array $about, $file): ?string
    {
        $ext = strtolower($file->getClientOriginalExtension());

        if (!in_array($ext, CandidateIntake::RESUME_EXTENSIONS, true)) {
            return 'The resume must be a PDF or Word file.';
        }

        if ($file->getSize() > CandidateIntake::MAX_FILE_BYTES) {
            return 'The resume can be at most 5 MB.';
        }

        if (!CandidateIntake::contentMatches($ext, (string) file_get_contents($file->getRealPath()))) {
            return 'Not a readable PDF or Word file.';
        }

        if (count($this->resumes($about)) >= self::MAX_RESUMES) {
            return 'At most ' . self::MAX_RESUMES . ' resumes in one import.';
        }

        // The file is stored under our own name; the name it came with only goes in the note beside it
        $id = Str::random(16);
        $dir = $this->path($about['token']) . '/resumes';
        self::disk()->putFileAs($dir, $file, $id . '.' . $ext);
        self::disk()->put($dir . '/' . $id . '.json', json_encode(['name' => mb_substr(basename($file->getClientOriginalName()), -150), 'ext' => $ext, 'at' => microtime(true)]));

        return null;
    }

    /** @return array<int, array{id: string, path: string, name: string, ext: string}> in the order they were added */
    private function resumes(array $about): array
    {
        $out = [];

        foreach (self::disk()->files($this->path($about['token']) . '/resumes') as $f) {
            if (str_ends_with($f, '.json')) {
                $out[] = ['id' => basename($f, '.json'), 'path' => substr($f, 0, -5)] + json_decode((string) self::disk()->get($f), true);
            }
        }

        usort($out, fn ($a, $b) => [$a['at'], $a['id']] <=> [$b['at'], $b['id']]);

        return $out;
    }

    /** @return array|string rows for the preview and the import, or what is wrong */
    public function rows(array $about)
    {
        $sheet = collect(self::disk()->files($this->path($about['token'])))->first(fn ($f) => str_starts_with(basename($f), 'sheet.'));
        $rows = $sheet ? SheetReader::read(self::disk()->path($sheet)) : [];

        if (is_string($rows)) {
            return $rows;
        }

        $rows = array_map(fn ($row) => $row + ['resume' => null, 'only_resume' => false], $rows);
        $left = [];

        foreach ($this->resumes($about) as $resume) {
            $at = $this->rowOf($resume['name'], $rows);

            if ($at !== null && !$rows[$at]['resume']) {
                $rows[$at]['resume'] = $resume;
            } else {
                $left[] = $resume;
            }
        }

        // A resume no row belongs to is a candidate of its own: what its name and (Word) text tell
        foreach ($left as $resume) {
            $rows[] = $this->fromResume($resume) + ['line' => null, 'resume' => $resume, 'only_resume' => true];
        }

        if (!$rows) {
            return 'None of the resumes could be used.';
        }

        $position = $about['position'] ? JobPosition::find($about['position']) : null;
        $seen = [];

        foreach ($rows as $i => &$row) {
            $row['position_found'] = $position ?? $this->intake->findPosition($row['position'] ?? null, null, $about['company']);
            $row['error'] = $row['warning'] = $row['existing'] = null;
            $email = $row['email'] ?? null;
            $mobile = $row['mobile'] ?? null;

            if (!$email && !$mobile) {
                if (!$row['only_resume']) {
                    $row['error'] = !empty($row['bad_email']) ? 'The email is not valid, and there is no mobile.' : 'No email or mobile.';
                } else {
                    $row['warning'] = 'No email or mobile known yet';
                }
            } elseif ($email && isset($seen[$email])) {
                $row['error'] = 'Same email as row ' . $seen[$email];
            } elseif ($existing = $this->intake->samePerson($email, $mobile, $about['company'])) {
                $row['existing'] = $existing->name;
            }

            if ($email && !$row['error']) {
                $seen[$email] = $i + 1;
            }

            // With a sheet, a resume that fits no row may just be named badly: HR ticks it on purpose
            $row['ticked'] = !$row['error'] && (!$sheet || !$row['only_resume']);
        }
        unset($row);

        return $rows;
    }

    /**
     * @param int[] $picked row numbers
     * @return array{imported: int, updated: int, seen: int, failed: int}
     */
    public function run(array $about, array $rows, array $picked): array
    {
        $result = ['imported' => 0, 'updated' => 0, 'seen' => 0, 'failed' => 0];

        foreach ($picked as $i) {
            if (isset($rows[$i]) && !$rows[$i]['error']) {
                $result[$this->one($about, $rows[$i])]++;
            }
        }

        return $result;
    }

    /** @return string imported | updated | seen | failed */
    private function one(array $about, array $row): string
    {
        $board = JobBoards::CHOICES[$about['source']];
        $position = $row['position_found'];
        $files = $row['resume'] ? [['name' => $row['resume']['name'],
            'content' => (string) self::disk()->get($row['resume']['path'] . '.' . $row['resume']['ext'])]] : [];
        $who = ($row['email'] ?? null) ?: (($row['mobile'] ?? null) ?: mb_strtolower((string) ($row['name'] ?? '')));

        $record = RecruitInbound::claim([
            'company_id' => $about['company'],
            'channel' => 'import',
            // With the resume in it: the same sheet again, now with resumes, adds them
            'external_id' => sha1(json_encode([$about['source'], $who, $position?->id, $files ? sha1($files[0]['content']) : null])),
            'from_email' => $row['email'] ?? null,
            'from_name' => mb_substr((string) ($row['name'] ?? ''), 0, 191),
            'subject' => mb_substr($board . ' import: ' . ($position?->title ?? (($row['position'] ?? null) ?: 'no position')), 0, 500),
            'body' => $row['message'] ?? null,
            'payload' => ['resume' => $row['resume']['name'] ?? null] + array_filter(array_diff_key($row,
                array_flip(['resume', 'position_found', 'error', 'warning', 'existing', 'ticked', 'bad_email', 'only_resume'])), fn ($v) => $v !== null && $v !== ''),
            'received_at' => now(),
        ]);

        if (!$record) {
            return 'seen';
        }

        try {
            $outcome = $this->intake->receive(['position' => $position?->id, 'source_detail' => $board . ' import'] + $row, $files, $about['source'], $about['company']);
            $record->status = $outcome['status'];
            $record->candidate_id = $outcome['candidate']->id;
            $record->job_application_id = $outcome['application']->id;
            $record->reason = $outcome['position_matched'] ? null : 'No open position named - waiting under Unassigned.';
        } catch (\Throwable $e) {
            logger()->warning('Recruitment import row failed', ['error' => $e->getMessage()]);
            $record->status = 'failed';
            $record->reason = mb_substr($e->getMessage(), 0, 500);
        }

        $record->save();

        return $record->status;
    }

    public function finish(array $about): void
    {
        self::disk()->deleteDirectory($this->path($about['token']));
    }

    /** The row a resume file belongs to: its email, mobile or full name is in the file name, and no other row's is. */
    private function rowOf(string $filename, array $rows): ?int
    {
        $base = mb_strtolower(pathinfo($filename, PATHINFO_FILENAME));
        $digits = preg_replace('/\D/', '', $base);
        $letters = fn ($text) => preg_replace('/[^\p{L}]/u', '', mb_strtolower((string) $text));
        $inFile = $letters($base);
        $cleaned = $letters($this->nameIn($filename));
        $hits = ['contact' => [], 'exact' => [], 'part' => []];

        foreach ($rows as $i => $row) {
            $name = $letters($row['name']);

            if (($row['email'] && str_contains($base, $row['email'])) || ($row['mobile'] && str_contains($digits, ltrim($row['mobile'], '+')))) {
                $hits['contact'][] = $i;
            }
            if ($name !== '' && $name === $cleaned) {
                $hits['exact'][] = $i;
            }
            if (mb_strlen($name) >= 6 && str_contains($inFile, $name)) {
                $hits['part'][] = $i;
            }
        }

        foreach ($hits as $found) {
            if ($found) {
                return count($found) === 1 ? $found[0] : null;
            }
        }

        return null;
    }

    private function fromResume(array $resume): array
    {
        $text = $resume['ext'] === 'docx' ? $this->docxText(self::disk()->path($resume['path'] . '.docx')) : '';
        $email = preg_match('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', $text, $m) ? $this->intake->email($m[0]) : null;
        $mobile = preg_match('/(?<!\d)(?:\+?91[\s-]?|0)?([6-9]\d{4}[\s-]?\d{5})(?!\d)/', $text, $m) ? preg_replace('/\D/', '', $m[1]) : null;
        // Naukri names its downloads Naukri_RahulSharma[5y_3m].pdf
        $years = preg_match('/\[(\d+y_\d+m)\]/i', $resume['name'], $m) ? SheetReader::years($m[1]) : null;

        return ['name' => $this->nameIn($resume['name']), 'email' => $email, 'mobile' => $mobile, 'total_experience' => $years, 'position' => null];
    }

    /** "Naukri_RahulSharma[5y_3m].pdf", "Asha-Rao_Resume (2).pdf" -> the person's name */
    private function nameIn(string $filename): ?string
    {
        $t = preg_replace('/\[.*?\]|\(.*?\)/', ' ', pathinfo($filename, PATHINFO_FILENAME));
        $t = preg_replace('/(?<=\p{Ll})(?=\p{Lu})/u', ' ', $t);
        $t = preg_replace('/[^\p{L}. ]+/u', ' ', $t);
        $t = preg_replace('/\b(naukri|linkedin|indeed|resume|cv|curriculum|vitae|bio ?data|profile|updated|latest|final|new|copy|of|doc|pdf|document|untitled|scan(ned)?)\b/iu', ' ', $t);
        $t = trim(preg_replace('/\s+/', ' ', $t), ' .');

        return mb_strlen($t) >= 3 ? mb_convert_case(mb_substr($t, 0, 100), MB_CASE_TITLE) : null;
    }

    private function docxText(string $path): string
    {
        $zip = new \ZipArchive();

        if ($zip->open($path) !== true) {
            return '';
        }

        $stat = $zip->statName('word/document.xml');
        $xml = $stat && $stat['size'] < 10 * 1024 * 1024 ? (string) $zip->getFromName('word/document.xml') : '';
        $zip->close();

        return html_entity_decode(strip_tags(str_replace(['</w:p>', '<w:tab/>', '<w:br/>'], "\n", $xml)), ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    private function path(string $token): string
    {
        return self::FOLDER . '/' . $token;
    }

    /** Imports left half-way hold people's details: gone after a day (at the next import). */
    private function cleanUp(): void
    {
        $root = storage_path('app/' . self::FOLDER);

        foreach (is_dir($root) ? File::directories($root) : [] as $dir) {
            if (filemtime($dir) < time() - 86400) {
                File::deleteDirectory($dir);
            }
        }
    }
}
