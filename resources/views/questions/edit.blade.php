@extends('layouts.app')

@section('title', 'Revise Exam')

@section('content')
<h2>{{ auth()->user()->role === 'deputy' ? 'Update Exam' : 'Revise Exam' }}</h2>
<p>{{ $question->courseLabel() }} - Status: {{ $question->statusLabel() }}</p>

@if($question->status === 'revision_requested' && $question->deputy_notes)
    <p role="alert"><strong>Deputy notes:</strong> {{ $question->deputy_notes }}</p>
@endif

<form method="POST" action="{{ route('questions.update', $question) }}">
    @csrf
    @method('PUT')
    @include('questions._buttons', ['mode' => 'edit'])
    @include('questions._fields', ['title' => old('title', $question->title), 'sections' => old('sections', $sections)])
    @include('questions._buttons', ['mode' => 'edit'])
</form>
<p><a href="{{ route('questions.show', $question) }}">Cancel</a></p>
@endsection
