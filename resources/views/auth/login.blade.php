@extends('layouts.app')

@section('title', 'Login')

@section('content')
<h2>Login</h2>

@if(session('status'))
    <p role="status"><strong>{{ session('status') }}</strong></p>
@endif

<form method="POST" action="{{ route('login.submit') }}">
    @csrf
    <p><label for="email">Email</label><br><input type="email" id="email" name="email" value="{{ old('email') }}" required autocomplete="email"></p>
    <p><label for="password">Password</label><br><input type="password" id="password" name="password" required autocomplete="current-password"></p>
    <button type="submit">Log in</button>
</form>
<p><a href="{{ route('password.request') }}">Forgot password?</a></p>
@endsection
