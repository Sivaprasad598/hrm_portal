<?php

namespace AppModules\JoiningForms\Services;

use App\Helper\Files;
use App\Models\Candidate;
use App\Models\Company;
use App\Models\EmployeeDocument;
use App\Models\RecruitSetting;
use App\Models\User;
use App\Services\Employee\OnboardingDocuments;
use App\Services\Recruit\CandidateIntake;
use AppModules\JoiningForms\Models\JoiningForm;
use AppModules\JoiningForms\Models\JoiningFormFile;
use AppModules\JoiningForms\Notifications\JoiningFormNotice;
use AppModules\RecruitPlus\Services\FormLinks;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Joining forms: make the link (HR copies it, or has it emailed), take what the person fills in, hand it to Add Employee once HR approves.
 *
 * Emails go the way recruitment emails do (FormLinks::mail): the HR mailbox on Microsoft 365 when that is on, else the
 * portal's own mail. Without either the link can be copied.
 */
class JoiningForms
{
    public const DAYS = 7;
    public const MAX_PER_KIND = 5;
    public const MAX_KB = 5120;

    /** HR, Admin and Super Admin, as long as they may add employees. */
    public static function can(): bool
    {
        return user() && array_intersect(['admin', 'manager_admin', 'hr'], user_roles() ?? []) && user()->permission('add_employees') === 'all';
    }

    public function create(int $companyId, string $email, string $name, ?string $message, ?int $by, ?Candidate $candidate = null): JoiningForm
    {
        $email = strtolower(trim($email));

        // One live link per person: the older one stops working
        JoiningForm::withoutGlobalScopes()->where('company_id', $companyId)->where('email', $email)->whereNull('submitted_at')->whereNull('cancelled_at')
            ->whereNull('approved_at')->whereNull('rejected_at')->update(['cancelled_at' => now()]);

        $form = new JoiningForm(['email' => $email, 'name' => trim($name), 'message' => $message ?: null, 'valid_days' => self::DAYS, 'created_by' => $by,
            'candidate_id' => $candidate?->id, 'data' => $this->start($email, $name, $candidate)]);
        $form->company_id = $companyId;
        $this->newToken($form);

        return $form;
    }

    /** What the form opens with: the name, and for a candidate what recruitment already has. */
    private function start(string $email, string $name, ?Candidate $candidate): array
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [];
        $first = array_shift($parts) ?? '';
        $last = array_pop($parts) ?? '';
        $mobile = substr((string) preg_replace('/\D/', '', (string) $candidate?->mobile), -10);
        $jobs = [];

        foreach ((array) ($candidate?->work_experience ?: []) as $job) {
            $jobs[] = ['company' => $job['company_name'] ?? '', 'location' => $job['location'] ?? '', 'designation' => $job['designation'] ?? '',
                'joining' => $this->day($job['joining_date'] ?? null), 'leaving' => $this->day($job['leaving_date'] ?? null)];
        }

