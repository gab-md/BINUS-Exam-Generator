@extends('layouts.app')

@section('title', 'My Exam Questions')

@section('content')
<h2>My Exam Questions</h2>

<h3>Your PIC assignments</h3>
<ul>
    @foreach($assignments as $assignment)
        <li>{{ $assignment->label() }} - <a href="{{ route('questions.create', ['assignment' => $assignment->id]) }}">Fill in exam questions</a></li>
    @endforeach
</ul>

<h3>Your exams</h3>
<table border="1" cellpadding="4">
    <thead><tr><th>Title</th><th>Course</th><th>Status</th><th></th></tr></thead>
    <tbody>
        @forelse($questions as $question)
            <tr>
                <td>{{ $question->title ?? 'Untitled draft' }}</td>
                <td>{{ $question->courseLabel() }}</td>
                <td>{{ $question->statusLabel() }}</td>
                <td>
                    @if($question->status === 'draft')
                        <a href="{{ route('questions.create', ['draft' => $question->id]) }}">Continue draft</a>
                    @else
                        <a href="{{ route('questions.show', $question) }}">View</a>
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="4">You have not started any exam questions.</td></tr>
        @endforelse
    </tbody>
</table>
@endsection
