@extends('layouts.app')

@section('title', 'Course Variants & PIC Overview')

@section('content')
<h2>Course Variants & PIC Overview</h2>
<p>
    Manage course exam variants (Regular variants and Global class). You can view the assigned lecturer coordinator (PIC) set by SCC, and add or remove variants when needed.
</p>

@if($multiPics->isNotEmpty())
    <p style="background: #fff3cd; color: #856404; padding: 8px; border: 1px solid #ffeeba;">
        <strong>Notice:</strong>
        @foreach($multiPics as $items)
            {{ $items->first()->lecturer?->name }} is assigned to {{ $items->pluck('course_id')->unique()->count() }} courses ({{ $items->pluck('course.name')->unique()->implode(', ') }}).
            @if(!$loop->last) | @endif
        @endforeach
    </p>
@endif

<table border="1" cellpadding="4">
    <thead>
        <tr>
            <th>Course</th>
            <th>Variant / Class</th>
            <th>Assigned PIC (Set by SCC)</th>
            <th>Add Variant</th>
            <th>Action</th>
        </tr>
    </thead>
    <tbody>
        @foreach($courses as $course)
            @php
                $courseAssignments = $assignmentsByCourse->get($course->id, collect());
            @endphp

            @if($courseAssignments->isNotEmpty())
                @foreach($courseAssignments as $index => $assignment)
                    <tr>
                        <td>{{ $course->name }}</td>
                        <td>{{ $assignment->label() }}</td>
                        <td>{{ $assignment->lecturer?->name ?? 'Not assigned yet' }}</td>
                        <td>
                            @if($loop->first)
                                <button type="button" onclick="promptAddVariant({{ $course->id }}, '{{ addslashes($course->name) }}')">
                                    + Add Variant
                                </button>
                            @endif
                        </td>
                        <td>
                            <form method="POST" action="{{ route('deputy.variants.destroy', $assignment) }}" onsubmit="return confirm('Remove variant {{ $assignment->label() }}?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit">Remove</button>
                            </form>
                        </td>
                    </tr>
                @endforeach
            @else
                <tr>
                    <td>{{ $course->name }}</td>
                    <td><span style="color: #888;">No variants configured</span></td>
                    <td>-</td>
                    <td>
                        <button type="button" onclick="promptAddVariant({{ $course->id }}, '{{ addslashes($course->name) }}')">
                            + Add Variant
                        </button>
                    </td>
                    <td>-</td>
                </tr>
            @endif
        @endforeach
    </tbody>
</table>

{{-- Hidden Form for Adding Variants --}}
<form id="addVariantForm" method="POST" action="{{ route('deputy.variants.store') }}" style="display: none;">
    @csrf
    <input type="hidden" id="formCourseId" name="course_id" value="">
    <input type="hidden" id="formTargetType" name="target_type" value="">
</form>

<script>
    function promptAddVariant(courseId, courseName) {
        var choice = confirm("Would you like to add a variant for Regular Class or Global Class?\n\n- Click OK for Regular Class (creates next variant)\n- Click Cancel for Global Class");
        
        var form = document.getElementById('addVariantForm');
        document.getElementById('formCourseId').value = courseId;
        
        if (choice) {
            document.getElementById('formTargetType').value = 'regular';
        } else {
            document.getElementById('formTargetType').value = 'global';
        }
        
        form.submit();
    }
</script>
@endsection
