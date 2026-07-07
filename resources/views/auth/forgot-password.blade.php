@extends('auth.layout')

@section('title', 'Forgot password')

@section('content')
    <h1 class="auth-card__heading">Forgot password</h1>

    @if (session('status'))
        <p class="auth-card__lead">{{ session('status') }}</p>
    @else
        <p class="auth-card__lead">Enter your email. If an account exists, we'll send a link to reset your password.</p>
    @endif

    <form class="auth-form" method="POST" action="{{ url('/forgot-password') }}">
        @csrf
        <label class="field">
            <span class="field__label">Email</span>
            <input class="field__input" type="email" name="email" value="{{ old('email') }}" required autofocus>
        </label>
        <button class="btn btn--primary" type="submit">Email reset link</button>
    </form>

    <p class="auth-card__lead"><a href="{{ url('/login') }}">Back to sign in</a></p>
@endsection
