<?php

namespace AppModules\RecruitPlus\Services;

use App\Models\Candidate;
use App\Models\Company;
use App\Models\JobPosition;
use App\Models\RecruitSetting;
use App\Models\SmtpSetting;
use App\Models\User;
use App\Services\Recruit\CandidateIntake;
use App\Services\Recruit\Pipeline;
use AppModules\RecruitPlus\Models\FormLink;
use AppModules\RecruitPlus\Notifications\RecruitFormSubmittedNotice;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Form links: HR emails a candidate a personal link, the candidate fills in their details and attaches the resume,
 * and comes into Resumes and Applicants like every other application (CandidateIntake).
 *
 * The email goes from the Microsoft 365 mailbox in Recruitment Settings when that is on, else by the portal's own mail.
 */
class FormLinks
{
    public const DAYS = [3, 7, 14, 30];

    /** form field => label, for the fields compared with what is already on file */
    public const FIELDS = ['name' => 'Name', 'mobile' => 'Mobile', 'current_location' => 'Location', 'qualification' => 'Qualification',
        'total_experience' => 'Experience (years)', 'current_company' => 'Current company', 'current_designation' => 'Current designation',
        'current_ctc' => 'Current CTC', 'expected_ctc' => 'Expected CTC', 'notice_period_days' => 'Notice period (days)', 'skills' => 'Skills'];

    public function __construct(protected CandidateIntake $intake, protected Pipeline $pipeline)
    {
    }

    public function create(int $companyId, string $email, ?string $name, ?int $positionId, ?string $message, int $days, ?int $by, ?string $mobile = null): FormLink
    {
        $email = strtolower(trim($email));

        // One live link per person and position: the older one stops working
        FormLink::withoutGlobalScopes()->where('company_id', $companyId)->where('email', $email)->where('job_position_id', $positionId)
            ->whereNull('submitted_at')->whereNull('cancelled_at')->where('expires_at', '>=', now())->update(['cancelled_at' => now()]);

        $link = new FormLink(['email' => $email, 'mobile' => $mobile ?: null, 'name' => $name ?: null, 'job_position_id' => $positionId, 'message' => $message ?: null,
            'valid_days' => $days, 'created_by' => $by]);
        $link->company_id = $companyId;
        $this->newToken($link);

        return $link;
    }

    /** A new token and a new end date: whatever was sent before stops working. */
    public function renew(FormLink $link): void
    {
        $link->fill(['sent_at' => null, 'send_error' => null, 'opened_at' => null, 'cancelled_at' => null]);
        $this->newToken($link);
    }

    private function newToken(FormLink $link): void
    {
        $token = Str::random(48);
        $link->token_hash = hash('sha256', $token);
        $link->token = Crypt::encryptString($token);
        $link->expires_at = now()->addDays($link->valid_days);
        $link->save();
    }

    public function url(FormLink $link): string
    {
        return route('form-link.show', Crypt::decryptString($link->token));
    }

    public static function find(string $token): ?FormLink
    {
        return FormLink::withoutGlobalScopes()->where('token_hash', hash('sha256', $token))->first();
    }

    /** Emails the link; what went wrong is kept on it and returned (null: sent). */
    public function send(FormLink $link): ?string
    {
        $company = Company::withoutGlobalScopes()->find($link->company_id);
        $position = $this->position($link);
        $subject = ($position ? $position->title . ': ' : '') . 'please share your details - ' . $company->company_name;
        $html = view('recruitplus::form-links.email', ['link' => $link, 'company' => $company, 'position' => $position, 'url' => $this->url($link),
            'until' => $link->expires_at->copy()->tz($company->timezone ?: config('app.timezone'))->format('d M Y')])->render();

        try {
            $this->mail(RecruitSetting::forCompany($link->company_id), $company, $link->email, $link->name, $subject, $html);
            $link->sent_at = now();
            $link->send_error = null;
        } catch (\Throwable $e) {
            logger()->warning('Form link not emailed', ['link' => $link->id, 'error' => $e->getMessage()]);
            // Microsoft's errors come in plain words; a mail server's are for the log
            $link->send_error = mb_substr($e instanceof \RuntimeException && !$e instanceof \Symfony\Component\Mailer\Exception\ExceptionInterface
                ? $e->getMessage() : 'The mail server did not accept the email.', 0, 500);
        }

        $link->save();

        return $link->send_error;
    }

