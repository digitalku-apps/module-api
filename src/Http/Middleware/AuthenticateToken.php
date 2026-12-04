<?php

declare(strict_types=1);

namespace Digitalku\Modules\Api\Http\Middleware;

use Closure;
use Digitalku\Core\Access\AbilityLimit;
use Digitalku\Modules\Api\ApiToken;
use Digitalku\Modules\Api\Tokens;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bearer token → the token's owner, limited to the token's permissions.
 * Runs before route model binding (AuthenticatesRequests priority).
 */
class AuthenticateToken implements AuthenticatesRequests
{
    public function __construct(
        private readonly Tokens $tokens,
        private readonly AbilityLimit $limit,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! Tokens::enabled()) {
            return response()->json(['message' => __('api::api.errors.disabled')], 503);
        }

        $token = $this->tokens->authenticate($request->bearerToken());
        if (! $token instanceof ApiToken || ! ($user = $token->tokenable) instanceof Model || ! $user instanceof Authenticatable) {
            return response()->json(['message' => __('api::api.errors.unauthenticated')], 401, ['WWW-Authenticate' => 'Bearer']);
        }

        $this->tokens->touch($token, $request->ip());
        $request->attributes->set('dk_api_token', $token);
        if ($user instanceof HasLocalePreference && is_string($locale = $user->preferredLocale()) && $locale !== '') {
            app()->setLocale($locale);
        }

        // Stateless: the API routes carry no session, so nothing is remembered.
        Auth::guard()->setUser($user);
        $this->limit->limitTo($token->permissions());

        try {
            return $next($request);
        } finally {
            $this->limit->clear();
            Auth::guard()->forgetUser();
        }
    }
}
