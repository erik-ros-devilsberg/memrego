@extends('auth.layout')

@section('title', 'Enable two-factor')

@section('content')
    <h1 class="auth-card__heading">Set up two-factor authentication</h1>
    <p class="auth-card__lead">Scan the QR code or enter the secret in your authenticator app, then enter the 6-digit code to confirm.</p>

    <section aria-label="QR code" class="field">
        <span class="field__label">otpauth URL</span>
        <code class="auth-card__secret">{{ $otpauthUrl }}</code>
        <span class="field__label">Secret</span>
        <code class="auth-card__secret">{{ $secret }}</code>
    </section>

    <section aria-label="Recovery codes">
        <h2 class="auth-card__heading" style="font-size:1rem">Recovery codes</h2>
        <p class="auth-card__lead">Store these somewhere safe. Each code works once.</p>
        <ul class="auth-card__codes">
            @foreach ($recoveryCodes as $code)
                <li>{{ $code }}</li>
            @endforeach
        </ul>
    </section>

    <form class="auth-form" method="POST" action="{{ route('two-factor.setup.confirm') }}">
        @csrf
        <label class="field">
            <span class="field__label">Authenticator code</span>
            <input class="field__input" type="text" name="code" required autofocus inputmode="numeric" autocomplete="one-time-code">
        </label>
        <button class="btn btn--primary" type="submit">Confirm</button>
    </form>
@endsection
