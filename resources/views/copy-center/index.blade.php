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
                    @if($job->examQuestion)
                        <a href="{{ route('questions.preview.saved', $job->examQuestion) }}" target="_blank">Preview</a>
                        <button type="button"
                            class="js-download-both"
                            data-pdf-url="{{ route('questions.preview.saved', [$job->examQuestion, 'download' => 1]) }}"
                            data-docx-url="{{ route('questions.preview.saved.docx', $job->examQuestion) }}"
                            title="Download PDF &amp; Word"
                            aria-label="Download PDF and Word"
                            style="display:inline-flex; align-items:center; margin-left: 8px; padding: 2px 6px; cursor: pointer; vertical-align: middle;">
                            <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                        </button>
                    @else
                        <span style="color: #999;">-</span>
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="5">No finalized exams yet.</td></tr>
        @endforelse
    </tbody>
</table>
@endsection
