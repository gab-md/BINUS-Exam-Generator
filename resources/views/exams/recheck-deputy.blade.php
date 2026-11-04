@extends('layouts.app')

@section('title', 'Exam Recheck')

@section('content')
<h2>Exam Recheck</h2>
<p>Quickly review the exams SCC approved. If an exam does not meet the requirements, send it back to SCC to revise;
    otherwise finalize it. Finalized exams show up as Ready in the <a href="{{ route('copy-center.index') }}">Copy Center</a>.</p>

<table border="1" cellpadding="4">
    <thead><tr><th>Title</th><th>Course</th><th>PIC</th><th>Status</th><th>Actions</th></tr></thead>
    <tbody>
        @forelse($questions as $question)
            <tr>
                <td>{{ $question->title }}</td>
                <td>{{ $question->courseLabel() }}</td>
                <td>{{ $question->lecturer?->name }}</td>
                <td>{{ $question->statusLabel() }}@if($question->copyCenterJob) (Copy Center: {{ $question->copyCenterJob->statusLabel() }})@endif</td>
                <td>
                    <a href="{{ route('questions.show', $question) }}">View</a>
                    @if($question->status === 'approved')
                        | <a href="{{ route('questions.edit', $question) }}">Update</a>
                        <form method="POST" action="{{ route('questions.request-revision', $question) }}">
                            @csrf
                            <label for="notes_{{ $question->id }}">Revision notes for SCC</label><br>
                            <textarea id="notes_{{ $question->id }}" name="deputy_notes" rows="2" cols="40"></textarea><br>
                            <button type="submit">Request SCC revision</button>
                        </form>
                        <form method="POST" action="{{ route('questions.finalize', $question) }}">@csrf<button type="submit">Finalize</button></form>
                    @elseif($question->copyCenterJob && $question->copyCenterJob->status === 'ready')
                        | <a href="{{ route('questions.edit', $question) }}">Update</a>
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="5">No approved exams yet.</td></tr>
        @endforelse
    </tbody>
</table>
@endsection
