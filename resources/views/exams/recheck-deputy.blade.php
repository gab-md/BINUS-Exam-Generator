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
                    <button type="button"
                        class="js-download-both"
                        data-pdf-url="{{ route('questions.preview.saved', [$question, 'download' => 1]) }}"
                        data-docx-url="{{ route('questions.preview.saved.docx', $question) }}"
                        title="Download PDF &amp; Word"
                        aria-label="Download PDF and Word"
                        style="display:inline-flex; align-items:center; margin-left: 8px; padding: 2px 6px; cursor: pointer; vertical-align: middle;">
                        <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                    </button>
                    @if($question->status === 'approved')
                        <form method="POST" action="{{ route('questions.finalize', $question) }}" style="display:inline; margin-left: 8px;" onsubmit="return confirm('Finalize this exam and send to Copy Center?')">
                            @csrf
                            <button type="submit">Finalize</button>
                        </form>
                        <form method="POST" action="{{ route('questions.request-revision', $question) }}" style="display:inline-flex; align-items:center; gap:4px; margin-left: 8px;" onsubmit="return confirm('Send this exam back to SCC for revision?')">
                            @csrf
                            <input type="text" name="deputy_notes" placeholder="Revision notes..." required style="width: 150px; padding: 4px 8px; font-size: 0.88em;">
                            <button type="submit" class="bm-btn-neutral">Send Back to SCC</button>
                        </form>
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="5">No approved or finalized exams yet.</td></tr>
        @endforelse
    </tbody>
</table>
@endsection