<?php

declare(strict_types=1);

namespace Digitalku\Modules\Api;

use Digitalku\Core\Access\PermissionRegistry;
use Digitalku\Core\Menu\MenuRegistry;
use Digitalku\Core\Modules\ModuleServiceProvider;
use Digitalku\Core\Settings\Card;
use Digitalku\Core\Settings\SettingsRegistry;
use Digitalku\Core\Users\Profile\ProfileRegistry;
use Digitalku\Modules\Api\Docs\ApiDocs;
use Digitalku\Modules\Api\Docs\OpenApi;
use Digitalku\Modules\Api\Http\Controllers\DocsController;
use Digitalku\Modules\Api\Http\Middleware\AuditWrites;
use Digitalku\Modules\Api\Http\Middleware\AuthenticateToken;
use Digitalku\Modules\Api\Livewire\TokenManager;
use Digitalku\Modules\Api\Livewire\TokensTable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;

class ApiServiceProvider extends ModuleServiceProvider
{
    /** Middleware for every /api/v1 route (core and modules). */
    public const MIDDLEWARE = ['api', AuthenticateToken::class, 'throttle:dk-api', AuditWrites::class];

    public function name(): string
    {
        return 'api';
    }

    public function register(): void
    {
        parent::register();

        // Enables modules' routes/api.php (see core ModuleServiceProvider::bootRoutes).
        $this->app['config']->set('dk.api.middleware', self::MIDDLEWARE);
        // Sanctum's SPA cookie route is not used: tokens are checked by AuthenticateToken.
        $this->app['config']->set('sanctum.routes', false);
        Sanctum::usePersonalAccessTokenModel(ApiToken::class);

        $this->app->singleton(Tokens::class);
        $this->app->singleton(ApiDocs::class, fn () => (new ApiDocs)
            ->tag('core', 'api::api.docs.tags.core')
            ->describe('dk.api.v1.me', ['summary' => 'api::api.docs.endpoints.me'])
            ->describe('dk.api.v1.users.index', [
                'summary' => 'api::api.docs.endpoints.users_index',
                'query' => ['q' => 'api::api.docs.params.q', 'active' => 'api::api.docs.params.active', 'per_page' => 'api::api.docs.params.per_page', 'page' => 'api::api.docs.params.page'],
            ])
            ->describe('dk.api.v1.users.show', ['summary' => 'api::api.docs.endpoints.users_show']));
        $this->app->singleton(OpenApi::class);
    }

    public function boot(): void
    {
        parent::boot();

        RateLimiter::for('dk-api', fn (Request $request) => Limit::perMinute(Tokens::rateLimit())
            ->by('dk-api:'.(($token = $request->attributes->get('dk_api_token')) instanceof ApiToken ? $token->id : $request->ip())));

        if (! $this->app->routesAreCached()) {
            Route::middleware(self::MIDDLEWARE)->prefix('api/v1')->name('dk.api.v1.')->group($this->modulePath('routes/v1.php'));

            // Docs for anyone signed in to the admin (spec 09 §11).
            Route::middleware([...(array) config('dk.admin.middleware', ['web']), 'auth', 'dk.locale', 'dk.2fa'])
                ->prefix(config('dk.admin.prefix', 'admin').'/api-docs')->name('dk.api.admin.docs')
                ->group(function () {
                    Route::get('/', [DocsController::class, 'page']);
                    Route::get('openapi.json', [DocsController::class, 'json'])->name('.json');
                });
        }

        Livewire::component('dk-api-token-manager', TokenManager::class);
        Livewire::component('dk-api-tokens-table', TokensTable::class);

        if ($this->app->runningInConsole()) {
            $this->commands([Console\PruneCommand::class]);
        }
        $this->callAfterResolving(Schedule::class, fn (Schedule $schedule) => $schedule->command('dk:api:prune')->dailyAt('03:10'));
    }

    public function permissions(PermissionRegistry $permissions): void
    {
        $permissions->group('api', 'api::api.permissions.group')
            ->resource('tokens', ['create', 'manage'], 'api::api.permissions.tokens');
        $permissions->grant(PermissionRegistry::ADMIN, 'api.tokens.*');
    }

    public function menus(MenuRegistry $menu): void
    {
        $menu->item('api-tokens')->label('api::api.menu')->route('dk.api.admin.tokens')
            ->icon('key-round')->can('api.tokens.manage')->group('system')->order(35);
    }

    public function profile(ProfileRegistry $profile): void
    {
        $profile->section('api-tokens', 'api::profile.tokens', 50, fn ($user) => $user->can('api.tokens.create'));
    }

    public function settings(SettingsRegistry $settings): void
    {
        $l = fn (string $key) => "api::api.settings.{$key}";

        $settings->category('api', $l('label'))->icon('plug')->order(55)->permission('api.tokens.manage')
            ->card('general', $l('general.label'), function (Card $c) use ($l) {
                $c->description($l('general.description'));
                $c->toggle('enabled')->label($l('general.enabled'))->help($l('general.enabled_help'))->default(true);
                $c->number('rate_limit')->label($l('general.rate_limit'))->help($l('general.rate_limit_help'))
                    ->default((int) config('dk-api.rate_limit', 60))->rules('required|integer|min:1|max:10000');
                $c->keywords(['api', 'token', 'rate limit', 'sanctum', 'openapi']);
            });
    }
}
