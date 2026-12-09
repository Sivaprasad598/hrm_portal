<?php

namespace AppModules\Crm\Http\Controllers;

use App\Helper\Reply;
use App\Http\Controllers\AccountBaseController;
use Illuminate\Support\Facades\DB;

/** Shared by the CRM screens: side panels that also open as a page, field errors in the app's format, user lists. */
abstract class CrmBaseController extends AccountBaseController
{
    /** A side panel when asked by AJAX, the same view as a page otherwise (docs/PAGE_RULES.md 2.3). */
    protected function panel(string $view, string $title)
    {
        $this->pageTitle = $title;
        $this->view = $view;

        if (request()->ajax()) {
            return Reply::dataOnly(['status' => 'success', 'html' => view($view, $this->data)->render(), 'title' => $title]);
        }

        return view('crm::page', $this->data);
    }

    /** Field errors the way the app's forms show them (next to each field). */
    protected function fieldErrors(array $errors)
    {
        return response()->json([
            'status' => 'fail', 'message' => reset($errors) ?: 'Please check the form.',
            'errors' => array_map(fn ($m) => [$m], $errors),
        ], 422);
    }

    /** Active staff who can own CRM records (no clients, no test / system accounts). */
    protected function staff(): \Illuminate\Support\Collection
    {
        $hidden = class_exists(\App\Services\Access\SystemAccounts::class) ? \App\Services\Access\SystemAccounts::notCounted() : [];

        return DB::table('users as u')->join('employee_details as e', 'e.user_id', '=', 'u.id')
            ->where('u.company_id', company()->id)->where('u.status', 'active')
            ->when($hidden, fn ($q) => $q->whereNotIn('u.id', $hidden))
            ->orderBy('u.name')->get(['u.id', 'u.name', 'e.employee_id']);
    }
}
