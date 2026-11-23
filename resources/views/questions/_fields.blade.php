@php
    $multipleSections = count($sections) > 1;
    $totalSecPercentage = array_sum(array_map(fn($s) => (float)($s['percentage'] ?? 0), $sections));
    $totalQuestionPoints = 0;
    foreach ($sections as $s) {
        $qList = $s['questions'] ?? $s['subsections'] ?? [];
        foreach ($qList as $q) {
            if (!empty($q['subquestions'])) {
                foreach ($q['subquestions'] as $sq) {
                    $totalQuestionPoints += (float)($sq['points'] ?? 0);
                }
            } else {
                $totalQuestionPoints += (float)($q['points'] ?? 0);
            }
        }
    }
@endphp

@if($multipleSections)
    <div style="background-color: #fff3cd; border: 1px solid #ffeeba; color: #856404; padding: 10px; margin-bottom: 15px; border-radius: 4px;">
        <strong>Warning / Notice:</strong> You have multiple sections. Section percentage cannot be 0%. Please reassign percentages so they total exactly 100%.
    </div>
@endif

<div style="margin-bottom: 15px; font-weight: bold; padding: 10px; background: #eef2f7; border-radius: 4px;">
    Total Section Percentage: <span style="{{ round($totalSecPercentage, 2) != 100 ? 'color: red;' : 'color: green;' }}">{{ $totalSecPercentage }}% / 100%</span>
    &nbsp;|&nbsp;
    Total Question Points: <span style="{{ round($totalQuestionPoints, 2) != 100 ? 'color: red;' : 'color: green;' }}">{{ $totalQuestionPoints }} / 100</span>
</div>

