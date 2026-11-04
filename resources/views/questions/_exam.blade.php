{{-- Formatted exam: sections > sub-sections with their LO --}}
<h3>{{ $question->title ?? 'Untitled exam' }}</h3>
<p>Course: {{ $question->courseLabel() }}<br>
    PIC: {{ $question->lecturer?->name }}<br>
    Status: {{ $question->statusLabel() }}</p>

@forelse($question->sections() as $i => $section)
    <h4>Section {{ $i + 1 }}: {{ $section['title'] ?: '(no title)' }}</h4>
    <p><em>LO:</em> {{ $section['lo'] ?: '-' }}</p>
    @foreach(($section['subsections'] ?? []) as $j => $sub)
        <h5>{{ $i + 1 }}.{{ $j + 1 }} {{ $sub['title'] ?: '(no title)' }}</h5>
        @if(!empty($sub['lo']))
            <p><em>LO:</em> {{ $sub['lo'] }}</p>
        @endif
        <p>{!! nl2br(e($sub['question'] ?? '')) !!}</p>
    @endforeach
@empty
    <p>This exam has no content yet.</p>
@endforelse
