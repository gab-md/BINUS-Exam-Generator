@extends('layouts.app')

@section('title', 'Exam Recheck')

@section('content')
<h2>Exam Recheck</h2>

<table border="1" cellpadding="4">
    <thead>
        <tr>
            <th>Title</th>
            <th>Course</th>
            <th>Lecturer</th>
            <th>Status</th>
            <th>Actions</th>
        </tr>
    </thead>
    <tbody>
        @forelse($questions as $question)
            <tr>
                <td>{{ $question->title }}</td>
                <td>{{ $question->courseLabel() }}</td>
                <td>{{ $question->lecturer?->name }}</td>
                <td>{{ $question->statusLabel() }}@if($question->copyCenterJob) (Copy Center: {{ $question->copyCenterJob->statusLabel() }})@endif</td>
                <td>
                    <a href="{{ route('questions.preview.saved', $question) }}" target="_blank">Preview</a>
                    <a href="{{ route('questions.preview.saved.docx', $question) }}">Word</a>
                </td>
            </tr>
        @empty
            <tr><td colspan="5">No approved or finalized exams yet.</td></tr>
        @endforelse
    </tbody>
</table>
@endsection