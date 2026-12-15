<?php

/*
 * __t(): a text in the user's language (resources/lang/<locale>.json, keyed by the English text).
 * Safe for labels that come from code lists or settings: when the text happens to match a language
 * file name (e.g. "Email" -> email.php) __() returns that whole file as an array; this returns the
 * text itself instead. Empty and null stay as they are.
 */
if (!function_exists('__t')) {
    function __t($text, array $replace = [])
    {
        if ($text === null || $text === '' || !is_string($text)) {
            return $text;
        }

        $line = __($text, $replace);

        if (is_string($line)) {
            return $line;
        }

        // "Email" -> app.email, when the app texts have it
        $app = __('app.' . strtolower($text), $replace);

        return is_string($app) && $app !== 'app.' . strtolower($text) ? $app : $text;
    }
}

/* __m(): a finished message with values in it ("Same email as row 4") in the user's language. */
if (!function_exists('__m')) {
    function __m($text)
    {
        return is_string($text) ? \AppModules\Language\Support\MessageTranslator::translate($text) : $text;
    }
}
