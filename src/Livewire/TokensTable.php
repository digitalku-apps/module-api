<?php

declare(strict_types=1);

namespace Digitalku\Modules\Api\Livewire;

use Digitalku\Core\UI\Table\Action;
use Digitalku\Core\UI\Table\Column;
use Digitalku\Core\UI\Table\DataTable;
use Digitalku\Core\UI\Table\Filter;
use Digitalku\Modules\Api\ApiToken;
use Digitalku\Modules\Api\Tokens;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Admin → API tokens: every user's tokens, revocable. */
class TokensTable extends DataTable
{
    public function mount(): void
    {
        abort_unless(auth()->user()?->can('api.tokens.manage') ?? false, 403);
        parent::mount();
    }

    protected function query(): Builder
    {
        return ApiToken::query()->with('tokenable');
    }

    protected function tableKey(): string
    {
        return 'api.tokens';
    }

    protected function defaultOrder(Builder $query): void
    {
        $query->orderByDesc('id');
    }

    protected function columns(): array
    {
        $t = fn (string $k) => __('api::api.tokens.'.$k);
        $status = fn (string $s) => $t('statuses.'.$s);

        return [
            Column::make('name')->label($t('name'))->searchable()->sortable(),
            Column::make('tokenable_id')->label($t('owner'))
                ->format(fn ($v, Model $r) => $r instanceof ApiToken ? (string) ($r->tokenable?->getAttribute('name') ?? '#'.$v) : ''),
            Column::make('abilities')->label($t('permissions'))->priority(2)
                ->format(fn ($v, Model $r) => $r instanceof ApiToken ? trans_choice('api::api.tokens.permission_count', count($r->permissions()), ['count' => count($r->permissions())]) : ''),
            Column::make('revoked_at')->label($t('status'))
                ->badge([$status('active') => 'success', $status('expired') => 'warning', $status('revoked') => 'danger'])
                ->format(fn ($v, Model $r) => $r instanceof ApiToken ? [$status($r->status())] : []),
            Column::make('last_used_at')->label($t('last_used'))->dateTime()->sortable()->priority(2),
            Column::make('last_used_ip')->label($t('last_ip'))->priority(3)->hidden(),
            Column::make('expires_at')->label($t('expires'))->dateTime()->sortable()->priority(3),
            Column::make('created_at')->label($t('created'))->dateTime()->sortable()->priority(3)->hidden(),
        ];
    }

    protected function filters(): array
    {
        $t = fn (string $k) => __('api::api.tokens.'.$k);

        return [
            Filter::select('status')->label($t('status'))
                ->options(['active' => $t('statuses.active'), 'expired' => $t('statuses.expired'), 'revoked' => $t('statuses.revoked')])
                ->query(fn (Builder $q, string $v) => match ($v) {
                    'active' => $q->whereNull('revoked_at')->where(fn (Builder $w) => $w->whereNull('expires_at')->orWhere('expires_at', '>', now())),
                    'expired' => $q->whereNull('revoked_at')->where('expires_at', '<=', now()),
                    'revoked' => $q->whereNotNull('revoked_at'),
                    default => $q,
                }),
        ];
    }

    protected function actions(): array
    {
        return [
            Action::make('revoke')->label(__('api::api.tokens.revoke'))->icon('ban')->danger()
                ->confirm(__('api::api.tokens.revoke_confirm'))->can('api.tokens.manage')
                ->visible(fn (Model $r) => $r instanceof ApiToken && ! $r->isRevoked())
                ->handle(function (Model $r) {
                    if ($r instanceof ApiToken) {
                        app(Tokens::class)->revoke($r);
                        $this->dispatch('dk-toast', message: __('api::api.tokens.revoked'), type: 'success');
                    }
                }),
        ];
    }
}
