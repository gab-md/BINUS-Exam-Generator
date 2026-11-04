@extends('layouts.app')

@section('title', 'Copy Center Exam')

@section('content')
<h2>Copy Center</h2>
<p>Status: <strong>{{ $job->statusLabel() }}</strong></p>

@include('questions._exam')
<hr>

@if($canEdit)
    <p><a href="{{ route('questions.edit', $question) }}">Update exam content</a> (possible while the status is Ready)</p>
@endif

<h3>Update Copy Center status</h3>
<form method="POST" action="{{ route('copy-center.update', $job) }}">
    @csrf
    <p><label for="status">Status</label><br>
        <select id="status" name="status">
            @foreach(\App\Models\CopyCenterJob::STATUSES as $value => $label)
                <option value="{{ $value }}" @selected($job->status === $value)>{{ $label }}</option>
            @endforeach
        </select></p>
    <p><label for="notes">Notes</label><br>
        <textarea id="notes" name="notes" rows="3" cols="60">{{ old('notes', $job->notes) }}</textarea></p>
    <button type="submit">Save</button>
</form>
<p><a href="{{ route('copy-center.index') }}">Back to Copy Center</a></p>
@endsection
