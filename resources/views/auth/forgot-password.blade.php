@extends('layouts.app')

@section('title', 'Forgot Password')

@section('content')
<h2>Forgot Password</h2>
<p>Enter your email and choose a new password. It is changed right here on this page; no email is sent.</p>

<form method="POST" action="{{ route('password.email') }}">
    @csrf
    <p><label for="email">Email</label><br><input type="email" id="email" name="email" value="{{ old('email') }}" required autocomplete="email"></p>
    <p><label for="password">New password (at least 8 characters)</label><br><input type="password" id="password" name="password" required minlength="8" autocomplete="new-password"></p>
    <p><label for="password_confirmation">Confirm new password</label><br><input type="password" id="password_confirmation" name="password_confirmation" required minlength="8" autocomplete="new-password"></p>
    <button type="submit">Reset Password</button>
</form>
<p><a href="{{ route('login') }}">Back to login</a></p>
@endsection