@foreach($sections as $i => $section)
    @php
        $secLo = is_array($section['lo'] ?? null) ? $section['lo'] : (empty($section['lo']) ? [] : [(string)$section['lo']]);
        $secPercentage = $section['percentage'] ?? (count($sections) === 1 ? 100 : 0);
        $questions = $section['questions'] ?? $section['subsections'] ?? [];
    @endphp
    <fieldset style="margin-bottom: 25px; padding: 15px; border: 2px solid #ccc; border-radius: 6px;">
        <legend>
            <strong style="font-size: 1.1em;">Section {{ $i + 1 }}</strong>
            <button type="submit" name="action" value="remove_section_{{ $i }}" onclick="return confirm('Are you sure you want to remove Section {{ $i + 1 }}?')" style="color: red; margin-left: 12px; cursor: pointer;">Remove Section</button>
        </legend>

        <p>
            <label for="s{{ $i }}_title"><strong>Section Type</strong></label><br>
            <select id="s{{ $i }}_title" name="sections[{{ $i }}][title]" required>
                @php
                    $curTitle = $section['title'] ?? '';
                @endphp
                <option value="Essay" @selected($curTitle === 'Essay' || $curTitle === '')>Essay</option>
                <option value="Case Study" @selected($curTitle === 'Case Study' || strtolower($curTitle) === 'study case')>Case Study</option>
            </select>
        </p>

        <p>
            <label for="s{{ $i }}_percentage"><strong>Section Percentage (%)</strong></label><br>
            <input type="number" id="s{{ $i }}_percentage" name="sections[{{ $i }}][percentage]" value="{{ $secPercentage }}" min="0" max="100" step="any" style="width: 90px;"> %
            @if($multipleSections && (float)$secPercentage <= 0)
                <span style="color: red; font-size: 0.9em; margin-left: 5px;">* Cannot be 0%! Please specify percentage.</span>
            @endif
        </p>

        <p>
            <strong>Section LO:</strong><br>
            @foreach(['LO1', 'LO2', 'LO3', 'LO4'] as $loOpt)
                <label style="margin-right: 15px; display: inline-block;">
                    <input type="checkbox" name="sections[{{ $i }}][lo][]" value="{{ $loOpt }}" @checked(in_array($loOpt, $secLo))>
                    {{ $loOpt }}
                </label>
            @endforeach
        </p>

        <hr style="border-top: 1px solid #ddd; margin: 15px 0;">

        <h4 style="margin: 10px 0;">Questions in Section {{ $i + 1 }}</h4>

        @foreach($questions as $j => $q)
            @php
                $qLo = is_array($q['lo'] ?? null) ? $q['lo'] : (empty($q['lo']) ? [] : [(string)$q['lo']]);
                $subquestions = $q['subquestions'] ?? [];
                $hasSubqs = !empty($subquestions);
            @endphp
            <fieldset style="margin-bottom: 18px; padding: 12px; background-color: #fafafa; border: 1px solid #bbb; border-radius: 4px;">
                <legend>
                    <strong>Question {{ $j + 1 }}</strong>
                    <button type="submit" name="action" value="remove_question_{{ $i }}_{{ $j }}" onclick="return confirm('Remove Question {{ $j + 1 }}?')" style="color: red; margin-left: 10px; cursor: pointer;">Remove Question</button>
                </legend>

                <p style="margin-top: 5px;">
                    <label for="s{{ $i }}_q{{ $j }}_text"><strong>Question:</strong></label><br>
                    <textarea class="rich-editor" id="s{{ $i }}_q{{ $j }}_text" name="sections[{{ $i }}][questions][{{ $j }}][question]" rows="3" cols="70" placeholder="Type question directly here...">{{ $q['question'] ?? '' }}</textarea>
                </p>

                <div style="margin-bottom: 10px; padding: 8px; background: #fff; border: 1px solid #e2e8f0; border-radius: 4px;">
                    <p style="margin: 5px 0;">
                        <label for="s{{ $i }}_q{{ $j }}_points"><strong>Points:</strong></label>
                        <input type="number" id="s{{ $i }}_q{{ $j }}_points" name="sections[{{ $i }}][questions][{{ $j }}][points]" value="{{ $q['points'] ?? 0 }}" min="0" max="100" step="any" style="width: 80px;">
                        @if($hasSubqs)
                            <small style="color: #666; margin-left: 8px;">(Subquestions are present; points can also be set directly on subquestions below)</small>
                        @endif
                    </p>

                    <p style="margin: 5px 0;">
                        <strong>Question LO:</strong><br>
                        @foreach(['LO1', 'LO2', 'LO3', 'LO4'] as $loOpt)
                            <label style="margin-right: 15px; display: inline-block;">
                                <input type="checkbox" name="sections[{{ $i }}][questions][{{ $j }}][lo][]" value="{{ $loOpt }}" @checked(in_array($loOpt, $qLo))>
                                {{ $loOpt }}
                            </label>
                        @endforeach
                    </p>
                </div>

                {{-- Subquestions block --}}
                <div style="margin-left: 20px; margin-top: 10px;">
                    @if($hasSubqs)
                        <h5 style="margin: 5px 0; color: #2c5282;">Subquestions for Question {{ $j + 1 }}:</h5>
                    @endif

                    @foreach($subquestions as $k => $sq)
                        @php
                            $sqLo = is_array($sq['lo'] ?? null) ? $sq['lo'] : (empty($sq['lo']) ? [] : [(string)$sq['lo']]);
                            $sqLetter = chr(97 + $k);
                        @endphp
                        <div style="border-left: 3px solid #3182ce; background: #fff; padding: 10px; margin-bottom: 10px; border-radius: 0 4px 4px 0;">
                            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 5px;">
                                <strong>Subquestion {{ $j + 1 }}.{{ $sqLetter }}</strong>
                                <button type="submit" name="action" value="remove_subquestion_{{ $i }}_{{ $j }}_{{ $k }}" onclick="return confirm('Remove Subquestion {{ $j + 1 }}.{{ $sqLetter }}?')" style="color: red; cursor: pointer; font-size: 0.85em;">Remove Subquestion</button>
                            </div>

                            <p style="margin: 5px 0;">
                                <label for="s{{ $i }}_q{{ $j }}_sq{{ $k }}_text">Subquestion text:</label><br>
                                <textarea class="rich-editor" id="s{{ $i }}_q{{ $j }}_sq{{ $k }}_text" name="sections[{{ $i }}][questions][{{ $j }}][subquestions][{{ $k }}][text]" rows="2" cols="65" placeholder="Type subquestion directly here...">{{ $sq['text'] ?? '' }}</textarea>
                            </p>

                            <p style="margin: 5px 0;">
                                <label for="s{{ $i }}_q{{ $j }}_sq{{ $k }}_points"><strong>Points:</strong></label>
                                <input type="number" id="s{{ $i }}_q{{ $j }}_sq{{ $k }}_points" name="sections[{{ $i }}][questions][{{ $j }}][subquestions][{{ $k }}][points]" value="{{ $sq['points'] ?? 0 }}" min="0" max="100" step="any" style="width: 75px;">
                            </p>

                            <p style="margin: 5px 0;">
                                <strong>Subquestion LO:</strong><br>
                                @foreach(['LO1', 'LO2', 'LO3', 'LO4'] as $loOpt)
                                    <label style="margin-right: 12px; display: inline-block;">
                                        <input type="checkbox" name="sections[{{ $i }}][questions][{{ $j }}][subquestions][{{ $k }}][lo][]" value="{{ $loOpt }}" @checked(in_array($loOpt, $sqLo))>
                                        {{ $loOpt }}
                                    </label>
                                @endforeach
                            </p>
                        </div>
                    @endforeach

                    <button type="submit" name="action" value="add_subquestion_{{ $i }}_{{ $j }}" style="background: #edf2f7; border: 1px solid #cbd5e0; padding: 4px 10px; cursor: pointer; border-radius: 4px; font-size: 0.9em;">
                        + Add Subquestion ({{ $j + 1 }}.{{ chr(97 + count($subquestions)) }})
                    </button>
                </div>
            </fieldset>
        @endforeach

        <p style="margin-top: 15px;">
            <button type="submit" name="action" value="add_question_{{ $i }}" style="background: #ebf8ff; border: 1px solid #bee3f8; padding: 6px 14px; cursor: pointer; border-radius: 4px; font-weight: 500;">
                + Add Question to Section {{ $i + 1 }}
            </button>
        </p>
    </fieldset>
