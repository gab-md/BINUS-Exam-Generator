@extends('layouts.app')

@section('title', 'Exam Generate')

@section('content')
<h2>Exam Generate</h2>
<p>Review the submitted exams. Use Revise to fix content, then Generate. Generated exams move to
    <a href="{{ route('exam-recheck') }}">Exam Recheck</a> where you approve them.</p>

@unless($hasDdps)
    <p role="alert">The Deputy has not uploaded the DDPS yet, so exams cannot be generated.</p>
@endunless

<table border="1" cellpadding="4">
    <thead><tr><th>Title</th><th>Course</th><th>PIC</th><th>Actions</th></tr></thead>
    <tbody>
        @forelse($questions as $question)
            <tr>
                <td>{{ $question->title }}</td>
                <td>{{ $question->courseLabel() }}</td>
                <td>{{ $question->lecturer?->name }}</td>
                <td>
                    <a href="{{ route('questions.show', $question) }}">View</a>
                    | <a href="{{ route('questions.edit', $question) }}">Revise</a>
                    <form method="POST" action="{{ route('questions.generate', $question) }}">@csrf<button type="submit">Generate</button></form>
                </td>
            </tr>
        @empty
            <tr><td colspan="4">No submitted exams are waiting.</td></tr>
        @endforelse
    </tbody>
</table>
@endsection
