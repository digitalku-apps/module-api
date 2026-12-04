<?php

declare(strict_types=1);

namespace Digitalku\Modules\Api\Http\Controllers;

use Digitalku\Modules\Api\ApiToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MeController
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();
        $token = $request->attributes->get('dk_api_token');
        abort_unless($user !== null && $token instanceof ApiToken, 401);

        return response()->json(['data' => [
            'id' => $user->getAuthIdentifier(),
            'name' => $user->getAttribute('name'),
            'username' => $user->getAttribute('username'),
            'email' => $user->getAttribute('email'),
            'locale' => app()->getLocale(),
            'token' => [
                'name' => $token->name,
                'permissions' => $token->permissions(),
                'expires_at' => $token->expires_at?->toIso8601String(),
            ],
        ]]);
    }
}
