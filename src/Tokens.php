<?php

declare(strict_types=1);

namespace Digitalku\Modules\Api;

use Digitalku\Core\Access\AbilityLimit;
use Digitalku\Core\Access\PermissionRegistry;
use Digitalku\Core\Audit\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Create, check and revoke personal API tokens. */
class Tokens
{
    public function __construct(
        private readonly PermissionRegistry $permissions,
        private readonly AbilityLimit $limit,
    ) {}

    /**
     * Permissions the user holds right now, i.e. what a new token may get.
     *
     * @return list<string>
     */
    public function grantable(Model $user): array
    {
        if ($this->limit->active()) {
            return []; // a token cannot mint tokens
        }

        return array_values(array_filter($this->permissions->names(), fn (string $p) => method_exists($user, 'can') && $user->can($p)));
    }

    /**
     * @param  list<string>  $permissions
     * @param  int  $days  0 = never expires
     * @return array{token: ApiToken, plain: string}
     */
    public function create(Model $user, string $name, array $permissions, int $days): array
    {
        $permissions = array_values(array_unique($permissions));
        $denied = array_diff($permissions, $this->grantable($user));

        if ($permissions === [] || $denied !== []) {
            throw ValidationException::withMessages(['permissions' => __('api::api.tokens.invalid_permissions')]);
        }
        if (! in_array($days, array_map('intval', (array) config('dk-api.expiry_options')), true)) {
            throw ValidationException::withMessages(['expiry' => __('api::api.tokens.invalid_expiry')]);
        }
        if ($this->forUser($user)->active()->count() >= (int) config('dk-api.max_tokens_per_user', 20)) {
            throw ValidationException::withMessages(['name' => __('api::api.tokens.too_many', ['max' => config('dk-api.max_tokens_per_user', 20)])]);
        }

        $secret = (string) config('dk-api.token_prefix', '').Str::random(40);
        $secret .= hash('crc32b', $secret);

        $token = new ApiToken([
            'name' => Str::limit(trim($name), 100, ''),
            'token' => hash('sha256', $secret),
            'abilities' => $permissions,
            'expires_at' => $days > 0 ? now()->addDays($days) : null,
        ]);
        $token->tokenable()->associate($user);
        $token->save();

        Audit::record('api.token_created', 'api', $token, ['name' => $token->name, 'permissions' => $permissions, 'expires_at' => $token->expires_at?->toIso8601String()]);

        return ['token' => $token, 'plain' => $token->id.'|'.$secret];
    }

    public function revoke(ApiToken $token): void
    {
        if ($token->isRevoked()) {
            return;
        }

        $token->forceFill(['revoked_at' => now(), 'revoked_by' => auth()->id()])->save();
        Audit::record('api.token_revoked', 'api', $token, ['name' => $token->name, 'owner' => $token->tokenable_id]);
    }

    /** Active token for a bearer string whose owner may still sign in. */
    public function authenticate(?string $bearer): ?ApiToken
    {
        if ($bearer === null || $bearer === '' || strlen($bearer) > 200) {
            return null;
        }

        $token = ApiToken::findToken($bearer);
        if (! $token instanceof ApiToken || ! $token->isActive()) {
            return null;
        }

        $user = $token->tokenable;
        if (! $user instanceof Model || (bool) ($user->getAttribute('is_active') ?? true) === false) {
            return null;
        }

        return $token;
    }

    public function touch(ApiToken $token, ?string $ip): void
    {
        $every = (int) config('dk-api.touch_every', 60);
        if ($token->last_used_at === null || $token->last_used_at->lt(now()->subSeconds($every)) || $token->last_used_ip !== $ip) {
            $token->forceFill(['last_used_at' => now(), 'last_used_ip' => $ip])->saveQuietly();
        }
    }

    /** @return Builder<ApiToken> */
    public function forUser(Model $user): Builder
    {
        return ApiToken::query()->where('tokenable_type', $user->getMorphClass())->where('tokenable_id', $user->getKey());
    }

    /** Delete tokens expired or revoked more than $days ago. */
    public function prune(int $days): int
    {
        $before = now()->subDays($days);

        return ApiToken::query()
            ->where(fn ($q) => $q->where('revoked_at', '<', $before)->orWhere('expires_at', '<', $before))
            ->delete();
    }

    public static function enabled(): bool
    {
        return (bool) setting('api.general.enabled', true);
    }

    public static function rateLimit(): int
    {
        return max(1, (int) setting('api.general.rate_limit', config('dk-api.rate_limit', 60)));
    }
}
