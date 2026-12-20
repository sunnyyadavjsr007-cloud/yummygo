<?php

namespace App\Http\Middleware;

use App\Services\ContentTranslator;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Replaces admin-written text in customer API responses with its translation when the app asks for another language. */
class TranslateApiContent
{
    public function __construct(private readonly ContentTranslator $translator)
    {
    }

    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);
        $lang = ContentTranslator::languageFrom($request->header('Accept-Language'));
        if ($lang === null || ! $request->isMethod('GET') || ! $response instanceof JsonResponse || $response->getStatusCode() >= 300) {
            return $response;
        }

        try {
            $response->setData($this->translator->translate($response->getData(false), $lang));
        } catch (\Throwable) {
            // a translation problem must never break the response
        }

        return $response;
    }
}
