<?php

namespace AppModules\ArowanaAssist\Services;

use App\Models\AiSetting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * One question to Arowana Assist: Claude reads the question, calls the read-only Tools it needs,
 * and answers. The conversation is kept as it was sent (arowana_assist_chats.messages), only ever
 * added to, so a follow-up ("and last quarter?") has the earlier answers.
 *
 * Speaks the Messages API over HTTP (the official PHP SDK cannot be installed here: composer cannot
 * reach the project's private repositories). The key is the Anthropic key on Settings -> AI Settings;
 * when OpenAI is the chosen provider there, OpenAiBridge asks OpenAI instead.
 */
class Assistant
{
    /** OpenAI when that is the provider chosen on Settings -> AI Settings (OpenAiBridge); otherwise Claude. */
    public static function usesOpenAi(?AiSetting $setting = null): bool
    {
        return ($setting ?? AiSetting::forCompany(company()?->id))->assistProvider() === 'openai';
    }

    /** The model chosen for Arowana Assist on Settings -> AI Settings (AiSetting::assistModel has the defaults). */
    public static function model(): string
    {
        return AiSetting::forCompany(company()?->id)->assistModel();
    }

    /** Questions per person per day: AROWANA_ASSIST_DAILY_LIMIT in .env, else 100. */
    public static function dailyLimit(): int
    {
        return max(1, (int) (env('AROWANA_ASSIST_DAILY_LIMIT') ?: 100));
    }

    /** Questions in one conversation before a new one is needed (keeps each request small). */
    public const MAX_QUESTIONS = 25;

    /** Rounds of tool calls for one question. */
    private const MAX_ROUNDS = 8;

    private const STABLE_PROMPT = <<<'TXT'
You are Arowana Assist, the assistant inside the company's HR and sales portal, used by its leadership (CEO, Vice President, CFO, managers) to check how the company is doing.

How you work:
- Answer only from the tools. Call the tools you need (every one the question needs in the same turn, each only once), then answer. Never guess, estimate or invent a figure; if no tool has it, say so plainly and name the page in the portal where it can be found.
- Everything is read-only, except the prepare_ tools: they only PREPARE a change to a CRM lead or deal (next step, a logged call or note, a new owner), which the person makes by pressing Confirm on the card under your answer. Use crm_find for the id first; when several records match, ask which one. Say plainly that it is ready to confirm, not done. You cannot approve or send anything else; if asked to, say which page to use.
- Lead with the answer in one or two sentences, then the supporting figures. Use a short table when comparing several items (periods, people, stages, clients). Keep it brief: leaders read this between meetings.
- Point out what needs attention (overdue, below target, past deadline, waiting) when it is in the data, without overstating it.
- Money is Indian rupees: write it Indian style, e.g. ₹45,000, ₹12.5 L (lakh), ₹1.2 Cr (crore). Dates like 12 Dec 2026.
- The financial year runs April to March; Q1 is April-June. "This quarter" and "this year" mean the financial quarter and year unless the person says otherwise.
- Say "Division" and "Sub Division", never "Department".
- When a tool gives a page link and the person would want to open it, add it as a markdown link.
- For questions that have nothing to do with the company, answer in one line and steer back.
TXT;

    private ?Tools $toolbox = null;

    private ?OpenAiBridge $openAi = null;

    public function __construct(private AiSetting $setting)
    {
    }

    /** Why the assistant cannot answer yet, or null when it can. */
    public static function notReady(): ?string
    {
        $setting = AiSetting::forCompany(company()?->id);

        if (!$setting->exists || !$setting->enabled) {
            return __('AI features are switched off. Switch them on in Settings → AI Settings.');
        }

        if (self::usesOpenAi($setting)) {
            return $setting->keyFor('openai') ? null : __('No OpenAI key is saved. Add one in Settings → AI Settings.');
        }

        if (!$setting->keyFor('anthropic')) {
            return __('No Anthropic (Claude) key is saved. Add one in Settings → AI Settings.');
        }

        return null;
    }

    /**
     * Ask one question in a conversation (a new one when $chatId is null).
     *
     * @return array{chat_id: int, answer: string, title: string}
     */
    public function ask(?int $chatId, string $question): array
    {
        $user = user();
        $started = microtime(true);
        $chat = $chatId ? DB::table('arowana_assist_chats')->where('id', $chatId)->where('user_id', $user->id)->first() : null;

        if ($chatId && !$chat) {
            throw new RuntimeException(__('That conversation was not found. Start a new one.'));
        }

        if ($chat && $chat->questions >= self::MAX_QUESTIONS) {
            throw new RuntimeException(__('This conversation is long. Start a new chat to carry on.'));
        }

        $messages = $chat ? (json_decode((string) $chat->messages, true) ?: []) : [];
        $messages[] = ['role' => 'user', 'content' => $question];

        $usage = ['in' => 0, 'out' => 0];
        $used = [];
        $answer = '';
        $error = null;

        try {
            for ($round = 0; $round < self::MAX_ROUNDS; $round++) {
                $response = $this->send($messages);
                $usage['in'] += (int) ($response['usage']['input_tokens'] ?? 0) + (int) ($response['usage']['cache_read_input_tokens'] ?? 0)
                    + (int) ($response['usage']['cache_creation_input_tokens'] ?? 0);
                $usage['out'] += (int) ($response['usage']['output_tokens'] ?? 0);
                $content = $response['content'] ?? [];
                $stop = $response['stop_reason'] ?? null;

                // the reply goes back exactly as it came (thinking blocks included)
                $messages[] = ['role' => 'assistant', 'content' => $content];

                if ($stop === 'refusal') {
                    $answer = __('I can\'t help with that one. Try asking it another way.');
                    break;
                }

                $calls = array_values(array_filter($content, fn ($b) => ($b['type'] ?? '') === 'tool_use'));

                if ($stop === 'tool_use' && $calls) {
                    $results = [];

                    foreach ($calls as $call) {
                        $used[] = $call['name'];
                        $results[] = $this->runTool($call);
                    }

                    // every result in one message
                    $messages[] = ['role' => 'user', 'content' => $results];
                    continue;
                }

                $answer = trim(collect($content)->where('type', 'text')->pluck('text')->implode("\n\n"));

                if ($stop === 'max_tokens') {
                    $answer .= "\n\n" . __('(The answer was cut short. Ask for a narrower part.)');
                }

                break;
            }

            if ($answer === '') {
                $answer = __('I could not finish working that out. Try a simpler question.');

                // the conversation must end on an answer before the next question
                if (end($messages)['role'] === 'user') {
                    $messages[] = ['role' => 'assistant', 'content' => [['type' => 'text', 'text' => $answer]]];
                }
            }
        } catch (\Throwable $e) {
            $error = $e->getMessage();
        }

        $title = $chat->title ?? mb_strimwidth($question, 0, 80, '…');

        if ($error === null) {
            if ($chat) {
                DB::table('arowana_assist_chats')->where('id', $chat->id)->update([
                    'messages' => json_encode($messages, JSON_UNESCAPED_UNICODE), 'questions' => $chat->questions + 1, 'updated_at' => now(),
                ]);
                $chatId = (int) $chat->id;
            } else {
                $chatId = (int) DB::table('arowana_assist_chats')->insertGetId([
                    'company_id' => company()?->id, 'user_id' => $user->id, 'title' => $title,
                    'messages' => json_encode($messages, JSON_UNESCAPED_UNICODE), 'questions' => 1, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }

        DB::table('arowana_assist_questions')->insert([
            'company_id' => company()?->id, 'user_id' => $user->id, 'chat_id' => $error === null ? $chatId : ($chat->id ?? null),
            'question' => $question, 'answer' => $error === null ? $answer : null, 'status' => $error === null ? 'ok' : 'error',
            'error' => $error ? mb_strimwidth($error, 0, 1000, '…') : null, 'model' => self::model(),
            'tools' => mb_strimwidth(implode(',', array_unique($used)), 0, 500, ''),
            'input_tokens' => $usage['in'], 'output_tokens' => $usage['out'], 'ms' => (int) round((microtime(true) - $started) * 1000),
            'created_at' => now(),
        ]);

        if ($error !== null) {
            throw new RuntimeException($error);
        }

        return ['chat_id' => $chatId, 'answer' => $answer, 'title' => $title];
    }

    /** How many questions this person asked today. */
    public static function askedToday(): int
    {
        return DB::table('arowana_assist_questions')->where('user_id', user()->id)
            ->where('created_at', '>=', now()->startOfDay())->count();
    }

    private function runTool(array $call): array
    {
        $tools = $this->toolbox ??= new Tools();

        try {
            $input = is_array($call['input'] ?? null) ? $call['input'] : [];
            $data = $tools->run((string) $call['name'], $input);
            $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);

            if (mb_strlen($json) > 40000) {
                $json = mb_substr($json, 0, 40000) . '… (cut: ask for a narrower period)';
            }

            return ['type' => 'tool_result', 'tool_use_id' => $call['id'], 'content' => $json];
        } catch (\Throwable $e) {
            report($e);

            return ['type' => 'tool_result', 'tool_use_id' => $call['id'], 'is_error' => true,
                'content' => 'This figure could not be read just now (' . mb_strimwidth($e->getMessage(), 0, 160, '…') . ').'];
        }
    }

    /** POST /v1/messages with the whole conversation. */
    private function send(array $messages): array
    {
        $model = self::model();

        if (self::usesOpenAi($this->setting)) {
            return ($this->openAi ??= new OpenAiBridge())->send((string) $this->setting->keyFor('openai'), $model,
                self::STABLE_PROMPT . "\n\n" . $this->context(), Tools::definitions(), $messages);
        }

        $key = $this->setting->keyFor('anthropic');

        if (!$key) {
            throw new RuntimeException(__('No Anthropic (Claude) key is saved. Add one in Settings → AI Settings.'));
        }

        $tools = Tools::definitions();
        // the tool list and the fixed instructions are the same every time: cache them
        $tools[count($tools) - 1]['cache_control'] = ['type' => 'ephemeral'];

        $body = [
            'model' => $model,
            'max_tokens' => 16000,
            'system' => [
                ['type' => 'text', 'text' => self::STABLE_PROMPT, 'cache_control' => ['type' => 'ephemeral']],
                ['type' => 'text', 'text' => $this->context()],
            ],
            'tools' => $tools,
            'messages' => $this->normalise($messages),
        ];

        $headers = ['x-api-key' => $key, 'anthropic-version' => '2023-06-01'];

        // current models: say how hard to think (low: it looks figures up and explains them, and thinking is billed)
        if (preg_match('/^claude-(opus|sonnet|haiku|fable|mythos)-5/', $model)) {
            $body['output_config'] = ['effort' => 'low'];
        }

        // if the model declines, the API retries on a fallback model within the same call
        if (preg_match('/^claude-(opus-5|fable-5|sonnet-5-5)/', $model)) {
            $body['fallbacks'] = 'default';
            $headers['anthropic-beta'] = 'server-side-fallback-2026-07-01';
        }

        try {
            $response = Http::withHeaders($headers)->timeout(150)->acceptJson()->post('https://api.anthropic.com/v1/messages', $body);
        } catch (\Illuminate\Http\Client\ConnectionException $e) {
            throw new RuntimeException(__('Could not reach Claude. Check the internet connection and try again.'));
        }

        if (!$response->successful()) {
            $detail = $response->json('error.message') ?? $response->body();
            $hint = match ($response->status()) {
                401, 403 => ' ' . __('Check the Anthropic key in Settings → AI Settings.'),
                404 => ' ' . __('Check the model name (AROWANA_ASSIST_MODEL).'),
                429, 529 => ' ' . __('Claude is busy or the account is out of credit; try again shortly.'),
                default => '',
            };

            throw new RuntimeException('Claude returned HTTP ' . $response->status() . ': ' . rtrim(mb_strimwidth((string) $detail, 0, 300, '…'), '.') . '.' . $hint);
        }

        return $response->json() ?: [];
    }

    /** Who is asking, today's date and the reply language: after the cached part, as it changes. */
    private function context(): string
    {
        $tz = company()->timezone ?: config('app.timezone');
        $roles = implode(', ', array_diff(user_roles(), ['employee'])) ?: 'employee';
        $language = [
            'te' => 'Telugu (Telugu script). Keep names, numbers, amounts, dates and codes as they are.',
            'hi' => 'Hindi (Devanagari script). Keep names, numbers, amounts, dates and codes as they are.',
        ][app()->getLocale()] ?? 'English.';

        return 'Today is ' . now($tz)->format('l, d F Y') . ' (' . $tz . '). Company: ' . (company()->company_name ?? '') . '.'
            . "\nThe person asking: " . user()->name . ' (roles: ' . $roles . ').'
            . "\nReply in " . $language;
    }

    /** JSON keeps an empty tool input as [], which the API refuses: it must be an object. */
    private function normalise(array $messages): array
    {
        foreach ($messages as &$message) {
            if (!is_array($message['content'])) {
                continue;
            }

            foreach ($message['content'] as &$block) {
                if (($block['type'] ?? '') === 'tool_use' && (empty($block['input']) || array_is_list($block['input']))) {
                    $block['input'] = (object) ($block['input'] ?: []);
                }
            }
        }

        return $messages;
    }
}
