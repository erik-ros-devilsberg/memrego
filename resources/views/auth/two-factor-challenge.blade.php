<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Two-factor challenge — Devilsberg Central Planning</title>
</head>
<body>
    <main>
        <h1>Two-factor challenge</h1>
        <p>Enter the 6-digit code from your authenticator, or use a recovery code.</p>

        @if ($errors->any())
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        @endif

        <form method="POST" action="{{ url('/two-factor-challenge') }}">
            @csrf
            <label>
                Authenticator code
                <input type="text" name="code" inputmode="numeric" autocomplete="one-time-code" autofocus>
            </label>
            <label>
                Recovery code
                <input type="text" name="recovery_code" autocomplete="one-time-code">
            </label>
            <button type="submit">Verify</button>
        </form>
    </main>
</body>
</html>
