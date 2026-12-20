<?php

namespace AppModules\JoiningForms\Http\Middleware;

use App\Helper\Reply;
use App\Models\User;
use AppModules\JoiningForms\Models\JoiningForm;
use AppModules\JoiningForms\Services\FormFields;
use AppModules\JoiningForms\Services\JoiningForms;
use Closure;
use Illuminate\Http\Request;

/**
 * Add Employee saved from a joining form (employees.store with joining_form_id): puts the person's documents into the
 * request as if HR had uploaded them, so the page's own checks and saving apply, and marks the form approved once the
 * employee is there. Every other request passes straight through.
 */
class CarryJoiningForm
{
    public function handle(Request $request, Closure $next)
    {
        if (!$request->isMethod('POST') || $request->route()?->getName() !== 'employees.store' || !$request->filled('joining_form_id') || !auth()->check()) {
            return $next($request);
        }

        $form = JoiningForms::can() ? JoiningForm::with('files')->find((int) $request->joining_form_id) : null;

        if (!$form || $form->status() !== 'submitted') {
            return response()->json(Reply::error('This joining form can no longer be approved. Open it again from Joining Forms.'));
        }

        $service = app(JoiningForms::class);
        $this->addFiles($request, $form, $service);
        $response = $next($request);
        $answer = json_decode((string) $response->getContent(), true);

        if (is_array($answer) && ($answer['status'] ?? '') === 'success') {
            $user = User::withoutGlobalScopes()->where('company_id', $form->company_id)->where('email', $request->email)->latest('id')->first();

            if ($user) {
                rescue(fn () => $service->complete($form, $user, (int) user()->id));
            }
        }

        return $response;
    }

    /** The documents HR kept: an unticked item or a removed file stays behind (and stays on the joining form). */
    private function addFiles(Request $request, JoiningForm $form, JoiningForms $service): void
    {
        $removed = array_map('intval', (array) $request->input('remove_document_ids', []));
        $files = $request->files->all();

        foreach ($form->files as $f) {
            $item = FormFields::DOCUMENTS[$f->kind][2] ?? null;

            if ($f->kind === 'photo' && empty($files['image'])) {
                $files['image'] = $service->asUpload($f);
            } elseif ($item && $request->boolean($item) && !in_array($f->id, $removed, true)) {
                $files['checklist_files'][$item] = array_values(array_filter((array) ($files['checklist_files'][$item] ?? [])));
                $files['checklist_files'][$item][] = $service->asUpload($f);
            }
        }

        $request->files->replace($files);
        $request->request->remove('remove_document_ids');   // they were this form's files, not an employee's

        // Laravel keeps the list of files it read first: read it again
        (function () {
            $this->convertedFiles = null;
        })->call($request);
    }
}
