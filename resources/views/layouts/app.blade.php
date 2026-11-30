<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title') - Exam Generator</title>

    @stack('styles')
</head>
<body>
    <h1>Exam Generator</h1>

    @auth
        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap;">
            <p style="margin: 5px 0;">Signed in as <strong>{{ auth()->user()->name }}</strong> ({{ auth()->user()->roleLabel() }})</p>

            {{-- Academic Period Dropdown --}}
            <form method="GET" action="" style="margin: 5px 0;">
                <label for="academic_period"><strong>Academic Period:</strong></label>
                <select id="academic_period" name="academic_period" onchange="this.form.submit()" style="padding: 3px 6px;">
                    @foreach($academicPeriods as $period)
                        <option value="{{ $period }}" @selected($selectedPeriod === $period)>
                            {{ $period }} @if($period === $currentPeriodValue) (Current) @endif
                        </option>
                    @endforeach
                </select>
                <noscript><button type="submit">Select</button></noscript>
            </form>
        </div>

        @unless(auth()->user()->must_change_password)
            <p>
                <a href="{{ route('documents.index') }}">Documents</a>
                @if(auth()->user()->role === 'scc')
                    | <a href="{{ route('exam-recheck') }}">Exam Generate & Recheck</a>
                    | <a href="{{ route('pic-assignments.index') }}">Assign Lecturer PIC</a>
                @endif
                @if(auth()->user()->role === 'deputy')
                    | <a href="{{ route('exam-recheck') }}">Exam Recheck</a>
                    | <a href="{{ route('deputy.variants') }}">Course Variants & PIC Overview</a>
                    | <a href="{{ route('lecturer-import.form') }}">Upload Lecturer Data</a>
                    | <a href="{{ route('copy-center.index') }}">Copy Center</a>
                @endif
                @if(auth()->user()->isLecturer())
                    | <a href="{{ route('questions.index') }}">My Exam Questions</a>
                @endif
            </p>
        @endunless

        <form method="POST" action="{{ route('logout') }}" onsubmit="return confirm('Are you sure you want to log out?')">
            @csrf
            <button type="submit">Log out</button>
        </form>
    @endauth
    <hr>

    {{-- Popup (plain HTML dialog, no JavaScript) --}}
    @if(session('popup'))
        <dialog open>
            <p>{{ session('popup') }}</p>
            <form method="dialog"><button>OK</button></form>
        </dialog>
    @endif

    @if(session('success'))
        <p role="status"><strong>{{ session('success') }}</strong></p>
    @endif
    @if(session('status') && !request()->routeIs('login'))
        <p role="status"><strong>{{ session('status') }}</strong></p>
    @endif
    @if(session('error'))
        <p role="alert"><strong>{{ session('error') }}</strong></p>
    @endif
    @if($errors->any())
        <ul role="alert">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif

    {{-- In-page notifications for lecturers (for example: the DDPS changed) --}}
    @foreach($notifications as $notification)
        <div role="status">
            <strong>Notification:</strong> {{ $notification->message }}
            <form method="POST" action="{{ route('notifications.dismiss', $notification) }}">
                @csrf
                <button type="submit">Dismiss</button>
            </form>
        </div>
        <hr>
    @endforeach

    @yield('content')
    <script>
        // Save scroll position before unload and restore on load
        window.addEventListener('beforeunload', function() {
            sessionStorage.setItem('scrollPosition_' + window.location.pathname, window.scrollY);
        });

        window.addEventListener('load', function() {
            var savedPos = sessionStorage.getItem('scrollPosition_' + window.location.pathname);
            if (savedPos !== null) {
                window.scrollTo(0, parseInt(savedPos, 10));
            }
        });
    </script>
    @stack('scripts')
</body>
</html>
