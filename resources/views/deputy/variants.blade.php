@extends('layouts.app')

@section('title', 'Course Variants & PIC Overview')

@section('content')
<h2>Course Variants & PIC Overview</h2>
<p>
    Manage course exam variants (Regular variants and Global class). You can view the assigned lecturer coordinator (PIC) set by SCC, and add or remove variants when needed.
</p>

@if($multiPics->isNotEmpty())
    <div id="deputy-multi-pic-notice" class="bm-notice-banner" role="status">
        <div>
            <strong>Notice:</strong>
            <ul>
                @foreach($multiPics as $items)
                    <li>
                        <strong>{{ $items->first()->lecturer?->name }}</strong> is assigned to {{ $items->pluck('course_id')->unique()->count() }} courses ({{ $items->pluck('course.name')->unique()->implode(', ') }}).
                    </li>
                @endforeach
            </ul>
        </div>
        <button type="button" class="bm-notice-close" onclick="document.getElementById('deputy-multi-pic-notice').style.display='none'" title="Dismiss">&times;</button>
    </div>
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
                            @if($assignment->class_type === 'regular')
                                <button type="button" onclick="promptAddVariant({{ $course->id }}, '{{ addslashes($course->name) }}')">
                                    + Add Variant
                                </button>
                            @endif
                        </td>
                        <td>
                            @if($assignment->class_type === 'regular')
                                <span style="color: #888; font-size: 0.85em;">Default (Fixed)</span>
                            @else
                                <form method="POST" action="{{ route('deputy.variants.destroy', $assignment) }}" onsubmit="return confirm('Remove variant {{ $assignment->label() }}?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit">Remove</button>
                                </form>
                            @endif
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

{{-- Modal Dialog for Adding Variants --}}
<dialog id="addVariantModal" onclick="if (event.target === this) this.close()" style="padding: 20px; border: 1px solid #ccc; border-radius: 6px;">
    <h3 style="margin-top: 0;">Add Variant</h3>
    <p>Choose which type of variant to add for <strong id="modalCourseName"></strong>:</p>
    <form id="addVariantForm" method="POST" action="{{ route('deputy.variants.store') }}">
        @csrf
        <input type="hidden" id="formCourseId" name="course_id" value="">
        <input type="hidden" id="formTargetType" name="target_type" value="">
        <div style="display: flex; gap: 10px; margin-top: 15px;">
            <button type="button" onclick="submitVariant('regular')" style="padding: 6px 14px; cursor: pointer;">+ Regular Variant</button>
            <button type="button" onclick="submitVariant('global')" style="padding: 6px 14px; cursor: pointer;">+ Global Class</button>
            <button type="button" onclick="document.getElementById('addVariantModal').close()" style="padding: 6px 14px; cursor: pointer; color: #555;">Cancel</button>
        </div>
    </form>
</dialog>

<script>
    function promptAddVariant(courseId, courseName) {
        document.getElementById('formCourseId').value = courseId;
        document.getElementById('modalCourseName').textContent = courseName;
        document.getElementById('addVariantModal').showModal();
    }

    function submitVariant(type) {
        document.getElementById('formTargetType').value = type;
        document.getElementById('addVariantForm').submit();
    }
</script>
@endsection
