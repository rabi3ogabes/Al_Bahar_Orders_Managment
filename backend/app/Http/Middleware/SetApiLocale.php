<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** API locale: ?lang → X-Locale → Accept-Language → authenticated user's preference → default. */
class SetApiLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $locale = self::resolve($request, $request->user()?->locale);
        app()->setLocale($locale);

        $response = $next($request);
        $response->headers->set('Content-Language', $locale);

        return $response;
    }

    /**
     * The language of an API answer. Also used by the error renderer when no route matched (a wrong address or method), since this middleware
     * belongs to the API group and never ran then.
     */
    public static function resolve(Request $request, ?string $userLocale = null): string
    {
        $supported = config('platform.supported_locales');
        $candidates = [
            $request->query('lang'),
            $request->header('X-Locale'),
            $request->getPreferredLanguage($supported),
            $userLocale,
        ];
        foreach ($candidates as $candidate) {
            if (is_string($candidate) && in_array(substr($candidate, 0, 2), $supported, true)) {
                return substr($candidate, 0, 2);
            }
        }

        return config('app.locale');
    }
}
