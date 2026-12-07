@extends('layouts.app')

@section('title', 'Revise Exam')

@section('content')
<h2>{{ auth()->user()->role === 'deputy' ? 'Update Exam' : 'Revise Exam' }}</h2>
<p>{{ $question->courseLabel() }} - Status: {{ $question->statusLabel() }}</p>

@if($question->status === 'revision_requested' && $question->deputy_notes)
    <div class="bm-notice-banner" role="alert">
        <div><strong>Deputy notes:</strong> {{ $question->deputy_notes }}</div>
        <button type="button" class="bm-notice-close" onclick="this.closest('.bm-notice-banner').style.display='none'" title="Dismiss">&times;</button>
    </div>
@endif

<p>Reference:
    @if(!empty($coDocument))
        <a href="{{ route('documents.view', $coDocument) }}" target="_blank">Course Outline</a>
    @else
        Course Outline
    @endif
    and
    @if(!empty($ddps))
        <a href="{{ route('documents.view', $ddps) }}" target="_blank">DDPS</a>
    @else
        DDPS
    @endif
    from <a href="{{ route('documents.index') }}">Documents</a>
</p>

<form method="POST" action="{{ route('questions.update', $question) }}">
    @csrf
    @method('PUT')
    @include('questions._buttons', ['mode' => 'edit'])
    @include('questions._fields', ['sections' => old('sections', $sections)])
    @include('questions._buttons', ['mode' => 'edit'])
</form>
<p><a href="{{ route('questions.show', $question) }}">Cancel</a></p>
@endsection
