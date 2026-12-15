<?php

namespace AppModules\RecruitPlus\Http\Controllers;

use App\Models\Company;
use App\Models\JobPosition;
use App\Models\RecruitInbound;
use App\Models\RecruitSetting;
use App\Services\Recruit\CandidateIntake;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Validator;

/**
 * The public careers pages (no login, English): /careers, one page per open position with an application form, and
 * /careers/feed.xml. 404 until switched on in Recruitment Settings. Each position page carries Google's JobPosting
 * data, so it can show in Google's job search once the portal is on a public address.
 *
 * ?src=linkedin (naukri, indeed) on a shared link is kept as the candidate's source.
 */
class CareersController extends Controller
{
    private const SOURCES = ['linkedin', 'naukri', 'indeed'];

    private ?string $timezone = null;

    public function index(Request $request)
    {
        [$setting, $company] = $this->open();

        return response()->view('recruitplus::careers.index', ['setting' => $setting, 'company' => $company,
            'positions' => $this->positions($setting)->get(), 'src' => $this->src($request)]);
    }

    public function show(Request $request, string $code)
    {
        [$setting, $company] = $this->open();
        $position = $this->positions($setting)->where('code', $code)->first();

        return $position ? $this->page($setting, $company, $position, $this->src($request)) : $this->closed($company);
    }