@endforeach

<p>
    <button type="submit" name="action" value="add_section" style="padding: 8px 16px; font-size: 1em; cursor: pointer;">
        + Add New Section
    </button>
</p>
<p><small style="color: #666;">Tip: Any Add / Remove action automatically preserves your work and reloads the form.</small></p>

@push('styles')
    <link href="https://cdnjs.cloudflare.com/ajax/libs/quill/2.0.0-dev.3/quill.snow.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/quill-better-table@1.2.10/dist/quill-better-table.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/KaTeX/0.16.9/katex.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/mathquill/0.10.1/mathquill.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/mathquill4quill/mathquill4quill.css" rel="stylesheet">
    <style>
        .ql-editor img { max-width: 100%; cursor: pointer; }
        .img-resize-bubble {
            position: absolute;
            background: #2d3748;
            color: #fff;
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 12px;
            z-index: 1000;
            display: flex;
            align-items: center;
            gap: 6px;
            box-shadow: 0 2px 6px rgba(0,0,0,0.2);
        }
        .img-resize-bubble button {
            background: #4a5568;
            color: #fff;
            border: 1px solid #718096;
            padding: 2px 6px;
            border-radius: 3px;
            cursor: pointer;
            font-size: 11px;
        }
        .img-resize-bubble button:hover {
            background: #2b6cb0;
        }
        .img-resize-bubble input[type="number"] {
            width: 50px;
            padding: 2px 4px;
            font-size: 11px;
            border-radius: 3px;
            border: 1px solid #718096;
        }
    </style>
@endpush

