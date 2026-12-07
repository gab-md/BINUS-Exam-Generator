@extends('layouts.app')

@section('title', 'Check Curriculum')

@section('content')
<h2>Check Curriculum {{ $year }}</h2>

@if($errors->any())
    <ul style="color: #b00020;">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
@endif

<p>File: <b>{{ $fileName }}</b><br>
   Catalog year: <b>{{ $year }}</b> {{ $yearWasDetected ? '(detected from the file)' : '(chosen by you)' }}<br>
   Courses found: <b>{{ count($courses) }}</b></p>

@if($existing)
    <p style="color: #b00020;">
        A curriculum for {{ $year }} already exists ({{ $existing->original_name }}, uploaded by {{ strtoupper($existing->uploaded_by_role) }}).
        Saving will replace its course list.
    </p>
@endif

@if(count($warnings))
    <ul style="color: #8a6d00;">@foreach($warnings as $w)<li>{{ $w }}</li>@endforeach</ul>
@endif

<p>Untick any row that should not be saved.</p>

<form method="POST" action="{{ route('curriculum.confirm') }}">
    @csrf
    <table border="1" cellpadding="4">
        <thead>
            <tr>
                <th><input type="checkbox" checked title="Select all" onclick="document.querySelectorAll('.pick').forEach(c => c.checked = this.checked)"></th>
                <th>No.</th><th>Course code</th><th>Course name</th>
            </tr>
        </thead>
        <tbody>
            @foreach($courses as $i => $c)
                <tr>
                    <td><input type="checkbox" class="pick" name="codes[]" value="{{ $c['code'] }}" checked></td>
                    <td>{{ $i + 1 }}</td>
                    <td>{{ $c['code'] }}</td>
                    <td>{{ $c['name'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <p>
        <button type="submit" onclick="return confirm('Save these courses for catalog year {{ $year }}?')">Save courses</button>
        <button type="submit" formaction="{{ route('curriculum.cancel') }}" formnovalidate>Cancel</button>
    </p>
</form>
@endsection
