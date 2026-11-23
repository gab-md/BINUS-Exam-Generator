@extends('layouts.app')

@section('title', 'Copy Center')

@section('content')
<h2>Copy Center</h2>

<table border="1" cellpadding="4">
    <thead>
        <tr>
            <th>Exam</th>
            <th>Course</th>
            <th>Status</th>
            <th>Finalized</th>
            <th>Action</th>
        </tr>
    </thead>
    <tbody>
        @forelse($jobs as $job)
            <tr>
                <td>{{ $job->examQuestion?->title }}</td>
                <td>{{ $job->examQuestion?->courseLabel() }}</td>
                <td>{{ $job->statusLabel() }}</td>
                <td>{{ $job->examQuestion?->finalized_at?->format('Y-m-d H:i') }}</td>
                <td>
                    <a href="{{ route('copy-center.show', $job) }}">View</a>
                    @if($job->examQuestion)
                        | <a href="{{ route('questions.preview.saved', $job->examQuestion) }}" target="_blank">Preview PDF</a>
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="5">No finalized exams yet.</td></tr>
        @endforelse
    </tbody>
</table>
@endsection
