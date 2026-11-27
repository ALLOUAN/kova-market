{{-- New-order alerts of the back-office (assets/admin/kova-alerts.js): what this member may hear of, and where. --}}
@php
    $user = auth()->user();
    $canView = (bool) $user?->can(\App\Enums\Permission::ViewOrders->value);
    $canPush = (bool) $user?->can(\App\Enums\Permission::ManageOrders->value);
    $alerts = [
        'ordersUrl' => $canView ? route('admin.alerts.orders') : null,
        'latestOrder' => $canView ? (int) \App\Models\Order::query()->max('id') : 0,
        'canPush' => $canPush,
        'vapidKey' => $canPush ? app(\App\Services\Push\WebPush::class)->publicKey() : null,
        'serviceWorker' => route('admin.alerts.service-worker', absolute: false),
        'subscribeUrl' => route('admin.alerts.subscribe'),
        'testUrl' => route('admin.alerts.test'),
        'csrf' => csrf_token(),
    ];
@endphp
@if ($user && ($canView || $canPush))
    <script>window.kovaAlerts = @json($alerts);</script>
    <script src="{{ asset('assets/admin/kova-alerts.js') }}?v={{ @filemtime(public_path('assets/admin/kova-alerts.js')) }}" defer></script>
@endif
