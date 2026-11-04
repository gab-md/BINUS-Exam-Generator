<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title') - Exam Generator</title>
</head>
<body>
    <h1>Exam Generator</h1>

    @auth
        <p>Signed in as {{ auth()->user()->name }} ({{ auth()->user()->roleLabel() }})</p>

        @unless(auth()->user()->must_change_password)
            <p>
                <a href="{{ route('documents.index') }}">Documents</a>
                @if(auth()->user()->role === 'scc')
                    | <a href="{{ route('exam-generate') }}">Exam Generate</a>
                    | <a href="{{ route('exam-recheck') }}">Exam Recheck</a>
                    | <a href="{{ route('pic-assignments.index') }}">Assign Lecturer PIC</a>
                @endif
                @if(auth()->user()->role === 'deputy')
                    | <a href="{{ route('exam-recheck') }}">Exam Recheck</a>
                    | <a href="{{ route('copy-center.index') }}">Copy Center</a>
                @endif
                @if(auth()->user()->role === 'lecturer')
                    | <a href="{{ route('questions.index') }}">My Exam Questions</a>
                @endif
            </p>
        @endunless

        <form method="POST" action="{{ route('logout') }}">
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

    {{-- Banner for SCC: a lecturer is PIC for 2 or more courses --}}
    @if($multiPics->isNotEmpty())
        <div role="alert">
            <strong>Notice for SCC:</strong> these lecturers are PIC for 2 or more courses:
            <ul>
                @foreach($multiPics as $items)
                    <li>{{ $items->first()->lecturer?->name }}: {{ $items->map(fn ($a) => $a->label())->implode(', ') }}</li>
                @endforeach
            </ul>
        </div>
        <hr>
    @endif

    @yield('content')
</body>
</html>