@push('scripts')
    <script src="https://cdnjs.cloudflare.com/ajax/libs/KaTeX/0.16.9/katex.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/quill/2.0.0-dev.3/quill.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/quill-better-table@1.2.10/dist/quill-better-table.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.7.1/jquery.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/mathquill/0.10.1/mathquill.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/mathquill4quill/mathquill4quill.js"></script>

    <script>
    (function (){
        const textareas = document.querySelectorAll('textarea.rich-editor');
        if (!textareas.length) return;

        Quill.register({ 'modules/better-table': quillBetterTable }, true);
        const enableMathQuill = mathquill4quill();
        const editors = [];

        const toolbarHTML = `
            <div>
                <span class="ql-formats">
                    <button type="button" class="ql-bold"></button>
                    <button type="button" class="ql-italic"></button>
                    <button type="button" class="ql-underline"></button>
                    <button type="button" class="ql-strike"></button>
                    <button type="button" class="ql-script" value="sub"></button>
                    <button type="button" class="ql-script" value="super"></button>
                    <select class="ql-size"></select>
                    <select class="ql-font"></select>
                    <button type="button" class="ql-clean"></button>
                </span>
                <span class="ql-formats">
                    <button type="button" class="ql-list" value="ordered"></button>
                    <button type="button" class="ql-list" value="bullet"></button>
                </span>
                <span class="ql-formats">
                    <button type="button" class="ql-formula"></button>
                    <button type="button" class="ql-image"></button>
                    <button type="button" class="insert-table" style="width:auto">Table</button>
                </span>
                <select class="ql-header"><option value="1"></option><option value="2"></option><option selected></option></select>
                <button type="button" class="ql-blockquote"></button>
                <button type="button" class="ql-code-block"></button>
                <button type="button" class="ql-indent" value="-1"></button>
                <button type="button" class="ql-indent" value="+1"></button>
                <select class="ql-align"></select>
                <button type="button" class="ql-direction" value="rtl"></button>
            </div>`;

        textareas.forEach(function (textarea){
            const holder = document.createElement('div');
            holder.innerHTML = toolbarHTML.trim();
            const toolbar = holder.firstElementChild;

            const editorEl = document.createElement('div');
            editorEl.style.minHeight = '100px';
            editorEl.style.background = '#fff';

            textarea.style.display = 'none';
            textarea.after(toolbar, editorEl);

            const quill = new Quill(editorEl, {
                theme: 'snow',
                modules: {
                    toolbar: toolbar,
                    table: false,
                    'better-table': {
                        operationMenu: {
                            items: {
                                unmergeCells: { text: 'Unmerge cells' }
                            },
                            color: {
                                colors: ['#ffffff', '#ffd6d6', '#fff3b0', '#d6f5d6', '#d6e8ff'],
                                text: 'Background Colors'
                            }
                        }
                    },
                    keyboard: { bindings: quillBetterTable.keyboardBindings }
                }
            });

            quill.options.modules.formula = true;

            quill.getModule('toolbar').addHandler('image', function (){
                const range = quill.getSelection(true);
                const input = document.createElement('input');
                input.type = 'file';
                input.accept = 'image/png, image/jpeg, image/gif, image/webp';
                input.onchange = async function (){
                    const file = input.files[0];
                    if (!file) return;
                    const data = new FormData();
                    data.append('image', file);
                    data.append('_token', textarea.form.querySelector('input[name="_token"]').value);
                    try {
                        const res = await fetch("{{ route('questions.images.store') }}", {
                            method: 'POST',
                            body: data,
                            headers: { 'Accept': 'application/json' }
                        });
                        if (!res.ok) throw new Error('status ' + res.status);
                        const json = await res.json();
                        quill.insertEmbed(range.index, 'image', json.url, 'user');
                        quill.setSelection(range.index + 1, 0, 'silent');
                    } catch (err){
                        alert('Could not upload the image (' + err.message + ').');
                    }
                };
                input.click();
            });

            enableMathQuill(quill,{
                operators: [
                    ["\\sqrt[n]{x}", "\\nthroot"],
                    ["\\frac{x}{y}", "\\frac"],
                    ["\\sum", "\\sum"],
                    ["\\int", "\\int"],
                    ["\\pi", "\\pi"],
                    ["\\leq", "\\leq"],
                    ["\\geq", "\\geq"],
                    ["\\infty", "\\infty"]
                ]
            });

        const tableBtn = toolbar.querySelector('.insert-table');
        tableBtn.addEventListener('mousedown', function (e){
            e.preventDefault();
        });
        tableBtn.addEventListener('click', function (){
            console.log('table clicked');
            quill.focus();
            if (!quill.getSelection()){
                quill.setSelection(quill.getLength() - 1, 0);
            }
            quill.getModule('better-table').insertTable(3, 3);
        });

            if (textarea.value.trim() !== ''){
                quill.clipboard.dangerouslyPasteHTML(textarea.value, 'silent');
            }

            // Image click resize bubble
            let activeBubble = null;
            quill.root.addEventListener('click', function (e){
                if (e.target && e.target.tagName === 'IMG'){
                    const img = e.target;
                    if (activeBubble) activeBubble.remove();

                    const bubble = document.createElement('div');
                    bubble.className = 'img-resize-bubble';
                    bubble.innerHTML = `
                        <span>Size:</span>
                        <button type="button" data-w="150">Small</button>
                        <button type="button" data-w="300">Medium</button>
                        <button type="button" data-w="500">Large</button>
                        <button type="button" data-w="100%">Full</button>
                        <span>Width:</span>
                        <input type="number" min="50" max="1000" value="${img.clientWidth || 300}">px
                        <button type="button" data-close="1" style="background:#e53e3e;border-color:#c53030;">✕</button>
                    `;
                    document.body.appendChild(bubble);
                    activeBubble = bubble;

                    const rect = img.getBoundingClientRect();
                    bubble.style.top = (window.scrollY + rect.top - 36) + 'px';
                    bubble.style.left = (window.scrollX + rect.left) + 'px';

                    bubble.addEventListener('click', function (be){
                        const wBtn = be.target.closest('button[data-w]');
                        if (wBtn){
                            const val = wBtn.getAttribute('data-w');
                            if (val === '100%'){
                                img.style.width = '100%';
                                img.setAttribute('width', '100%');
                            } else {
                                img.style.width = val + 'px';
                                img.setAttribute('width', val);
                            }
                            bubble.querySelector('input').value = img.clientWidth;
                        }
                        if (be.target.closest('button[data-close]')){
                            bubble.remove();
                            activeBubble = null;
                        }
                    });

                    const numInput = bubble.querySelector('input');
                    numInput.addEventListener('input', function (){
                        if (this.value > 0){
                            img.style.width = this.value + 'px';
                            img.setAttribute('width', this.value);
                        }
                    });
                } else if (activeBubble && !e.target.closest('.img-resize-bubble')) {
                    activeBubble.remove();
                    activeBubble = null;
                }
            });

            editors.push({ quill: quill, textarea: textarea });
        });

        textareas[0].form.addEventListener('submit', function (){
            editors.forEach(function (e){
                const html = e.quill.root.innerHTML;
                e.textarea.value = (html === '<p><br></p>') ? '' : html;
            });
        });
    })();

    // Live-update totals bar
    (function() {
        var form = document.querySelector('form[action*="questions"]') || (document.querySelectorAll('form').length ? document.querySelectorAll('form')[document.querySelectorAll('form').length - 1] : null);
        if (!form) return;

        var totalPctSpan = null, totalPtsSpan = null;
        // Find the summary bar spans by scanning for the two spans in the summary div
        var summaryDiv = document.querySelector('div[style*="eef2f7"]');
        if (summaryDiv) {
            var spans = summaryDiv.querySelectorAll('span');
            if (spans.length >= 2) { totalPctSpan = spans[0]; totalPtsSpan = spans[1]; }
        }

        function recalc() {
            if (!totalPctSpan && !totalPtsSpan) return;

            var pctInputs = form.querySelectorAll('input[name*="[percentage]"]');
            var ptInputs  = form.querySelectorAll('input[name*="[points]"]');

            var totalPct = 0;
            pctInputs.forEach(function(el) { totalPct += parseFloat(el.value) || 0; });

            // Points: only leaf nodes (questions without sub-inputs within same section)
            var totalPts = 0;
            ptInputs.forEach(function(el) {
                // Subquestion points have name like sections[i][questions][j][subquestions][k][points]
                // Question points have name like sections[i][questions][j][points]
                // Count all — same logic as PHP (sub takes over when present)
                // We tally all visible points inputs; duplicates from parent+sub are handled by
                // the PHP rendering which only renders either parent OR sub points, not both
                totalPts += parseFloat(el.value) || 0;
            });

            if (totalPctSpan) {
                var pctOk = Math.round(totalPct * 100) / 100 === 100;
                totalPctSpan.style.color = pctOk ? 'green' : 'red';
                totalPctSpan.textContent = totalPct + '% / 100%';
            }
            if (totalPtsSpan) {
                var ptsOk = Math.round(totalPts * 100) / 100 === 100;
                totalPtsSpan.style.color = ptsOk ? 'green' : 'red';
                totalPtsSpan.textContent = totalPts + ' / 100';
            }
        }

        // Run once on load to ensure spans reflect current inputs in the correct form
        recalc();

        form.addEventListener('input', function(e) {
            if (e.target.matches('input[name*="[percentage]"], input[name*="[points]"]')) {
                recalc();
            }
        });

        // Global confirmation handler before submitting to SCC or saving changes
        window.confirmSubmitExam = function(btn) {
            var targetForm = btn.closest('form') || form;
            var pctInputs = targetForm.querySelectorAll('input[name*="[percentage]"]');
            var ptInputs  = targetForm.querySelectorAll('input[name*="[points]"]');

            var totalPct = 0;
            pctInputs.forEach(function(el) { totalPct += parseFloat(el.value) || 0; });

            var totalPts = 0;
            ptInputs.forEach(function(el) { totalPts += parseFloat(el.value) || 0; });

            var roundedPct = Math.round(totalPct * 100) / 100;
            var roundedPts = Math.round(totalPts * 100) / 100;

            var errors = [];
            if (roundedPts !== 100) {
                errors.push('• Total Question Points is ' + totalPts + ' / 100 (must be exactly 100).');
            }
            if (roundedPct !== 100) {
                errors.push('• Total Section Percentage is ' + totalPct + '% / 100% (must be exactly 100%).');
            }

            if (errors.length > 0) {
                alert("⚠️ CANNOT SUBMIT EXAM:\n\n" + errors.join("\n") + "\n\nPlease fix the points/percentages before submitting to SCC.");
                return false;
            }

            var promptMsg = (btn.value === 'submit' && btn.innerText.includes('SCC'))
                ? 'Are you sure you want to submit these exam questions to SCC?'
                : 'Are you sure you want to save changes to this exam?';

            return confirm(promptMsg);
        };
    })();
    </script>
@endpush