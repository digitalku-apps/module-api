<?php

use Digitalku\Core\Access\AbilityLimit;
use Digitalku\Core\Access\PermissionRegistry;
use Digitalku\Core\Audit\AuditEntry;
use Digitalku\Modules\Api\ApiServiceProvider;
use Digitalku\Modules\Api\ApiToken;
use Digitalku\Modules\Api\Docs\OpenApi;
use Digitalku\Modules\Api\Livewire\TokenManager;
use Digitalku\Modules\Api\Livewire\TokensTable;
use Digitalku\Modules\Api\Tokens;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;

function callApi(string $method, string $uri, ?string $token, array $data = [])
{
    app()->forgetScopedInstances();

    return test()->json($method, $uri, $data, $token === null ? [] : ['Authorization' => 'Bearer '.$token]);
}

it('creates tokens with a subset of the owner permissions, stored hashed', function () {
    $user = apiUser();
    $result = app(Tokens::class)->create($user, 'Finance', ['core.users.view'], 30);

    expect($result['plain'])->toStartWith($result['token']->id.'|dk_')
        ->and(ApiToken::first()->token)->toBe(hash('sha256', explode('|', $result['plain'])[1]))
        ->and(ApiToken::first()->permissions())->toBe(['core.users.view'])
        ->and(ApiToken::first()->expires_at->isSameDay(now()->addDays(30)))->toBeTrue()
        ->and(AuditEntry::query()->where('event', 'api.token_created')->exists())->toBeTrue();

    $plain = apiUser([]);
    expect(fn () => app(Tokens::class)->create($plain, 'X', ['core.users.view'], 30))->toThrow(ValidationException::class)
        ->and(fn () => app(Tokens::class)->create($user, 'X', ['core.users.view'], 7))->toThrow(ValidationException::class)
        ->and(fn () => app(Tokens::class)->create($user, 'X', [], 30))->toThrow(ValidationException::class);
});

it('authenticates bearer tokens and refuses invalid, revoked, expired or inactive ones', function () {
    $user = apiUser();
    $token = apiToken($user, ['core.users.view']);

    callApi('GET', '/api/v1/me', $token)->assertOk()
        ->assertJsonPath('data.username', $user->username)
        ->assertJsonPath('data.token.permissions', ['core.users.view']);
    expect(ApiToken::first()->last_used_at)->not->toBeNull();

    callApi('GET', '/api/v1/me', null)->assertUnauthorized()->assertHeader('WWW-Authenticate', 'Bearer');
    callApi('GET', '/api/v1/me', $token.'x')->assertUnauthorized();
    callApi('GET', '/api/v1/me', explode('|', $token)[1])->assertOk(); // without the id prefix

    ApiToken::first()->forceFill(['expires_at' => now()->subMinute()])->save();
    callApi('GET', '/api/v1/me', $token)->assertUnauthorized();

    ApiToken::first()->forceFill(['expires_at' => null])->save();
    $user->forceFill(['is_active' => false])->save();
    callApi('GET', '/api/v1/me', $token)->assertUnauthorized();

    $user->forceFill(['is_active' => true])->save();
    app(Tokens::class)->revoke(ApiToken::first());
    callApi('GET', '/api/v1/me', $token)->assertUnauthorized();
});

it('limits a token to its permissions, even for a Super Admin', function () {
    $admin = apiUser([PermissionRegistry::SUPER_ADMIN]);
    $limited = apiToken($admin, ['api.tokens.create']);
    $full = apiToken($admin, ['core.users.view']);

    callApi('GET', '/api/v1/users', $limited)->assertForbidden();
    callApi('GET', '/api/v1/users', $full)->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.username', $admin->username);
    callApi('GET', '/api/v1/users/'.$admin->id, $full)->assertOk()->assertJsonPath('data.roles', [PermissionRegistry::SUPER_ADMIN]);
    callApi('GET', '/api/v1/users/999', $full)->assertNotFound();

    // The limit ends with the request.
    expect(app(AbilityLimit::class)->active())->toBeFalse()
        ->and(auth()->user())->toBeNull();
});

it('follows the owner permissions when they change', function () {
    $user = apiUser();
    $token = apiToken($user, ['core.users.view']);
    callApi('GET', '/api/v1/users', $token)->assertOk();

    $user->syncRoles([]);
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    callApi('GET', '/api/v1/users', $token)->assertForbidden();
});

it('rate limits per token and can be switched off', function () {
    settings()->set('api.general.rate_limit', 2);
    $token = apiToken(apiUser(), ['core.users.view']);

    callApi('GET', '/api/v1/me', $token)->assertOk();
    callApi('GET', '/api/v1/me', $token)->assertOk();
    callApi('GET', '/api/v1/me', $token)->assertStatus(429);
    callApi('GET', '/api/v1/me', apiToken(apiUser(), ['core.users.view']))->assertOk(); // another token, own bucket

    settings()->set('api.general.enabled', false);
    callApi('GET', '/api/v1/me', $token)->assertStatus(503);
});

