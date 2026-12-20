<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Conditional GET for public JSON endpoints: the response gets an ETag, and a repeat request that already holds
 * the same version gets an empty 304 instead of the whole body. Apps keep their saved copy and only download changes.
 */
class ApiEtag
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $request->isMethod('GET') || $response->getStatusCode() !== 200) {
            return $response;
        }
        $type = (string) $response->headers->get('Content-Type', '');
        if (! str_contains($type, 'json')) {
            return $response;
        }

        $etag = '"' . md5((string) $response->getContent()) . '"';
        $given = array_map(
            fn ($t) => trim(preg_replace('#^W/#', '', trim($t)), '"'),
            explode(',', (string) $request->headers->get('If-None-Match', ''))
        );

        if (in_array(trim($etag, '"'), $given, true)) {
            $response->setNotModified();
        }
        $response->headers->set('ETag', $etag);
        // Always revalidate (cheap with the ETag) so changes made in the builder show up straight away.
        $response->headers->set('Cache-Control', 'private, max-age=0, must-revalidate');

        return $response;
    }
}
