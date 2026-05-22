@php
    $boot = [
        'user' => [
            'id' => auth()->user()->id,
            'name' => auth()->user()->name,
            'email' => auth()->user()->email,
            'is_admin' => (bool) auth()->user()->is_admin,
        ],
    ];
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Devilsberg Central Planning</title>
    @vite(['resources/css/app.css', 'resources/dashboard/app.js'])
</head>
<body>
    <div id="app" data-testid="dashboard-mount" data-user-name="{{ auth()->user()->name }}"></div>

    {{-- Hidden logout form posted by the SPA's logout button. --}}
    <form id="dashboard-logout-form" method="POST" action="{{ url('/logout') }}" style="display:none">
        @csrf
    </form>

    <script>
        window.__DASHBOARD_BOOT__ = {!! json_encode($boot) !!};
    </script>
</body>
</html>
