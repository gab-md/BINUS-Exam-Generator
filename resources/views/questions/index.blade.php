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
            $draftQuestion = $draftByCourseKey->get($key);
        @endphp
        @if(in_array($key, $finalizedCourseKeys, true))
            <li>
                {{ $assignment->label() }} - 
                <span style="color: #2b6cb0; font-weight: bold;">Finalized by Deputy</span> (Exam questions locked)
            </li>
        @elseif(!$hasDdps || !$hasCo)
            @php($missing = array_filter([!$hasDdps ? 'DDPS' : null, !$hasCo ? 'Course Outline (CO)' : null]))
            <li>
                {{ $assignment->label() }} - 
                <span style="color: #c53030; font-weight: bold;">Unavailable</span>
                <span style="color: #666;">(Waiting for {{ implode(' & ', $missing) }} to be uploaded)</span>
            </li>
        @elseif($draftQuestion)
            <li>
                {{ $assignment->label() }} - 
                <a href="{{ route('questions.create', ['draft' => $draftQuestion->id]) }}">Continue draft</a>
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
                <td>{{ $question->statusLabel() }}</td>
                <td>
                    @if($question->status === 'draft')
                        @if($hasDdps && $questionHasCo)
                            <a href="{{ route('questions.create', ['draft' => $question->id]) }}">Continue draft</a>
                        @else
                            <span style="color: #999;">Locked (Waiting for DDPS &amp; CO)</span>
                        @endif
                        &nbsp;|&nbsp;
                        <form method="POST" action="{{ route('questions.draft.destroy', $question) }}" style="display: inline;" onsubmit="return confirm('Delete this draft? This cannot be undone.')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" style="background:none;border:none;padding:0;color:#c53030;cursor:pointer;text-decoration:underline;font:inherit;">Delete draft</button>
                        </form>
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
