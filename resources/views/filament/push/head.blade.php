{{-- The back-office as an app on phones (needed on iPhone for the notifications: added to the home screen). --}}
<link rel="manifest" href="{{ route('admin.alerts.manifest', absolute: false) }}">
<meta name="theme-color" content="#021732">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="KOVA Admin">
<link rel="apple-touch-icon" href="{{ asset('assets/images/courier/icon-192.png') }}">
