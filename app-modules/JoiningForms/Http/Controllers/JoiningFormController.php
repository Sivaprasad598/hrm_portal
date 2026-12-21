<?php

namespace AppModules\JoiningForms\Http\Controllers;

use App\Helper\Reply;
use App\Http\Controllers\AccountBaseController;
use App\Models\Candidate;
use App\Models\User;
use App\Services\Recruit\RecruitAccess;
use AppModules\JoiningForms\Models\JoiningForm;
use AppModules\JoiningForms\Services\FormFields;
use AppModules\JoiningForms\Services\JoiningForms;
use Illuminate\Http\Request;

/** Employees -> Joining Forms: make the link (emailed only when asked), check what came in, send it back, reject it or go on to Add Employee. */
class JoiningFormController extends AccountBaseController
{
    public function __construct()
    {
        parent::__construct();
        $this->pageTitle = 'Joining Forms';
        $this->middleware(function ($request, $next) {
            abort_403(!JoiningForms::can());

            return $next($request);
        });
    }

    public function index(Request $request, JoiningForms $forms)
    {
        $search = trim((string) $request->search);

        // The state is worked out from dates (an expired link has none of its own), so it is counted here
        $all = JoiningForm::query()->select(['id', 'company_id', 'name', 'email', 'expires_at', 'sent_at', 'opened_at', 'submitted_at', 'returned_at', 'rejected_at', 'cancelled_at', 'approved_at'])
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', "%$search%")->orWhere('email', 'like', "%$search%")))
            ->orderByDesc('id')->get()->groupBy(fn ($f) => $f->status());
        $this->counts = $all->map->count();
        $this->total = $this->counts->sum();
        $this->show = isset(JoiningForm::STATUSES[(string) $request->show]) ? $request->show : 'all';
        $ids = $this->show === 'all' ? null : ($all->get($this->show)?->pluck('id')->all() ?? []);

        $this->rows = JoiningForm::with(['sender', 'decider'])->withCount('files')
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', "%$search%")->orWhere('email', 'like', "%$search%")))
            ->when($ids !== null, fn ($q) => $q->whereIn('id', $ids))
            ->orderByRaw('CASE WHEN submitted_at IS NOT NULL AND approved_at IS NULL AND rejected_at IS NULL THEN 0 ELSE 1 END')->orderByDesc('id')
            ->paginate(in_array((int) $request->per_page, [10, 25, 50, 100], true) ? (int) $request->per_page : 10)->withQueryString();
        $this->forms = $forms;
        $this->open = $request->filled('open') ? JoiningForm::whereKey((int) $request->open)->value('id') : null;

        return view('joiningforms::index', $this->data);
    }

    public function create(Request $request)
    {
        $this->candidate = $this->candidate($request->candidate);

        return $this->panel('joiningforms::create', 'Send Joining Form');
    }

    public function store(Request $request, JoiningForms $forms)
    {
        $request->validate([
            'name' => ['required', 'string', 'max:150', 'regex:' . \App\Rules\NoEmoji::TEXT_ONLY],
            'email' => 'required|email:rfc,strict|max:191',
            'message' => 'nullable|string|max:1000',
        ], ['name.required' => __('Enter the name.'), 'name.regex' => __('The name can have letters and spaces only.'), 'email.required' => __('Enter the email.'), 'email.email' => __('Please enter a valid email address.')]);

        $email = strtolower(trim($request->email));

        if (JoiningForm::where('email', $email)->whereNotNull('submitted_at')->whereNull('approved_at')->whereNull('rejected_at')->exists()) {
            return Reply::error('This person has already sent a joining form. It is waiting to be checked.');
        }

        $form = $forms->create(company()->id, $email, $request->name, trim((string) $request->message), user()->id, $this->candidate($request->candidate_id));

        return $this->link($form, $forms);
    }

