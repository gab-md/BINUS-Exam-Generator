{{-- Exam title, then sections > sub-sections. Every section and sub-section has a Learning Outcome (LO). --}}
<p><label for="title">Exam title</label><br>
    <input type="text" id="title" name="title" value="{{ $title }}" size="60" maxlength="255"></p>

@foreach($sections as $i => $section)
    <fieldset>
        <legend>Section {{ $i + 1 }}</legend>
        <p><label for="s{{ $i }}_title">Section title</label><br>
            <input type="text" id="s{{ $i }}_title" name="sections[{{ $i }}][title]" value="{{ $section['title'] ?? '' }}" size="60" maxlength="255"></p>
        <p><label for="s{{ $i }}_lo">Section LO (learning outcome)</label><br>
            <textarea id="s{{ $i }}_lo" name="sections[{{ $i }}][lo]" rows="2" cols="60">{{ $section['lo'] ?? '' }}</textarea></p>

        @foreach(($section['subsections'] ?? []) as $j => $sub)
            <fieldset>
                <legend>Sub-section {{ $i + 1 }}.{{ $j + 1 }}</legend>
                <p><label for="s{{ $i }}_{{ $j }}_title">Sub-section title</label><br>
                    <input type="text" id="s{{ $i }}_{{ $j }}_title" name="sections[{{ $i }}][subsections][{{ $j }}][title]" value="{{ $sub['title'] ?? '' }}" size="60" maxlength="255"></p>
                <p><label for="s{{ $i }}_{{ $j }}_lo">Sub-section LO</label><br>
                    <textarea id="s{{ $i }}_{{ $j }}_lo" name="sections[{{ $i }}][subsections][{{ $j }}][lo]" rows="2" cols="60">{{ $sub['lo'] ?? '' }}</textarea></p>
                <p><label for="s{{ $i }}_{{ $j }}_q">Question</label><br>
                    <textarea id="s{{ $i }}_{{ $j }}_q" name="sections[{{ $i }}][subsections][{{ $j }}][question]" rows="4" cols="60">{{ $sub['question'] ?? '' }}</textarea></p>
            </fieldset>
        @endforeach

        <button type="submit" name="action" value="add_subsection_{{ $i }}">Add sub-section to section {{ $i + 1 }}</button>
    </fieldset>
@endforeach

<p><button type="submit" name="action" value="add_section">Add section</button></p>
<p><small>"Add" buttons save what you typed and show a new empty block.</small></p>
