<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SeoHeaders
{
    /**
     * Attach X-Robots-Tag headers to private endpoints, error responses, or non-indexable environments.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $isPrivateOrFeed = $request->is('admin', 'admin/*', 'login', 'logout', 'livewire/*', 'events/feed');
        $indexingDisabled = ! (bool) config('partnership.seo.allow_indexing', true);

        if ($indexingDisabled || $isPrivateOrFeed || $response->getStatusCode() >= 400) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        return $response;
    }
}
