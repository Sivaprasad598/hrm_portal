<?php

namespace App\Services\Ai;

/**
 * The models offered on Settings -> AI Settings, strongest first: [name, what it suits, $ in, $ out] with the prices per
 * million tokens (standard rate, read from the providers' price lists in December 2026). Any other model can be typed in
 * on the page, so a new one needs no change here.
 */
class ModelList
{
    public const MODELS = [
        'openai' => [
            'gpt-6.3-astra' => ['GPT-6.3 Astra', 'Most capable', 8, 40],
            'gpt-6.2-sol' => ['GPT-6.2 Sol', 'Strong', 2, 10],
            'gpt-6.1-terra' => ['GPT-6.1 Terra', 'Balanced', 1, 5],
            'gpt-4o-mini' => ['GPT-4o mini', 'Older, low cost', 0.15, 0.60],
            'gpt-6-luna' => ['GPT-6 Luna', 'Cheapest', 0.10, 0.50],
        ],
        'anthropic' => [
            'claude-fable-5-2' => ['Claude Fable 5.2', 'Most capable', 8, 40],
            'claude-opus-5-5' => ['Claude Opus 5.5', 'Strong', 4, 20],
            'claude-sonnet-5-5' => ['Claude Sonnet 5.5', 'Balanced', 2, 10],
            'claude-haiku-5-5' => ['Claude Haiku 5.5', 'Cheapest', 0.10, 0.50],
        ],
    ];

    /** @return array<string, string> model id => "GPT-6 Luna - Cheapest - $0.10 in / $0.50 out" */
    public static function options(string $provider): array
    {
        return array_map(fn ($m) => $m[0] . ' · ' . __($m[1]) . ' · '
            . __(':in in / :out out', ['in' => self::price($m[2]), 'out' => self::price($m[3])]), self::MODELS[$provider] ?? []);
    }

    private static function price(float $p): string
    {
        return '$' . ($p < 1 ? number_format($p, 2) : (string) $p);
    }
}
