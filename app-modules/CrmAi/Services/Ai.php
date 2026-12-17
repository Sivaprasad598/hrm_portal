<?php

namespace AppModules\CrmAi\Services;

use App\Models\AiSetting;
use App\Services\Ai\AiClient;
use App\Services\Ai\Saver;
use Illuminate\Support\Facades\Cache;
use AppModules\Crm\Support\CrmSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * The CRM's AI calls, on the company's own AI connection (Settings -> AI Settings: Claude, OpenAI or Gemini, the key
 * Recruitment and the card reader use). Two kinds: json() - the answer as data that fits a JSON schema - and text().
 * Either can carry one file (a photo or a PDF).
 *
 * Every call is logged (crm_ai_calls: who, which helper, tokens, ok or the error) and counted against a daily limit per
 * person (CRM setting ai.daily_limit, 60). Each helper can be switched off (ai.<helper> = 0); then, like with no AI
 * at all, the screens fall back to the plain (no AI) way - see Basic.
 */
class Ai extends AiClient
{
    public const HELPERS = [
        'fill' => ['Fill forms from text or files', 'Leads and tenders: paste an email, chat or notes, or upload a card, RFQ or tender PDF.'],
        'tidy' => ['Tidy up call notes', 'Turns rough notes into a clean summary, the next step and date, and lead updates to accept.'],
        'draft' => ['Write messages', 'WhatsApp and email drafts from the record and its history (follow-up, after a meeting, proposal...).'],
        'brief' => ['Brief me', 'A one-page brief of a lead, opportunity or account: where it stands, risks, what to do next.'],
        'next_step' => ['Nightly next steps', 'Each night, a suggested next step for leads and deals that need a push (the biggest ones worded by AI).'],
        'quote' => ['Quote helper', 'Writes the quote introduction, line descriptions and terms; past rates work without AI.'],
        'bid' => ['Bid / no-bid help', 'Suggests the tender scorecard ratings from the tender text and our company profile.'],
        'inbox' => ['Enquiry mailbox', 'Reads enquiry e-mails from the sales mailbox and fills the lead details for each.'],
        'review' => ['Monthly review', 'Writes the monthly sales review from the month\'s figures.'],
        'reader' => ['Read tender documents', 'On a tender: the eligibility checked against our profile, the documents to submit and the key dates.'],
        'bill' => ['Read bills for expenses', 'Finance → Expenses and My Expense Claims: fills the form from a photo or PDF of the bill.'],
    ];

    /** The note when an AI call failed and the plain way was used instead. */
    public const FAILED = 'AI did not answer just now, so this was done the plain way.';

    /** Helpers that only read what is given: the same input gives the same answer, so it is kept for a while. */
    private const READS = ['fill', 'bill', 'bid', 'reader'];

