@extends('layouts.app')

@section('title', 'Assign Lecturer PIC')

@section('content')
<h2>Assign Lecturer PIC</h2>

@if($multiPics->isNotEmpty())
    <div role="alert" style="background-color: #fff3cd; border: 1px solid #ffeeba; color: #856404; padding: 12px; margin-bottom: 20px; border-radius: 4px;">
        <strong>Notice for SCC:</strong> The following lecturers are assigned as PIC for 2 or more courses:
        <ul style="margin: 5px 0 0 20px;">
            @foreach($multiPics as $items)
                <li>{{ $items->first()->lecturer?->name }}: {{ $items->map(fn ($a) => $a->label())->implode(', ') }}</li>
            @endforeach
        </ul>
    </div>
@endif

<table border="1" cellpadding="4">
    <thead>
        <tr><th>Course</th><th>Class</th><th>Current PIC</th><th>Assign PIC</th><th></th></tr>
    </thead>
    <tbody>
        @foreach($courses as $course)
            @foreach($classTypes as $type => $typeLabel)
                @php($current = $assignments->get($course->id . '-' . $type))
                <tr>
                    <td>{{ $course->name }}</td>
                    <td>{{ $typeLabel }}</td>
                    <td>{{ $current?->lecturer?->name ?? 'Not assigned' }}</td>
                    <td>
                        @if($course->lecturers->isEmpty())
                            No lecturer teaches this course.
                        @else
                            <form method="POST" action="{{ route('pic-assignments.store') }}" onsubmit="return confirm('Are you sure you want to save this PIC assignment?')">
                                @csrf
                                <input type="hidden" name="course_id" value="{{ $course->id }}">
                                <input type="hidden" name="class_type" value="{{ $type }}">
                                <select name="lecturer_id" required aria-label="PIC for {{ $course->name }} ({{ $typeLabel }})">
                                    @foreach($course->lecturers as $lecturer)
                                        <option value="{{ $lecturer->id }}" @selected($current && $current->lecturer_id === $lecturer->id)>{{ $lecturer->name }} ({{ $lecturer->email }})</option>
                                    @endforeach
                                </select>
                                <button type="submit">{{ $current ? 'Change PIC' : 'Assign PIC' }}</button>
                            </form>
                        @endif
                    </td>
                    <td>
                        @if($current)
                            <form method="POST" action="{{ route('pic-assignments.destroy', $current) }}" onsubmit="return confirm('Are you sure you want to remove this PIC assignment?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit">Remove</button>
                            </form>
                        @endif
                    </td>
                </tr>
            @endforeach
        @endforeach
    </tbody>
</table>
@endsection
