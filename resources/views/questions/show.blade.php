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
    @if($canEdit)
        <p><a href="{{ route('questions.edit', $question) }}">Revise</a></p>
    @endif
    @if($question->status === 'submitted')
        <form method="POST" action="{{ route('questions.generate', $question) }}">@csrf<button type="submit">Generate</button></form>
    @endif
    @if(in_array($question->status, ['generated', 'revision_requested'], true))
        <form method="POST" action="{{ route('questions.approve', $question) }}">@csrf<button type="submit">Approve and send to Deputy</button></form>
    @endif
    <p><a href="{{ route('exam-generate') }}">Back to Exam Generate</a> | <a href="{{ route('exam-recheck') }}">Back to Exam Recheck</a></p>
@elseif($role === 'deputy')
    @if($canEdit)
        <p><a href="{{ route('questions.edit', $question) }}">Update</a></p>
    @endif
    @if($question->status === 'approved')
        <form method="POST" action="{{ route('questions.request-revision', $question) }}">
            @csrf
            <p><label for="deputy_notes">What should SCC revise?</label><br>
                <textarea id="deputy_notes" name="deputy_notes" rows="3" cols="60">{{ old('deputy_notes') }}</textarea></p>
            <button type="submit">Request SCC revision</button>
        </form>
        <form method="POST" action="{{ route('questions.finalize', $question) }}">@csrf<button type="submit">Finalize</button></form>
    @endif
    @if($question->copyCenterJob)
        <p>Copy Center: {{ $question->copyCenterJob->statusLabel() }} - <a href="{{ route('copy-center.show', $question->copyCenterJob) }}">View and Update in Copy Center</a></p>
    @endif
    <p><a href="{{ route('exam-recheck') }}">Back to Exam Recheck</a></p>
@else
    <p><a href="{{ route('questions.index') }}">Back to My Exam Questions</a></p>
@endif
@endsection
