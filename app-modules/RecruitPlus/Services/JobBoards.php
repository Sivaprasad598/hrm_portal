<?php

namespace AppModules\RecruitPlus\Services;

use App\Services\Recruit\CandidateIntake;

/**
 * Emails a job board sends to the careers mailbox ("Asha Rao applied for Site Engineer"). The sender is the board,
 * not the applicant: without this they are dropped by the ignore list (noreply@...) or, worse, all land on one
 * candidate under the board's own address.
 *
 * Boards change their mails without notice, so nothing here relies on one board's layout: the applicant is taken
 * from lines like "Email: ..." and the subject. When the mail has no way to reach the applicant and no resume it
 * is not imported; the reason under Incoming Applications says what to do instead.
 */
class JobBoards
{
    /** sender domain (and its subdomains) => Candidate::SOURCES key, name */
    private const DOMAINS = [
        'naukri.com' => ['naukri', 'Naukri'], 'naukrirecruiter.com' => ['naukri', 'Naukri'], 'infoedge.in' => ['naukri', 'Naukri'],
        'linkedin.com' => ['linkedin', 'LinkedIn'],
        'indeed.com' => ['indeed', 'Indeed'], 'indeedemail.com' => ['indeed', 'Indeed'],
        'foundit.in' => ['job_board', 'Foundit'], 'monsterindia.com' => ['job_board', 'Foundit'], 'shine.com' => ['job_board', 'Shine'],
        'timesjobs.com' => ['job_board', 'TimesJobs'], 'apna.co' => ['job_board', 'Apna'], 'iimjobs.com' => ['job_board', 'iimjobs'],
        'hirist.com' => ['job_board', 'Hirist'], 'hirist.tech' => ['job_board', 'Hirist'],
    ];

    /** The boards HR can choose on an import: source key => label */
    public const CHOICES = ['naukri' => 'Naukri', 'linkedin' => 'LinkedIn', 'indeed' => 'Indeed', 'job_board' => 'Other job board'];

    /** @return array{0: string, 1: string}|null source key, board name */
    public static function boardOf(string $email): ?array
    {
        $domain = strtolower(substr(strrchr($email, '@') ?: '', 1));

        foreach (self::DOMAINS as $known => $board) {
            if ($domain === $known || str_ends_with($domain, '.' . $known)) {
                return $board;
            }
        }

        return null;
    }

    /**
     * null: not from a job board. Otherwise the board, and either 'applicant' (what to import) or 'skip' (why not).
     *
     * @param array<int, array{name: string, content: string}> $attachments
     */
    public static function read(string $fromEmail, string $subject, string $body, array $attachments, ?string $mailbox = null): ?array
    {
        if (!$board = self::boardOf($fromEmail)) {
            return null;
        }

        [$source, $name] = $board;
        $out = ['source' => $source, 'board' => $name];
        $resume = (bool) array_filter($attachments, fn ($a) => in_array(strtolower(pathinfo($a['name'], PATHINFO_EXTENSION)), CandidateIntake::RESUME_EXTENSIONS, true));

        // Offers, digests, invoices and tips from the board are not applications
        if (!$resume && !preg_match('/\b(applied|applicants?|application|candidate|response|resume|cv)\b/i', $subject)) {
            return $out + ['skip' => $name . ' mail that is not about an application.'];
        }

        $person = self::fromSubject($subject);
        $person['name'] = self::line($body, 'candidate name|applicant name|full name|name') ?: ($person['name'] ?? null);
        $person['position'] = self::line($body, 'applied for|job title|position|role|job') ?: ($person['position'] ?? null);
        $person['email'] = self::email($body, $mailbox) ?? self::relay($fromEmail);
        $person['mobile'] = self::mobile($body);
        $person['total_experience'] = SheetReader::years(self::line($body, 'total experience|work experience|experience|exp'));
        $person['current_location'] = self::line($body, 'current location|location|city');
        $person['current_company'] = self::line($body, 'current company|current employer|company');
        $person['current_designation'] = self::line($body, 'current designation|designation');
        $person['current_ctc'] = SheetReader::money(self::line($body, 'current salary|annual salary|current ctc|ctc|salary'));
        $person['expected_ctc'] = SheetReader::money(self::line($body, 'expected salary|expected ctc'));
        $person['notice_period_days'] = SheetReader::days(self::line($body, 'notice period|availability'));

        if (!$person['email'] && !$person['mobile'] && !$resume) {
            return $out + ['skip' => $name . ' mail without the applicant\'s email, mobile or resume'
                . ($person['name'] ? ' (' . $person['name'] . ')' : '') . '. Download it from ' . $name . ' and use Import on the Resumes page.'];
        }

        return $out + ['applicant' => array_filter($person, fn ($v) => $v !== null && $v !== '')];
    }

