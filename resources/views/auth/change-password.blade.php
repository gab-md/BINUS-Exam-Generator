@extends('layouts.app')

@section('title', 'Change Password')

@section('content')
<h2>Change Password</h2>

{{-- First login reminder popup --}}
@if(auth()->user()->must_change_password)
    <dialog open>
        <p><strong>Reminder:</strong> this is your first login. Please change your password before continuing.</p>
        <form method="dialog"><button>OK</button></form>
    </dialog>
    <p role="alert"><strong>You must change your password before you can use the app.</strong></p>
@endif

<form method="POST" action="{{ route('password.change.update') }}">
    @csrf
    <p><label for="current_password">Current password</label><br><input type="password" id="current_password" name="current_password" required autocomplete="current-password"></p>
    <p><label for="password">New password (at least 8 characters)</label><br><input type="password" id="password" name="password" required minlength="8" autocomplete="new-password"></p>
    <p><label for="password_confirmation">Confirm new password</label><br><input type="password" id="password_confirmation" name="password_confirmation" required minlength="8" autocomplete="new-password"></p>
    <button type="submit">Change Password</button>
</form>
@endsection
