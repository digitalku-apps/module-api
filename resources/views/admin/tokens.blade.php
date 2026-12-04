<x-dk::layouts.admin :title="__('api::api.menu')" :description="__('api::api.tokens.admin_intro')"
                     :breadcrumbs="[__('dk::menu.groups.system') => null, __('api::api.menu') => null]">
    <x-slot:actions>
        <x-dk::button variant="outline" icon="book-open" :href="route('dk.api.admin.docs')">{{ __('api::api.docs.title') }}</x-dk::button>
        @can('api.tokens.manage')
            <x-dk::button variant="outline" icon="settings" :href="route('dk.admin.settings', ['category' => 'api'])">{{ __('api::api.settings.label') }}</x-dk::button>
        @endcan
    </x-slot:actions>
    <livewire:dk-api-tokens-table />
</x-dk::layouts.admin>
