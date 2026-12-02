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
                    <form method="POST" action="{{ route('questions.send-back', $question) }}" style="display:inline-flex; align-items:center; gap:4px; margin-left: 8px;" onsubmit="return confirm('Send this exam back to the lecturer for revision?')">
                        @csrf
                        <input type="text" name="notes" placeholder="Reason (optional)" style="width: 150px; padding: 4px 8px; font-size: 0.88em;">
                        <button type="submit" class="bm-btn-neutral">Send Back</button>
                    </form>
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
                    <button type="button"
                        class="js-download-both"
                        data-pdf-url="{{ route('questions.preview.saved', [$question, 'download' => 1]) }}"
                        data-docx-url="{{ route('questions.preview.saved.docx', $question) }}"
                        title="Download PDF &amp; Word"
                        aria-label="Download PDF and Word"
                        style="display:inline-flex; align-items:center; margin-left: 8px; padding: 2px 6px; cursor: pointer; vertical-align: middle;">
                        <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                    </button>
                </td>
            </tr>
        @empty
            <tr><td colspan="6">Nothing to recheck right now.</td></tr>
        @endforelse
    </tbody>
</table>

<hr style="margin: 25px 0;">

<h3>3. Finalized by Deputy</h3>

<table border="1" cellpadding="4">
    <thead>
        <tr><th>Exam</th><th>Course</th><th>Lecturer</th><th>Status</th><th>Finalized At</th><th>Actions</th></tr>
    </thead>
    <tbody>
        @forelse($finalizedQuestions as $question)
            <tr>
                <td>{{ $question->title }}</td>
                <td>{{ $question->courseLabel() }}</td>
                <td>{{ $question->lecturer?->name }}</td>
                <td>{{ $question->statusLabel() }}@if($question->copyCenterJob) (Copy Center: {{ $question->copyCenterJob->statusLabel() }})@endif</td>
                <td>{{ $question->finalized_at?->format('d M Y H:i') ?? '-' }}</td>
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
                </td>
            </tr>
        @empty
            <tr><td colspan="6">No exams finalized by Deputy yet.</td></tr>
        @endforelse
    </tbody>
</table>
@endsection
