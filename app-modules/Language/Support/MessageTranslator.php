<?php

namespace AppModules\Language\Support;

/**
 * Turns a finished English message ("Lead moved to Contacted. Handed to Ravi to accept or reject.")
 * into the user's language. The texts are the ones in resources/lang/<locale>.json: a plain message is
 * looked up as it is, one with values in it is matched against the keys with :v1, :v2 ... in them.
 * A message without a translation comes back unchanged.
 */
class MessageTranslator
{
    /** stands in for a dot that belongs to a name */
    private const DOT = "\u{E000}";

    /** @var array<string, array<int, array{0: string, 1: string, 2: string}>> locale => [regex, key, strict regex] */
    private static array $patterns = [];

    public static function translate(?string $text): ?string
    {
        if ($text === null || trim($text) === '' || app()->getLocale() === 'en' || app()->getLocale() === 'eng' || mb_strlen($text) > 1500) {
            return $text;
        }

        // the dots of "Pvt. Ltd." and "K. Ravi" do not end a sentence
        $body = preg_replace('/\b(Pvt|Ltd|Inc|Co|Corp|Mr|Mrs|Ms|Dr|Er|Prof|St|\p{Lu})\.(?=[\s.])/u', '$1' . self::DOT, trim($text));

        return str_replace(self::DOT, '.', self::sentences($body) ?? $text);
    }

    private static function sentences(string $body): ?string
    {
        $found = self::one($body, true);

        if ($found !== null) {
            return $found;
        }

        // several sentences joined together: each one on its own
        $parts = preg_split('/(?<=[.?!])\s+(?=[\p{Lu}₹"(\d:])/u', $body) ?: [$body];

        if (count($parts) > 1) {
            $out = array_map(fn ($p) => self::one($p, true) ?? self::one($p, false), $parts);

            if (array_filter($out, fn ($p) => $p !== null)) {
                return implode(' ', array_map(fn ($o, $p) => $o ?? $p, $out, $parts));
            }
        }

        return self::one($body, false);
    }

    /** $strict: a value in the message may not itself hold the end of a sentence */
    private static function one(string $text, bool $strict): ?string
    {
        $plain = __t($text);

        if (is_string($plain) && $plain !== $text) {
            return $plain;
        }

        foreach (self::patterns() as [$regex, $key]) {
            // a sentence only matches a sentence, not a label such as "Before :v1"
            if (preg_match('/[.?!]$/', $text) !== preg_match('/[.?!]$/', $key) || !preg_match($regex, $text, $m)) {
                continue;
            }

            $values = array_filter($m, 'is_string', ARRAY_FILTER_USE_KEY);

            if ($strict && array_filter($values, fn ($v) => preg_match('/[\p{Ll})\d][.?!]\s+\p{Lu}/u', $v))) {
                continue;
            }

            // a value in quotes is what someone typed (an item, a name): it stays as typed
            foreach ($values as $name => $v) {
                $values[$name] = str_contains($key, '":' . $name . '"') ? $v : __t($v);
            }

            return __($key, $values);
        }

        return null;
    }

    private static function patterns(): array
    {
        $locale = app()->getLocale();

        if (isset(self::$patterns[$locale])) {
            return self::$patterns[$locale];
        }

        $file = resource_path('lang/' . $locale . '.json');
        $texts = is_file($file) ? (json_decode((string) file_get_contents($file), true) ?: []) : [];
        $rows = [];

        foreach (array_keys($texts) as $key) {
            $key = (string) $key;

            // only whole phrases: enough fixed words around the values
            if (!preg_match('/:v\d/', $key) || strlen((string) preg_replace('/:v\d|[^A-Za-z]/', '', $key)) < 5) {
                continue;
            }

            $regex = preg_replace('/\\\\?:v(\d)/', '(?<v$1>.+?)', preg_quote($key, '/'));

            if (substr_count($regex, '(?<') === count(array_unique(preg_match_all('/\(\?<v\d>/', $regex, $g) ? $g[0] : []))) {
                $rows[] = ['/^' . $regex . '$/us', $key, strlen((string) preg_replace('/:v\d/', '', $key))];
            }
        }

        usort($rows, fn ($a, $b) => $b[2] <=> $a[2]);

        return self::$patterns[$locale] = $rows;
    }
}
