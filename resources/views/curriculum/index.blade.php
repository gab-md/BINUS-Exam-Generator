@extends('layouts.app')

@section('title', 'Curriculum')

@section('content')
<h2>Curriculum</h2>

@if(session('success'))<p style="color: green;">{{ session('success') }}</p>@endif
@if($errors->any())
    <ul style="color: #b00020;">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
@endif

<h3>Upload Curriculum File</h3>
<form method="POST" action="{{ route('curriculum.preview') }}" enctype="multipart/form-data">
    @csrf
    <p><label for="catalog_year">Catalog year (year the students start)</label><br>
        <select id="catalog_year" name="catalog_year">
            <option value="">Detect automatically (recommended)</option>
            @foreach($years as $y)
                <option value="{{ $y }}" @selected((string) old('catalog_year') === (string) $y)>{{ $y }}</option>
            @endforeach
        </select>
    </p>
    <p><label for="file">Curriculum PDF (max 20 MB)</label><br>
        <input type="file" id="file" name="file" accept="application/pdf" required>
    </p>
    <button type="submit">Read file</button>
    <br><small style="color: #666;">
        You will see the courses found in the file first, and nothing is saved until you confirm.
        @if(auth()->user()->role === 'scc')
            SCC can only upload a catalog year that has no curriculum yet; the Deputy can replace it later.
        @else
            Uploading a catalog year that already exists replaces its course list.
        @endif
    </small>
</form>
<hr>

<h3>Uploaded Curriculums</h3>
<table border="1" cellpadding="4">
    <thead>
        <tr><th>Catalog year</th><th>File</th><th>Uploaded by</th><th>Uploaded</th><th>Courses</th><th></th></tr>
    </thead>
    <tbody>
        @forelse($files as $f)
            <tr>
                <td>{{ $f->catalog_year }}</td>
                <td>{{ $f->original_name }}</td>
                <td>{{ $f->uploader_name ?? '-' }} ({{ strtoupper($f->uploaded_by_role) }})</td>
                <td>{{ \Illuminate\Support\Carbon::parse($f->updated_at)->format('Y-m-d H:i') }}</td>
                <td>{{ $counts[$f->catalog_year] ?? 0 }}</td>
                <td><a href="{{ route('curriculum.show', $f->catalog_year) }}">View courses</a></td>
            </tr>
        @empty
            <tr><td colspan="6">No curriculum uploaded yet.</td></tr>
        @endforelse
    </tbody>
</table>
@endsection
