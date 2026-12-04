@php
    $t = fn (string $key, array $r = []) => __('api::api.docs.'.$key, $r);
    $docs = app(\Digitalku\Modules\Api\Docs\ApiDocs::class);
    $base = rtrim(url('/'), '/');
    $methodColors = ['get' => 'info', 'post' => 'success', 'put' => 'warning', 'patch' => 'warning', 'delete' => 'danger'];
    $grouped = collect($operations)->groupBy('tag');
@endphp
<x-dk::layouts.admin :title="$t('title')" :description="$t('subtitle')"
                     :breadcrumbs="[__('dk::menu.groups.system') => null, $t('title') => null]">
    <x-slot:actions>
        <x-dk::button variant="outline" icon="file-json" :href="route('dk.api.admin.docs.json')" target="_blank">openapi.json</x-dk::button>
        @can('api.tokens.create')
            <x-dk::button icon="key-round" :href="route('dk.admin.profile').'#api-tokens'">{{ __('api::api.tokens.title') }}</x-dk::button>
        @endcan
    </x-slot:actions>

    <div class="space-y-6">
        @unless (\Digitalku\Modules\Api\Tokens::enabled())
            <x-dk::alert variant="warning">{{ __('api::api.errors.disabled') }}</x-dk::alert>
        @endunless

        <x-dk::card :title="$t('start_title')">
            <div class="space-y-3 text-sm text-gray-700 dark:text-gray-300">
                <p>{{ $t('intro', ['limit' => \Digitalku\Modules\Api\Tokens::rateLimit()]) }}</p>
                <pre dir="ltr" class="overflow-x-auto rounded-md bg-gray-950 p-3 font-mono text-xs text-gray-100">curl -H "Authorization: Bearer {{ $t('your_token') }}" \
     -H "Accept: application/json" \
     {{ $base }}/api/v1/me</pre>
                <ul class="list-disc space-y-1 ps-5 text-gray-600 dark:text-gray-400">
                    <li>{{ $t('rule_permissions') }}</li>
                    <li>{{ $t('rule_limit', ['limit' => \Digitalku\Modules\Api\Tokens::rateLimit()]) }}</li>
                    <li>{{ $t('rule_audit') }}</li>
                    <li>{{ $t('rule_errors') }}</li>
                </ul>
            </div>
        </x-dk::card>

        @forelse ($grouped as $tag => $ops)
            <x-dk::card :title="$docs->tagLabel($tag)" :padding="false">
                <ul class="divide-y divide-gray-100 dark:divide-gray-800">
                    @foreach ($ops as $op)
                        <li x-data="{ open: false }" class="px-5 py-3">
                            <button type="button" class="flex w-full items-center gap-3 text-start" @click="open = ! open" :aria-expanded="open">
                                <x-dk::badge :variant="$methodColors[$op['method']] ?? 'gray'" class="w-16 justify-center font-mono uppercase">{{ $op['method'] }}</x-dk::badge>
                                <code dir="ltr" class="min-w-0 truncate font-mono text-sm text-gray-900 dark:text-gray-100">{{ $op['path'] }}</code>
                                <span class="ms-auto hidden truncate text-sm text-gray-500 sm:block">{{ $op['summary'] }}</span>
                                <x-dk::icon name="chevron-down" class="size-4 shrink-0 text-gray-400 transition" ::class="open && 'rotate-180'" />
                            </button>
                            <div x-show="open" x-collapse x-cloak class="mt-3 space-y-3 text-sm">
                                <p class="text-gray-700 dark:text-gray-300">{{ $op['summary'] }}</p>
                                @if ($op['description'])<p class="text-gray-600 dark:text-gray-400">{{ $op['description'] }}</p>@endif
                                <p class="text-gray-600 dark:text-gray-400">
                                    {{ $t('permission') }}:
                                    @if ($op['permission'])<code class="font-mono text-xs">{{ $op['permission'] }}</code>@else {{ $t('permission_none') }} @endif
                                </p>
                                @if ($op['parameters'] !== [])
                                    <div>
                                        <p class="dk-label">{{ $t('parameters') }}</p>
                                        <ul class="space-y-1">
                                            @foreach ($op['parameters'] as $param)
                                                <li><code class="font-mono text-xs">{{ $param['name'] }}</code> <span class="text-xs text-gray-400">({{ $param['in'] }})</span> {{ $param['description'] ?? '' }}</li>
                                            @endforeach
                                        </ul>
                                    </div>
                                @endif
                                @if ($op['body'] !== [])
                                    <div>
                                        <p class="dk-label">{{ $t('body') }}</p>
                                        <ul class="space-y-1">
                                            @foreach ($op['body'] as $field => $rules)
                                                <li><code class="font-mono text-xs">{{ $field }}</code> <span class="font-mono text-xs text-gray-500">{{ $rules }}</span></li>
                                            @endforeach
                                        </ul>
                                    </div>
                                @endif
                                <pre dir="ltr" class="overflow-x-auto rounded-md bg-gray-950 p-3 font-mono text-xs text-gray-100">curl -X {{ strtoupper($op['method']) }} -H "Authorization: Bearer {{ $t('your_token') }}" -H "Accept: application/json"{{ $op['body'] !== [] ? ' -H "Content-Type: application/json" -d \'{…}\'' : '' }} \
     {{ $base.$op['path'] }}</pre>
                                @if ($op['example'] !== null)
                                    <div>
                                        <p class="dk-label">{{ $t('example') }}</p>
                                        <pre dir="ltr" class="overflow-x-auto rounded-md bg-gray-50 p-3 font-mono text-xs text-gray-800 dark:bg-gray-900 dark:text-gray-200">{{ json_encode($op['example'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}</pre>
                                    </div>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            </x-dk::card>
        @empty
            <x-dk::empty-state icon="plug" :title="$t('empty')" />
        @endforelse
    </div>
</x-dk::layouts.admin>
