<?php

declare(strict_types=1);

namespace Digitalku\Modules\Api\Livewire;

use Digitalku\Core\Access\PermissionRegistry;
use Digitalku\Modules\Api\ApiToken;
use Digitalku\Modules\Api\Tokens;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Lang;
use Livewire\Component;

/** Profile → API tokens: the user's own tokens. */
class TokenManager extends Component
{
    public string $name = '';

    /** @var list<string> */
    public array $permissions = [];

    public int $expiry = 90;

    /** Shown once, right after creating. */
    public ?string $plainToken = null;

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('api.tokens.create') ?? false, 403);
        $this->expiry = (int) config('dk-api.default_expiry', 90);
    }

    public function create(Tokens $tokens): void
    {
        abort_unless(auth()->user()?->can('api.tokens.create') ?? false, 403);

        $this->validate([
            'name' => ['required', 'string', 'max:100'],
            'permissions' => ['required', 'array', 'min:1'],
            'permissions.*' => ['string'],
            'expiry' => ['required', 'integer'],
        ], attributes: [
            'name' => __('api::api.tokens.name'),
            'permissions' => __('api::api.tokens.permissions'),
            'expiry' => __('api::api.tokens.expiry'),
        ]);

        $result = $tokens->create($this->user(), $this->name, $this->permissions, $this->expiry);

        $this->plainToken = $result['plain'];
        $this->reset('name', 'permissions');
        $this->dispatch('dk-drawer-close', name: 'api-token-create');
        $this->dispatch('dk-toast', message: __('api::api.tokens.created'), type: 'success');
    }

    public function revoke(Tokens $tokens, int $id): void
    {
        $token = $tokens->forUser($this->user())->whereKey($id)->first();
        abort_unless($token instanceof ApiToken, 404);

        $tokens->revoke($token);
        $this->dispatch('dk-toast', message: __('api::api.tokens.revoked'), type: 'success');
    }

    public function dismissToken(): void
    {
        $this->plainToken = null;
    }

    public function render(Tokens $tokens): View
    {
        $grantable = $tokens->grantable($this->user());

        $groups = [];
        foreach (app(PermissionRegistry::class)->groups() as $group) {
            foreach ($group->resources() as $resource => $definition) {
                foreach ($definition['actions'] as $action) {
                    $name = "{$group->key}.{$resource}.{$action}";
                    if (in_array($name, $grantable, true)) {
                        $groups[$group->key]['label'] = $group->label->resolve();
                        $groups[$group->key]['items'][] = ['name' => $name, 'label' => ($definition['label']?->resolve() ?? $resource).' · '.$this->actionLabel($action)];
                    }
                }
            }
        }

        return view('api::livewire.token-manager', [
            'tokens' => $tokens->forUser($this->user())->whereNull('revoked_at')->latest('id')->get(),
            'groups' => $groups,
            'expiryOptions' => array_map('intval', (array) config('dk-api.expiry_options')),
        ]);
    }

    private function actionLabel(string $action): string
    {
        return Lang::has('dk::roles.actions_list.'.$action) ? __('dk::roles.actions_list.'.$action) : str_replace('_', ' ', $action);
    }

    private function user(): Model
    {
        $user = auth()->user();
        abort_unless($user instanceof Model, 403);

        return $user;
    }
}
