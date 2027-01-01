<?php

namespace App\Http\Middleware;

use App\Services\EventResolver;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Na školním počítači neběží plánovač (cron), takže se akce vyhodnocují i tady:
 * při načtení stránky, ale nejvýš jednou za 30 sekund.
 */
class ResolveDueEvents
{
    public function __construct(private EventResolver $resolver) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('GET') && Cache::add('events-resolve-lock', true, 30)) {
            $this->resolver->run();
        }

        return $next($request);
    }
}
