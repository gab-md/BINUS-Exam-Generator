@extends('layouts.app')

@section('title', 'Course Outline (CO) - ' . ($document->course?->name ?? $document->original_name))

@section('content')
<div style="margin-bottom: 20px;">
    <h2>Course Outline: {{ $document->course?->name ?? $document->original_name }}</h2>
    <p style="color: #4a5568;">
        Document: <strong>{{ $document->original_name }}</strong> (Uploaded: {{ $document->created_at->format('d M Y H:i') }})
        &nbsp;|&nbsp;
        <a href="{{ route('documents.download', $document) }}">Download Original PDF</a>
    </p>
</div>

<div style="background: #edf2f7; padding: 15px; border-radius: 6px; margin-bottom: 25px;">
    <h3 style="margin-top: 0; color: #2d3748;">Course Information</h3>
    <table cellpadding="4" style="border-collapse: collapse;">
        <tr>
            <td width="160"><strong>Course Name:</strong></td>
            <td><strong>{{ $courseInfo['course_name'] ?: ($document->course?->name ?? '-') }}</strong></td>
        </tr>
        <tr>
            <td><strong>Course Code:</strong></td>
            <td><code>{{ $courseInfo['course_code'] ?: '-' }}</code></td>
        </tr>
        @if(!empty($courseInfo['study_program']))
        <tr>
            <td><strong>Study Program:</strong></td>
            <td>{{ $courseInfo['study_program'] }}</td>
        </tr>
        @endif
        @if(!empty($courseInfo['description']))
        <tr>
            <td valign="top"><strong>Description:</strong></td>
            <td>{{ $courseInfo['description'] }}</td>
        </tr>
        @endif
    </table>
</div>

<h3 style="color: #2b6cb0;">Learning Outcomes (LO)</h3>

@if(empty($los))
    <p><em>No Learning Outcomes could be automatically extracted from this PDF. You can download and view the original file directly above.</em></p>
@else
    <table border="1" cellpadding="8" style="border-collapse: collapse; width: 100%; margin-bottom: 30px;">
        <thead style="background: #edf2f7;">
            <tr>
                <th width="120">LO Code</th>
                <th>Statement / Description</th>
            </tr>
        </thead>
        <tbody>
            @foreach($los as $lo)
                <tr>
                    <td align="center"><strong><span style="display: inline-block; padding: 3px 8px; background: #e2e8f0; border-radius: 4px;">{{ $lo['code'] }}</span></strong></td>
                    <td>{{ $lo['description'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif

<h3 style="color: #2b6cb0;">Assessment Rubric (Study Program Specific Outcomes)</h3>

@if(empty($rubrics))
    <p><em>No Assessment Rubric details found in this document.</em></p>
@else
    <table border="1" cellpadding="8" style="border-collapse: collapse; width: 100%; margin-bottom: 30px;">
        <thead style="background: #edf2f7;">
            <tr>
                <th width="100">LO</th>
                <th width="280">Indicator</th>
                <th>Proficiency Performance Summary</th>
            </tr>
        </thead>
        <tbody>
            @foreach($rubrics as $rubric)
                <tr>
                    <td align="center"><strong><span style="display: inline-block; padding: 3px 8px; background: #e2e8f0; border-radius: 4px;">{{ $rubric['lo'] }}</span></strong></td>
                    <td><strong>{{ $rubric['indicator'] }}</strong></td>
                    <td style="font-size: 0.9em; color: #4a5568;">{{ $rubric['proficiency_summary'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif

<p style="margin-top: 25px;">
    <a href="{{ route('documents.index') }}">&larr; Back to Documents</a>
</p>
@endsection
