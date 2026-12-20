<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use App\Helpers\LanguageHelper;

class SetLanguage
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next)
    {
        // Set the current language from the admin-configured default.
        $currentLanguage = LanguageHelper::getCurrentLanguage();
        $languageInfo = LanguageHelper::getLanguageInfo($currentLanguage) ?? [];
        $locale = is_scalar($languageInfo['locale'] ?? null) ? trim((string) $languageInfo['locale']) : $currentLanguage;
        app()->setLocale(preg_match('/^[A-Za-z0-9_-]+$/', $locale) ? $locale : $currentLanguage);

        // Add language info to view
        view()->share('currentLanguage', $currentLanguage);
        view()->share('isRTL', LanguageHelper::isRTL());
        view()->share('supportedLanguages', LanguageHelper::getSupportedLanguages());

        $response = $next($request);

        if ($this->shouldTranslateResponse($response)) {
            $response->setContent(LanguageHelper::translateRenderedHtml(
                (string) $response->getContent(),
                $currentLanguage
            ));
        }

        return $response;
    }

    private function shouldTranslateResponse($response): bool
    {
        if (! method_exists($response, 'headers') && ! property_exists($response, 'headers')) {
            return false;
        }

        if (! method_exists($response, 'getContent') || ! method_exists($response, 'setContent')) {
            return false;
        }

        $contentType = (string) $response->headers->get('Content-Type', '');

        return str_contains(strtolower($contentType), 'text/html');
    }
}
