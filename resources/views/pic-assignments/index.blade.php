@extends('layouts.app')

@section('title', 'Assign Lecturer PIC')

@section('content')
<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px;">
    <h2>Assign Lecturer PIC</h2>
    <form method="POST" action="{{ route('pic-assignments.sync') }}" onsubmit="return confirm('Sync/restore all variants from the uploaded DDPS document?')">
        @csrf
        <button type="submit" style="padding: 5px 12px; cursor: pointer;">
            Restore / Sync from DDPS
        </button>
    </form>
</div>

@if($multiPics->isNotEmpty())
    <div id="multi-pic-notice" class="bm-notice-banner" role="status">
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
        <button type="button" class="bm-notice-close" onclick="document.getElementById('multi-pic-notice').style.display='none'" title="Dismiss">&times;</button>
    </div>
@endif

<table border="1" cellpadding="4">
    <thead>
        <tr>
            <th>Course</th>
            <th>Variant / Class</th>
            <th>Current PIC</th>
            <th>Assign PIC</th>
            <th></th>
        </tr>
    </thead>
    <tbody>
        @foreach($courses as $course)
            @php
                $courseAssignments = $assignmentsByCourse->get($course->id, collect());
            @endphp

            @if($courseAssignments->isNotEmpty())
                @foreach($courseAssignments as $assignment)
                    <tr>
                        <td>{{ $course->name }}</td>
                        <td>{{ $assignment->label() }}</td>
                        <td>{{ $assignment->lecturer?->name ?? 'Not assigned' }}</td>
                        <td>
                            <form method="POST" action="{{ route('pic-assignments.store') }}" onsubmit="return confirm('Are you sure you want to save this PIC assignment?')">
                                @csrf
                                <input type="hidden" name="course_id" value="{{ $course->id }}">
                                <input type="hidden" name="class_type" value="{{ $assignment->class_type }}">
                                <select name="lecturer_id" required aria-label="PIC for {{ $assignment->label() }}">
                                    <option value="" disabled @selected(!$assignment->lecturer)>-- Select Lecturer --</option>
                                    @php
                                        $availableLecturers = $course->lecturers->isNotEmpty() ? $course->lecturers : $allLecturers;
                                        if ($assignment->lecturer && !$availableLecturers->contains('id', $assignment->lecturer->id)) {
                                            $availableLecturers = $availableLecturers->push($assignment->lecturer);
                                        }
                                    @endphp
                                    @foreach($availableLecturers as $lecturer)
                                        <option value="{{ $lecturer->id }}" @selected((int) $assignment->lecturer_id === (int) $lecturer->id)>
                                            {{ $lecturer->name }} ({{ $lecturer->email }})
                                        </option>
                                    @endforeach
                                </select>
                                <button type="submit">{{ $assignment->lecturer ? 'Change PIC' : 'Assign PIC' }}</button>
                            </form>
                        </td>
                        <td>
                            @if($assignment->lecturer)
                                <form method="POST" action="{{ route('pic-assignments.destroy', $assignment) }}" onsubmit="return confirm('Are you sure you want to remove the PIC from this variant?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit">Remove PIC</button>
                                </form>
                            @else
                                <span style="color: #999;">-</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            @else
                <tr>
                    <td>{{ $course->name }}</td>
                    <td>Regular</td>
                    <td>Not assigned</td>
                    <td>
                        <form method="POST" action="{{ route('pic-assignments.store') }}" onsubmit="return confirm('Are you sure you want to save this PIC assignment?')">
                            @csrf
                            <input type="hidden" name="course_id" value="{{ $course->id }}">
                            <input type="hidden" name="class_type" value="regular">
                            <select name="lecturer_id" required aria-label="PIC for {{ $course->name }}">
                                <option value="" disabled selected>-- Select Lecturer --</option>
                                @php
                                    $availableLecturers = $course->lecturers->isNotEmpty() ? $course->lecturers : $allLecturers;
                                @endphp
                                @foreach($availableLecturers as $lecturer)
                                    <option value="{{ $lecturer->id }}">
                                        {{ $lecturer->name }} ({{ $lecturer->email }})
                                    </option>
                                @endforeach
                            </select>
                            <button type="submit">Assign PIC</button>
                        </form>
                    </td>
                    <td></td>
                </tr>
            @endif
        @endforeach
    </tbody>
</table>
@endsection