        return FormFields::clean([
            'first_name' => $first, 'middle_name' => implode(' ', $parts), 'last_name' => $last, 'personal_email' => $email,
            'country' => countries()->first(fn ($c) => strtoupper((string) $c->iso) === 'IN')?->id, 'country_phonecode' => 91,
            'mobile' => strlen($mobile) === 10 ? $mobile : '', 'date_of_birth' => $candidate?->date_of_birth?->toDateString(),
            'gender' => strtolower((string) $candidate?->gender), 'address' => $candidate?->address, 'qualification' => $candidate?->qualification, 'experience' => $jobs,
        ]);
    }

    /** A date as recruitment keeps it (the company's way) -> Y-m-d. */
    private function day($value): string
    {
        try {
            return $value ? Carbon::createFromFormat(company()->date_format, $value)->toDateString() : '';
        } catch (\Throwable) {
            return '';
        }
    }

    /** A new token and a new end date: whatever was sent before stops working. What was filled in stays. */
    public function renew(JoiningForm $form): void
    {
        $form->fill(['sent_at' => null, 'send_error' => null, 'opened_at' => null, 'cancelled_at' => null]);
        $this->newToken($form);
    }

    private function newToken(JoiningForm $form): void
    {
        $token = Str::random(48);
        $form->token_hash = hash('sha256', $token);
        $form->token = Crypt::encryptString($token);
        $form->expires_at = now()->addDays($form->valid_days);
        $form->save();
    }

    public function url(JoiningForm $form): string
    {
        return route('joining-form.show', Crypt::decryptString($form->token));
    }

    public static function find(string $token): ?JoiningForm
    {
        return JoiningForm::withoutGlobalScopes()->where('token_hash', hash('sha256', $token))->first();
    }

    /** Emails the link; what went wrong is kept on it and returned (null: sent). */
    public function send(JoiningForm $form): ?string
    {
        $company = Company::withoutGlobalScopes()->find($form->company_id);
        $html = view('joiningforms::email', ['form' => $form, 'company' => $company, 'url' => $this->url($form),
            'until' => $form->expires_at->copy()->tz($company->timezone ?: config('app.timezone'))->format('d M Y')])->render();

        try {
            app(FormLinks::class)->mail(RecruitSetting::forCompany($form->company_id), $company, $form->email, $form->name,
                ($form->returned_at ? 'Please correct your joining form - ' : 'Your joining form - ') . $company->company_name, $html);
            $form->sent_at = now();
            $form->send_error = null;
        } catch (\Throwable $e) {
            logger()->warning('Joining form not emailed', ['form' => $form->id, 'error' => $e->getMessage()]);
            // Microsoft's errors come in plain words; a mail server's are for the log
            $form->send_error = mb_substr($e instanceof \RuntimeException && !$e instanceof \Symfony\Component\Mailer\Exception\ExceptionInterface
                ? $e->getMessage() : 'The mail server did not accept the email.', 0, 500);
        }

        $form->save();

        return $form->send_error;
    }

    /** Runs $work on the form while nobody else can change it; null when the link has ended meanwhile. */
    public function whileLive(JoiningForm $form, callable $work)
    {
        return DB::transaction(function () use ($form, $work) {
            $row = JoiningForm::withoutGlobalScopes()->lockForUpdate()->find($form->id);

            return $row && $row->isLive() && $row->token_hash === $form->token_hash ? $work($row) : null;
        });
    }

    /** @throws \RuntimeException a file we do not take, in plain words */
    public function attach(JoiningForm $form, string $kind, UploadedFile $file): JoiningFormFile
    {
        $ext = strtolower($file->getClientOriginalExtension());
        $content = (string) file_get_contents($file->getRealPath());
        $allowed = $kind === 'photo' ? ['jpg', 'jpeg', 'png'] : array_keys(JoiningFormFile::MIMES);

        if (!in_array($ext, $allowed, true) || !CandidateIntake::contentMatches($ext, $content)) {
            throw new \RuntimeException($kind === 'photo' ? 'The photo must be a JPG or PNG.' : 'Please attach a PDF, JPG or PNG.');
        }

        if (strlen($content) > self::MAX_KB * 1024) {
            throw new \RuntimeException('A file can be at most 5 MB.');
        }

        $there = $form->files()->where('kind', $kind)->get();

        if ($kind !== 'photo' && $there->count() >= self::MAX_PER_KIND) {
            throw new \RuntimeException('At most ' . self::MAX_PER_KIND . ' files here. Remove one first.');
        }

        $new = new JoiningFormFile([
            'joining_form_id' => $form->id, 'kind' => $kind, 'path' => $form->id . '/' . Str::random(40) . '.enc', 'size' => strlen($content),
            'filename' => (mb_substr(pathinfo(basename($file->getClientOriginalName()), PATHINFO_FILENAME), 0, 120) ?: 'file') . '.' . $ext,
            'mime' => JoiningFormFile::MIMES[$ext],
        ]);
        $new->put($content);
        $new->save();

        if ($kind === 'photo') {
            $there->each(fn ($old) => $this->drop($old));   // one photo: the new one
        }

        return $new;
    }

    public function drop(JoiningFormFile $file): void
    {
        File::delete($file->fullPath());
        $file->delete();
    }

    public function erase(JoiningForm $form): void
    {
        $form->files->each(fn ($f) => $f->delete());
        File::deleteDirectory(storage_path('app/joining-forms/' . $form->id));
        $form->delete();
    }

    /** The bell of everyone who can approve it. */
    public function tell(JoiningForm $form): void
    {
        $people = User::withoutGlobalScopes()->where('company_id', $form->company_id)->where('status', 'active')
            ->whereIn('id', DB::table('role_user as ru')->join('roles as r', 'r.id', '=', 'ru.role_id')->whereIn('r.name', ['admin', 'manager_admin', 'hr'])->pluck('ru.user_id'))->get();

        foreach ($people as $person) {
            try {
                $person->notifyNow(new JoiningFormNotice($form));
            } catch (\Throwable $e) {
                logger()->warning('Joining form notice not given', ['form' => $form->id, 'user' => $person->id, 'error' => $e->getMessage()]);
            }
        }
    }

    /**
     * People already on file with the same PAN, Aadhaar, bank account, mobile or email.
     *
     * @return array<int, array{id: int, name: string, code: ?string, left: bool, same: array<int, string>}>
     */
    public function duplicates(JoiningForm $form): array
    {
        $d = $form->data ?? [];
        $mobile = substr((string) preg_replace('/\D/', '', (string) ($d['mobile'] ?? '')), -10);
        $mobile = strlen($mobile) === 10 ? $mobile : '';
        $emails = array_values(array_unique(array_filter([strtolower((string) ($d['personal_email'] ?? '')), $form->email])));
        $pan = (string) ($d['pan_number'] ?? '');
        $aadhaar = (string) ($d['aadhar_card_number'] ?? '');
        $account = (string) ($d['personal_account_number'] ?? '');

        $rows = DB::table('users as u')->join('employee_details as e', 'e.user_id', '=', 'u.id')->where('u.company_id', $form->company_id)
            ->when($form->user_id, fn ($q, $id) => $q->where('u.id', '!=', $id))
            ->where(function ($q) use ($emails, $pan, $aadhaar, $account, $mobile) {
                $q->whereIn('u.email', $emails)->orWhereIn('u.personal_email', $emails);
                $pan === '' || $q->orWhere('u.pan_number', $pan);
                $aadhaar === '' || $q->orWhereRaw("REPLACE(COALESCE(e.aadhar_card_number, ''), ' ', '') = ?", [$aadhaar]);
                $account === '' || $q->orWhere('e.personal_account_number', $account);
                $mobile === '' || $q->orWhereRaw("REPLACE(REPLACE(COALESCE(u.mobile, ''), ' ', ''), '-', '') LIKE ?", ['%' . $mobile]);
            })
            ->limit(10)->get(['u.id', 'u.name', 'u.email', 'u.personal_email', 'u.mobile', 'u.pan_number', 'u.status', 'e.employee_id', 'e.aadhar_card_number', 'e.personal_account_number']);

        return $rows->map(fn ($r) => ['id' => (int) $r->id, 'name' => $r->name, 'code' => $r->employee_id, 'left' => $r->status !== 'active', 'same' => array_keys(array_filter([
            'PAN' => $pan !== '' && strtoupper((string) $r->pan_number) === $pan,
            'Aadhaar' => $aadhaar !== '' && str_replace(' ', '', (string) $r->aadhar_card_number) === $aadhaar,
            'Bank account' => $account !== '' && (string) $r->personal_account_number === $account,
            'Mobile' => $mobile !== '' && str_ends_with((string) preg_replace('/\D/', '', (string) $r->mobile), $mobile),
            'app.email' => in_array(strtolower((string) $r->email), $emails, true) || in_array(strtolower((string) $r->personal_email), $emails, true),
        ]))])->all();
    }

    /** What Add Employee is filled with (views/joiningforms/prefill). */
    public function prefill(JoiningForm $form): array
    {
        $format = company()->date_format;
        $data = $form->data ?? [];
        $fields = [];

        foreach (FormFields::all() as $key => [, $type]) {
            $fields[$key] = $type === 'date' ? FormFields::date($data[$key] ?? null, $format) : (string) ($data[$key] ?? '');
        }

        $files = [];

        foreach ($form->files as $f) {
            $files[] = ['id' => $f->id, 'key' => FormFields::DOCUMENTS[$f->kind][2] ?? null, 'kind' => $f->kind, 'label' => __t(FormFields::DOCUMENTS[$f->kind][0] ?? 'Documents'),
                'name' => $f->filename, 'mime' => $f->mime, 'url' => route('joining-forms.file', [$form->id, $f->id])];
        }

        return ['id' => $form->id, 'candidate_id' => $form->candidate_id, 'name' => $form->name, 'fields' => $fields, 'contacts' => $data['contacts'] ?? [], 'files' => $files,
            'experience' => array_map(fn ($e) => ['joining' => FormFields::date($e['joining'], $format), 'leaving' => FormFields::date($e['leaving'], $format)] + $e, $data['experience'] ?? [])];
    }

    /** Add Employee saved $user from this form: the documents without a checklist item go along, and the form is approved. */
    public function complete(JoiningForm $form, User $user, int $by): void
    {
        $form->fill(['approved_at' => now(), 'decided_by' => $by, 'user_id' => $user->id, 'note' => null])->save();

        foreach ($form->files as $f) {
            if (!isset(FormFields::DOC_TYPES[$f->kind])) {
                continue;
            }

            try {
                $doc = new EmployeeDocument();
                $doc->company_id = $form->company_id;
                $doc->user_id = $user->id;
                $doc->name = FormFields::DOCUMENTS[$f->kind][0];
                $doc->doc_type = FormFields::DOC_TYPES[$f->kind];
                $doc->employment_period_id = OnboardingDocuments::currentPeriodId($user->id);
                $doc->filename = $f->filename;
                $doc->size = $f->size;
                $doc->mime = $f->mime;
                $doc->hashname = Files::uploadLocalOrS3($this->asUpload($f), EmployeeDocument::FILE_PATH . '/' . $user->id);
                $doc->added_by = $doc->last_updated_by = $by;
                $doc->save();
            } catch (\Throwable $e) {
                logger()->error('Joining form: a document was not copied to the employee', ['form' => $form->id, 'file' => $f->id, 'error' => $e->getMessage()]);
            }
        }
    }

    /** A kept document as if it had just been uploaded; its temporary copy goes when the request ends. */
    public function asUpload(JoiningFormFile $f): UploadedFile
    {
        $tmp = tempnam(sys_get_temp_dir(), 'jf');
        file_put_contents($tmp, $f->content());
        register_shutdown_function(fn () => is_file($tmp) && @unlink($tmp));

        return new UploadedFile($tmp, $f->filename, $f->mime, null, true);
    }
}
