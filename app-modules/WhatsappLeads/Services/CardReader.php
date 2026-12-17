<?php

namespace AppModules\WhatsappLeads\Services;

use App\Models\AiSetting;
use App\Services\Ai\AiClient;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Reads a business card (a photo, or a PDF) into lead fields, through the company's AI provider
 * (Settings -> AI Settings: OpenAI, Claude or Gemini - the same key Recruitment uses for resumes).
 * Each card read is one paid AI call on the company's own key.
 *
 * Extends AiClient for its request / error handling; AiClient itself only reads PDFs, this adds photos.
 * sample() gives a fixed reading with no AI call (the page's "Try a sample", and the tests).
 */
class CardReader extends AiClient
{
    public const FIELDS = ['first_name', 'last_name', 'title', 'company_name', 'email', 'phone', 'mobile', 'website', 'street', 'city', 'state', 'postcode', 'country', 'service_line'];

    private const IMAGES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];

    private const INSTRUCTIONS = 'You read business cards for a sales team. Return only what is printed on the card; use null for anything '
        . 'that is not on it - never guess. first_name / last_name: the person (if only one name is printed, put it in last_name). '
        . 'title: their job title. company_name: the organisation. phone: a landline / office number; mobile: a mobile number. '
        . 'Keep phone numbers with their country code if printed. email in lower case. website without "http". '
        . 'If the image is not a business card, return every field as null.';

    /** The instructions, with the company's service lines for the AI to choose from (2026-12-17). */
    private static function instructions(): string
    {
        $lines = class_exists(\AppModules\Crm\Support\Options::class) && company() ? \AppModules\Crm\Support\Options::pairs('service_line') : [];

        return self::INSTRUCTIONS . ($lines ? ' service_line: the one of our services this company most likely needs, judged from its name, the person\'s title and anything '
            . 'printed about its business (e.g. steel fabrication or structures: a steel detailing line; architects, builders, MEP: a BIM line; survey, mapping, land, '
            . 'utilities, government departments: a GIS line). Answer with the code only, one of: ' . collect($lines)->map(fn ($l, $k) => $k . ' (' . $l . ')')->implode(', ')
            . '; null when the card does not suggest one.' : ' service_line: always null.');
    }

    public static function forCompany(int $companyId): self
    {
        return new self(AiSetting::forCompany($companyId));
    }

    public static function schema(): array
    {
        return ['type' => 'object', 'additionalProperties' => false, 'required' => self::FIELDS,
            'properties' => array_fill_keys(self::FIELDS, ['type' => ['string', 'null']])];
    }

    /** A fixed reading, no AI call: for "Try a sample" and the tests. */
    public static function sample(): array
    {
        return ['first_name' => 'Ravi', 'last_name' => 'Kumar (sample)', 'title' => 'Head of Projects', 'company_name' => 'Sample Infra Projects Pvt Ltd',
            'email' => 'ravi.kumar@sample-infra.example', 'phone' => '+91 40 2345 6789', 'mobile' => '+91 90000 12345', 'website' => 'sample-infra.example',
            'street' => '4th Floor, Sample Towers, Road No. 2', 'city' => 'Hyderabad', 'state' => 'Telangana', 'postcode' => '500033', 'country' => 'India', 'service_line' => null];
    }

    /** @return array<string, ?string> the card's fields (every key in FIELDS) */
    public function read(string $bytes, string $mime): array
    {
        $mime = strtolower(trim(explode(';', $mime)[0]));

        if (!in_array($mime, self::IMAGES, true) && $mime !== 'application/pdf') {
            throw new RuntimeException('Send the card as a photo or a PDF.');
        }

        if (!$this->setting->enabled) {
            throw new RuntimeException('AI features are turned off. Enable them on Settings → AI Settings to read cards.');
        }

        $provider = $this->setting->provider;
        $key = $this->setting->keyFor($provider);

        if (!$key) {
            throw new RuntimeException('No AI key is saved for ' . (AiSetting::PROVIDERS[$provider] ?? $provider) . ' (Settings → AI Settings).');
        }

        $model = $this->setting->modelFor($provider);
        [$bytes, $mime] = \App\Services\Ai\Saver::photo($bytes, $mime);
        $json = match ($provider) {
            'anthropic' => $this->cardClaude($key, $model, $bytes, $mime),
            'openai' => $this->cardOpenAi($key, $model, $bytes, $mime),
            'gemini' => $this->cardGemini($key, $model, $bytes, $mime),
            default => throw new RuntimeException('Unknown AI provider: ' . $provider),
        };

        $data = json_decode($json, true);

        if (!is_array($data)) {
            throw new RuntimeException('The AI reply could not be read as card details.');
        }

        return self::clean($data);
    }

    /** Every field present, trimmed, empty = null. */
    public static function clean(array $data): array
    {
        $out = [];

        foreach (self::FIELDS as $f) {
            $v = isset($data[$f]) && is_scalar($data[$f]) ? trim((string) $data[$f]) : '';
            $out[$f] = $v === '' || strtolower($v) === 'null' ? null : mb_substr($v, 0, 191);
        }

        if ($out['service_line']) {
            $out['service_line'] = mb_strtolower($out['service_line']);
        }

        if ($out['email']) {
            $out['email'] = mb_strtolower($out['email']);
        }

        return $out;
    }

    private function cardClaude(string $key, string $model, string $bytes, string $mime): string
    {
        $file = $mime === 'application/pdf'
            ? ['type' => 'document', 'source' => ['type' => 'base64', 'media_type' => 'application/pdf', 'data' => base64_encode($bytes)]]
            : ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => $mime, 'data' => base64_encode($bytes)]];

        $r = $this->anthropicRequest($key, [
            'model' => $model,
            'max_tokens' => 2048,
            'system' => self::instructions(),
            'messages' => [['role' => 'user', 'content' => [$file, ['type' => 'text', 'text' => 'Read this business card.']]]],
            // reading a card is routine work: low effort is enough
            'output_config' => ['effort' => 'low', 'format' => ['type' => 'json_schema', 'schema' => self::schema()]],
        ], 60);

        if ($r['stop_reason'] === 'refusal') {
            throw new RuntimeException('Claude declined to read this card.');
        }

        if ($r['stop_reason'] === 'max_tokens') {
            throw new RuntimeException('The card reply was cut short; try again.');
        }

        return $r['text'];
    }

    private function cardOpenAi(string $key, string $model, string $bytes, string $mime): string
    {
        $file = $mime === 'application/pdf'
            ? ['type' => 'file', 'file' => ['filename' => 'card.pdf', 'file_data' => 'data:application/pdf;base64,' . base64_encode($bytes)]]
            : ['type' => 'image_url', 'image_url' => ['url' => 'data:' . $mime . ';base64,' . base64_encode($bytes)]];

        $r = Http::withToken($key)->timeout(60)->acceptJson()->post('https://api.openai.com/v1/chat/completions', [
            'model' => $model,
            'messages' => [['role' => 'system', 'content' => self::instructions()], ['role' => 'user', 'content' => [$file, ['type' => 'text', 'text' => 'Read this business card.']]]],
            'response_format' => ['type' => 'json_schema', 'json_schema' => ['name' => 'business_card', 'strict' => true, 'schema' => self::schema()]],
        ] + \App\Services\Ai\Saver::openAi($model));
        $this->failUnlessOk($r, 'OpenAI');

        if ($r->json('choices.0.message.refusal')) {
            throw new RuntimeException('OpenAI declined to read this card.');
        }

        return (string) $r->json('choices.0.message.content', '');
    }

    private function cardGemini(string $key, string $model, string $bytes, string $mime): string
    {
        $r = Http::withHeaders(['x-goog-api-key' => $key])->timeout(60)->acceptJson()
            ->post('https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($model) . ':generateContent', [
                'systemInstruction' => ['parts' => [['text' => self::instructions()]]],
                'contents' => [['role' => 'user', 'parts' => [['inline_data' => ['mime_type' => $mime, 'data' => base64_encode($bytes)]], ['text' => 'Read this business card.']]]],
                'generationConfig' => ['responseMimeType' => 'application/json', 'responseSchema' => $this->geminiSchema(self::schema())],
            ]);
        $this->failUnlessOk($r, 'Gemini');

        if (in_array($r->json('candidates.0.finishReason'), ['SAFETY', 'RECITATION', 'PROHIBITED_CONTENT', 'BLOCKLIST'], true)) {
            throw new RuntimeException('Gemini declined to read this card.');
        }

        return (string) collect($r->json('candidates.0.content.parts', []))->pluck('text')->implode('');
    }
}
