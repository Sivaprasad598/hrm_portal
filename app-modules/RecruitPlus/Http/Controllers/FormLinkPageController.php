<?php

namespace AppModules\RecruitPlus\Http\Controllers;

use App\Models\Company;
use App\Services\Recruit\CandidateIntake;
use AppModules\RecruitPlus\Models\FormLink;
use AppModules\RecruitPlus\Services\FormLinks;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Validator;

/**
 * The form behind a form link (no login, English). Opening it does not use it up: mail programs open links to check
 * them. Only a sent form does.
 */
class FormLinkPageController extends Controller
{
    public function __construct(private FormLinks $links)
    {
    }

    public function show(string $token)
    {
        $link = FormLinks::find($token);

        if (!$link || !$link->isLive()) {
            return $this->ended($link);
        }

        // HR looking at a copied link is not the candidate opening it
        if (!$link->opened_at && !auth()->check()) {
            $link->opened_at = now();
            $link->save();
        }

        return $this->page($link, $token);
    }

    public function submit(Request $request, string $token)
    {
        $link = FormLinks::find($token);

        if (!$link || !$link->isLive()) {
            return $this->ended($link);
        }

        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:150',
            'mobile' => ['required', 'string', 'regex:/^[0-9 +()\-]{7,20}$/'],
            'current_location' => 'nullable|string|max:150',
            'qualification' => 'nullable|string|max:150',
            'total_experience' => 'nullable|numeric|min:0|max:60',
            'current_company' => 'nullable|string|max:150',
            'current_designation' => 'nullable|string|max:150',
            'current_ctc' => 'nullable|numeric|min:0|max:999999999',
            'expected_ctc' => 'nullable|numeric|min:0|max:999999999',
            'notice_period_days' => 'nullable|integer|min:0|max:365',
            'skills' => 'nullable|string|max:1000',
            'message' => 'nullable|string|max:5000',
            'resume' => 'required|file|max:5120',
            'consent' => 'accepted',
        ], [
            'name.required' => 'Your name, please.',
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

        $fields = array_filter($request->only([...array_keys(FormLinks::FIELDS), 'message']), 'is_scalar');

        if ($errors) {
            return $this->page($link, $token, ['errors_list' => $errors, 'old' => $fields], 422);
        }

        try {
            $this->links->submit($link, $fields, $file->getClientOriginalName(), $content);
        } catch (\Throwable $e) {
            logger()->error('Form link: the form was not saved', ['link' => $link->id, 'error' => $e->getMessage()]);

            return $this->page($link, $token, ['errors_list' => ['form' => 'Your details could not be saved. Please try again in a few minutes.'], 'old' => $fields], 500);
        }

        return $this->ended($link->fresh());
    }

    private function page(FormLink $link, string $token, array $extra = [], int $status = 200)
    {
        return $this->answer('form', $extra + ['link' => $link, 'token' => $token, 'company' => $this->company($link), 'position' => $this->links->position($link),
            'errors_list' => [], 'old' => ['name' => $link->name]], $status);
    }

    /** Sent already (thanks), or no longer working. */
    private function ended(?FormLink $link)
    {
        $sent = (bool) $link?->submitted_at;

        return $this->answer('ended', ['sent' => $sent, 'company' => $this->company($link)], $sent ? 200 : 410);
    }

    private function answer(string $view, array $data, int $status)
    {
        return response()->view('recruitplus::form-links.public-' . $view, $data + ['brandLink' => url()->current()], $status)
            ->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer')->header('X-Robots-Tag', 'noindex, nofollow');
    }

    private function company(?FormLink $link): Company
    {
        return ($link ? Company::withoutGlobalScopes()->find($link->company_id) : null) ?? Company::withoutGlobalScopes()->orderBy('id')->firstOrFail();
    }
}
