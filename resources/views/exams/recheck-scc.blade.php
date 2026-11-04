@extends('layouts.app')

@section('title', 'Exam Recheck')

@section('content')
<h2>Exam Recheck</h2>
<p>Recheck the generated exams. Use Revise to fix anything, then Approve to send the exam to the Deputy.</p>

<table border="1" cellpadding="4">
    <thead><tr><th>Title</th><th>Course</th><th>PIC</th><th>Status</th><th>Deputy notes</th><th>Actions</th></tr></thead>
    <tbody>
        @forelse($questions as $question)
            <tr>
                <td>{{ $question->title }}</td>
                <td>{{ $question->courseLabel() }}</td>
                <td>{{ $question->lecturer?->name }}</td>
                <td>{{ $question->statusLabel() }}</td>
                <td>{{ $question->status === 'revision_requested' ? $question->deputy_notes : '-' }}</td>
                <td>
                    <a href="{{ route('questions.show', $question) }}">View</a>
                    | <a href="{{ route('questions.edit', $question) }}">Revise</a>
                    <form method="POST" action="{{ route('questions.approve', $question) }}">@csrf<button type="submit">Approve</button></form>
                </td>
            </tr>
        @empty
            <tr><td colspan="6">Nothing to recheck right now.</td></tr>
        @endforelse
    </tbody>
</table>
@endsection
