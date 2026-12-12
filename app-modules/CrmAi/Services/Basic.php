<?php

namespace AppModules\CrmAi\Services;

use Carbon\Carbon;

/**
 * The plain (no AI) readers, so every helper still saves typing when AI is off or used up: contact details from pasted
 * text, a signature, an e-mail or a vCard; dates in words ("tomorrow", "next Monday", "15 Jan"); amounts in words
 * ("5 lakh", "1.2 cr", "₹12L"); the next step in a note.
 */
class Basic
{
    private const FREE_MAIL = ['gmail.com', 'yahoo.com', 'yahoo.co.in', 'hotmail.com', 'outlook.com', 'live.com', 'rediffmail.com', 'icloud.com', 'aol.com', 'protonmail.com', 'zoho.com', 'ymail.com', 'msn.com'];

    private const COMPANY_WORDS = '/\b(pvt\.?|private|ltd\.?|limited|llp|inc\.?|corp\.?|corporation|company|co\.|gmbh|technologies|technology|solutions|infra|infrastructure|engineers|engineering|consultants|consulting|constructions?|projects|systems|services|industries|enterprises|associates|group|authority|department|board|council|municipal|corporation)\b/i';

    private const TITLE_WORDS = '/\b(manager|director|head|engineer|officer|executive|lead|president|vp|ceo|cto|cfo|coo|founder|partner|consultant|architect|analyst|coordinator|incharge|in-charge|gm|agm|dgm|chief|proprietor|owner|surveyor|planner|specialist)\b/i';

