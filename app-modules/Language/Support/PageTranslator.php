<?php

namespace AppModules\Language\Support;

/**
 * Telugu / Hindi for the English left on a finished HR page (2026-12-17): the HR views are locked, so their text is
 * translated as the page is sent instead of in the files. A text between tags, and a placeholder / title / aria-label,
 * is looked up in resources/lang/<locale>.json as a whole ("Bank Details"), or matched against a key with values
 * ("Eligible for :v1 of :v2 months"). Scripts, styles, form values and typed data that is not a key stay as they are.
 */
class PageTranslator
{
    private const SKIP_BLOCKS = '#(<(script|style|textarea|pre|code|svg)\b.*?</\2>)#is';

    /** @var array<string, array<string, array<int, array{0: string, 1: string}>>> locale => first word => [regex, key] */
    private static array $index = [];

    private array $seen = [];

    public function html(string $html): string
    {
        $parts = preg_split(self::SKIP_BLOCKS, $html, -1, PREG_SPLIT_DELIM_CAPTURE);
        $out = '';

        for ($i = 0; $i < count($parts); $i++) {
            $p = $parts[$i];
            if (preg_match('#^<(script|style|textarea|pre|code|svg)\b#i', $p)) {
                $out .= $p;
                $i++;   // the captured tag name
                continue;
            }
            // text between tags
            $p = preg_replace_callback('/>([^<>]*[A-Za-z][^<>]*)</', fn ($m) => '>' . $this->node($m[1]) . '<', $p);
            // words people read in attributes
            $p = preg_replace_callback('/\b(placeholder|title|aria-label|data-original-title|data-placeholder|data-title)="([^"]*[A-Za-z][^"]*)"/i',
                fn ($m) => $m[1] . '="' . $this->node($m[2], true) . '"', $p);
            $out .= $p;
        }

        return $out;
    }

    private function node(string $raw, bool $attribute = false): string
    {
        if (str_contains($raw, '{{') || str_contains($raw, '@')) {
            return $raw;
        }
        // a text spot over several lines: each line on its own (one may already be translated)
        if (!$attribute && preg_match('/\S[^\S\n]*\n\s*\S/u', $raw)) {
            return implode("\n", array_map(fn ($line) => $this->node($line, true), explode("\n", $raw)));
        }
        $text = trim(preg_replace('/\s+/u', ' ', html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        if ($text === '' || !preg_match('/[A-Za-z]{2}/', $text) || mb_strlen($text) > 400) {
            return $raw;
        }
        $done = $this->seen[$text] ??= ($this->translate($text) ?? $this->sentences($text));
        if ($done === null || $done === $text) {
            return $raw;
        }
        preg_match('/^\s*/u', $raw, $lead);
        preg_match('/\s*$/u', $raw, $trail);

        return $lead[0] . htmlspecialchars($done, ENT_QUOTES, 'UTF-8', false) . $trail[0];
    }

    /** Several sentences: each one that has a translation. */
    private function sentences(string $text): ?string
    {
        $parts = preg_split('/(?<=[.?!;])\s+(?=[\p{Lu}(\d"])/u', $text) ?: [$text];
        if (count($parts) < 2) {
            return null;
        }
        $out = array_map(fn ($p) => $this->translate($p), $parts);

        return array_filter($out) ? implode(' ', array_map(fn ($o, $p) => $o ?? $p, $out, $parts)) : null;
    }

    public function translate(string $text): ?string
    {
        $plain = __t($text);
        if (is_string($plain) && trim($plain) !== '' && $plain !== $text) {
            return $plain;
        }
        // "Label:" / "Label *"
        if (preg_match('/^(.*?[A-Za-z].*?)\s*([:*])$/u', $text, $m) && is_string($t = __t($m[1])) && trim($t) !== '' && $t !== $m[1]) {
            return $t . ($m[2] === ':' ? ':' : ' *');
        }

        $first = strtolower((string) strtok($text, ' '));
        foreach (array_merge(self::index()[$first] ?? [], self::index()['*'] ?? []) as [$regex, $key]) {
            if (preg_match($regex, $text, $m)) {
                $values = array_map(fn ($v) => is_string($t = __t($v)) ? $t : $v, array_filter($m, 'is_string', ARRAY_FILTER_USE_KEY));

                $out = __($key, $values);

                return is_string($out) && trim($out) !== '' ? $out : null;
            }
        }

        return null;
    }

    private static function index(): array
    {
        $locale = app()->getLocale();
        if (isset(self::$index[$locale])) {
            return self::$index[$locale];
        }
        $file = resource_path('lang/' . $locale . '.json');
        $texts = is_file($file) ? (json_decode((string) file_get_contents($file), true) ?: []) : [];
        $rows = [];
        foreach (array_keys($texts) as $key) {
            $key = (string) $key;
            if (!preg_match('/:v\d/', $key) || strlen((string) preg_replace('/:v\d|[^A-Za-z]/', '', $key)) < 4) {
                continue;
            }
            $regex = '/^' . preg_replace('/\\\\?:v(\d)/', '(?<v$1>.+?)', preg_quote($key, '/')) . '$/us';
            if (@preg_match($regex, '') === false) {
                continue;
            }
            $first = preg_match('/^:v\d/', $key) ? '*' : strtolower((string) strtok($key, ' '));
            $rows[$first][] = [$regex, $key];
        }

        return self::$index[$locale] = $rows;
    }
}
