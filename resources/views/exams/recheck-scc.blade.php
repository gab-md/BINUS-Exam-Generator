@extends('layouts.app')

@section('title', 'Exam Generate & Recheck')

@section('content')
<h2>Exam Generate & Recheck</h2>

<h3>1. Submitted Exams (Waiting for Generation)</h3>

@unless($hasDdps)
    <p role="alert"><strong>Note:</strong> The Deputy has not uploaded the DDPS yet, so submitted exams cannot be generated until DDPS is uploaded.</p>
@endunless

<table border="1" cellpadding="4">
    <thead>
        <tr><th>Exam</th><th>Course</th><th>Lecturer</th><th>Actions</th></tr>
    </thead>
    <tbody>
        @forelse($submittedQuestions as $question)
            <tr>
                <td>{{ $question->title }}</td>
                <td>{{ $question->courseLabel() }}</td>
                <td>{{ $question->lecturer?->name }}</td>
                <td>
                    <a href="{{ route('questions.preview.saved', $question) }}" target="_blank">Preview</a>
                    @if($hasDdps)
                        <form method="POST" action="{{ route('questions.generate', $question) }}" style="display:inline; margin-left: 8px;" onsubmit="return confirm('Generate this exam?')">
                            @csrf
                            <button type="submit">Generate</button>
                        </form>
                    @endif
                    <a href="{{ route('questions.preview.saved.docx', $question) }}">Word</a>
                </td>
            </tr>
        @empty
            <tr><td colspan="4">No submitted exams waiting for generation.</td></tr>
        @endforelse
    </tbody>
</table>

<hr style="margin: 25px 0;">

<h3>2. Recheck & Approval</h3>

<table border="1" cellpadding="4">
    <thead>
        <tr><th>Exam</th><th>Course</th><th>Lecturer</th><th>Status</th><th>Deputy notes</th><th>Actions</th></tr>
    </thead>
    <tbody>
        @forelse($recheckQuestions as $question)
            <tr>
                <td>{{ $question->title }}</td>
                <td>{{ $question->courseLabel() }}</td>
                <td>{{ $question->lecturer?->name }}</td>
                <td>{{ $question->statusLabel() }}</td>
                <td>{{ $question->status === 'revision_requested' ? $question->deputy_notes : '-' }}</td>
                <td>
                    <a href="{{ route('questions.preview.saved', $question) }}" target="_blank">Preview</a>
                    <form method="POST" action="{{ route('questions.approve', $question) }}" style="display:inline; margin-left: 8px;" onsubmit="return confirm('Approve this exam and send to Deputy?')">
                        @csrf
                        <button type="submit">Approve</button>
                    </form>
                    <a href="{{ route('questions.preview.saved.docx', $question) }}">Word</a>
                </td>
            </tr>
        @empty
            <tr><td colspan="6">Nothing to recheck right now.</td></tr>
        @endforelse
    </tbody>
</table>
@endsection