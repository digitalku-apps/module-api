<?php

use Digitalku\Core\Access\PermissionRegistry;
use Digitalku\Modules\Api\Tests\Fixtures\User;
use Digitalku\Modules\Api\Tests\TestCase;
use Digitalku\Modules\Api\Tokens;
use Illuminate\Foundation\Testing\RefreshDatabase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Feature');

/** @param  list<string>  $roles */
function apiUser(array $roles = [PermissionRegistry::ADMIN], array $attributes = []): User
{
    static $n = 0;
    $n++;
    app(PermissionRegistry::class)->sync();
    $user = User::create($attributes + ['name' => 'User '.$n, 'username' => 'user'.$n, 'email' => "user{$n}@x.test", 'password' => 'Secret123']);
    $user->assignRole($roles);
    $user->enableTwoFactor('totp', ['aaaaa-bbbbb'], 'JBSWY3DPEHPK3PXP');

    return $user;
}

/** @param  list<string>  $permissions */
function apiToken(User $user, array $permissions, int $days = 90): string
{
    return app(Tokens::class)->create($user, 'Test', $permissions, $days)['plain'];
}
