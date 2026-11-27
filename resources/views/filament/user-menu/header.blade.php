{{-- Top of the back-office user menu (PanelsRenderHook::USER_MENU_PROFILE_BEFORE): who is signed in, with their role.
     Styles in public/assets/admin/kova-admin.css (.kum-*). --}}
@php
    $user = auth()->user();
    $role = collect(\App\Enums\Role::cases())->first(fn (\App\Enums\Role $role) => $user?->hasRole($role->value));
    $initials = collect(preg_split('/\s+/', trim((string) $user?->name)))->filter()->take(2)->map(fn (string $part) => mb_strtoupper(mb_substr($part, 0, 1)))->implode('');
@endphp
@if ($user)
    <div class="kum-head">
        <span class="kum-head__avatar" aria-hidden="true">{{ $initials ?: '?' }}</span>
        <span class="kum-head__text">
            <span class="kum-head__name">{{ $user->name }}</span>
            @if ($role)
                <span class="kum-head__role">{{ $role->label() }}</span>
            @endif
            <span class="kum-head__mail">{{ $user->email }}</span>
        </span>
    </div>
    @can(\App\Enums\Permission::ManageOrders->value)
        {{-- New orders on this device (Web Push), turned on here: assets/admin/kova-alerts.js. --}}
        <div class="kum-push" data-kova-push data-state="off">
            <span class="kum-push__icon" aria-hidden="true"><x-filament::icon icon="heroicon-o-device-phone-mobile" /></span>
            <span class="kum-push__text">
                <span class="kum-push__title">Notifications sur cet appareil</span>
                <span class="kum-push__state" data-kova-push-text>Recevez chaque nouvelle commande sur cet appareil.</span>
            </span>
            <span class="kum-push__actions">
                <button type="button" class="kum-push__btn" data-kova-push-toggle>Activer</button>
                <button type="button" class="kum-push__link" data-kova-push-test hidden>Tester</button>
            </span>
        </div>
    @endcan
@endif
