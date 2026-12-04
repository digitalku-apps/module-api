<?php

declare(strict_types=1);

namespace Digitalku\Modules\Api\Http\Controllers;

use Digitalku\Core\Auth\Users;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Read-only users endpoint (core.users.view). */
class UsersController
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'active' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $users = Users::model()::query()
            ->when($data['q'] ?? null, fn (Builder $q, string $term) => $q->where(fn (Builder $w) => $w
                ->whereLike('name', "%{$term}%")->orWhereLike('username', "%{$term}%")->orWhereLike('email', "%{$term}%")))
            ->when(isset($data['active']), fn (Builder $q) => $q->where('is_active', (bool) $data['active']))
            ->orderBy('id')
            ->paginate((int) ($data['per_page'] ?? 25))
            ->withQueryString();

        return response()->json([
            'data' => $users->getCollection()->map(fn (Model $u) => $this->present($u))->all(),
            'meta' => ['current_page' => $users->currentPage(), 'last_page' => $users->lastPage(), 'per_page' => $users->perPage(), 'total' => $users->total()],
            'links' => ['next' => $users->nextPageUrl(), 'prev' => $users->previousPageUrl()],
        ]);
    }

    public function show(string $user): JsonResponse
    {
        $model = Users::model()::query()->whereKey($user)->first();
        abort_if($model === null, 404);

        return response()->json(['data' => $this->present($model)]);
    }

    /** @return array<string, mixed> */
    private function present(Model $user): array
    {
        return [
            'id' => $user->getKey(),
            'name' => $user->getAttribute('name'),
            'username' => $user->getAttribute('username'),
            'email' => $user->getAttribute('email'),
            'is_active' => (bool) ($user->getAttribute('is_active') ?? true),
            'roles' => method_exists($user, 'getRoleNames') ? $user->getRoleNames()->values()->all() : [],
            'created_at' => $user->getAttribute('created_at')?->toIso8601String(),
        ];
    }
}
