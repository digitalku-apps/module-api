<?php

declare(strict_types=1);

namespace Digitalku\Modules\Api\Http\Middleware;

use Closure;
use Digitalku\Core\Audit\Audit;
use Digitalku\Modules\Api\ApiToken;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Every API request that may change data goes to the audit log (spec 09 §11). */
class AuditWrites
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $token = $request->attributes->get('dk_api_token');
        if ($token instanceof ApiToken && ! $request->isMethodSafe()) {
            Audit::record('api.request', 'api', $token, [
                'method' => $request->method(),
                'path' => '/'.ltrim($request->path(), '/'),
                'route' => $request->route()?->getName(),
                'status' => $response->getStatusCode(),
                'token' => $token->name,
                'ip' => $request->ip(),
            ], causer: $request->user());
        }

        return $response;
    }
}
