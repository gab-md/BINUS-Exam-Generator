<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title') - Exam Generator</title>
    <style>
        *, *::before, *::after { box-sizing: border-box; }
        html, body {
            margin: 0;
            padding: 0;
            font-family: 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif;
            font-size: 14px;
            line-height: 1.5;
            color: #2d3748;
            background: #f5f7f9;
        }
        a { color: #0083c9; text-decoration: none; }
        a:hover { text-decoration: underline; }

        /* Shell */
        .bm-shell {
            display: flex;
            min-height: 100vh;
        }
        .bm-sidebar {
            width: 235px;
            flex-shrink: 0;
            background: #0083c9;
            color: #ffffff;
            display: flex;
            flex-direction: column;
            padding: 16px 0;
        }
        .bm-role-card {
            background: #004f7a;
            border-radius: 8px;
            padding: 14px;
            margin: 0 14px 18px 14px;
        }
        .bm-role-top {
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: 0.82em;
            color: #d7ebf7;
            margin-bottom: 10px;
        }
        .bm-role-badge {
            background: #f39200;
            color: #fff;
            font-weight: 700;
            font-size: 0.8em;
            padding: 2px 8px;
            border-radius: 4px;
            text-transform: uppercase;
            letter-spacing: 0.03em;
        }
        .bm-role-name {
            font-weight: 700;
            font-size: 1.05em;
            color: #ffffff;
            margin-bottom: 2px;
        }
        .bm-role-sub {
            font-size: 0.82em;
            color: #d7ebf7;
        }
        .bm-nav {
            display: flex;
            flex-direction: column;
            gap: 4px;
        }
        .bm-nav a {
            display: block;
            color: #f0f9ff;
            padding: 10px 20px;
            margin-right: 14px;
            border-radius: 0 24px 24px 0;
            font-size: 0.95em;
            font-weight: 500;
            transition: background 0.15s;
        }
        .bm-nav a:hover {
            background: rgba(0, 75, 115, 0.55);
            color: #ffffff;
            text-decoration: none;
        }
        .bm-nav a.active {
            background: #004b73;
            color: #ffffff;
            font-weight: 700;
        }

        /* Main Column */
        .bm-main {
            flex: 1;
            min-width: 0;
            display: flex;
            flex-direction: column;
        }
        .bm-topbar {
            background: #ffffff;
            border-bottom: 1px solid #e2e8f0;
            padding: 12px 24px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
        }
        .bm-brand {
            display: flex;
            align-items: center;
            gap: 12px;
            font-size: 0.95em;
            color: #4a5568;
        }
        .bm-brand-uni {
            font-weight: 700;
            color: #1a202c;
        }
        .bm-brand-sep {
            color: #cbd5e0;
        }
        .bm-brand-app {
            letter-spacing: 0.04em;
            font-weight: 600;
            color: #2d3748;
        }
        .bm-topbar-right {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 14px;
        }
        .bm-period-form {
            display: flex;
            align-items: center;
            gap: 6px;
            margin: 0;
        }
        .bm-content-wrap {
            padding: 22px 24px;
            flex: 1;
        }
        .bm-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 6px;
            padding: 20px 24px;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.04);
        }
        .bm-guest-wrap {
            max-width: 440px;
            margin: 48px auto;
            padding: 0 16px;
            width: 100%;
        }
        .bm-footer {
            background: #333333;
            color: #d1d5db;
            padding: 12px 24px;
            font-size: 0.85em;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 8px;
        }

        /* Headings & Controls */
        h2 {
            margin: 0 0 14px 0;
            font-size: 1.4em;
            font-weight: 600;
            color: #1a202c;
            border-bottom: 1px solid #edf2f7;
            padding-bottom: 10px;
        }
        h3 {
            margin: 18px 0 10px 0;
            font-size: 1.12em;
            font-weight: 600;
            color: #2d3748;
        }
        input[type="text"],
        input[type="email"],
        input[type="password"],
        input[type="number"],
        input[type="search"],
        select,
        textarea:not(.rich-editor) {
            padding: 6px 10px;
            border: 1px solid #cbd5e0;
            border-radius: 4px;
            font-size: 0.95em;
            font-family: inherit;
            background: #ffffff;
            color: #2d3748;
        }
        input:focus, select:focus, textarea:focus {
            outline: none;
            border-color: #2b9af3;
            box-shadow: 0 0 0 2px rgba(43, 154, 243, 0.18);
        }
        button, input[type="submit"] {
            padding: 6px 13px;
            border: 1px solid #cbd5e0;
            border-radius: 4px;
            background: #f8fafc;
            color: #2d3748;
            font-family: inherit;
            font-size: 0.92em;
            font-weight: 600;
            cursor: pointer;
        }
        button:hover, input[type="submit"]:hover {
            background: #edf2f7;
        }
        button[type="submit"]:not([style*="background:none"]):not([style*="color: red"]):not(.bm-btn-neutral),
        .bm-btn-primary {
            background: #2b9af3;
            border-color: #1f8ae0;
            color: #ffffff;
        }
        button[type="submit"]:not([style*="background:none"]):not([style*="color: red"]):not(.bm-btn-neutral):hover,
        .bm-btn-primary:hover {
            background: #1a88e0;
        }
        .bm-btn-logout {
            background: #ffffff !important;
            color: #2d3748 !important;
            border: 1px solid #cbd5e0 !important;
            padding: 5px 12px;
        }
        .bm-btn-logout:hover {
            background: #f1f5f9 !important;
        }

        /* Clean BINUS Tables */
        table[border="1"] {
            border-collapse: collapse;
            width: 100%;
            border: 1px solid #e2e8f0;
            margin-bottom: 16px;
            font-size: 0.93em;
        }
        table[border="1"] th,
        table[border="1"] td {
            border: 1px solid #e2e8f0;
            padding: 9px 12px;
            text-align: left;
        }
        table[border="1"] thead th {
            background: #e6e6e6;
            color: #374151;
            font-weight: 700;
            font-size: 0.85em;
            text-transform: uppercase;
            letter-spacing: 0.03em;
        }
        table[border="1"] tbody tr:nth-child(even) {
            background: #fafafa;
        }
        table[border="1"] tbody tr:hover {
            background: #f0f7ff;
        }

        /* Notice & Status Banners */
        .bm-notice-banner {
            background: #f5b400;
            color: #744210;
            border: 1px solid #d99b00;
            border-radius: 6px;
            padding: 12px 16px;
            margin-bottom: 16px;
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 12px;
            font-weight: 600;
            box-shadow: 0 1px 2px rgba(0, 0, 0, 0.08);
        }
        .bm-notice-banner ul {
            margin: 4px 0 0 18px;
            padding: 0;
        }
        .bm-notice-close {
            background: #dc2626 !important;
            border: none !important;
            color: #ffffff !important;
            font-size: 0.82em;
            font-weight: 700;
            padding: 2px 7px;
            border-radius: 3px;
            cursor: pointer;
            line-height: 1.2;
        }
        .bm-notice-close:hover {
            background: #b91c1c !important;
        }
        .bm-alert-success {
            background: #ecfdf5;
            border: 1px solid #a7f3d0;
            color: #065f46;
            padding: 10px 14px;
            border-radius: 6px;
            margin-bottom: 14px;
            font-weight: 600;
        }
        .bm-alert-error {
            background: #fef2f2;
            border: 1px solid #fecaca;
            color: #991b1b;
            padding: 10px 14px;
            border-radius: 6px;
            margin-bottom: 14px;
        }
        .bm-alert-error ul {
            margin: 4px 0 0 18px;
            padding: 0;
        }

        /* Centered Modal Popup (Image 1 Style) */
        .bm-modal-backdrop {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(0, 0, 0, 0.52);
            z-index: 9999;
            align-items: center;
            justify-content: center;
            padding: 16px;
        }
        .bm-modal-backdrop.open {
            display: flex;
        }
        .bm-modal {
            background: #ffffff;
            border-radius: 8px;
            max-width: 460px;
            width: 100%;
            box-shadow: 0 12px 30px rgba(0, 0, 0, 0.25);
            overflow: hidden;
            text-align: center;
        }
        .bm-modal-body {
            padding: 26px 24px 18px 24px;
        }
        .bm-modal-icon {
            width: 60px;
            height: 60px;
            margin: 0 auto 14px auto;
            border-radius: 50%;
            background: #fff7ed;
            border: 3px solid #f39200;
            color: #f39200;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 28px;
            font-weight: 800;
        }
        .bm-modal-title {
            font-size: 1.45em;
            font-weight: 700;
            color: #1a202c;
            margin: 0 0 10px 0;
        }
        .bm-modal-message {
            color: #4a5568;
            margin: 0 0 10px 0;
        }
        .bm-modal-list {
            text-align: left;
            color: #4a5568;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 6px;
            padding: 10px 14px 10px 28px;
            margin: 10px 0 0 0;
            max-height: 220px;
            overflow-y: auto;
            font-size: 0.92em;
        }
        .bm-modal-list li {
            margin-bottom: 4px;
        }
        .bm-modal-footer {
            border-top: 1px solid #e2e8f0;
            padding: 14px 20px;
            display: flex;
            justify-content: center;
            gap: 10px;
            background: #fafafa;
        }
        .bm-modal-btn-primary {
            background: #f39200 !important;
            border-color: #e08600 !important;
            color: #ffffff !important;
            padding: 8px 22px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.03em;
        }
        .bm-modal-btn-primary:hover {
            background: #dd8400 !important;
        }
        .bm-modal-btn-secondary {
            background: #ffffff !important;
            border-color: #cbd5e0 !important;
            color: #4a5568 !important;
            padding: 8px 18px;
            font-weight: 600;
        }

        @media (max-width: 768px) {
            .bm-shell { flex-direction: column; }
            .bm-sidebar { width: 100%; }
        }
    </style>
    @stack('styles')
