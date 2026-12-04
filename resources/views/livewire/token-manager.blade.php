@php $t = fn (string $key, array $r = []) => __('api::api.tokens.'.$key, $r); @endphp
<div id="api-tokens" class="scroll-mt-20">
    <x-dk::card :title="$t('title')" :description="$t('intro')">
        <x-slot:actions>
            <x-dk::button variant="ghost" size="sm" icon="book-open" :href="route('dk.api.admin.docs')">{{ __('api::api.docs.title') }}</x-dk::button>
            <x-dk::button size="sm" icon="plus" @click="dk.drawer.open('api-token-create')">{{ $t('create') }}</x-dk::button>
        </x-slot:actions>

        @if ($plainToken)
            <x-dk::alert variant="warning" :title="$t('copy_now_title')" class="mb-4" data-api-plain-token>
                <p>{{ $t('copy_now') }}</p>
                <div class="mt-3 flex flex-col gap-2 sm:flex-row" x-data="{ text: @js($plainToken), copied: @js(__('dk::ui.copied')) }">
                    <input type="text" readonly value="{{ $plainToken }}" dir="ltr" class="dk-input font-mono text-xs" @focus="$el.select()">
                    <x-dk::button variant="outline" size="sm" icon="copy" @click="navigator.clipboard.writeText(text); dk.toast(copied, 'success')">{{ $t('copy') }}</x-dk::button>
                    <x-dk::button variant="ghost" size="sm" wire:click="dismissToken">{{ $t('done') }}</x-dk::button>
                </div>
            </x-dk::alert>
        @endif

        @if ($tokens->isEmpty())
            <x-dk::empty-state icon="key-round" :title="$t('empty')" :description="$t('empty_help')" />
        @else
            <ul class="divide-y divide-gray-100 dark:divide-gray-800">
                @foreach ($tokens as $token)
                    <li class="flex flex-col gap-2 py-3 sm:flex-row sm:items-center sm:justify-between" wire:key="token-{{ $token->id }}">
                        <div class="min-w-0">
                            <p class="flex items-center gap-2 font-medium text-gray-900 dark:text-gray-100">
                                {{ $token->name }}
                                <x-dk::badge :variant="$token->isExpired() ? 'warning' : 'success'">{{ $t('statuses.'.$token->status()) }}</x-dk::badge>
                            </p>
                            <p class="mt-0.5 text-xs text-gray-500">
                                {{ trans_choice('api::api.tokens.permission_count', count($token->permissions()), ['count' => count($token->permissions())]) }}
                                · {{ $token->last_used_at ? $t('used_at', ['time' => $token->last_used_at->diffForHumans()]) : $t('never_used') }}
                                · {{ $token->expires_at ? $t('expires_at', ['date' => $token->expires_at->translatedFormat('j M Y')]) : $t('never_expires') }}
                            </p>
                        </div>
                        <x-dk::button variant="outline" size="sm" icon="ban" class="text-danger-600"
                                      @click="dk.confirm({ message: {{ Js::from($t('revoke_confirm')) }}, danger: true }).then(ok => ok && $wire.revoke({{ $token->id }}))">{{ $t('revoke') }}</x-dk::button>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-dk::card>

    <x-dk::drawer name="api-token-create" :title="$t('create')" :description="$t('create_help')">
        <form id="dk-api-token-form" wire:submit="create" class="space-y-5">
            <x-dk::field :label="$t('name')" for="dk-api-token-name" :help="$t('name_help')" :error="$errors->first('name')" required>
                <input id="dk-api-token-name" type="text" wire:model="name" class="dk-input" maxlength="100" autocomplete="off">
            </x-dk::field>

            <x-dk::field :label="$t('expiry')" for="dk-api-token-expiry" :error="$errors->first('expiry')" required>
                <select id="dk-api-token-expiry" wire:model="expiry" class="dk-input pe-9">
                    @foreach ($expiryOptions as $days)
                        <option value="{{ $days }}">{{ $days === 0 ? $t('never_expires') : trans_choice('api::api.tokens.days', $days, ['count' => $days]) }}</option>
                    @endforeach
                </select>
            </x-dk::field>

            <div x-data="{ all: @js(collect($groups)->pluck('items')->flatten(1)->pluck('name')->all()) }">
                <div class="flex items-center justify-between">
                    <span class="dk-label">{{ $t('permissions') }} <span class="text-danger-500">*</span></span>
                    <span class="flex gap-3 text-xs">
                        <button type="button" class="text-primary-600 hover:underline" @click="$wire.set('permissions', all)">{{ $t('select_all') }}</button>
                        <button type="button" class="text-gray-500 hover:underline" @click="$wire.set('permissions', [])">{{ $t('select_none') }}</button>
                    </span>
                </div>
                <p class="mt-1 text-xs text-gray-500">{{ $t('permissions_help') }}</p>
                @error('permissions')<p class="mt-1.5 text-xs text-danger-600 dark:text-danger-400">{{ $message }}</p>@enderror

                <div class="mt-3 space-y-4">
                    @forelse ($groups as $key => $group)
                        <fieldset class="rounded-lg border border-gray-200 p-3 dark:border-gray-800">
                            <legend class="px-1 text-xs font-semibold uppercase tracking-wide text-gray-500">{{ $group['label'] }}</legend>
                            <div class="space-y-1.5">
                                @foreach ($group['items'] as $item)
                                    <x-dk::checkbox :id="'dk-api-perm-'.str_replace('.', '-', $item['name'])" wire:model="permissions" value="{{ $item['name'] }}" :label="$item['label']" title="{{ $item['name'] }}" />
                                @endforeach
                            </div>
                        </fieldset>
                    @empty
                        <x-dk::empty-state icon="shield-off" :title="$t('no_permissions')" />
                    @endforelse
                </div>
            </div>
        </form>
        <x-slot:footer>
            <x-dk::button type="submit" form="dk-api-token-form" icon="key-round" wire:loading.attr="disabled" wire:target="create">{{ $t('create') }}</x-dk::button>
        </x-slot:footer>
    </x-dk::drawer>
</div>
