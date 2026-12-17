<?php

namespace AppModules\CrmOpportunities\Http\Controllers;

use AppModules\CrmOpportunities\Services\QuoteLinks;
use AppModules\CrmOpportunities\Services\Quotes;
use AppModules\WhatsappLeads\Services\CardLeads;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use RuntimeException;

/** The client's page of a quote (no login, English): read it, download the PDF, accept or decline. */
class QuotePageController extends Controller
{
    /** Programs that open a link to make its preview: not the client. */
    private const ROBOTS = '/bot|crawl|spider|preview|facebookexternalhit|whatsapp|skype|slack|telegram|curl|python|headless/i';

    public function show(Request $request, string $token)
    {
        return $this->with($token, function ($link, $q) use ($request, $token) {
            if (!auth()->check() && !preg_match(self::ROBOTS, (string) $request->userAgent() ?: 'bot')) {
                QuoteLinks::opened($link, $q);
            }

            return $this->page($link, $q, $token);
        });
    }

    public function pdf(string $token)
    {
        return $this->with($token, fn ($link, $q) => QuoteLinks::pdf($q)->header('X-Robots-Tag', 'noindex, nofollow')->header('Cache-Control', 'no-store'));
    }

    public function answer(Request $request, string $token)
    {
        return $this->with($token, function ($link, $q) use ($request, $token) {
            $answer = (string) $request->input('answer');
            $name = is_string($request->name) ? trim($request->name) : '';
            $note = is_string($request->note) ? trim($request->note) : '';
            $error = match (true) {
                auth()->check() => 'You are signed in to the portal. Record the client\'s answer on the quote there.',
                !in_array($answer, ['accepted', 'declined'], true) => 'Please choose to accept or decline.',
                $name === '' => 'Your name, please.',
                $answer === 'accepted' && !$request->boolean('confirm') => 'Please tick the box to confirm.',
                default => null,
            };

            if ($error) {
                return $this->page($link, $q, $token, ['error' => $error, 'old' => ['name' => $name, 'note' => $note, 'answer' => $answer]], 422);
            }

            try {
                QuoteLinks::answer($link, $answer, $name, $note ?: null, $request->ip());
            } catch (RuntimeException $e) {
                return $this->page($link, Quotes::find((int) $q->id) ?? $q, $token, ['error' => $e->getMessage()], 409);
            }

            return redirect()->route('quote-link.show', $token);
        });
    }

    /** Runs as the quote's company, though nobody is signed in. */
    private function with(string $token, callable $fn)
    {
        $link = QuoteLinks::find($token);

        if (!$link) {
            return $this->reply('crmopportunities::quotes.public-ended', [], 410);
        }

        return CardLeads::asCompany((int) $link->company_id, function () use ($link, $fn) {
            $q = Quotes::find((int) $link->quote_id);

            return $q && in_array($q->status, QuoteLinks::SHOWN, true) ? $fn($link, $q) : $this->reply('crmopportunities::quotes.public-ended', ['company' => company()], 410);
        });
    }

    private function page(object $link, object $q, string $token, array $extra = [], int $status = 200)
    {
        return $this->reply('crmopportunities::quotes.public', $extra + QuoteLinks::sheet($q, false) + ['link' => \Illuminate\Support\Facades\DB::table('crm_quote_links')->find($link->id),
            'token' => $token, 'open' => QuoteLinks::answerable($q), 'company' => company(), 'error' => null, 'old' => []], $status);
    }

    private function reply(string $view, array $data, int $status)
    {
        return response(view($view, $data)->render(), $status)->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer')->header('X-Robots-Tag', 'noindex, nofollow');
    }
}