</head>
<body>
@php
    $formatPeriodLabel = static fn (string $p): string => str_replace(
        ['Semester Ganjil', 'Semester Genap'],
        ['Odd Semester', 'Even Semester'],
        $p
    );
@endphp

@auth
<div class="bm-shell">
    {{-- Left BINUS Sidebar --}}
    <aside class="bm-sidebar">
        <div class="bm-role-card">
            <div class="bm-role-top">
                <span>Role</span>
                <span class="bm-role-badge">{{ auth()->user()->roleLabel() }}</span>
            </div>
            <div class="bm-role-name">{{ auth()->user()->name }}</div>
            <div class="bm-role-sub">BINUS University</div>
        </div>

        @unless(auth()->user()->must_change_password)
            <nav class="bm-nav">
                <a href="{{ route('documents.index') }}" class="{{ request()->routeIs('documents.*') ? 'active' : '' }}">
                    Documents
                </a>
                @if(auth()->user()->role === 'scc')
                    <a href="{{ route('exam-recheck') }}" class="{{ request()->routeIs('exam-recheck') ? 'active' : '' }}">
                        Exam Generate &amp; Recheck
                    </a>
                    <a href="{{ route('pic-assignments.index') }}" class="{{ request()->routeIs('pic-assignments.*') ? 'active' : '' }}">
                        Assign Lecturer PIC
                    </a>
                @endif
                @if(auth()->user()->role === 'deputy')
                    <a href="{{ route('exam-recheck') }}" class="{{ request()->routeIs('exam-recheck') ? 'active' : '' }}">
                        Exam Recheck
                    </a>
                    <a href="{{ route('deputy.variants') }}" class="{{ request()->routeIs('deputy.variants*') ? 'active' : '' }}">
                        Course Variants &amp; PIC
                    </a>
                    <a href="{{ route('lecturer-import.form') }}" class="{{ request()->routeIs('lecturer-import.*') ? 'active' : '' }}">
                        Upload Lecturer Data
                    </a>
                    <a href="{{ route('copy-center.index') }}" class="{{ request()->routeIs('copy-center.*') ? 'active' : '' }}">
                        Copy Center
                    </a>
                @endif
                @if(auth()->user()->isLecturer())
                    <a href="{{ route('questions.index') }}" class="{{ request()->routeIs('questions.*') ? 'active' : '' }}">
                        My Exam Questions
                    </a>
                @endif
            </nav>
        @endunless
    </aside>

    {{-- Right Main Area --}}
    <div class="bm-main">
        <header class="bm-topbar">
            <div class="bm-brand">
                <span class="bm-brand-uni">BINUS University</span>
                <span class="bm-brand-sep">|</span>
                <span class="bm-brand-app">EXAM GENERATOR</span>
            </div>

            <div class="bm-topbar-right">
                <form method="GET" action="" class="bm-period-form">
                    <label for="academic_period"><strong>Academic Period:</strong></label>
                    <select id="academic_period" name="academic_period" onchange="this.form.submit()">
                        @foreach($academicPeriods as $period)
                            <option value="{{ $period }}" @selected($selectedPeriod === $period)>
                                {{ $formatPeriodLabel($period) }} @if($period === $currentPeriodValue) (Current) @endif
                            </option>
                        @endforeach
                    </select>
                    <noscript><button type="submit">Select</button></noscript>
                </form>

                <form method="POST" action="{{ route('logout') }}" style="margin: 0;" onsubmit="return confirm('Are you sure you want to log out?')">
                    @csrf
                    <button type="submit" class="bm-btn-logout">Log out</button>
                </form>
            </div>
        </header>

        <main class="bm-content-wrap">
            @foreach($notifications as $notification)
                <div class="bm-notice-banner" role="status">
                    <div>&bull; {{ $notification->message }}</div>
                    <form method="POST" action="{{ route('notifications.dismiss', $notification) }}" style="margin: 0;">
                        @csrf
                        <button type="submit" class="bm-notice-close" title="Dismiss">&times;</button>
                    </form>
                </div>
            @endforeach

            @if(session('success'))
                <div class="bm-alert-success" role="status">{{ session('success') }}</div>
            @endif
            @if(session('status') && !request()->routeIs('login'))
                <div class="bm-alert-success" role="status">{{ session('status') }}</div>
            @endif
            @if(session('error'))
                <div class="bm-alert-error" role="alert"><strong>{{ session('error') }}</strong></div>
            @endif
            @if($errors->any())
                <div class="bm-alert-error" role="alert">
                    <strong>Please check the following:</strong>
                    <ul>
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="bm-card">
                @yield('content')
            </div>
        </main>
    </div>
