<?php

namespace AppModules\Language\Http\Middleware;

use AppModules\Language\Support\MessageTranslator;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Telugu / Hindi for the messages a save answers with: "message" and "errors" of a JSON reply.
 * Only for a signed-in user whose language is not English; nothing stored is changed.
 */
class TranslateReplies
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);

        if (!$response instanceof JsonResponse || !in_array(app()->getLocale(), ['te', 'hi'], true) || !auth()->check()) {
            return $response;
        }

        $data = $response->getData(true);

        if (!is_array($data)) {
            return $response;
        }

        $new = $data;

        if (isset($new['message']) && is_string($new['message'])) {
            $new['message'] = MessageTranslator::translate($new['message']);
        }

        if (isset($new['errors']) && is_array($new['errors'])) {
            array_walk_recursive($new['errors'], function (&$v) {
                $v = is_string($v) ? MessageTranslator::translate($v) : $v;
            });
        }

        if ($new !== $data) {
            // from the decoded object form, so empty objects stay {}
            $object = $response->getData();
            foreach (['message', 'errors'] as $k) {
                if (isset($new[$k]) && is_object($object)) {
                    $object->{$k} = $new[$k];
                }
            }
            $response->setData(is_object($object) ? $object : $new);
        }

        return $response;
    }
}
