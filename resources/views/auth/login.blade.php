@extends('layouts.app')

@section('title', 'Login')
@section('fullpage_guest', '1')

@push('styles')
<style>
    .bm-login-bg {
        min-height: 100vh;
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 24px 16px;
        background:
            radial-gradient(circle at 18% 25%, rgba(125, 211, 252, 0.75), transparent 45%),
            radial-gradient(circle at 82% 30%, rgba(180, 120, 80, 0.45), transparent 50%),
            radial-gradient(circle at 50% 80%, rgba(56, 189, 248, 0.55), transparent 55%),
            linear-gradient(135deg, #6bb6d6 0%, #4b6574 45%, #7c6f64 75%, #9bd3ea 100%);
    }
    .bm-login-card {
        width: 100%;
        max-width: 360px;
        background: #ffffff;
        box-shadow: 0 10px 28px rgba(0, 0, 0, 0.25);
        border-radius: 2px;
        overflow: hidden;
        position: relative;
    }
    .bm-login-body {
        padding: 28px 26px 22px 26px;
    }
    .bm-login-title {
        text-align: center;
        color: #0088cc;
        font-size: 1.35em;
        font-weight: 700;
        line-height: 1.35;
        margin: 0 0 18px 0;
    }
    .bm-login-field {
        display: flex;
        align-items: center;
        border: 1px solid #cbd5e0;
        border-radius: 3px;
        background: #ffffff;
        margin-bottom: 12px;
        overflow: hidden;
    }
    .bm-login-field:focus-within {
        border-color: #0088cc;
        box-shadow: 0 0 0 2px rgba(0, 136, 204, 0.15);
    }
    .bm-login-field-icon {
        width: 36px;
        height: 36px;
        display: flex;
        align-items: center;
        justify-content: center;
        color: #94a3b8;
        background: #f8fafc;
        border-right: 1px solid #e2e8f0;
        flex-shrink: 0;
    }
    .bm-login-field input {
        border: none !important;
        box-shadow: none !important;
        width: 100%;
        padding: 8px 10px;
        font-size: 0.94em;
        background: transparent;
    }
    .bm-login-submit {
        width: 100%;
        margin-top: 4px;
        padding: 10px 14px;
        background: #0099db !important;
        border: 1px solid #0088c4 !important;
        color: #ffffff !important;
        font-size: 0.92em;
        font-weight: 700;
        letter-spacing: 0.04em;
        border-radius: 4px;
        cursor: pointer;
    }
    .bm-login-submit:hover {
        background: #0085bf !important;
    }
    .bm-login-footer-link {
        display: block;
        text-align: center;
        padding: 11px 16px;
        background: #f2f2f2;
        border-top: 1px solid #e5e7eb;
        color: #6b7280;
        font-size: 0.78em;
        font-weight: 600;
        letter-spacing: 0.03em;
        text-transform: uppercase;
    }
    .bm-login-footer-link:hover {
        background: #e5e7eb;
        color: #374151;
        text-decoration: none;
    }
</style>
@endpush

@section('content')
<div class="bm-login-bg">
    <div class="bm-login-card">
        <div class="bm-login-body">
            @php
                $activeRole = old('login_as', $role ?? 'lecturer');
                $roleTitles = [
                    'lecturer' => 'Login Lecturer',
                    'scc' => 'Login SCC',
                    'deputy' => 'Login Deputy',
                ];
                $activeTitle = $roleTitles[$activeRole] ?? 'Login Lecturer';
            @endphp
            <p class="bm-login-title">
                {{ $activeTitle }}<br>
                Exam Generator
            </p>

            @if(session('status'))
                <div class="bm-alert-success" role="status" style="font-size: 0.88em; text-align: center;">{{ session('status') }}</div>
            @endif
            @if(session('error'))
                <div class="bm-alert-error" role="alert" style="font-size: 0.88em;">{{ session('error') }}</div>
            @endif
            @if($errors->any())
                <div class="bm-alert-error" role="alert" style="font-size: 0.88em;">
                    @foreach($errors->all() as $error)
                        <div>{{ $error }}</div>
                    @endforeach
                </div>
            @endif

            <form method="POST" action="{{ route('login.submit') }}">
                @csrf
                <input type="hidden" name="login_as" value="{{ $activeRole }}">
                <div class="bm-login-field">
                    <span class="bm-login-field-icon" aria-hidden="true">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                    </span>
                    <input type="email" id="email" name="email" value="{{ old('email') }}" placeholder="Email address" required autocomplete="email" aria-label="Email">
                </div>

                <div class="bm-login-field">
                    <span class="bm-login-field-icon" aria-hidden="true">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                    </span>
                    <input type="password" id="password" name="password" placeholder="Password" required autocomplete="current-password" aria-label="Password">
                </div>

                <button type="submit" class="bm-login-submit">LOG IN</button>
            </form>
        </div>

        <a href="{{ route('password.request', $activeRole !== 'lecturer' ? ['as' => $activeRole] : []) }}" class="bm-login-footer-link">FORGOT YOUR PASSWORD?</a>
        @if($activeRole !== 'scc')
            <a href="{{ route('login', ['as' => 'scc']) }}" class="bm-login-footer-link">LOGIN AS SCC</a>
        @endif
        @if($activeRole !== 'deputy')
            <a href="{{ route('login', ['as' => 'deputy']) }}" class="bm-login-footer-link">LOGIN AS DEPUTY</a>
        @endif
        @if($activeRole !== 'lecturer')
            <a href="{{ route('login', ['as' => 'lecturer']) }}" class="bm-login-footer-link">LOGIN AS LECTURER</a>
        @endif
    </div>
</div>
@endsection
