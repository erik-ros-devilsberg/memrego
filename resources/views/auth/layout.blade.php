<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') — Devilsberg Central Planning</title>
    @vite(['resources/css/app.css'])
</head>
<body>
    <main class="auth-layout">
        <div class="auth-card">
            <img
                class="auth-card__logo"
                src="/logo/memrego-logo-756x756.webp"
                alt="Memrego"
            >
            @if ($errors->any())
                <ul class="auth-card__errors">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            @endif

            @yield('content')
        </div>
    </main>
</body>
</html>
