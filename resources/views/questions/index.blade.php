@extends('layouts.app')

@section('title', 'My Exam Questions')

@section('content')
<h2>My Exam Questions</h2>

<h3>Your PIC assignments</h3>
<ul>
    @forelse($assignments as $assignment)
        @php
            $key = $assignment->course_id . '-' . $assignment->class_type;
            $hasCo = in_array($assignment->course_id, $coCourseIds, true);
            $assignmentQuestion = $questionByCourseKey->get($key);
        @endphp
        @if(in_array($key, $finalizedCourseKeys, true))
            <li>
                {{ $assignment->label() }} - 
                <span style="color: #2b6cb0; font-weight: bold;">Finalized by Deputy</span> (Exam questions locked)
            </li>
        @elseif($assignmentQuestion && $assignmentQuestion->status === 'submitted')
            <li>
                {{ $assignment->label() }} -
                <span style="color: #2b6cb0; font-weight: bold;">Submitted to SCC</span>
            </li>
        @elseif(!$hasDdps || !$hasCo)
            @php($missing = array_filter([!$hasDdps ? 'DDPS' : null, !$hasCo ? 'Course Outline (CO)' : null]))
            <li>
                {{ $assignment->label() }} - 
                <span style="color: #c53030; font-weight: bold;">Unavailable</span>
                <span style="color: #666;">(Waiting for {{ implode(' & ', $missing) }} to be uploaded)</span>
            </li>
        @elseif($assignmentQuestion && in_array($assignmentQuestion->status, ['draft', 'revision_requested'], true))
            <li>
                {{ $assignment->label() }} -
                @if($assignmentQuestion->status === 'revision_requested' || $assignmentQuestion->deputy_notes)
                    <span style="color: #c53030; font-weight: bold;">Revision requested</span>
                @endif
                <a href="{{ route('questions.create', ['draft' => $assignmentQuestion->id]) }}"
                   style="display: inline-block; padding: 4px 10px; border: 1px solid #cbd5e0; border-radius: 4px; background: #f8fafc; font-weight: 600;">
                    {{ $assignmentQuestion->status === 'revision_requested' || $assignmentQuestion->deputy_notes ? 'Edit revision' : 'Edit draft' }}
                </a>
            </li>
        @elseif($assignmentQuestion)
            <li>
                {{ $assignment->label() }} -
                <span style="color: #4a5568; font-weight: bold;">{{ $assignmentQuestion->statusLabel() }}</span>
                (Exam questions locked)
            </li>
        @else
            <li>
                {{ $assignment->label() }} - 
                <a href="{{ route('questions.create', ['assignment' => $assignment->id]) }}">Fill in exam questions</a>
            </li>
        @endif
    @empty
        <li>No PIC assignments for this academic period yet.</li>
    @endforelse
</ul>

<h3>Your exams</h3>
<table border="1" cellpadding="4">
    <thead><tr><th>Title</th><th>Course</th><th>Status</th><th></th></tr></thead>
    <tbody>
        @forelse($questions as $question)
            @php($questionHasCo = in_array($question->course_id, $coCourseIds, true))
            <tr>
                <td>{{ $question->title ?? 'Untitled draft' }}</td>
                <td>{{ $question->courseLabel() }}</td>
                <td>
                    @if($question->status === 'revision_requested' || ($question->status === 'draft' && $question->deputy_notes))
                        <strong style="color: #c53030;">Revision requested</strong>
                        <div role="alert">{{ $question->deputy_notes ?: 'Please revise the exam and resubmit it to SCC.' }}</div>
                    @else
                        {{ $question->statusLabel() }}
                    @endif
                </td>
                <td>
                    @if(in_array($question->status, ['draft', 'revision_requested'], true))
                        @if($hasDdps && $questionHasCo)
                            <a href="{{ route('questions.create', ['draft' => $question->id]) }}"
                               style="display: inline-block; padding: 4px 10px; border: 1px solid #cbd5e0; border-radius: 4px; background: #f8fafc; font-weight: 600;">
                                {{ $question->status === 'revision_requested' || $question->deputy_notes ? 'Edit revision' : 'Edit draft' }}
                            </a>
                        @else
                            <span style="color: #999;">Locked (Waiting for DDPS &amp; CO)</span>
                        @endif
                        @if($question->status === 'draft')
                            &nbsp;|&nbsp;
                            <form method="POST" action="{{ route('questions.draft.destroy', $question) }}" style="display: inline;" onsubmit="return confirm('Delete this draft? This cannot be undone.')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" style="background:none;border:none;padding:0;color:#c53030;cursor:pointer;text-decoration:underline;font:inherit;">Delete draft</button>
                            </form>
                        @endif
                    @else
                        <a href="{{ route('questions.preview.saved', $question) }}" target="_blank">Preview</a>
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="4">You have not started any exam questions.</td></tr>
        @endforelse
    </tbody>
</table>
@endsection