    /** The plain text of a raw e-mail (.eml): headers From / Subject kept, the text part, quoted lines dropped. */
    public static function emailText(string $raw): string
    {
        [$head, $body] = array_pad(preg_split("/\r?\n\r?\n/", $raw, 2), 2, '');
        $keep = [];
        foreach (['From', 'Subject', 'Date'] as $h) {
            if (preg_match('/^' . $h . ':\s*(.+)$/mi', $head, $m)) {
                $keep[] = $h . ': ' . trim(iconv_mime_decode($m[1], ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8') ?: $m[1]);
            }
        }
        if (preg_match('/boundary="?([^";\r\n]+)"?/i', $head, $b)) {
            foreach (explode('--' . $b[1], $body) as $part) {
                if (stripos($part, 'text/plain') !== false) {
                    [$ph, $pb] = array_pad(preg_split("/\r?\n\r?\n/", $part, 2), 2, '');
                    $body = stripos($ph, 'quoted-printable') !== false ? quoted_printable_decode($pb) : (stripos($ph, 'base64') !== false ? base64_decode($pb) : $pb);
                    break;
                }
            }
        } elseif (stripos($head, 'quoted-printable') !== false) {
            $body = quoted_printable_decode($body);
        }
        $body = strip_tags((string) $body);

        return trim(implode("\n", $keep) . "\n\n" . $body);
    }

    /**
     * Contact details found in text (a vCard is read field by field).
     *
     * @return array<string, ?string> first_name, last_name, title, company_name, email, email2, mobile, phone, website, city, postcode
     */
    public static function contact(string $text): array
    {
        $out = array_fill_keys(['first_name', 'last_name', 'title', 'company_name', 'email', 'email2', 'mobile', 'phone', 'website', 'street', 'city', 'state', 'postcode', 'country'], null);
        if (stripos($text, 'BEGIN:VCARD') !== false) {
            return array_merge($out, self::vcard($text));
        }

        // e-mail addresses (the first that is not ours)
        preg_match_all('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', $text, $m);
        $mine = strtolower((string) (company()?->company_email ?? ''));
        $emails = array_values(array_unique(array_filter(array_map('strtolower', $m[0]), fn ($e) => $e !== $mine && !str_contains($e, 'noreply') && !str_contains($e, 'no-reply'))));
        $out['email'] = $emails[0] ?? null;
        $out['email2'] = $emails[1] ?? null;

        // phones: Indian mobiles (6-9 then 9 digits) vs landlines
        preg_match_all('/(?:\+|00)?\d[\d\s\-().]{7,18}\d/', $text, $p);
        foreach ($p[0] as $raw) {
            $digits = preg_replace('/\D/', '', $raw);
            if (strlen($digits) < 8 || strlen($digits) > 15 || preg_match('/^(19|20)\d{6}$/', $digits)) {
                continue;   // too short / long, or a date
            }
            $local = preg_replace('/^(0091|91|0)(?=\d{10}$)/', '', $digits);
            $isMobile = strlen($local) === 10 && preg_match('/^[6-9]/', $local);
            $nice = trim(preg_replace('/\s+/', ' ', $raw));
            if ($isMobile && !$out['mobile']) {
                $out['mobile'] = $nice;
            } elseif (!$isMobile && !$out['phone']) {
                $out['phone'] = $nice;
            }
        }

        // website: a link, else the domain of a company e-mail
        if (preg_match('/\b(?:https?:\/\/)?(?:www\.)?([a-z0-9\-]+(?:\.[a-z0-9\-]+)*\.(?:com|in|co\.in|org|net|io|co|gov\.in|nic\.in|co\.nz|com\.au|ae|uk|co\.uk))\b(?![@\w])/i', preg_replace('/\S+@\S+/', '', $text), $w)) {
            $out['website'] = strtolower($w[1]);
        } elseif ($out['email'] && !in_array(substr(strrchr($out['email'], '@'), 1), self::FREE_MAIL, true)) {
            $out['website'] = substr(strrchr($out['email'], '@'), 1);
        }

        $lines = array_values(array_filter(array_map(fn ($l) => trim($l, " \t-*>|"), preg_split('/\r?\n/', $text)), fn ($l) => $l !== ''));

        // the company: a line with Pvt / Ltd / LLP ...
        foreach ($lines as $l) {
            if (mb_strlen($l) <= 80 && preg_match(self::COMPANY_WORDS, $l) && !str_contains($l, '@') && !preg_match('/\d{6,}/', $l)) {
                $out['company_name'] = rtrim($l, '.,');
                break;
            }
        }

        // the person: "From: Name <mail>", else the signature after "Regards" (name, then title)
        if (preg_match('/^From:\s*"?([^"<\r\n]+?)"?\s*</mi', $text, $f)) {
            self::name(trim($f[1]), $out);
        }
        foreach ($lines as $i => $l) {
            if (preg_match('/^(best\s+)?(regards|thanks|thank you|warm regards|kind regards|sincerely|cheers|br)\b[,.!]*$/i', $l)) {
                $name = $lines[$i + 1] ?? null;
                if ($name && mb_strlen($name) <= 50 && !preg_match('/[@\d]/', $name)) {
                    if (!$out['last_name']) {
                        self::name($name, $out);
                    }
                    $next = $lines[$i + 2] ?? null;
                    if ($next && mb_strlen($next) <= 70 && preg_match(self::TITLE_WORDS, $next) && !str_contains($next, '@')) {
                        $out['title'] = $next;
                    }
                }
                break;
            }
        }
        if (!$out['title']) {
            foreach ($lines as $l) {
                if (mb_strlen($l) <= 50 && preg_match(self::TITLE_WORDS, $l) && !preg_match('/[@\d]/', $l) && !preg_match(self::COMPANY_WORDS, $l)) {
                    $out['title'] = $l;
                    break;
                }
            }
        }
        if (preg_match('/\b(\d{6})\b/', $text, $pin) && preg_match('/\b(pin|pincode|india|hyderabad|bangalore|bengaluru|chennai|mumbai|delhi|pune|kolkata)\b/i', $text)) {
            $out['postcode'] = $pin[1];
        }
        if (!$out['company_name'] && $out['website']) {
            $out['company_name'] = ucwords(str_replace(['-', '_'], ' ', explode('.', $out['website'])[0]));
        }

        return $out;
    }

    private static function name(string $full, array &$out): void
    {
        $full = trim(preg_replace('/^(mr|mrs|ms|dr|er|prof)\.?\s+/i', '', $full));
        $parts = preg_split('/\s+/', $full);
        if (count($parts) === 1) {
            $out['last_name'] = $parts[0];
        } else {
            $out['last_name'] = array_pop($parts);
            $out['first_name'] = implode(' ', $parts);
        }
    }

    /** A vCard's fields. */
    public static function vcard(string $vcf): array
    {
        $vcf = preg_replace("/\r?\n[ \t]/", '', $vcf);   // unfold
        $out = [];
        $val = fn ($v) => trim(str_replace(['\\,', '\\;', '\\n'], [',', ';', ' '], $v));
        foreach (preg_split('/\r?\n/', $vcf) as $line) {
            if (!str_contains($line, ':')) {
                continue;
            }
            [$k, $v] = explode(':', $line, 2);
            $name = strtoupper(preg_replace('/^item\d+\./i', '', explode(';', $k)[0]));
            $params = strtoupper($k);
            switch ($name) {
                case 'N':
                    $n = explode(';', $v);
                    $out['last_name'] ??= $val($n[0] ?? '') ?: null;
                    $out['first_name'] ??= $val($n[1] ?? '') ?: null;
                    break;
                case 'FN':
                    if (empty($out['last_name'])) {
                        self::name($val($v), $out);
                    }
                    break;
                case 'ORG':
                    $out['company_name'] = $val(explode(';', $v)[0]) ?: null;
                    break;
                case 'TITLE':
                    $out['title'] = $val($v) ?: null;
                    break;
                case 'EMAIL':
                    empty($out['email']) ? $out['email'] = strtolower($val($v)) : $out['email2'] ??= strtolower($val($v));
                    break;
                case 'TEL':
                    $key = str_contains($params, 'CELL') || str_contains($params, 'MOBILE') ? 'mobile' : 'phone';
                    $out[$key] ??= $val($v);
                    break;
                case 'URL':
                    $out['website'] = preg_replace('#^https?://(www\.)?#i', '', rtrim($val($v), '/'));
                    break;
                case 'ADR':
                    $a = array_map($val, explode(';', $v));
                    $out['street'] = trim(($a[1] ?? '') . ' ' . ($a[2] ?? '')) ?: null;
                    $out['city'] = ($a[3] ?? '') ?: null;
                    $out['state'] = ($a[4] ?? '') ?: null;
                    $out['postcode'] = ($a[5] ?? '') ?: null;
                    $out['country'] = ($a[6] ?? '') ?: null;
                    break;
            }
        }

        return array_map(fn ($v) => $v === '' ? null : $v, $out);
    }

    /** A date in words or digits, from today (company time): Y-m-d, or null. */
    public static function date(string $text, ?Carbon $today = null): ?string
    {
        $today ??= now(company()?->timezone ?? config('app.timezone'))->startOfDay();
        $t = mb_strtolower($text);

        if (preg_match('/\bday after tomorrow\b/', $t)) {
            return $today->copy()->addDays(2)->toDateString();
        }
        if (preg_match('/\b(tomorrow|tmrw|tmr)\b/', $t)) {
            return $today->copy()->addDay()->toDateString();
        }
        if (preg_match('/\btoday\b|\bthis evening\b/', $t)) {
            return $today->toDateString();
        }
        if (preg_match('/\bin\s+(\d{1,2}|a|one|two|three|four|five|six|seven)\s+(day|days|week|weeks)\b/', $t, $m)) {
            $n = ['a' => 1, 'one' => 1, 'two' => 2, 'three' => 3, 'four' => 4, 'five' => 5, 'six' => 6, 'seven' => 7][$m[1]] ?? (int) $m[1];

            return $today->copy()->addDays(str_starts_with($m[2], 'week') ? $n * 7 : $n)->toDateString();
        }
        if (preg_match('/\bnext week\b/', $t)) {
            return $today->copy()->next(Carbon::MONDAY)->toDateString();
        }
        if (preg_match('/\b(next\s+|this\s+|on\s+)?(monday|tuesday|wednesday|thursday|friday|saturday|sunday|mon|tue|wed|thu|fri|sat|sun)\b/', $t, $m)) {
            $map = ['mon' => 1, 'tue' => 2, 'wed' => 3, 'thu' => 4, 'fri' => 5, 'sat' => 6, 'sun' => 0];
            $d = $today->copy()->next($map[substr($m[2], 0, 3)]);
            if (trim($m[1]) === 'next' && $d->diffInDays($today) < 7 && $d->isSameWeek($today)) {
                $d->addWeek();
            }

            return $d->toDateString();
        }
        if (preg_match('/\bend of (the )?month\b/', $t)) {
            return $today->copy()->endOfMonth()->startOfDay()->toDateString();
        }
        // 15 Jan / Jan 15 / 15th January 2027 / 15-01-2027 / 15/01
        $months = 'jan|feb|mar|apr|may|jun|jul|aug|sep|sept|oct|nov|dec';
        if (preg_match('/\b(\d{1,2})(?:st|nd|rd|th)?\s*(?:of\s+)?(' . $months . ')[a-z]*\.?(?:,?\s*(\d{4}))?\b/', $t, $m)
            || preg_match('/\b(' . $months . ')[a-z]*\.?\s+(\d{1,2})(?:st|nd|rd|th)?(?:,?\s*(\d{4}))?\b/', $t, $m2)) {
            if (!empty($m2)) {
                $m = [0, $m2[2], $m2[1], $m2[3] ?? null];
            }
            try {
                $d = Carbon::createFromFormat('Y M j', (($m[3] ?? '') ?: $today->year) . ' ' . ucfirst(substr($m[2], 0, 3)) . ' ' . (int) $m[1], $today->timezone)->startOfDay();
                if (empty($m[3]) && $d->lt($today)) {
                    $d->addYear();
                }

                return $d->toDateString();
            } catch (\Throwable) {
            }
        }
        if (preg_match('/\b(\d{1,2})[\/.\-](\d{1,2})(?:[\/.\-](\d{2,4}))?\b/', $t, $m) && (int) $m[2] >= 1 && (int) $m[2] <= 12 && (int) $m[1] >= 1 && (int) $m[1] <= 31) {
            $y = !empty($m[3]) ? ((int) $m[3] < 100 ? 2000 + (int) $m[3] : (int) $m[3]) : $today->year;
            if (checkdate((int) $m[2], (int) $m[1], $y)) {
                $d = Carbon::create($y, (int) $m[2], (int) $m[1], 0, 0, 0, $today->timezone);
                if (empty($m[3]) && $d->lt($today)) {
                    $d->addYear();
                }

                return $d->toDateString();
            }
        }

        return null;
    }

    /** An amount in words: "5 lakh", "1.2 cr", "₹12L", "Rs. 4,50,000", "25k", "$40,000" -> a number, or null. */
    public static function amount(string $text): ?float
    {
        $t = mb_strtolower(str_replace(['₹', 'rs.', 'rs ', 'inr', '$', 'usd'], ' ', $text));
        if (preg_match('/(\d+(?:[.,]\d+)?)\s*(crores?|cr\b|lakhs?|lacs?|l\b|k\b|thousand|million|mn\b)/', $t, $m)) {
            $n = (float) str_replace(',', '', $m[1]);
            $mult = match (true) {
                str_starts_with($m[2], 'cr') => 10000000,
                str_starts_with($m[2], 'la') || $m[2] === 'l' => 100000,
                $m[2] === 'k' || $m[2] === 'thousand' => 1000,
                default => 1000000,
            };

            return round($n * $mult, 2);
        }
        if (preg_match('/(?:budget|value|cost|price|quote|worth|amount)[^\d]{0,20}(\d{1,3}(?:,\d{2,3})+|\d{4,})/', $t, $m)) {
            return (float) str_replace(',', '', $m[1]);
        }

        return null;
    }

    /** The next step in a note: the first sentence that promises something. */
    public static function nextStep(string $text): ?string
    {
        foreach (preg_split('/(?<=[.!?])\s+|\r?\n/', $text) as $s) {
            $s = trim($s, " \t-*•");
            if ($s !== '' && preg_match('/\b(will|to send|send|share|call back|follow[ -]?up|meet|meeting|visit|demo|revert|confirm|submit|remind|schedule|need to|next)\b/i', $s)) {
                return mb_substr(ucfirst($s), 0, 191);
            }
        }

        return null;
    }

    /** Notes cleaned up: spaces, bullets, first letters. */
    public static function tidy(string $text): string
    {
        $lines = array_values(array_filter(array_map(fn ($l) => trim(preg_replace('/\s+/', ' ', $l)), preg_split('/\r?\n/', $text)), fn ($l) => $l !== ''));
        $lines = array_map(fn ($l) => preg_replace_callback('/^([-*•]\s*)?(\p{Ll})/u', fn ($m) => ($m[1] ? '- ' : '') . mb_strtoupper($m[2]), $l), $lines);

        return mb_substr(implode("\n", $lines), 0, 4000);
    }
}
