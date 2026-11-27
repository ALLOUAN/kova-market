{{-- "Corbeille" (App\Filament\Pages\Trash): one tab per type of element, then the elements of that type.
     Styles in public/assets/admin/kova-admin.css (.ktr-*). --}}
<x-filament-panels::page>
    <div class="ktr-intro">
        <x-filament::icon icon="heroicon-o-information-circle" class="ktr-intro__icon" />
        <p>Les éléments supprimés restent ici <strong>{{ $days }} jours</strong> : restaurez-les tels qu’ils étaient, ou supprimez-les définitivement. Passé ce délai, ils sont supprimés automatiquement. Les commandes et les comptes de l’équipe sont toujours conservés.</p>
    </div>

    <x-filament::tabs class="ktr-tabs">
        @foreach ($types as $key => $type)
            <x-filament::tabs.item :active="$this->type === $key" wire:click="showType('{{ $key }}')" :badge="$type['count'] ?: null" :badge-color="$type['count'] ? 'danger' : 'gray'">
                {{ $type['label'] }}
            </x-filament::tabs.item>
        @endforeach
    </x-filament::tabs>

    {{ $this->table }}
</x-filament-panels::page>
