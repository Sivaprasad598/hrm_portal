<?php

namespace AppModules\CrmDelivery\Http\Controllers;

use AppModules\CrmDelivery\Services\Completion;
use AppModules\CrmDelivery\Services\Delivery;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

/** The client's feedback page of a completed project (private link, no login, English): a rating and a comment, once. */
class FeedbackPageController extends Controller
{
    public function show(string $token)
    {
        return $this->with($token, fn ($f, $p) => $this->page($f, $p));
    }

    public function store(Request $request, string $token)
    {
        return $this->with($token, function ($f, $p) use ($request, $token) {
            if (auth()->check()) {
                return $this->page($f, $p, ['error' => 'You are signed in to the portal. Record the client\'s feedback on the project there.'], 422);
            }

            $in = array_map(fn ($v) => is_string($v) ? $v : '', $request->only(['rating', 'given_by', 'comments']));
            if ($errors = Completion::rate($p, $f, $in, true)) {
                return $this->page($f, $p, ['error' => reset($errors), 'old' => $in], 422);
            }

            return redirect()->route('project-feedback.show', $token);
        });
    }

    /** Runs as the project's company, though nobody is signed in. */
    private function with(string $token, callable $fn)
    {
        $f = DB::table('crm_project_feedback')->where('token', $token)->first();
        if (!$f) {
            return $this->reply([], 410);
        }

        $had = session()->has('company');
        $before = session('company');
        session(['company' => \App\Models\Company::find($f->company_id)]);

        try {
            $p = Delivery::find((int) $f->project_id);

            return $p && $p->status === 'finished' ? $fn($f, $p) : $this->reply([], 410);
        } finally {
            $had ? session(['company' => $before]) : session()->forget('company');
        }
    }

    private function page(object $f, object $p, array $extra = [], int $status = 200)
    {
        return $this->reply($extra + ['f' => $f, 'p' => $p, 'company' => company(), 'error' => null, 'old' => []], $status);
    }

    private function reply(array $data, int $status)
    {
        return response(view('crmdelivery::delivery.public-feedback', $data + ['p' => null])->render(), $status)
            ->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer')->header('X-Robots-Tag', 'noindex, nofollow');
    }
}
