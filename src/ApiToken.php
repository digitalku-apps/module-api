<?php

declare(strict_types=1);

namespace Digitalku\Modules\Api;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * A personal API token. Only the SHA-256 hash is stored; the plain token is
 * shown once when created. `abilities` = the permissions it may use (a subset
 * of its owner's).
 *
 * @property int $id
 * @property string $name
 * @property list<string>|null $abilities
 * @property Carbon|null $last_used_at
 * @property string|null $last_used_ip
 * @property Carbon|null $expires_at
 * @property Carbon|null $revoked_at
 * @property int|null $revoked_by
 * @property int|string $tokenable_id
 * @property string $tokenable_type
 */
class ApiToken extends PersonalAccessToken
{
    protected $table = 'dk_api_tokens';

    protected $fillable = ['name', 'token', 'abilities', 'expires_at'];

    protected $casts = [
        'abilities' => 'json',
        'last_used_at' => 'datetime',
        'expires_at' => 'datetime',
        'revoked_at' => 'datetime',
    ];

    /** @return list<string> */
    public function permissions(): array
    {
        return array_values(array_filter((array) $this->abilities, 'is_string'));
    }

    public function isRevoked(): bool
    {
        return $this->revoked_at !== null;
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function isActive(): bool
    {
        return ! $this->isRevoked() && ! $this->isExpired();
    }

    /** active | expired | revoked */
    public function status(): string
    {
        return $this->isRevoked() ? 'revoked' : ($this->isExpired() ? 'expired' : 'active');
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('revoked_at')->where(fn (Builder $q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }
}
