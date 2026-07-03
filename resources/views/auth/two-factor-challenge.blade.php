@extends('auth.layout')

@section('title', 'Two-factor challenge')

@section('content')
    <h1 class="auth-card__heading">Two-factor challenge</h1>
    <p class="auth-card__lead">Enter the 6-digit code from your authenticator, or use a recovery code.</p>

    <form class="auth-form" method="POST" action="{{ url('/two-factor-challenge') }}">
        @csrf
        <label class="field">
            <span class="field__label">Authenticator code</span>
            <input class="field__input" type="text" name="code" inputmode="numeric" autocomplete="one-time-code" autofocus>
        </label>
        <label class="field">
            <span class="field__label">Recovery code</span>
            <input class="field__input" type="text" name="recovery_code" autocomplete="one-time-code">
        </label>
        <button class="btn btn--primary" type="submit">Verify</button>
    </form>
@endsection
