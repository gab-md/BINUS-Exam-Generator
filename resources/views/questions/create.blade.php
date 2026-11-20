@extends('layouts.app')

@section('title', 'Fill in Exam Questions')

@section('content')
<h2>Fill in Exam Questions</h2>

<p>Reference: <a href="{{ route('documents.index') }}">Documents</a> (DDPS and your CO).
    @if($ddps) Latest DDPS: {{ $ddps->original_name }} @else The DDPS has not been uploaded yet. @endif</p>

@include('questions._co_reference')

<form method="POST" action="{{ route('questions.store') }}">
    @csrf
    <input type="hidden" name="draft_id" value="{{ $draft?->id }}">

    <p><label for="assignment_id">Course and class</label><br>
        <select id="assignment_id" name="assignment_id" required>
            @foreach($assignments as $assignment)
                <option value="{{ $assignment->id }}" @selected((int) old('assignment_id', $selected) === $assignment->id)>{{ $assignment->label() }}</option>
            @endforeach
        </select>
    </p>

    @include('questions._buttons', ['mode' => 'create'])
    @include('questions._fields', ['sections' => old('sections', $sections)])
    @include('questions._buttons', ['mode' => 'create'])
</form>

@include('questions._preview_script')
@endsection
