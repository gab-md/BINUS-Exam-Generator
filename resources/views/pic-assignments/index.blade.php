@extends('layouts.app')

@section('title', 'Assign Lecturer PIC')

@section('content')
<h2>Assign Lecturer PIC</h2>
<p>Assign the PIC first: only lecturers that are a PIC can log in and fill in exam questions.
    Each course has a Global class and a Regular class, each with its own PIC. You can only choose among the lecturers
    that teach that course, and one lecturer can be PIC for several courses.</p>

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
                            <form method="POST" action="{{ route('pic-assignments.store') }}">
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
                            <form method="POST" action="{{ route('pic-assignments.destroy', $current) }}">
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
