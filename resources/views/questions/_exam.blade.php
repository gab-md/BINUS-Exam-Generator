{{-- Formatted exam view: sections > questions > subquestions --}}
<p>
    <strong>Course:</strong> {{ $question->courseLabel() }}<br>
    <strong>Lecturer:</strong> {{ $question->lecturer?->name ?? '-' }}<br>
    <strong>Status:</strong> {{ $question->statusLabel() }}
</p>

@php
    $sections = $question->sections();
@endphp

@forelse($sections as $i => $section)
    @php
        $secLo = is_array($section['lo'] ?? null) ? implode(', ', $section['lo']) : ($section['lo'] ?? '-');
        $secPercentage = $section['percentage'] ?? null;
        $questions = $section['questions'] ?? $section['subsections'] ?? [];
    @endphp
    <div style="border: 1px solid #ccc; padding: 15px; margin-bottom: 20px; border-radius: 6px; background: #fff;">
        <h4 style="margin-top: 0; border-bottom: 1px solid #eee; padding-bottom: 8px;">
            Section {{ $i + 1 }}: {{ $section['title'] ?: '(no title)' }}
            @if($secPercentage !== null)
                <span style="font-size: 0.9em; color: #555; font-weight: normal;">({{ $secPercentage }}%)</span>
            @endif
        </h4>
        <p style="margin: 5px 0;"><strong>Section Learning Outcomes:</strong> {{ $secLo ?: '-' }}</p>

        @foreach($questions as $j => $q)
            @php
                $qLo = is_array($q['lo'] ?? null) ? implode(', ', $q['lo']) : ($q['lo'] ?? '-');
                $subquestions = $q['subquestions'] ?? [];
                $hasSubqs = !empty($subquestions);
            @endphp
            <div style="margin: 15px 0 10px 15px; border-left: 3px solid #cbd5e0; padding-left: 12px;">
                <p style="margin: 0 0 5px 0;">
                    <strong>Question {{ $j + 1 }}.</strong>
                    @if(!$hasSubqs && isset($q['points']))
                        <span style="color: #2b6cb0; font-weight: bold;">[{{ $q['points'] }} pts]</span>
                    @endif
                    @if(!$hasSubqs && !empty($qLo) && $qLo !== '-')
                        <span style="color: #718096; font-size: 0.9em; margin-left: 8px;">(LO: {{ $qLo }})</span>
                    @endif
                </p>
                <div style="margin-bottom: 8px; white-space: pre-wrap;">{{ $q['question'] ?? '' }}</div>

                @if($hasSubqs)
                    <div style="margin-left: 15px; margin-top: 10px;">
                        @foreach($subquestions as $k => $sq)
                            @php
                                $sqLo = is_array($sq['lo'] ?? null) ? implode(', ', $sq['lo']) : ($sq['lo'] ?? '-');
                                $sqLetter = chr(97 + $k);
                            @endphp
                            <div style="margin-bottom: 8px; background: #f7fafc; padding: 8px; border-radius: 4px;">
                                <p style="margin: 0 0 4px 0;">
                                    <strong>{{ $j + 1 }}.{{ $sqLetter }}</strong>
                                    @if(isset($sq['points']))
                                        <span style="color: #2b6cb0; font-weight: bold;">[{{ $sq['points'] }} pts]</span>
                                    @endif
                                    @if(!empty($sqLo) && $sqLo !== '-')
                                        <span style="color: #718096; font-size: 0.9em; margin-left: 8px;">(LO: {{ $sqLo }})</span>
                                    @endif
                                </p>
                                <div style="white-space: pre-wrap;">{{ $sq['text'] ?? '' }}</div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        @endforeach
    </div>
@empty
    <p>This exam has no content yet.</p>
@endforelse
