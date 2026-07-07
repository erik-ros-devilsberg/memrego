@extends('auth.layout')

@section('title', 'Reset password')

@section('content')
    <h1 class="auth-card__heading">Reset password</h1>
    <p class="auth-card__lead">Choose a new password for your account.</p>

    <form class="auth-form" method="POST" action="{{ url('/reset-password') }}">
        @csrf
        <input type="hidden" name="token" value="{{ $request->route('token') }}">
        <label class="field">
            <span class="field__label">Email</span>
            <input class="field__input" type="email" name="email" value="{{ old('email', $request->email) }}" required autofocus>
        </label>
        <label class="field">
            <span class="field__label">New password</span>
            <input class="field__input" type="password" name="password" required autocomplete="new-password">
        </label>
        <label class="field">
            <span class="field__label">Confirm new password</span>
            <input class="field__input" type="password" name="password_confirmation" required autocomplete="new-password">
        </label>
        <button class="btn btn--primary" type="submit">Reset password</button>
    </form>
@endsection
