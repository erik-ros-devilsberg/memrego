<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Enable two-factor — Devilsberg Central Planning</title>
</head>
<body>
    <main>
        <h1>Set up two-factor authentication</h1>
        <p>Scan the QR code or enter the secret in your authenticator app, then enter the 6-digit code to confirm.</p>

        <section aria-label="QR code">
            <p>otpauth URL: <code>{{ $otpauthUrl }}</code></p>
            <p>Secret: <code>{{ $secret }}</code></p>
        </section>

        <section aria-label="Recovery codes">
            <h2>Recovery codes</h2>
            <p>Store these somewhere safe. Each code works once.</p>
            <ul>
                @foreach ($recoveryCodes as $code)
                    <li><code>{{ $code }}</code></li>
                @endforeach
            </ul>
        </section>

        @if ($errors->any())
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        @endif

        <form method="POST" action="{{ route('two-factor.setup.confirm') }}">
            @csrf
            <label>
                Authenticator code
                <input type="text" name="code" required autofocus inputmode="numeric" autocomplete="one-time-code">
            </label>
            <button type="submit">Confirm</button>
        </form>
    </main>
</body>
</html>