    public const IMAGES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];

    public static function make(?int $companyId = null): self
    {
        return new self(AiSetting::forCompany($companyId ?? company()?->id));
    }

    /** Why AI cannot be used for this helper right now (null = it can). */
    public function why(string $helper): ?string
    {
        if (!$this->setting->enabled) {
            return 'AI is off (Settings → AI Settings).';
        }
        if (!$this->setting->keyFor($this->setting->provider)) {
            return 'No AI key is saved (Settings → AI Settings).';
        }
        if (!self::helperOn($helper)) {
            return 'This AI helper is switched off (CRM Settings → AI helpers).';
        }
        if (self::usedToday() >= self::dailyLimit()) {
            return 'Your AI limit for today is used up; the plain way still works.';
        }

        return null;
    }

    public function can(string $helper): bool
    {
        return $this->why($helper) === null;
    }

    public static function helperOn(string $helper): bool
    {
        return (string) CrmSettings::get('ai.' . $helper, '1') !== '0';
    }

    public static function dailyLimit(): int
    {
        return max(0, (int) CrmSettings::get('ai.daily_limit', 60));
    }

    public static function usedToday(?int $userId = null): int
    {
        if (!Schema::hasTable('crm_ai_calls')) {
            return 0;
        }

        return DB::table('crm_ai_calls')->where('user_id', $userId ?? user()?->id)->where('created_at', '>=', now(company()?->timezone ?? config('app.timezone'))->startOfDay()->utc())->count();
    }

    public function provider(): string
    {
        return $this->setting->provider;
    }

    public function model(): string
    {
        return $this->setting->modelFor($this->setting->provider);
    }

    // ------------------------------------------------------------------ calls

    /**
     * The answer as data that fits $schema (every property in "required"; optional values typed [x, "null"]).
     *
     * @param  array{0: string, 1: string}|null  $file  [bytes, mime]: a photo or a PDF
     */
    public function json(string $helper, string $instructions, string $text, array $schema, ?array $file = null, int $maxTokens = 4000): array
    {
        $raw = $this->call($helper, $instructions, $text, $schema, $file, $maxTokens);
        $data = json_decode($raw, true);

        if (!is_array($data)) {
            $this->log($helper, 0, 0, false, 'Reply was not data');
            throw new RuntimeException('The AI reply could not be read. Try again, or fill it in by hand.');
        }

        return $data;
    }

    public function text(string $helper, string $instructions, string $text, ?array $file = null, int $maxTokens = 1500): string
    {
        return trim($this->call($helper, $instructions, $text, null, $file, $maxTokens));
    }

    private function call(string $helper, string $instructions, string $text, ?array $schema, ?array $file, int $maxTokens): string
    {
        if ($why = $this->why($helper)) {
            throw new RuntimeException($why);
        }
        if ($file && !in_array($file[1], self::IMAGES, true) && $file[1] !== 'application/pdf') {
            throw new RuntimeException('Upload a photo (JPG, PNG) or a PDF.');
        }

        $provider = $this->setting->provider;
        $key = $this->setting->keyFor($provider);
        $model = $this->model();

        // the same paper or text read again (a second click, a form opened twice) costs nothing for 12 hours
        $seen = in_array($helper, self::READS, true)
            ? 'crmai:read:' . company()?->id . ':' . md5(json_encode([$provider, $model, $instructions, $text, $schema]) . ($file ? md5($file[0]) : '')) : null;
        if ($seen && is_string($hit = Cache::get($seen))) {
            return $hit;
        }
        if ($file) {
            $file = Saver::photo(...$file);
        }

        try {
            [$out, $in, $outTokens] = match ($provider) {
                'anthropic' => $this->viaClaude($key, $model, $instructions, $text, $schema, $file, $maxTokens),
                'openai' => $this->viaOpenAi($key, $model, $instructions, $text, $schema, $file),
                'gemini' => $this->viaGemini($key, $model, $instructions, $text, $schema, $file),
                default => throw new RuntimeException('Unknown AI provider: ' . $provider),
            };
        } catch (\Throwable $e) {
            $this->log($helper, 0, 0, false, $e->getMessage());
            throw $e instanceof RuntimeException ? $e : new RuntimeException($e->getMessage());
        }

        $this->log($helper, $in, $outTokens, true, null);
        if ($seen && is_array(json_decode($out, true))) {
            Cache::put($seen, $out, now()->addHours(12));
        }

        return $out;
    }

    /** @return array{0: string, 1: int, 2: int} text, input tokens, output tokens */
    private function viaClaude(string $key, string $model, string $instructions, string $text, ?array $schema, ?array $file, int $maxTokens): array
    {
        $content = [];
        if ($file) {
            $content[] = $file[1] === 'application/pdf'
                ? ['type' => 'document', 'source' => ['type' => 'base64', 'media_type' => 'application/pdf', 'data' => base64_encode($file[0])]]
                : ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => $file[1], 'data' => base64_encode($file[0])]];
        }
        $content[] = ['type' => 'text', 'text' => $text !== '' ? $text : 'Read the attached file.'];

        $body = ['model' => $model, 'max_tokens' => $maxTokens, 'system' => $instructions,
            'messages' => [['role' => 'user', 'content' => $content]],
            // routine reading and writing: low effort is enough
            'output_config' => ['effort' => 'low'] + ($schema ? ['format' => ['type' => 'json_schema', 'schema' => $schema]] : [])];
        $headers = ['x-api-key' => $key, 'anthropic-version' => '2023-06-01'];
        // if the model declines, the API retries on a fallback model within the same call (models that offer it)
        if (preg_match('/^claude-(opus-5|fable-5|sonnet-5-5)/', $model)) {
            $body['fallbacks'] = 'default';
            $headers['anthropic-beta'] = 'server-side-fallback-2026-07-01';
        }

        try {
            $r = Http::withHeaders($headers)->timeout(120)->acceptJson()->post('https://api.anthropic.com/v1/messages', $body);
        } catch (\Illuminate\Http\Client\ConnectionException $e) {
            throw new RuntimeException('Could not reach Claude: ' . $e->getMessage());
        }
        $this->failUnlessOk($r, 'Claude');

        if ($r->json('stop_reason') === 'refusal') {
            throw new RuntimeException('Claude declined this one. Fill it in by hand.');
        }
        if ($r->json('stop_reason') === 'max_tokens') {
            throw new RuntimeException('The AI reply was cut short; try with less text.');
        }

        return [(string) collect($r->json('content', []))->where('type', 'text')->pluck('text')->implode(''),
            (int) $r->json('usage.input_tokens', 0), (int) $r->json('usage.output_tokens', 0)];
    }

    private function viaOpenAi(string $key, string $model, string $instructions, string $text, ?array $schema, ?array $file): array
    {
        $content = [];
        if ($file) {
            $content[] = $file[1] === 'application/pdf'
                ? ['type' => 'file', 'file' => ['filename' => 'upload.pdf', 'file_data' => 'data:application/pdf;base64,' . base64_encode($file[0])]]
                : ['type' => 'image_url', 'image_url' => ['url' => 'data:' . $file[1] . ';base64,' . base64_encode($file[0])]];
        }
        $content[] = ['type' => 'text', 'text' => $text !== '' ? $text : 'Read the attached file.'];

        $body = ['model' => $model, 'messages' => [['role' => 'system', 'content' => $instructions], ['role' => 'user', 'content' => $content]]];
        if ($schema) {
            $body['response_format'] = ['type' => 'json_schema', 'json_schema' => ['name' => 'answer', 'strict' => true, 'schema' => $schema]];
        }
        $r = Http::withToken($key)->timeout(120)->acceptJson()->post('https://api.openai.com/v1/chat/completions', $body + Saver::openAi($model));
        $this->failUnlessOk($r, 'OpenAI');

        if ($r->json('choices.0.message.refusal')) {
            throw new RuntimeException('OpenAI declined this one. Fill it in by hand.');
        }

        return [(string) $r->json('choices.0.message.content', ''), (int) $r->json('usage.prompt_tokens', 0), (int) $r->json('usage.completion_tokens', 0)];
    }

    private function viaGemini(string $key, string $model, string $instructions, string $text, ?array $schema, ?array $file): array
    {
        $parts = [];
        if ($file) {
            $parts[] = ['inline_data' => ['mime_type' => $file[1], 'data' => base64_encode($file[0])]];
        }
        $parts[] = ['text' => $text !== '' ? $text : 'Read the attached file.'];

        $body = ['systemInstruction' => ['parts' => [['text' => $instructions]]], 'contents' => [['role' => 'user', 'parts' => $parts]]];
        if ($schema) {
            $body['generationConfig'] = ['responseMimeType' => 'application/json', 'responseSchema' => $this->geminiSchema($schema)];
        }
        $r = Http::withHeaders(['x-goog-api-key' => $key])->timeout(120)->acceptJson()
            ->post('https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($model) . ':generateContent', $body);
        $this->failUnlessOk($r, 'Gemini');

        if (in_array($r->json('candidates.0.finishReason'), ['SAFETY', 'RECITATION', 'PROHIBITED_CONTENT', 'BLOCKLIST'], true)) {
            throw new RuntimeException('Gemini declined this one. Fill it in by hand.');
        }

        return [(string) collect($r->json('candidates.0.content.parts', []))->pluck('text')->implode(''),
            (int) $r->json('usageMetadata.promptTokenCount', 0), (int) $r->json('usageMetadata.candidatesTokenCount', 0)];
    }

    private function log(string $helper, int $in, int $out, bool $ok, ?string $error): void
    {
        if (!Schema::hasTable('crm_ai_calls')) {
            return;
        }
        DB::table('crm_ai_calls')->insert(['company_id' => company()?->id ?? 0, 'user_id' => user()?->id, 'helper' => $helper,
            'provider' => $this->setting->provider, 'model' => mb_substr($this->model(), 0, 80), 'input_tokens' => $in, 'output_tokens' => $out,
            'ok' => $ok, 'error' => $error ? mb_substr($error, 0, 255) : null, 'created_at' => now()]);
    }

    // ------------------------------------------------------------------ uploads

    /**
     * An uploaded file as [bytes, mime] for the AI, or as text for the plain reader: photos and PDFs go to the AI;
     * text, e-mail (.eml), vCard (.vcf) and CSV are read as text.
     *
     * @return array{file: ?array, text: string}
     */
    public static function upload(?\Illuminate\Http\UploadedFile $f): array
    {
        if (!$f || !$f->isValid()) {
            return ['file' => null, 'text' => ''];
        }
        if ($f->getSize() > 15 * 1024 * 1024) {
            throw new RuntimeException('The file is over 15 MB.');
        }
        $mime = strtolower((string) $f->getMimeType());
        $ext = strtolower($f->getClientOriginalExtension());
        $bytes = (string) file_get_contents($f->getRealPath());

        if (in_array($mime, self::IMAGES, true) || $mime === 'application/pdf' || $ext === 'pdf') {
            return ['file' => [$bytes, $mime === 'application/pdf' || $ext === 'pdf' ? 'application/pdf' : $mime], 'text' => ''];
        }
        if (str_starts_with($mime, 'text/') || in_array($ext, ['txt', 'eml', 'vcf', 'csv', 'msg'], true)) {
            $text = mb_convert_encoding($bytes, 'UTF-8', 'UTF-8, ISO-8859-1');
            if ($ext === 'eml') {
                $text = Basic::emailText($text);
            }

            return ['file' => null, 'text' => mb_substr($text, 0, 30000)];
        }

        throw new RuntimeException('Upload a photo, a PDF, or a text / e-mail / vCard file.');
    }
}
