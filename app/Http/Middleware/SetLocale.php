<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Interface language: ?lang=xx, then the cookie "lang", then the browser, then Portuguese.
 * ?lang=xx saves the cookie and opens the same page without the parameter.
 */
class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $available = array_keys(config('splearn.languages'));
        $asked = $request->query('lang');
        if ($request->isMethod('GET') && in_array($asked, $available, true)) {
            $response = redirect($request->fullUrlWithoutQuery('lang'));
            $response->headers->setCookie(preference_cookie('lang', $asked));

            return $response;
        }

        $lang = $request->cookies->get('lang');
        if (! in_array($lang, $available, true)) {
            $lang = null;
            foreach ($request->getLanguages() as $wanted) {
                if (in_array($code = substr($wanted, 0, 2), $available, true)) {
                    $lang = $code;
                    break;
                }
            }
        }
        app()->setLocale($lang ?? config('app.locale'));

        return $next($request);
    }
}