</div>
@else
@hasSection('fullpage_guest')
    @yield('content')
@else
<div class="bm-main" style="min-height: 100vh;">
    <header class="bm-topbar">
        <div class="bm-brand">
            <span class="bm-brand-uni">BINUS University</span>
            <span class="bm-brand-sep">|</span>
            <span class="bm-brand-app">EXAM GENERATOR</span>
        </div>
    </header>

    <main class="bm-guest-wrap" style="flex: 1;">
        @if(session('error'))
            <div class="bm-alert-error" role="alert"><strong>{{ session('error') }}</strong></div>
        @endif
        @if($errors->any())
            <div class="bm-alert-error" role="alert">
                <ul>
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
        <div class="bm-card">
            @yield('content')
        </div>
    </main>
</div>
@endif
@endauth

{{-- Reusable Attention/Warning Modal --}}
<div id="bm-modal-backdrop" class="bm-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="bm-modal-title">
    <div class="bm-modal">
        <div class="bm-modal-body">
            <div class="bm-modal-icon">!</div>
            <h3 id="bm-modal-title" class="bm-modal-title">Attention!</h3>
            <p id="bm-modal-message" class="bm-modal-message"></p>
            <ul id="bm-modal-list" class="bm-modal-list" style="display: none;"></ul>
        </div>
        <div class="bm-modal-footer">
            <button type="button" id="bm-modal-cancel" class="bm-modal-btn-secondary" style="display: none;">Cancel</button>
            <button type="button" id="bm-modal-confirm" class="bm-modal-btn-primary">OK</button>
        </div>
    </div>
