<?php

namespace AppModules\RecruitPlus\Http\Controllers;

use App\Helper\Reply;
use App\Http\Controllers\Recruit\RecruitBaseController;
use App\Models\JobPosition;
use App\Models\RecruitSetting;
use App\Services\Recruit\RecruitAccess;
use AppModules\RecruitPlus\Models\FormLink;
use AppModules\RecruitPlus\Services\FormLinks;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Recruitment -> Form Links: email candidates a personal link to the details form, see what became of each link. */
class FormLinkController extends RecruitBaseController
{
    public const MAX = 20;

    public function index(Request $request, FormLinks $links)
    {
        $this->needView();
        $this->pageTitle = 'Form Links';
        $this->formLinks = $links;
        $this->links = FormLink::with(['position', 'candidate', 'sender'])
            ->when($request->search, fn ($q, $s) => $q->where(fn ($w) => $w->where('email', 'like', "%$s%")->orWhere('name', 'like', "%$s%")))
            ->when(isset(FormLink::STATUSES[(string) $request->status]), fn ($q) => $q->inStatus($request->status))
            ->when($request->position_id, fn ($q, $p) => $q->where('job_position_id', (int) $p))
            ->orderByDesc('id')
            ->paginate(in_array((int) $request->per_page, [10, 25, 50, 100], true) ? (int) $request->per_page : 10)->withQueryString();
        $this->positions = JobPosition::orderByDesc('id')->get(['id', 'title', 'code']);

        return view('recruitplus::form-links.index', $this->data);
    }

    public function create(Request $request)
    {
        $this->needManage();
        $this->positions = JobPosition::whereIn('status', ['open', 'on_hold'])->orderBy('title')->get(['id', 'title', 'code']);

        return $this->panel('recruitplus::form-links.create', 'Send Form Link');
    }

    public function store(Request $request, FormLinks $links)
    {
        $this->needManage();
        $request->validate([
            'emails' => 'required|string|max:5000',
            'name' => 'nullable|string|max:150',
            'mobile' => ['nullable', 'string', 'max:30', 'regex:/^\+?[0-9 ()-]{10,30}$/'],
            'job_position_id' => ['nullable', Rule::exists('job_positions', 'id')->where('company_id', company()->id)->whereIn('status', ['open', 'on_hold'])],
            'message' => 'nullable|string|max:1000',
            'days' => ['required', Rule::in(FormLinks::DAYS)],
        ], ['emails.required' => 'Enter at least one email.', 'mobile.regex' => 'Enter the full mobile number.']);

        $emails = array_values(array_unique(array_map('strtolower', preg_split('/[\s,;]+/', $request->emails, -1, PREG_SPLIT_NO_EMPTY))));
        $wrong = array_filter($emails, fn ($e) => !filter_var($e, FILTER_VALIDATE_EMAIL) || strlen($e) > 191);

        if ($wrong || !$emails) {
            return Reply::error(__('Check this email: :email', ['email' => Str::limit(implode(', ', $wrong), 100)]));
        }

        if (count($emails) > self::MAX) {
            return Reply::error(__('At most :n emails at a time.', ['n' => self::MAX]));
        }

        @set_time_limit(300);
        $made = [];

        foreach ($emails as $email) {
            $link = $links->create(company()->id, $email, count($emails) === 1 ? trim((string) $request->name) : null,
                $request->job_position_id ? (int) $request->job_position_id : null, trim((string) $request->message), (int) $request->days, user()->id,
                count($emails) === 1 ? trim((string) $request->mobile) : null);
            $links->send($link);
            $made[] = $link;
        }

        $failed = count(array_filter($made, fn ($l) => $l->send_error));
        $html = view('recruitplus::form-links.result', ['made' => $made, 'formLinks' => $links])->render();

        return Reply::dataOnly(['status' => 'success', 'html' => $html, 'failed' => $failed]);
    }

    public function resend($id, FormLinks $links)
    {
        $this->needManage();
        $link = FormLink::findOrFail($id);

        if ($link->submitted_at) {
            return Reply::error('This form is already filled in.');
        }

        $links->renew($link);
        $problem = $links->send($link);

        return $problem
            ? Reply::error(__('A new link was made, but not emailed: :error', ['error' => __m($problem)]))
            : Reply::success('Sent again with a new link. The old link no longer works.');
    }

    public function cancel($id)
    {
        $this->needManage();
        $link = FormLink::findOrFail($id);

        if ($link->submitted_at) {
            return Reply::error('This form is already filled in.');
        }

        $link->cancelled_at = now();
        $link->save();

        return Reply::success('Cancelled. The link no longer works.');
    }

    /** Recruitment Settings -> HR Mailbox: the Microsoft 365 mailbox that emails to candidates go out from. */
    public function saveMailbox(Request $request)
    {
        abort_403(!RecruitAccess::can('settings'));
        $on = $request->boolean('ms_send_enabled');
        $request->validate([
            'ms_send_from' => [Rule::requiredIf($on), 'nullable', 'email', 'max:191'],
            'ms_tenant_id' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9.-]+$/'],
            'ms_client_id' => 'nullable|uuid',
            'ms_client_secret' => 'nullable|string|max:500',
        ], [
            'ms_send_from.required' => 'Enter the mailbox address.',
            'ms_tenant_id.regex' => 'Check the tenant ID: copy it as Microsoft shows it.',
            'ms_client_id.uuid' => 'Check the client ID: copy it as Microsoft shows it.',
        ]);

        $setting = RecruitSetting::forCompany(company()->id);
        $setting->ms_send_enabled = $on;
        $setting->ms_send_from = strtolower(trim((string) $request->ms_send_from)) ?: null;

        // The app's details are the careers mailbox's too: asked here only while that does not use them
        if (!$setting->usesMicrosoft()) {
            $old = [strtolower((string) $setting->ms_tenant_id), strtolower((string) $setting->ms_client_id)];
            $setting->ms_tenant_id = trim((string) $request->ms_tenant_id) ?: null;
            $setting->ms_client_id = trim((string) $request->ms_client_id) ?: null;
            $changed = $old !== [strtolower((string) $setting->ms_tenant_id), strtolower((string) $setting->ms_client_id)];

            if ($request->filled('ms_client_secret')) {
                if (Str::isUuid(trim($request->ms_client_secret))) {
                    return Reply::error('That is the Secret ID. Copy the secret\'s Value instead.');
                }

                $setting->setMicrosoftSecret(trim($request->ms_client_secret));
            } elseif ($changed) {
                $setting->setMicrosoftSecret(null);   // it belongs to the old app
            }
        }

        if ($on && (!$setting->ms_tenant_id || !$setting->ms_client_id || !$setting->microsoftSecret())) {
            return Reply::error('Enter the tenant ID, the client ID and the client secret before switching this on.');
        }

        $setting->updated_by = user()->id;
        $setting->save();

        return Reply::success('Settings saved.');
    }

    /** One email to the person who pressed the button. */
    public function testMailbox()
    {
        abort_403(!RecruitAccess::can('settings'));

        try {
            FormLinks::microsoft(RecruitSetting::forCompany(company()->id))->send(user()->email, user()->name, 'Test email from the portal',
                '<p>This is a test. Emails to candidates will come from this mailbox.</p>');
        } catch (\Throwable $e) {
            return Reply::error(__m($e->getMessage()));
        }

        return Reply::success(__('Test email sent to :email.', ['email' => user()->email]));
    }
}