it('writes requests that change data to the audit log', function () {
    Route::middleware(ApiServiceProvider::MIDDLEWARE)->post('api/v1/test/echo', fn () => response()->json(['ok' => true], 201))->name('dk.test.api.echo');
    $user = apiUser();
    $token = apiToken($user, ['core.users.view']);

    callApi('GET', '/api/v1/me', $token)->assertOk();
    callApi('POST', '/api/v1/test/echo', $token, ['a' => 1])->assertCreated();

    $entries = AuditEntry::query()->where('event', 'api.request')->get();
    expect($entries)->toHaveCount(1)
        ->and($entries[0]->log_name)->toBe('api')
        ->and($entries[0]->causer_id)->toBe($user->id)
        ->and($entries[0]->properties['method'])->toBe('POST')
        ->and($entries[0]->properties['status'])->toBe(201)
        ->and($entries[0]->eventLabel())->toBe(__('api::audit.events.api_request'));
});

it('lets modules add routes under /api/v1/{module}', function () {
    expect(config('dk.api.middleware'))->toBe(ApiServiceProvider::MIDDLEWARE);
});

it('documents the API as OpenAPI for signed-in users', function () {
    $this->get(route('dk.api.admin.docs'))->assertRedirect();

    $user = apiUser([]);
    $this->actingAs($user)->get(route('dk.api.admin.docs'))->assertOk()->assertSee('/api/v1/users/{user}')->assertSee('core.users.view');

    $doc = $this->actingAs($user)->get(route('dk.api.admin.docs.json'))->assertOk()->json();
    expect($doc['openapi'])->toBe('3.1.0')
        ->and($doc['paths'])->toHaveKeys(['/api/v1/me', '/api/v1/users', '/api/v1/users/{user}'])
        ->and($doc['paths']['/api/v1/users']['get']['description'])->toContain('core.users.view')
        ->and($doc['components']['securitySchemes']['bearerAuth']['scheme'])->toBe('bearer');

    $schema = app(OpenApi::class)->schemaFromRules(['amount' => 'required|integer', 'note' => 'nullable|string|max:20', 'status' => 'in:a,b']);
    expect($schema['required'])->toBe(['amount'])
        ->and($schema['properties']['note'])->toBe(['type' => ['string', 'null'], 'maxLength' => 20])
        ->and($schema['properties']['status']['enum'])->toBe(['a', 'b']);
});

it('manages own tokens from the profile', function () {
    $user = apiUser();
    $this->actingAs($user)->get(route('dk.admin.profile'))->assertOk()->assertSee('data-profile-section="api-tokens"', false);

    $component = Livewire::actingAs($user)->test(TokenManager::class)
        ->set('name', 'Integrasi')->set('permissions', ['core.users.view'])->set('expiry', 0)
        ->call('create')->assertHasNoErrors();
    $plain = $component->get('plainToken');
    expect($plain)->toBeString()->and(ApiToken::first()->expires_at)->toBeNull();
    $component->assertSee($plain)->call('dismissToken')->assertDontSee($plain);

    Livewire::actingAs($user)->test(TokenManager::class)
        ->set('name', 'Lebih')->set('permissions', ['core.settings.manage_everything'])->call('create')->assertHasErrors('permissions');

    $other = apiUser();
    $foreign = app(Tokens::class)->create($other, 'Lain', ['core.users.view'], 30)['token'];
    Livewire::actingAs($user)->test(TokenManager::class)->call('revoke', $foreign->id)->assertNotFound();
    Livewire::actingAs($user)->test(TokenManager::class)->call('revoke', ApiToken::first()->id);
    expect(ApiToken::first()->isRevoked())->toBeTrue()->and($foreign->fresh()->isRevoked())->toBeFalse();

    $nobody = apiUser([]);
    $this->actingAs($nobody)->get(route('dk.admin.profile'))->assertOk()->assertDontSee('data-profile-section="api-tokens"', false);
});

it('lets admins see and revoke every token', function () {
    $admin = apiUser();
    $owner = apiUser();
    $token = app(Tokens::class)->create($owner, 'Punya orang', ['core.users.view'], 30)['token'];

    $this->actingAs($admin)->get(route('dk.api.admin.tokens'))->assertOk()->assertSee('Punya orang');
    Livewire::actingAs($admin)->test(TokensTable::class)->call('runAction', 'revoke', $token->id);
    expect($token->fresh()->isRevoked())->toBeTrue()->and($token->fresh()->revoked_by)->toBe($admin->id);

    $this->actingAs(apiUser([]))->get(route('dk.api.admin.tokens'))->assertForbidden();
});

it('prunes old expired and revoked tokens', function () {
    $user = apiUser();
    $old = app(Tokens::class)->create($user, 'Lama', ['core.users.view'], 30)['token'];
    $old->forceFill(['expires_at' => now()->subDays(40)])->save();
    app(Tokens::class)->create($user, 'Baru', ['core.users.view'], 30);

    $this->artisan('dk:api:prune')->assertSuccessful();
    expect(ApiToken::pluck('name')->all())->toBe(['Baru']);
});
