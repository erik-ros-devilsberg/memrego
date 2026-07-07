@extends('auth.layout')

@section('title', 'Sign in')

@section('content')
    <h1 class="auth-card__heading">Sign in</h1>

    <form class="auth-form" method="POST" action="{{ url('/login') }}">
        @csrf
        <label class="field">
            <span class="field__label">Email</span>
            <input class="field__input" type="email" name="email" value="{{ old('email') }}" required autofocus>
        </label>
        <label class="field">
            <span class="field__label">Password</span>
            <input class="field__input" type="password" name="password" required>
        </label>
        <button class="btn btn--primary" type="submit">Sign in</button>
    </form>

    <p class="auth-card__lead"><a href="{{ url('/forgot-password') }}">Forgot password?</a></p>
@endsection
