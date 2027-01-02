<?php

namespace App\Http\Controllers\Api\Mobile;

use Illuminate\Http\Exceptions\HttpResponseException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Runs one of the website's own save steps (approve, reject, save ...) for the app, so the rules,
 * records and notices stay exactly the website's, and reads its answer back:
 * Reply::success / Reply::error arrays, JSON responses, or the 422 a form refusal throws.
 * A 403 / 404 from the step is left to the app's error handler.
 */
trait RunsWebStep
{
    /** @return array{0: bool, 1: string, 2: int, 3: array} ok, message, HTTP status, the whole answer */
    protected function runWeb(callable $step): array
    {
        try {
            $answer = $step();
        } catch (HttpResponseException $e) {
            $answer = $e->getResponse();
        }

        $code = 200;

        if ($answer instanceof Response) {
            $code = $answer->getStatusCode();
            $data = json_decode((string) $answer->getContent(), true) ?: [];
        } else {
            $data = (array) $answer;
        }

        $ok = ($data['status'] ?? '') === 'success' && $code < 400;
        $message = (string) ($data['message'] ?? '');

        return [$ok, $message, $ok ? 200 : ($code >= 400 ? $code : (str_contains($message, 'already') ? 409 : 422)), $data];
    }
}
