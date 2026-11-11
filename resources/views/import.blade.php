<!doctype html>
<title>Import Excel</title>
<form method="POST" action="/import" enctype="multipart/form-data">
    @csrf
    <input type="file" name="file" accept=".xlsx" required>
    <button type="submit">Import</button>
</form>
@if (session('status')) <p>{{ session('status') }}</p> @endif
@foreach ($errors->all() as $error) <p>{{ $error }}</p> @endforeach