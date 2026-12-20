<?php

namespace AppModules\JoiningForms\Http\Controllers;

use App\Models\Company;
use App\Services\Bank\IfscLookup;
use AppModules\JoiningForms\Models\JoiningForm;
use AppModules\JoiningForms\Services\FormFields;
use AppModules\JoiningForms\Services\JoiningForms;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * The joining form behind its link (no login, English). It can be left and opened again until it is sent; after that
 * the link only says thank you.
 */
class JoiningFormPageController extends Controller
{
    private const ENDED = 'This link has ended. Please ask HR for a new one.';

    public function __construct(private JoiningForms $forms)
    {
    }

    public function show(string $token)
    {
        $form = JoiningForms::find($token);

        if (!$form || !$form->isLive()) {
            return $this->page('ended', ['sent' => (bool) $form?->submitted_at, 'company' => $this->company($form)], $form?->submitted_at ? 200 : 410);
        }

        // HR looking at a copied link is not the person opening it
        if (!$form->opened_at && !auth()->check()) {
            $form->opened_at = now();
            $form->save();
        }

        $company = $this->company($form);

        return $this->page('public-form', ['form' => $form, 'token' => $token, 'company' => $company, 'data' => $form->data ?? [], 'steps' => FormFields::steps(),
            'files' => $form->files->groupBy('kind'), 'countries' => countries(), 'until' => $form->expires_at->copy()->tz($this->zone($company))->format('d M Y')]);
    }

    /** What is filled in so far, as it is: nothing is checked yet. */
    public function save(Request $request, string $token)
    {
        $form = JoiningForms::find($token);
        $saved = $form && $this->forms->whileLive($form, function (JoiningForm $row) use ($request) {
            $row->fill(['data' => FormFields::clean($request->all()), 'saved_at' => now()])->save();

            return true;
        });

        return $saved ? $this->json(['ok' => true]) : $this->json(['message' => self::ENDED], 410);
    }

    public function submit(Request $request, string $token)
    {
        $form = JoiningForms::find($token);

        if (!$form || !$form->isLive()) {
            return $this->json(['message' => self::ENDED], 410);
        }

        $data = FormFields::clean($request->all());
        $today = now($this->zone($this->company($form)))->toDateString();
        $errors = FormFields::problems($data, $form->files()->pluck('kind')->unique()->values()->all(), $request->boolean('consent'), $today);

        $done = $this->forms->whileLive($form, function (JoiningForm $row) use ($data, $errors) {
            $row->fill(['data' => $data, 'saved_at' => now()] + ($errors ? [] : ['submitted_at' => now(), 'send_error' => null]));
            $name = trim(preg_replace('/\s+/', ' ', $data['first_name'] . ' ' . $data['middle_name'] . ' ' . $data['last_name']));

            if (!$errors && $name !== '') {
                $row->name = mb_substr($name, 0, 150);
            }

            $row->save();

            return $row;
        });

        if (!$done) {
            return $this->json(['message' => self::ENDED], 410);
        }

        if ($errors) {
            return $this->json(['errors' => $errors], 422);
        }

        $this->forms->tell($done);

        return $this->json(['ok' => true]);
    }

    public function upload(Request $request, string $token)
    {
        $form = JoiningForms::find($token);
        $kind = (string) $request->input('kind');
        $file = $request->file('file');

        if (!isset(FormFields::DOCUMENTS[$kind]) || !$file || is_array($file)) {
            return $this->json(['message' => 'Please choose a file.'], 422);
        }

        if (!$file->isValid()) {
            return $this->json(['message' => 'The file could not be uploaded. Please attach a smaller one.'], 422);
        }

        try {
            $new = $form ? $this->forms->whileLive($form, fn (JoiningForm $row) => $this->forms->attach($row, $kind, $file)) : null;
        } catch (\RuntimeException $e) {
            return $this->json(['message' => $e instanceof \PDOException ? 'The file could not be saved. Please try again.' : $e->getMessage()], 422);
        }

        return $new ? $this->json(['id' => $new->id, 'name' => $new->filename, 'url' => route('joining-form.file', [$token, $new->id])]) : $this->json(['message' => self::ENDED], 410);
    }

    public function remove(string $token, $file)
    {
        $form = JoiningForms::find($token);
        $done = $form && $this->forms->whileLive($form, function (JoiningForm $row) use ($file) {
            $row->files()->whereKey($file)->get()->each(fn ($f) => $this->forms->drop($f));

            return true;
        });

        return $done ? $this->json(['ok' => true]) : $this->json(['message' => self::ENDED], 410);
    }

    /** Their own document, to look at again while the form is open. */
    public function file(string $token, $file)
    {
        $form = JoiningForms::find($token);
        abort_unless($form && $form->isLive(), 404);

        return $form->files()->findOrFail($file)->respond();
    }

    public function ifsc(string $token, string $code)
    {
        $form = JoiningForms::find($token);
        abort_unless($form && $form->isLive(), 404);
        $bank = app(IfscLookup::class)->lookup($code);

        return $this->json(['status' => $bank['status'], 'message' => $bank['message']]);
    }

    private function json(array $data, int $status = 200)
    {
        return response()->json($data, $status)->header('Cache-Control', 'no-store');
    }

    private function page(string $view, array $data, int $status = 200)
    {
        return response()->view('joiningforms::' . $view, $data + ['brandLink' => url()->current()], $status)
            ->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer')->header('X-Robots-Tag', 'noindex, nofollow')->header('X-Frame-Options', 'DENY');
    }

    private function zone(Company $company): string
    {
        return $company->timezone ?: config('app.timezone');
    }

    private function company(?JoiningForm $form): Company
    {
        return ($form ? Company::withoutGlobalScopes()->find($form->company_id) : null) ?? Company::withoutGlobalScopes()->orderBy('id')->firstOrFail();
    }
}
