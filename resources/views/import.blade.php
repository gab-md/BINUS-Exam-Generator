@extends('layouts.app')

@section('title', 'Import Lecturer Data')

@section('content')
<h2>Upload Lecturer Data (Excel)</h2>

<div style="background: #f8fafc; border: 1px solid #e2e8f0; padding: 20px; border-radius: 6px; max-width: 600px;">
    <form method="POST" action="{{ route('lecturer-import.submit') }}" enctype="multipart/form-data" onsubmit="return confirm('Are you sure you want to import lecturer data from this Excel file?')">
        @csrf
        <p>
            <label for="file"><strong>Select Excel File (.xlsx)</strong></label><br>
            <input type="file" id="file" name="file" accept=".xlsx" required style="margin-top: 8px;">
        </p>
        <p style="margin-top: 15px;">
            <button type="submit" style="padding: 6px 16px; cursor: pointer;">Upload & Import</button>
        </p>
    </form>
</div>

@if (session('status'))
    <p role="status" style="color: green; margin-top: 15px;"><strong>{{ session('status') }}</strong></p>
@endif
@endsection