    public function apply(Request $request, CandidateIntake $intake, string $code)
    {
        [$setting, $company] = $this->open();
        $position = $this->positions($setting)->where('code', $code)->first();

        if (!$position) {
            return $this->closed($company);
        }

        $src = $this->src($request);
        $age = null;

        try {
            $age = time() - (int) Crypt::decryptString(is_string($request->stamp) ? $request->stamp : '');
        } catch (\Throwable) {
            // not our stamp: a bot
        }

        // Bots: the hidden field, or a form sent the moment it opened. The same thanks, nothing saved.
        if ($request->filled('website_url') || $age === null || $age < 3) {
            return $this->page($setting, $company, $position, $src, ['done' => true]);
        }

        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:150',
            'email' => 'required|string|email|max:191',
            'mobile' => ['required', 'string', 'regex:/^[0-9 +()\-]{7,20}$/'],
            'current_location' => 'nullable|string|max:150',
            'total_experience' => 'nullable|numeric|min:0|max:60',
            'current_company' => 'nullable|string|max:191',
            'current_designation' => 'nullable|string|max:191',
            'notice_period_days' => 'nullable|integer|min:0|max:365',
            'message' => 'nullable|string|max:5000',
            'resume' => 'required|file|max:5120',
            'consent' => 'accepted',
        ], [
            'name.required' => 'Your name, please.',
            'email.required' => 'Your email, please.',
            'email.email' => 'A valid email, please.',
            'mobile.required' => 'Your mobile number, please.',
            'mobile.regex' => 'A valid mobile number, please.',
            'resume.required' => 'Attach your resume.',
            'resume.uploaded' => 'The resume could not be uploaded. Please attach a smaller file.',
            'resume.max' => 'The resume can be at most 5 MB.',
            'consent.accepted' => 'Please tick the box so that we may keep your details.',
        ]);

        $errors = array_map(fn ($e) => $e[0], $validator->errors()->toArray());
        $file = $request->file('resume');
        $content = '';

        if (!isset($errors['resume'])) {
            $content = (string) file_get_contents($file->getRealPath());
            $ext = strtolower($file->getClientOriginalExtension());

            if (!in_array($ext, CandidateIntake::RESUME_EXTENSIONS, true) || !CandidateIntake::contentMatches($ext, $content)) {
                $errors['resume'] = 'The resume must be a PDF or Word file.';
            }
        }

        $fields = array_filter($request->only(['name', 'email', 'mobile', 'current_location', 'total_experience', 'current_company',
            'current_designation', 'notice_period_days', 'message']), 'is_scalar');

        if ($errors) {
            return $this->page($setting, $company, $position, $src, ['errors_list' => $errors, 'old' => $fields], 422);
        }

        $record = RecruitInbound::claim([
            'company_id' => $setting->company_id,
            'channel' => 'api',   // shown as "Website" under Incoming Applications
            'external_id' => 'page:' . sha1(json_encode([strtolower($fields['email']), $position->id, now()->toDateString(), sha1($content)])),
            'from_email' => strtolower($fields['email']),
            'from_name' => $fields['name'],
            'subject' => mb_substr('Careers page application: ' . $position->title, 0, 500),
            'body' => $fields['message'] ?? null,
            'payload' => $fields + ['position' => $position->code, 'src' => $src, 'resume' => $file->getClientOriginalName()],
            'ip' => $request->ip(),
            'received_at' => now(),
        ]);

        // null: the same form sent twice, already in
        if ($record) {
            try {
                $outcome = $intake->receive(['position' => $position->id, 'source_detail' => 'Careers page'] + $fields,
                    [['name' => $file->getClientOriginalName(), 'content' => $content]], $src ?: 'website', $setting->company_id);
                $record->status = $outcome['status'];
                $record->candidate_id = $outcome['candidate']->id;
                $record->job_application_id = $outcome['application']->id;
                $record->save();
            } catch (\Throwable $e) {
                logger()->error('Careers page application failed', ['error' => $e->getMessage()]);
                $record->status = 'failed';
                $record->reason = mb_substr($e->getMessage(), 0, 500);
                $record->save();

                return $this->page($setting, $company, $position, $src,
                    ['errors_list' => ['form' => 'Your application could not be saved. Please try again in a few minutes.'], 'old' => $fields], 500);
            }
        }

        return $this->page($setting, $company, $position, $src, ['done' => true]);
    }

    /** Open positions as XML, in the layout job sites commonly read. */
    public function feed()
    {
        [$setting, $company] = $this->open();

        return response()->view('recruitplus::careers.feed', ['setting' => $setting, 'company' => $company,
            'positions' => $this->positions($setting)->get()])->header('Content-Type', 'application/xml; charset=UTF-8');
    }

    private function page($setting, $company, JobPosition $position, ?string $src, array $extra = [], int $status = 200)
    {
        // Shown again with errors, the form may be sent at once: its stamp is already old enough
        $stamp = Crypt::encryptString((string) (time() - ($extra ? 3 : 0)));

        return response()->view('recruitplus::careers.show', $extra + ['setting' => $setting, 'company' => $company, 'position' => $position, 'src' => $src,
            'done' => false, 'errors_list' => [], 'old' => [], 'stamp' => $stamp, 'json' => $this->jobPosting($setting, $company, $position)], $status);
    }

    private function closed($company)
    {
        return response()->view('recruitplus::careers.closed', ['company' => $company], 404);
    }

    /** schema.org JobPosting, as Google's job search reads it */
    private function jobPosting($setting, $company, JobPosition $position): array
    {
        $data = [
            '@context' => 'https://schema.org/',
            '@type' => 'JobPosting',
            'title' => $position->title,
            'description' => nl2br(e($position->description ?: $position->title)) . ($position->skills ? '<p>Skills: ' . e($position->skills) . '</p>' : ''),
            'identifier' => ['@type' => 'PropertyValue', 'name' => $company->company_name, 'value' => $position->code],
            'datePosted' => $position->created_at->toDateString(),
            'employmentType' => ['full_time' => 'FULL_TIME', 'part_time' => 'PART_TIME', 'contract' => 'CONTRACTOR', 'internship' => 'INTERN',
                'remote' => 'FULL_TIME'][$position->employment_type] ?? 'OTHER',
            'hiringOrganization' => array_filter(['@type' => 'Organization', 'name' => $company->company_name, 'sameAs' => $company->website, 'logo' => $company->logo_url]),
            'jobLocation' => ['@type' => 'Place', 'address' => array_filter(['@type' => 'PostalAddress',
                'addressLocality' => $position->location ?: $position->branch?->branch_name, 'addressCountry' => 'IN'])],
            'directApply' => true,
        ];

        if ($position->closing_date) {
            $data['validThrough'] = $position->closing_date->copy()->endOfDay()->toIso8601String();
        }

        if ($position->employment_type === 'remote') {
            $data['jobLocationType'] = 'TELECOMMUTE';
            $data['applicantLocationRequirements'] = ['@type' => 'Country', 'name' => 'India'];
        }

        if ($setting->careers_show_salary && ($position->salary_min || $position->salary_max)) {
            $data['baseSalary'] = ['@type' => 'MonetaryAmount', 'currency' => 'INR', 'value' => array_filter(['@type' => 'QuantitativeValue',
                'minValue' => $position->salary_min, 'maxValue' => $position->salary_max, 'unitText' => 'YEAR'])];
        }

        return $data;
    }

    /** Open, and not past the closing date. No one is logged in here, so the company is named outright. */
    private function positions($setting)
    {
        return JobPosition::withoutGlobalScopes()->with(['branch' => fn ($q) => $q->withoutGlobalScopes()])
            ->where('company_id', $setting->company_id)->where('status', 'open')
            ->where(fn ($q) => $q->whereNull('closing_date')->orWhere('closing_date', '>=', now($this->timezone)->toDateString()))->orderByDesc('id');
    }

    private function src(Request $request): ?string
    {
        $src = is_string($request->src) ? strtolower($request->src) : '';

        return in_array($src, self::SOURCES, true) ? $src : null;
    }

    /** @return array{0: RecruitSetting, 1: Company} */
    private function open(): array
    {
        $setting = RecruitSetting::where('careers_enabled', true)->orderBy('company_id')->first();
        $company = $setting ? Company::find($setting->company_id) : null;
        abort_if(!$company, 404);
        $this->timezone = $company->timezone ?: config('app.timezone');

        return [$setting, $company];
    }
}
