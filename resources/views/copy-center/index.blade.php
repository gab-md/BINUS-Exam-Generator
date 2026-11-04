@extends('layouts.app')

@section('title', 'Copy Center')

@section('content')
<h2>Copy Center</h2>
<p>Exams you finalize appear here automatically as <strong>Ready</strong>. No file needs to be uploaded again.</p>

<table border="1" cellpadding="4">
    <thead><tr><th>Exam</th><th>Course</th><th>Status</th><th>Finalized</th><th></th></tr></thead>
    <tbody>
        @forelse($jobs as $job)
            <tr>
                <td>{{ $job->examQuestion?->title }}</td>
                <td>{{ $job->examQuestion?->courseLabel() }}</td>
                <td>{{ $job->statusLabel() }}</td>
                <td>{{ $job->examQuestion?->finalized_at?->format('Y-m-d H:i') }}</td>
                <td><a href="{{ route('copy-center.show', $job) }}">View and Update</a></td>
            </tr>
        @empty
            <tr><td colspan="5">No finalized exams yet.</td></tr>
        @endforelse
    </tbody>
</table>
@endsection
