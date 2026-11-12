@extends('layouts.app')

@section('title', 'Documents')

@section('content')
<h2>Documents</h2>

{{-- Upload form lives on this same page --}}
@if(count($uploadTypes))
    <h3>Upload Document</h3>
    <form method="POST" action="{{ route('documents.store') }}" enctype="multipart/form-data" onsubmit="return confirm('Are you sure you want to upload this document?')">
        @csrf
        <p><label for="type">Document Type</label><br>
            <select id="type" name="type" required onchange="toggleCourseSelect(this.value)">
                @foreach($uploadTypes as $value => $label)
                    <option value="{{ $value }}" @selected(old('type') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </p>

        @if(array_key_exists('CO', $uploadTypes))
            <p id="course_select_container" style="{{ old('type', array_key_first($uploadTypes)) === 'CO' ? '' : 'display: none;' }}">
                <label for="course_id">Course</label><br>
                <select id="course_id" name="course_id">
                    <option value="">-- select course --</option>
                    @foreach($courses as $course)
                        <option value="{{ $course->id }}" @selected((int) old('course_id') === $course->id)>{{ $course->name }}</option>
                    @endforeach
                </select>
            </p>
            <script>
                function toggleCourseSelect(type) {
                    var container = document.getElementById('course_select_container');
                    if (container) {
                        container.style.display = (type === 'CO') ? 'block' : 'none';
                    }
                }
            </script>
        @endif

        <p><label for="file">File (pdf, doc, docx, xls, xlsx, ppt, pptx, csv, txt; max 10 MB)</label><br>
            <input type="file" id="file" name="file" required>
        </p>
        <button type="submit">Upload</button>
    </form>
    <hr>
@endif

<h3>Uploaded Documents</h3>
<table border="1" cellpadding="4">
    <thead>
        <tr>
            <th>Type</th>
            <th>Course</th>
            <th>File</th>
            <th>Uploaded by</th>
            <th>Uploaded</th>
            <th>Actions</th>
        </tr>
    </thead>
    <tbody>
        @forelse($documents as $document)
            <tr>
                <td>{{ $document->typeLabel() }}@if($document->id === $currentDdpsId) (current)@endif</td>
                <td>{{ $document->course?->name ?? '-' }}</td>
                <td>{{ $document->original_name }}</td>
                <td>{{ $document->uploader?->name }}</td>
                <td>{{ $document->created_at->format('Y-m-d H:i') }}</td>
                <td>
                    <a href="{{ route('documents.view', $document) }}" target="_blank">View</a>
                    | <a href="{{ route('documents.download', $document) }}">Download</a>
                </td>
            </tr>
        @empty
            <tr><td colspan="6">No documents found.</td></tr>
        @endforelse
    </tbody>
</table>
@endsection
