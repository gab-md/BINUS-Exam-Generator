@extends('layouts.app')

@section('title', 'Documents')

@section('content')
<h2>Documents</h2>

@if(auth()->user()->role === 'lecturer')
    <p>You can view the DDPS and the CO of the courses you are PIC for.
        <a href="{{ route('questions.index') }}">Go to My Exam Questions</a> to fill in the exam form.</p>
@endif

{{-- Upload form lives on this same page --}}
@if(count($uploadTypes))
    <h3>Upload a document</h3>
    @if(auth()->user()->role === 'deputy')
        <p>The DDPS can be uploaded at the start or midway. If it changes, the lecturers are notified in the web page.</p>
    @endif
    <form method="POST" action="{{ route('documents.store') }}" enctype="multipart/form-data">
        @csrf
        <p><label for="type">Document type</label><br>
            <select id="type" name="type" required>
                @foreach($uploadTypes as $value => $label)
                    <option value="{{ $value }}" @selected(old('type') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </p>
        @if(array_key_exists('CO', $uploadTypes))
            <p><label for="course_id">Course (required for CO only)</label><br>
                <select id="course_id" name="course_id">
                    <option value="">-- choose a course --</option>
                    @foreach($courses as $course)
                        <option value="{{ $course->id }}" @selected((int) old('course_id') === $course->id)>{{ $course->name }}</option>
                    @endforeach
                </select>
            </p>
        @endif
        <p><label for="title">Title / note (optional)</label><br><input type="text" id="title" name="title" value="{{ old('title') }}" size="50"></p>
        <p><label for="file">File (pdf, doc, docx, xls, xlsx, ppt, pptx, csv, txt; max 10 MB)</label><br><input type="file" id="file" name="file" required></p>
        <button type="submit">Upload</button>
    </form>
    <hr>
@endif

<h3>Uploaded documents</h3>
<table border="1" cellpadding="4">
    <thead>
        <tr><th>Type</th><th>Course</th><th>Title</th><th>File</th><th>Uploaded by</th><th>Uploaded</th><th></th></tr>
    </thead>
    <tbody>
        @forelse($documents as $document)
            <tr>
                <td>{{ $document->typeLabel() }}@if($document->id === $currentDdpsId) (current)@endif</td>
                <td>{{ $document->course?->name ?? '-' }}</td>
                <td>{{ $document->title ?? '-' }}</td>
                <td>{{ $document->original_name }}</td>
                <td>{{ $document->uploader?->name }}</td>
                <td>{{ $document->created_at->format('Y-m-d H:i') }}</td>
                <td><a href="{{ route('documents.download', $document) }}">View / download</a></td>
            </tr>
        @empty
            <tr><td colspan="7">No documents yet.</td></tr>
        @endforelse
    </tbody>
</table>
@endsection
