<?php

namespace AppModules\Shifts\Http\Controllers;

use App\Helper\Reply;
use App\Http\Controllers\AccountBaseController;
use RuntimeException;

class ShiftsBaseController extends AccountBaseController
{
    /** A side panel, or the same thing as its own page. */
    protected function panel(string $view, string $title)
    {
        $this->pageTitle = $title;
        $this->view = $view;

        if (request()->ajax()) {
            return Reply::dataOnly(['status' => 'success', 'html' => view($view, $this->data)->render(), 'title' => __($title)]);
        }

        return view('crm::page', $this->data);
    }

    /** Run a save; a rule that stops it comes back as a message. */
    protected function attempt(callable $save)
    {
        try {
            return Reply::success(__($save()));
        } catch (RuntimeException $e) {
            return Reply::error(__($e->getMessage()));
        }
    }

    protected function day($value): ?string
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) && checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4)) ? $value : null;
    }

    protected function perPage(): int
    {
        return in_array((int) request('per_page'), [10, 25, 50, 100], true) ? (int) request('per_page') : 25;
    }
}