    /** "Asha Rao applied for Site Engineer", "New application from Asha Rao for Site Engineer", "Site Engineer - application from Asha Rao" */
    private static function fromSubject(string $subject): array
    {
        $s = trim(preg_replace('/^((re|fwd?|fw)\s*:\s*)+/i', '', $subject));
        $person = '([\p{L}][\p{L}.\' ]{1,60}?)';

        if (preg_match('/\b(?:application|applicant|candidate|resume|cv)\b[^:]{0,20}?\b(?:from|by|of)\s+' . $person . '(?:\s+(?:for|to)\s+(?:the\s+)?(.+?))?$/iu', $s, $m)) {
            return ['name' => trim($m[1]), 'position' => self::tidyJob($m[2] ?? null)];
        }

        if (preg_match('/^(?:new (?:application|applicant|candidate)\s*[:\-–]\s*)?' . $person . '\s+(?:has\s+|just\s+)*applied\s+(?:for|to)\s+(?:your\s+|the\s+)?(?:job\s*[:\-–]?\s*)?(.+)$/iu', $s, $m)) {
            return ['name' => trim($m[1]), 'position' => self::tidyJob($m[2])];
        }

        return ['position' => self::tidyJob($s)];
    }

    private static function tidyJob(?string $text): ?string
    {
        return $text === null ? null : (mb_substr(trim($text, " \t.\"'"), 0, 191) ?: null);
    }

    /** The value of a "Label: value" line; the first label that has one. */
    private static function line(string $body, string $labels): ?string
    {
        foreach (explode('|', $labels) as $label) {
            if (preg_match('/^[ \t>*•\-]*' . preg_quote($label, '/') . '(?:[ \t*]*:|[ \t]+[\-–][ \t])[ \t*]*(\S.*)$/imu', $body, $m)) {
                $value = trim($m[1], " \t*");

                if ($value !== '' && !str_contains($value, '://')) {
                    return mb_substr($value, 0, 191);
                }
            }
        }

        return null;
    }

    /** The first address in the mail that is a person's: not a board's, not a no-reply or support box, not our own. */
    private static function email(string $body, ?string $mailbox): ?string
    {
        preg_match_all('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', $body, $m);

        foreach ($m[0] as $email) {
            $email = strtolower(trim($email, '.'));

            if ($email === strtolower((string) $mailbox) || (self::boardOf($email) && !self::relay($email))
                || preg_match('/^(no-?reply|do-?not-?reply|support|help|info|privacy|unsubscribe|notifications?|alerts?)\b/', $email)) {
                continue;
            }

            return $email;
        }

        return null;
    }

    /** Indeed hides the applicant behind an address of their own (asharao5_abc@indeedemail.com); mail to it reaches them. */
    private static function relay(string $email): ?string
    {
        return preg_match('/^(?!no-?reply|do-?not-?reply|alert|notif|support)[^@]+@indeedemail\.com$/i', $email) ? strtolower($email) : null;
    }

    /** Only from a labelled line: a board's mail has its own phone numbers at the foot. */
    private static function mobile(string $body): ?string
    {
        return SheetReader::mobile(self::line($body, 'mobile number|mobile no|mobile|phone number|phone no|phone|contact number|contact no|contact'));
    }
}