    public function show($id, JoiningForms $forms)
    {
        $this->form = JoiningForm::with(['files', 'sender', 'decider'])->findOrFail($id);
        $this->state = $this->form->status();
        $this->same = $this->state === 'submitted' ? $forms->duplicates($this->form) : [];
        $this->steps = FormFields::steps();
        $this->link = $this->form->isLive() ? $forms->url($this->form) : null;
        $this->employee = $this->form->user_id ? User::withoutGlobalScopes()->find($this->form->user_id, ['id', 'name']) : null;

        return $this->panel('joiningforms::show', 'Joining Form');
    }

    public function file($id, $file)
    {
        return JoiningForm::findOrFail($id)->files()->findOrFail($file)->respond();
    }

    /** HR said yes: the link that is there is emailed. */
    public function email($id, JoiningForms $forms)
    {
        $form = JoiningForm::findOrFail($id);

        if (!$form->isLive()) {
            return Reply::error('This link has ended. Make a new link first.');
        }

        $forms->send($form);

        return $this->link($form, $forms);
    }

    /** A new link in place of the old one; emailed only when HR says so. */
    public function resend($id, JoiningForms $forms)
    {
        $form = JoiningForm::findOrFail($id);

        if ($form->submitted_at) {
            return Reply::error('This form is already filled in.');
        }

        $forms->renew($form);

        return $this->link($form, $forms);
    }

    public function cancel($id)
    {
        $form = JoiningForm::findOrFail($id);

        if ($form->submitted_at) {
            return Reply::error('This form is already filled in.');
        }

        $form->cancelled_at = now();
        $form->save();

        return Reply::success('Cancelled. The link no longer works.');
    }

    /** Back to the person with what to correct: everything they filled in is still there. */
    public function sendBack(Request $request, $id, JoiningForms $forms)
    {
        $request->validate(['note' => 'required|string|max:1000'], ['note.required' => __('Write what they should correct.')]);
        $form = JoiningForm::findOrFail($id);

        if ($form->status() !== 'submitted') {
            return Reply::error('This form is not waiting to be checked.');
        }

        $form->fill(['submitted_at' => null, 'returned_at' => now(), 'note' => trim($request->note), 'decided_by' => user()->id]);
        $forms->renew($form);

        return $this->link($form, $forms);
    }

    public function reject(Request $request, $id)
    {
        $request->validate(['note' => 'required|string|max:1000'], ['note.required' => __('Write the reason.')]);
        $form = JoiningForm::findOrFail($id);

        if ($form->status() !== 'submitted') {
            return Reply::error('This form is not waiting to be checked.');
        }

        $form->fill(['rejected_at' => now(), 'note' => trim($request->note), 'decided_by' => user()->id])->save();

        return Reply::success('Rejected.');
    }

    /** Takes away the form and its documents. An approved one stays: it is the record of what the employee declared. */
    public function destroy($id, JoiningForms $forms)
    {
        $form = JoiningForm::with('files')->findOrFail($id);

        if (!in_array($form->status(), ['rejected', 'cancelled', 'expired'], true)) {
            return Reply::error('Only rejected, cancelled and expired forms can be deleted.');
        }

        $forms->erase($form);

        return Reply::success('Deleted.');
    }

    /** The link to copy, and the question whether to email it. */
    private function link(JoiningForm $form, JoiningForms $forms)
    {
        return Reply::dataOnly(['status' => 'success', 'html' => view('joiningforms::result', ['form' => $form, 'url' => $forms->url($form)])->render()]);
    }

    private function candidate($id): ?Candidate
    {
        $candidate = $id && RecruitAccess::can('manage') ? Candidate::find((int) $id) : null;

        return $candidate && !$candidate->user_id ? $candidate : null;
    }

    /** A side panel, or the same thing as its own page. */
    private function panel(string $view, string $title)
    {
        $this->pageTitle = $title;
        $this->view = $view;

        if (request()->ajax()) {
            return Reply::dataOnly(['status' => 'success', 'html' => view($view, $this->data)->render(), 'title' => __($title)]);
        }

        return view('crm::page', $this->data);
    }
}
