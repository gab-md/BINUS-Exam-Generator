@extends('layouts.app')

@section('title', 'Fill in Exam Questions')

@section('content')
<h2>Fill in Exam Questions</h2>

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

<form method="POST" action="{{ route('questions.store') }}">
    @csrf
    <input type="hidden" name="draft_id" value="{{ $draft?->id }}">
    <input type="hidden" name="assignment_id" value="{{ old('assignment_id', $selected) }}">

    @include('questions._buttons', ['mode' => 'create'])
    @include('questions._fields', ['sections' => old('sections', $sections)])
    @include('questions._buttons', ['mode' => 'create'])
</form>

@if(!empty($draft))
    <form id="delete-draft-form" method="POST" action="{{ route('questions.draft.destroy', $draft) }}" style="display: none;">
        @csrf
        @method('DELETE')
    </form>
@endif

@include('questions._preview_script')
@endsection
