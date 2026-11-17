@extends('layouts.app')

@section('title', 'DDPS Extracted Data - ' . $document->original_name)

@section('content')
<div style="margin-bottom: 20px;">
    <h2>DDPS - Exam Schedule & Lecturer Coordinator (PIC) Data</h2>
    <p style="color: #4a5568;">
        Document: <strong>{{ $document->original_name }}</strong> (Uploaded: {{ $document->created_at->format('d M Y H:i') }})
        &nbsp;|&nbsp;
        <a href="{{ route('documents.download', $document) }}">Download Original File</a>
    </p>
</div>

<h3>Exam Schedule & Lecturer Coordinator (DDPS)</h3>

@if(empty($schedule))
    <p><em>No schedule rows could be extracted automatically from the "DDPS" sheet in this file.</em></p>
@else
    <div style="overflow-x: auto; margin-bottom: 30px;">
        <table border="1" cellpadding="6" style="border-collapse: collapse; width: 100%; font-size: 0.9em;">
            <thead style="background: #edf2f7;">
                <tr>
                    <th width="40">No</th>
                    <th>Exam Date</th>
                    <th>Time / Shift</th>
                    <th>Duration</th>
                    <th>Course Code</th>
                    <th>Course Name</th>
                    <th>Class / Variant</th>
                    <th>Room Type</th>
                    <th>Lecturer Coordinator (PIC)</th>
                </tr>
            </thead>
            <tbody>
                @foreach($schedule as $row)
                    <tr>
                        <td align="center">{{ $row['no'] }}</td>
                        <td><strong>{{ $row['exam_date'] }}</strong></td>
                        <td>{{ $row['time_shift'] }}</td>
                        <td align="center">{{ is_numeric($row['duration']) ? $row['duration'] . ' mins' : $row['duration'] }}</td>
                        <td><code>{{ $row['course_code'] }}</code></td>
                        <td><strong>{{ $row['course_name'] }}</strong></td>
                        <td>
                            <span style="padding: 2px 6px; border-radius: 4px; background: {{ str_contains(strtolower($row['class_variant']), 'global') ? '#ebf8ff' : '#f0fff4' }}; font-weight: bold; font-size: 0.85em;">
                                {{ $row['class_variant'] }}
                            </span>
                        </td>
                        <td>{{ $row['room_type'] }}</td>
                        <td><strong>{{ $row['coordinator'] }}</strong></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif

<p style="margin-top: 25px;">
    <a href="{{ route('documents.index') }}">&larr; Back to Documents</a>
</p>
@endsection
