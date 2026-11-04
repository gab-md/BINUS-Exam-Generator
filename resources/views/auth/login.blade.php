@extends('layouts.app')

@section('title', 'Login')

@section('content')
<h2>Login</h2>

{{-- A lecturer that is not a PIC gets this popup --}}
@if(session('non_pic_popup'))
    <dialog open>
        <p>{{ session('non_pic_popup') }}</p>
        <form method="dialog"><button>OK</button></form>
    </dialog>
@endif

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