</div>

<script>
    window.showBinusModal = function (opts) {
        var backdrop = document.getElementById('bm-modal-backdrop');
        var titleEl = document.getElementById('bm-modal-title');
        var msgEl = document.getElementById('bm-modal-message');
        var listEl = document.getElementById('bm-modal-list');
        var cancelBtn = document.getElementById('bm-modal-cancel');
        var confirmBtn = document.getElementById('bm-modal-confirm');
        if (!backdrop) return;

        titleEl.textContent = (opts && opts.title) ? opts.title : 'Attention!';
        msgEl.textContent = (opts && opts.message) ? opts.message : '';
        msgEl.style.display = msgEl.textContent ? 'block' : 'none';

        listEl.innerHTML = '';
        if (opts && Array.isArray(opts.items) && opts.items.length > 0) {
            opts.items.forEach(function (item) {
                var li = document.createElement('li');
                li.textContent = item;
                listEl.appendChild(li);
            });
            listEl.style.display = 'block';
        } else {
            listEl.style.display = 'none';
        }

        confirmBtn.textContent = (opts && opts.confirmText) ? opts.confirmText : 'OK';
        cancelBtn.textContent = (opts && opts.cancelText) ? opts.cancelText : 'Cancel';
        cancelBtn.style.display = (opts && opts.showCancel) ? 'inline-block' : 'none';

        function close() {
            backdrop.classList.remove('open');
        }

        confirmBtn.onclick = function () {
            close();
            if (opts && typeof opts.onConfirm === 'function') {
                opts.onConfirm();
            }
        };
        cancelBtn.onclick = function () {
            close();
            if (opts && typeof opts.onCancel === 'function') {
                opts.onCancel();
            }
        };
        backdrop.onclick = function (e) {
            if (e.target === backdrop) {
                close();
            }
        };

        backdrop.classList.add('open');
        confirmBtn.focus();
    };

    // Save scroll position before unload and restore on load
    window.addEventListener('beforeunload', function() {
        sessionStorage.setItem('scrollPosition_' + window.location.pathname, window.scrollY);
    });

    window.addEventListener('load', function() {
        var savedPos = sessionStorage.getItem('scrollPosition_' + window.location.pathname);
        if (savedPos !== null) {
            window.scrollTo(0, parseInt(savedPos, 10));
        }

        @if(session('popup'))
            window.showBinusModal({
                title: 'Attention!',
                message: @json(session('popup')),
                confirmText: 'OK'
            });
        @endif
    });

    document.addEventListener('click', function (e) {
        var btn = e.target.closest('.js-download-both');
        if (!btn) return;
        var urls = [btn.getAttribute('data-pdf-url'), btn.getAttribute('data-docx-url')];
        urls.forEach(function (url, idx) {
            if (!url) return;
            setTimeout(function () {
                var a = document.createElement('a');
                a.href = url;
                a.download = '';
                a.style.display = 'none';
                document.body.appendChild(a);
                a.click();
                a.remove();
            }, idx * 350);
        });
    });
</script>
@stack('scripts')
</body>
</html>
