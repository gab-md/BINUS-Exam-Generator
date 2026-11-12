@extends('layouts.app')

@section('title', 'Exam')

@section('content')
<h2>Exam</h2>

@if($question->deputy_notes && in_array($question->status, ['revision_requested'], true))
    <p role="alert"><strong>Deputy notes for SCC:</strong> {{ $question->deputy_notes }}</p>
@endif

@include('questions._exam')
<hr>

@php($role = auth()->user()->role)

@if($role === 'scc')
    @if($question->status === 'submitted')
        <form method="POST" action="{{ route('questions.generate', $question) }}" onsubmit="return confirm('Are you sure you want to generate this exam?')">
            @csrf
            <button type="submit">Generate</button>
        </form>
    @endif
    @if(in_array($question->status, ['generated', 'revision_requested'], true))
        <form method="POST" action="{{ route('questions.approve', $question) }}" onsubmit="return confirm('Are you sure you want to approve this exam and send it to Deputy?')">
            @csrf
            <button type="submit">Approve and send to Deputy</button>
        </form>
    @endif
    <p><a href="{{ route('exam-recheck') }}">Back to Exam Generate & Recheck</a></p>
@elseif($role === 'deputy')
    @if($question->status === 'approved')
        <form method="POST" action="{{ route('questions.request-revision', $question) }}" onsubmit="return confirm('Are you sure you want to request SCC to revise this exam?')">
            @csrf
            <p><label for="deputy_notes"><strong>What should SCC revise?</strong></label><br>
                <textarea id="deputy_notes" name="deputy_notes" rows="3" cols="60" required>{{ old('deputy_notes') }}</textarea></p>
            <button type="submit">Request SCC revision</button>
        </form>
        <form method="POST" action="{{ route('questions.finalize', $question) }}" onsubmit="return confirm('Are you sure you want to finalize this exam to Copy Center?')">
            @csrf
            <button type="submit">Finalize</button>
        </form>
    @elseif($question->status === 'finalized')
        <form method="POST" action="{{ route('questions.request-revision', $question) }}" onsubmit="return confirm('Are you sure you want to send this finalized exam back to SCC for revision?')">
            @csrf
            <p><label for="deputy_notes"><strong>Notes for SCC revision:</strong></label><br>
                <textarea id="deputy_notes" name="deputy_notes" rows="3" cols="60" required>{{ old('deputy_notes') }}</textarea></p>
            <button type="submit">Send Back to SCC to Revise</button>
        </form>
    @endif
    @if($question->copyCenterJob)
        <p>Copy Center: {{ $question->copyCenterJob->statusLabel() }} - <a href="{{ route('copy-center.show', $question->copyCenterJob) }}">View Copy Center</a></p>
    @endif
    <p><a href="{{ route('exam-recheck') }}">Back to Exam Recheck</a></p>
@else
    <p><a href="{{ route('questions.index') }}">Back to My Exam Questions</a></p>
@endif
@endsection
