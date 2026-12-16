<?php

namespace AppModules\ArowanaAssist\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Arowana Assist on OpenAI (when OpenAI is the provider chosen on Settings -> AI Settings).
 *
 * A conversation is always kept in the Messages API shape (text / tool_use / tool_result blocks), so
 * Assistant stays the same for both providers and a chat can carry on after the provider is changed.
 * This class turns it into a Responses API request, and the reply back into the same shape.
 * Nothing is kept at OpenAI (store = false).
 */
class OpenAiBridge
{
    /** The model's reasoning before a set of tool calls, by the first call's id: sent back within the same question only. */
    private array $reasoning = [];

    /** @return array{content: array, stop_reason: string, usage: array} as the Messages API would answer */
    public function send(string $key, string $model, string $instructions, array $tools, array $messages): array
    {
        $body = ['model' => $model, 'store' => false, 'max_output_tokens' => 16000, 'instructions' => $instructions,
            'input' => $this->input(self::trim($messages)), 'tools' => self::tools($tools),
            // the fixed part (tools, instructions) is the same every time: one key so it is found in OpenAI's cache
            'prompt_cache_key' => 'arowana-assist'];

        // reasoning models only (gpt-4o and gpt-4.1 refuse it)
        if (\App\Services\Ai\Saver::thinks($model)) {
            $body['reasoning'] = ['effort' => 'low'];
            $body['include'] = ['reasoning.encrypted_content'];
        }

        try {
            $r = Http::withToken($key)->timeout(150)->acceptJson()->post('https://api.openai.com/v1/responses', $body);
        } catch (\Illuminate\Http\Client\ConnectionException $e) {
            throw new RuntimeException(__('Could not reach OpenAI. Check the internet connection and try again.'));
        }

        if (!$r->successful()) {
            $hint = match ($r->status()) {
                401, 403 => ' ' . __('Check the OpenAI key in Settings → AI Settings.'),
                404 => ' ' . __('Check the OpenAI model name in Settings → AI Settings.'),
                429, 500, 503 => ' ' . __('OpenAI is busy or the account is out of credit; try again shortly.'),
                default => '',
            };

            throw new RuntimeException('OpenAI returned HTTP ' . $r->status() . ': '
                . rtrim(mb_strimwidth((string) ($r->json('error.message') ?? $r->body()), 0, 300, '…'), '.') . '.' . $hint);
        }

        return $this->reply($r->json() ?: []);
    }

    /**
     * Earlier questions go back as question and answer only: the figures fetched for them are left out (they were the
     * bulk of a follow-up) and are fetched again if needed. The question being answered keeps everything.
     */
    private static function trim(array $messages): array
    {
        $ask = 0;

        foreach ($messages as $i => $m) {
            if ($m['role'] === 'user' && !is_array($m['content'])) {
                $ask = $i;
            }
        }

        $out = [];

        foreach ($messages as $i => $m) {
            if ($i < $ask && is_array($m['content'])) {
                $m['content'] = array_values(array_filter($m['content'], fn ($b) => ($b['type'] ?? '') === 'text'));

                if (!$m['content']) {
                    continue;
                }
            }

            $out[] = $m;
        }

        return $out;
    }

    /** The conversation as Responses API input items. */
    private function input(array $messages): array
    {
        $items = [];

        foreach ($messages as $m) {
            $blocks = is_array($m['content']) ? $m['content'] : [['type' => 'text', 'text' => (string) $m['content']]];

            foreach ($blocks as $b) {
                switch ($b['type'] ?? '') {
                    case 'text':
                        $items[] = ['role' => $m['role'], 'content' => (string) $b['text']];
                        break;
                    case 'tool_use':
                        array_push($items, ...($this->reasoning[$b['id']] ?? []));
                        $items[] = ['type' => 'function_call', 'call_id' => $b['id'], 'name' => $b['name'],
                            'arguments' => json_encode((object) ($b['input'] ?? []), JSON_UNESCAPED_UNICODE)];
                        break;
                    case 'tool_result':
                        $items[] = ['type' => 'function_call_output', 'call_id' => $b['tool_use_id'],
                            'output' => is_string($b['content']) ? $b['content'] : json_encode($b['content'], JSON_UNESCAPED_UNICODE)];
                        break;
                    // Claude's own thinking blocks mean nothing to another provider: left out
                }
            }
        }

        return $items;
    }

    private static function tools(array $tools): array
    {
        return array_map(fn ($t) => ['type' => 'function', 'name' => $t['name'], 'description' => $t['description'],
            'parameters' => $t['input_schema'], 'strict' => false], array_values($tools));
    }

    private function reply(array $r): array
    {
        $content = $thoughts = $calls = [];
        $refused = false;

        foreach ($r['output'] ?? [] as $item) {
            switch ($item['type'] ?? '') {
                case 'reasoning':
                    $thoughts[] = $item;
                    break;
                case 'message':
                    foreach ($item['content'] ?? [] as $part) {
                        if (($part['type'] ?? '') === 'refusal') {
                            $refused = true;
                        } elseif (trim((string) ($part['text'] ?? '')) !== '') {
                            $content[] = ['type' => 'text', 'text' => $part['text']];
                        }
                    }
                    break;
                case 'function_call':
                    $calls[] = ['type' => 'tool_use', 'id' => $item['call_id'], 'name' => $item['name'],
                        'input' => json_decode((string) ($item['arguments'] ?? ''), true) ?: []];
                    break;
            }
        }

        $cut = ($r['status'] ?? '') === 'incomplete';
        $why = $r['incomplete_details']['reason'] ?? '';

        if ($cut) {
            $calls = [];   // a call cut off half way is not run
        }

        if ($calls && $thoughts) {
            $this->reasoning[$calls[0]['id']] = $thoughts;
        }

        $refused = $refused || $why === 'content_filter';

        if (!$content && !$calls) {
            // a conversation may not hold an empty message
            $content[] = ['type' => 'text', 'text' => $refused ? 'I can\'t help with that one.' : '…'];
        }

        return [
            'content' => array_merge($content, $calls),
            'stop_reason' => $refused ? 'refusal' : ($cut ? 'max_tokens' : ($calls ? 'tool_use' : 'end_turn')),
            'usage' => ['input_tokens' => $r['usage']['input_tokens'] ?? 0, 'output_tokens' => $r['usage']['output_tokens'] ?? 0],
        ];
    }
}
