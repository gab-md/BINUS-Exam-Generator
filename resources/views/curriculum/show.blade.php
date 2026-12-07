@extends('layouts.app')

@section('title', 'Curriculum ' . $year)

@section('content')
<h2>Curriculum {{ $year }}</h2>
<p><a href="{{ route('curriculum.index') }}">&larr; Back</a></p>
<p>File: {{ $file->original_name }} &middot; {{ $courses->count() }} courses</p>

<table border="1" cellpadding="4">
    <thead><tr><th>No.</th><th>Course code</th><th>Course name</th></tr></thead>
    <tbody>
        @foreach($courses as $i => $c)
            <tr><td>{{ $i + 1 }}</td><td>{{ $c->course_code }}</td><td>{{ $c->course_name }}</td></tr>
        @endforeach
    </tbody>
</table>
@endsection