    /** @throws \Throwable */
    public function mail(RecruitSetting $setting, Company $company, string $to, ?string $name, string $subject, string $html): void
    {
        if ($setting->ms_send_enabled) {
            self::microsoft($setting)->send($to, $name, $subject, $html);

            return;
        }

        if (in_array(config('mail.default'), [null, '', 'log', 'array'], true)) {
            throw new \RuntimeException('No email account is connected yet. Copy the link and share it, or connect the mailbox in Recruitment Settings.');
        }

        $from = SmtpSetting::first()?->mail_from_email ?: config('mail.from.address');
        Mail::html($html, function ($m) use ($to, $name, $subject, $from, $company) {
            $m->to($to, $name)->subject($subject)->from($from, $company->company_name);
        });
    }

    /** The mailbox emails go out from. @throws \RuntimeException */
    public static function microsoft(RecruitSetting $setting): GraphMailbox
    {
        $secret = $setting->microsoftSecret();

        if (!$setting->ms_send_from || !$setting->ms_tenant_id || !$setting->ms_client_id || !$secret) {
            throw new \RuntimeException('Save the sending address, the tenant ID, the client ID and the client secret first.');
        }

        return new GraphMailbox($setting->ms_tenant_id, $setting->ms_client_id, $secret, $setting->ms_send_from);
    }

    /** The position, while it still takes candidates. */
    public function position(FormLink $link): ?JobPosition
    {
        return $link->job_position_id ? JobPosition::withoutGlobalScopes()->whereIn('status', ['open', 'on_hold'])->find($link->job_position_id) : null;
    }

    /**
     * The filled form, once. False: the link was used or ended meanwhile (a double click, two tabs).
     *
     * @param array<string, mixed> $fields checked already
     */
    public function submit(FormLink $link, array $fields, string $filename, string $content): bool
    {
        $done = DB::transaction(function () use ($link, $fields, $filename, $content) {
            $row = FormLink::withoutGlobalScopes()->lockForUpdate()->find($link->id);

            if (!$row || !$row->isLive() || $row->token_hash !== $link->token_hash) {
                return null;
            }

            $outcome = $this->intake->receive(['email' => $row->email, 'position' => $this->position($row)?->id] + $fields,
                [['name' => $filename, 'content' => $content]], 'form_link', $row->company_id);
            $candidate = $outcome['candidate'];
            $differences = $outcome['status'] === 'updated' ? $this->differences($candidate, $fields) : [];

            if ($differences) {
                $this->pipeline->log($candidate->id, $outcome['application']->id, 'note', "Answers on the form that differ from this profile (nothing was changed):\n"
                    . implode("\n", array_map(fn ($d) => $d['label'] . ': ' . $d['form'] . ' (here: ' . $d['ours'] . ')', $differences)), null, null, $row->company_id);
            }

            $row->fill(['submitted_at' => now(), 'candidate_id' => $candidate->id, 'job_application_id' => $outcome['application']->id,
                'differences' => $differences ?: null])->save();

            return $row->setRelation('candidate', $candidate);
        });

        if ($done) {
            $this->tell($done);
        }

        return (bool) $done;
    }

    /** What the candidate answered differently from what HR has: the profile keeps HR's, HR sees both. */
    private function differences(Candidate $candidate, array $fields): array
    {
        $found = [];
        $plain = fn ($v) => mb_strtolower(trim((string) preg_replace('/\s+/', ' ', (string) $v)));

        foreach (self::FIELDS as $key => $label) {
            $form = $fields[$key] ?? null;
            $ours = $candidate->{$key};

            if ($form === null || $form === '' || $ours === null || $ours === '' || $ours === []) {
                continue;
            }

            if ($key === 'skills') {
                $has = array_map($plain, (array) $ours);
                $new = array_filter($this->intake->skills($form), fn ($s) => !in_array($plain($s), $has, true));
                $same = !$new;
                $form = implode(', ', $new);
                $ours = implode(', ', (array) $ours);
            } elseif ($key === 'mobile') {
                $digits = fn ($v) => substr((string) preg_replace('/\D/', '', (string) $v), -10);
                $same = $digits($form) === $digits($ours);
            } else {
                $same = is_numeric($form) && is_numeric($ours) ? abs($form - $ours) < 0.06 : $plain($form) === $plain($ours);
            }

            if (!$same) {
                $found[] = ['label' => $label, 'form' => Str::limit((string) $form, 300), 'ours' => Str::limit((string) $ours, 300)];
            }
        }

        return $found;
    }

    /** A bell notice to whoever sent the link, else to the company's admins. */
    private function tell(FormLink $link): void
    {
        $sender = $link->created_by ? User::withoutGlobalScopes()->where('status', 'active')->find($link->created_by) : null;

        foreach ($sender ? [$sender] : User::allAdmins($link->company_id) as $person) {
            try {
                $person->notifyNow(new RecruitFormSubmittedNotice($link));
            } catch (\Throwable $e) {
                logger()->warning('Form link notice not given', ['link' => $link->id, 'user' => $person->id, 'error' => $e->getMessage()]);
            }
        }
    }
}
