@php
    $multipleSections = count($sections) > 1;
    $totalSecPercentage = array_sum(array_map(fn($s) => (float)($s['percentage'] ?? 0), $sections));
    $totalQuestionPoints = 0;
    foreach ($sections as $s) {
        $qList = $s['questions'] ?? $s['subsections'] ?? [];
        foreach ($qList as $q) {
            $totalQuestionPoints += (float)($q['points'] ?? 0);
        }
    }
@endphp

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
    <fieldset class="js-section-box" data-sec-num="{{ $i + 1 }}" style="margin-bottom: 25px; padding: 8px 15px 15px 15px; border: 2px solid #ccc; border-radius: 6px;">
        <legend>
            <strong style="font-size: 1.1em;">Section {{ $i + 1 }}</strong>
            <button type="submit" name="action" value="remove_section_{{ $i }}" onclick="return confirm('Are you sure you want to remove Section {{ $i + 1 }}?')" style="color: red; margin-left: 12px; cursor: pointer;">Remove Section</button>
        </legend>

        <p style="margin-top: 4px;">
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
            <span class="js-sec-zero-warning" style="color: red; font-size: 0.9em; margin-left: 5px; {{ ($multipleSections && (float)$secPercentage <= 0) ? '' : 'display: none;' }}">* Cannot be 0%! Please specify percentage.</span>
        </p>

        <p>
            <strong>Section LO: <span style="color: red;">*</span></strong><br>
            @foreach(['LO1', 'LO2', 'LO3', 'LO4'] as $loOpt)
                <label style="margin-right: 15px; display: inline-block;">
                    <input type="checkbox" class="js-section-lo" name="sections[{{ $i }}][lo][]" value="{{ $loOpt }}" @checked(in_array($loOpt, $secLo))>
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
                $qPts = (float) ($q['points'] ?? 0);
                $sqPtsSum = array_sum(array_map(fn($sq) => (float)($sq['points'] ?? 0), $subquestions));
            @endphp
            <fieldset class="js-question-box" data-sec-num="{{ $i + 1 }}" data-q-num="{{ $j + 1 }}" style="margin-bottom: 18px; padding: 12px; background-color: #fafafa; border: 1px solid #bbb; border-radius: 4px;">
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
                        <input type="number" class="js-question-points" id="s{{ $i }}_q{{ $j }}_points" name="sections[{{ $i }}][questions][{{ $j }}][points]" value="{{ $q['points'] ?? 0 }}" min="0.01" max="100" step="any" required style="width: 80px;">
                        @if($hasSubqs)
                            <small style="color: #666; margin-left: 8px;">(Subquestions below must each be &gt; 0 and total exactly this Question's points)</small>
                        @endif
                    </p>

                    <p style="margin: 5px 0;">
                        <strong>Question LO: <span style="color: red;">*</span></strong><br>
                        @foreach(['LO1', 'LO2', 'LO3', 'LO4'] as $loOpt)
                            @php $loAllowed = in_array($loOpt, $secLo); @endphp
                            <label style="margin-right: 15px; display: inline-block; {{ $loAllowed ? '' : 'opacity: 0.45; cursor: not-allowed;' }}">
                                <input type="checkbox" class="js-question-lo" name="sections[{{ $i }}][questions][{{ $j }}][lo][]" value="{{ $loOpt }}" @checked($loAllowed && in_array($loOpt, $qLo)) @disabled(!$loAllowed)>
                                {{ $loOpt }}
                            </label>
                        @endforeach
                    </p>
                </div>

                {{-- Subquestions block --}}
                <div style="margin-left: 20px; margin-top: 10px;">
                    @if($hasSubqs)
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px;">
                            <h5 style="margin: 5px 0; font-size: 0.95em; color: #2c5282;">Subquestions for Question {{ $j + 1 }}:</h5>
                            <span class="js-subq-total" style="font-size: 0.95em; font-weight: bold; color: {{ ($qPts > 0 && round($sqPtsSum, 2) == round($qPts, 2)) ? 'green' : 'red' }};">
                                Subquestion Points: {{ $sqPtsSum }} / {{ $qPts }}
                            </span>
                        </div>
                    @endif

                    @foreach($subquestions as $k => $sq)
                        @php
                            $sqLo = is_array($sq['lo'] ?? null) ? $sq['lo'] : (empty($sq['lo']) ? [] : [(string)$sq['lo']]);
                            $sqLetter = chr(97 + $k);
                        @endphp
                        <div class="js-subquestion-box" data-sq-letter="{{ $sqLetter }}" style="border-left: 3px solid #3182ce; background: #fff; padding: 10px; margin-bottom: 10px; border-radius: 0 4px 4px 0;">
                            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 5px;">
                                <strong>Subquestion {{ $j + 1 }}.{{ $sqLetter }}</strong>
                                <button type="submit" name="action" value="remove_subquestion_{{ $i }}_{{ $j }}_{{ $k }}" onclick="return confirm('Remove Subquestion {{ $j + 1 }}.{{ $sqLetter }}?')" style="color: red; cursor: pointer; font-size: 0.85em;">Remove Subquestion</button>
                            </div>

                            <p style="margin: 5px 0;">
                                <label for="s{{ $i }}_q{{ $j }}_sq{{ $k }}_text">Subquestion text:</label><br>
                                <textarea class="rich-editor" id="s{{ $i }}_q{{ $j }}_sq{{ $k }}_text" name="sections[{{ $i }}][questions][{{ $j }}][subquestions][{{ $k }}][text]" rows="2" cols="65" placeholder="Type subquestion directly here...">{{ $sq['text'] ?? '' }}</textarea>
                            </p>

                            <p style="margin: 5px 0;">
                                <label for="s{{ $i }}_q{{ $j }}_sq{{ $k }}_points"><strong>Points: <span style="color: red;">*</span></strong></label>
                                <input type="number" class="js-subquestion-points" id="s{{ $i }}_q{{ $j }}_sq{{ $k }}_points" name="sections[{{ $i }}][questions][{{ $j }}][subquestions][{{ $k }}][points]" value="{{ $sq['points'] ?? 0 }}" min="0.01" max="100" step="any" required style="width: 75px;">
                            </p>

                            <p style="margin: 5px 0;">
                                <strong>Subquestion LO: <span style="color: red;">*</span></strong><br>
                                @foreach(['LO1', 'LO2', 'LO3', 'LO4'] as $loOpt)
                                    @php $sqLoAllowed = in_array($loOpt, $secLo) && in_array($loOpt, $qLo); @endphp
                                    <label style="margin-right: 12px; display: inline-block; {{ $sqLoAllowed ? '' : 'opacity: 0.45; cursor: not-allowed;' }}">
                                        <input type="checkbox" class="js-subquestion-lo" name="sections[{{ $i }}][questions][{{ $j }}][subquestions][{{ $k }}][lo][]" value="{{ $loOpt }}" @checked($sqLoAllowed && in_array($loOpt, $sqLo)) @disabled(!$sqLoAllowed)>
                                        {{ $loOpt }}
                                    </label>
                                @endforeach
                            </p>
                        </div>
                    @endforeach

                    <button type="submit" name="action" value="add_subquestion_{{ $i }}_{{ $j }}" class="bm-btn-neutral" style="padding: 4px 10px; font-size: 0.9em;">
                        + Add Subquestion ({{ $j + 1 }}.{{ chr(97 + count($subquestions)) }})
                    </button>
                </div>
            </fieldset>
        @endforeach

        <p style="margin-top: 15px;">
            <button type="submit" name="action" value="add_question_{{ $i }}" class="bm-btn-neutral" style="padding: 6px 14px;">
                + Add Question to Section {{ $i + 1 }}
            </button>
        </p>
    </fieldset>
@endforeach

<p>
    <button type="submit" name="action" value="add_section" class="bm-btn-neutral" style="padding: 8px 16px; font-size: 1em; cursor: pointer;">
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
        .ql-editor { font-size: 12pt; }
        .ql-snow .ql-picker.ql-size .ql-picker-label:not([data-value])::before {
            content: '12pt' !important;
        }
        .ql-snow .ql-picker.ql-size .ql-picker-item:not([data-value]) {
            display: none;
        }
        .ql-snow .ql-picker.ql-size .ql-picker-label[data-value]::before,
        .ql-snow .ql-picker.ql-size .ql-picker-item[data-value]::before {
            content: attr(data-value) !important;
        }
        .ql-snow .ql-picker.ql-font { width: 155px; }
        .ql-snow .ql-picker.ql-font .ql-picker-label { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; padding-right: 18px; }
        .ql-snow .ql-picker.ql-font .ql-picker-label[data-value]::before,
        .ql-snow .ql-picker.ql-font .ql-picker-item[data-value]::before {
            content: attr(data-value) !important;
        }
    </style>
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
        const FontStyle = Quill.import('attributors/style/font');
        FontStyle.whitelist = ['Times New Roman', 'Georgia', 'Verdana', 'Tahoma', 'Courier New'];
        Quill.register(FontStyle, true);
        const SizeStyle = Quill.import('attributors/style/size');
        SizeStyle.whitelist = ['8pt', '9pt', '10pt', '12pt', '14pt', '16pt', '18pt', '20pt', '24pt'];
        Quill.register(SizeStyle, true);
        const enableMathQuill = mathquill4quill();
        const editors = [];

        function blockImagePaste(e){
            const dt = e.clipboardData || e.dataTransfer;
            if (!dt) return;

            const hasImageFile = Array.from(dt.files || []).some(f => f.type.startsWith('image/'));
            const html = dt.getData ? dt.getData('text/html') : '';
            const hasImgTag = /<img\b/i.test(html);

            if (!hasImageFile && !hasImgTag) return;

            e.preventDefault();
            e.stopPropagation();

            const message = 'Pasting or dragging images into the editor is not allowed. '
                + 'Please save the image to your computer and upload it manually using the image button in the toolbar.';
            if (typeof window.showBinusModal === 'function'){
                window.showBinusModal({
                    title: 'Image Paste Not Allowed',
                    message: message,
                    confirmText: 'OK'
                });
            } else {
                alert(message);
            }
        }

        const toolbarHTML = `
            <div>
                <span class="ql-formats">
                    <button type="button" class="ql-bold"></button>
                    <button type="button" class="ql-italic"></button>
                    <button type="button" class="ql-underline"></button>
                    <button type="button" class="ql-strike"></button>
                    <button type="button" class="ql-script" value="sub"></button>
                    <button type="button" class="ql-script" value="super"></button>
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
                <span class="ql-formats">
                    <select class="ql-font">
                        <option selected></option>
                        <option value="Times New Roman">Times New Roman</option>
                        <option value="Georgia">Georgia</option>
                        <option value="Verdana">Verdana</option>
                        <option value="Tahoma">Tahoma</option>
                        <option value="Courier New">Courier New</option>
                    </select>
                    <select class="ql-size">
                        <option value="8pt">8pt</option>
                        <option value="9pt">9pt</option>
                        <option value="10pt">10pt</option>
                        <option value="12pt">12pt</option>
                        <option selected></option>
                        <option value="14pt">14pt</option>
                        <option value="16pt">16pt</option>
                        <option value="18pt">18pt</option>
                        <option value="20pt">20pt</option>
                        <option value="24pt">24pt</option>
                    </select>
                    <select class="ql-header">
                        <option value="1"></option>
                        <option value="2"></option>
                        <option value="3"></option>
                        <option value="4"></option>
                        <option selected></option>
                    </select>
                </span>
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

            // Block pasted / dropped images
            editorEl.addEventListener('paste', blockImagePaste, true);
            editorEl.addEventListener('drop', blockImagePaste, true);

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

        window.syncExamQuillEditors = function (){
            editors.forEach(function (e){
                const html = e.quill.root.innerHTML;
                e.textarea.value = (html === '<p><br></p>') ? '' : html;
            });
        };
        textareas[0].form.addEventListener('submit', window.syncExamQuillEditors);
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

        function autoBalancePercentages(changedInput) {
            var pctInputs = Array.from(form.querySelectorAll('input[name*="[percentage]"]'));
            if (pctInputs.length < 2) return;

            var val = parseFloat(changedInput.value);
            if (isNaN(val)) return;
            if (val < 0) { val = 0; changedInput.value = 0; }
            if (val > 100) { val = 100; changedInput.value = 100; }

            var idx = pctInputs.indexOf(changedInput);
            if (idx === -1) return;

            if (pctInputs.length === 2) {
                var otherIdx = idx === 0 ? 1 : 0;
                pctInputs[otherIdx].value = Math.round((100 - val) * 100) / 100;
            } else {
                // Adjust the next section (wrapping around) by subtracting remaining from 100
                var targetIdx = (idx + 1) % pctInputs.length;
                var otherSum = 0;
                pctInputs.forEach(function(el, i) {
                    if (i !== idx && i !== targetIdx) {
                        otherSum += parseFloat(el.value) || 0;
                    }
                });
                var remainder = Math.round((100 - val - otherSum) * 100) / 100;
                if (remainder < 0) remainder = 0;
                pctInputs[targetIdx].value = remainder;
            }
        }

        function recalc() {
            var pctInputs = form.querySelectorAll('input[name*="[percentage]"]');
            var qPtInputs = form.querySelectorAll('input.js-question-points');

            var totalPct = 0;
            pctInputs.forEach(function(el) { totalPct += parseFloat(el.value) || 0; });
            totalPct = Math.round(totalPct * 100) / 100;

            var totalPts = 0;
            qPtInputs.forEach(function(el) { totalPts += parseFloat(el.value) || 0; });
            totalPts = Math.round(totalPts * 100) / 100;

            if (totalPctSpan) {
                var pctOk = totalPct === 100;
                totalPctSpan.style.color = pctOk ? 'green' : 'red';
                totalPctSpan.textContent = totalPct + '% / 100%';
            }
            if (totalPtsSpan) {
                var ptsOk = totalPts === 100;
                totalPtsSpan.style.color = ptsOk ? 'green' : 'red';
                totalPtsSpan.textContent = totalPts + ' / 100';
            }

            var secBoxes = form.querySelectorAll('.js-section-box');
            var hasMultipleSections = secBoxes.length > 1;
            secBoxes.forEach(function(secBox) {
                var zeroWarn = secBox.querySelector('.js-sec-zero-warning');
                if (!zeroWarn) return;
                var pctInput = secBox.querySelector('input[name*="[percentage]"]');
                var secPct = parseFloat(pctInput?.value) || 0;
                zeroWarn.style.display = (hasMultipleSections && secPct <= 0) ? 'inline' : 'none';
            });

            // Update per-question subquestion point totals
            form.querySelectorAll('.js-question-box').forEach(function(qBox) {
                var subqBadge = qBox.querySelector('.js-subq-total');
                if (!subqBadge) return;

                var qPtInput = qBox.querySelector('input.js-question-points');
                var qPts = Math.round(((parseFloat(qPtInput?.value) || 0) * 100)) / 100;
                var subPtsInputs = qBox.querySelectorAll('input.js-subquestion-points');
                var subSum = 0;
                var allSubPositive = true;
                subPtsInputs.forEach(function(el) {
                    var v = parseFloat(el.value) || 0;
                    if (v <= 0) allSubPositive = false;
                    subSum += v;
                });
                subSum = Math.round(subSum * 100) / 100;

                var subOk = qPts > 0 && allSubPositive && subSum === qPts;
                subqBadge.style.color = subOk ? 'green' : 'red';
                subqBadge.textContent = 'Subquestion Points: ' + subSum + ' / ' + qPts;
            });
        }

        function syncQuestionLoAvailability(qBox) {
            var allowed = new Set();
            qBox.querySelectorAll('input.js-question-lo:checked:not(:disabled)').forEach(function(cb) {
                allowed.add(cb.value);
            });

            qBox.querySelectorAll('input.js-subquestion-lo').forEach(function(cb) {
                var isAllowed = allowed.has(cb.value);
                cb.disabled = !isAllowed;
                if (!isAllowed) {
                    cb.checked = false;
                }
                var label = cb.closest('label');
                if (label) {
                    label.style.opacity = isAllowed ? '1' : '0.45';
                    label.style.cursor = isAllowed ? 'pointer' : 'not-allowed';
                }
            });
        }

        function syncSectionLoAvailability(secBox) {
            var allowed = new Set();
            secBox.querySelectorAll('input.js-section-lo:checked').forEach(function(cb) {
                allowed.add(cb.value);
            });

            secBox.querySelectorAll('input.js-question-lo').forEach(function(cb) {
                var isAllowed = allowed.has(cb.value);
                cb.disabled = !isAllowed;
                if (!isAllowed) {
                    cb.checked = false;
                }
                var label = cb.closest('label');
                if (label) {
                    label.style.opacity = isAllowed ? '1' : '0.45';
                    label.style.cursor = isAllowed ? 'pointer' : 'not-allowed';
                }
            });

            secBox.querySelectorAll('.js-question-box').forEach(syncQuestionLoAvailability);
        }

        function hasEditorContent(container, textareaSelector) {
            var editor = container.querySelector('.ql-editor');
            if (editor) {
                return editor.innerText.trim() !== '' || editor.querySelector('img') !== null;
            }
            var ta = container.querySelector(textareaSelector);
            return ta ? ta.value.trim() !== '' : false;
        }

        function collectExamIssues(targetForm) {
            var issues = [];
            var pctInputs = targetForm.querySelectorAll('input[name*="[percentage]"]');
            var qPtInputs = targetForm.querySelectorAll('input.js-question-points');

            var totalPct = 0;
            pctInputs.forEach(function(el) { totalPct += parseFloat(el.value) || 0; });

            var totalPts = 0;
            qPtInputs.forEach(function(el) { totalPts += parseFloat(el.value) || 0; });

            var roundedPct = Math.round(totalPct * 100) / 100;
            var roundedPts = Math.round(totalPts * 100) / 100;

            if (roundedPts !== 100) {
                issues.push('Total Question Points is ' + roundedPts + ' / 100 (must be exactly 100).');
            }
            if (roundedPct !== 100) {
                issues.push('Total Section Percentage is ' + roundedPct + '% / 100% (must be exactly 100%).');
            }

            var secBoxes = targetForm.querySelectorAll('.js-section-box');
            var multipleSections = secBoxes.length > 1;
            secBoxes.forEach(function(secBox) {
                var secNum = secBox.dataset.secNum;
                var pctInput = secBox.querySelector('input[name*="[percentage]"]');
                var secPct = parseFloat(pctInput?.value) || 0;
                if (multipleSections && secPct <= 0) {
                    issues.push('Section ' + secNum + ' percentage cannot be 0%.');
                }
                var secLoChecked = secBox.querySelectorAll('input.js-section-lo:checked');
                if (secLoChecked.length === 0) {
                    issues.push('Section ' + secNum + ' must have at least one LO selected.');
                } else {
                    var coveredQLos = new Set();
                    secBox.querySelectorAll('.js-question-box input[name*="[lo][]"]:not([name*="[subquestions]"]):checked').forEach(function(cb) {
                        coveredQLos.add(String(cb.value));
                    });
                    var missingSecLos = [];
                    secLoChecked.forEach(function(cb) {
                        if (!coveredQLos.has(String(cb.value))) {
                            missingSecLos.push(String(cb.value));
                        }
                    });
                    if (missingSecLos.length > 0) {
                        issues.push('Section ' + secNum + ' must cover all selected Section LOs in its questions (missing: ' + missingSecLos.join(', ') + ').');
                    }
                }
                if (secBox.querySelectorAll('.js-question-box').length === 0) {
                    issues.push('Section ' + secNum + ' needs at least one question.');
                }
            });

            targetForm.querySelectorAll('.js-question-box').forEach(function(qBox) {
                var secNum = qBox.dataset.secNum;
                var qNum = qBox.dataset.qNum;
                var qPtInput = qBox.querySelector('input.js-question-points');
                var qPts = Math.round(((parseFloat(qPtInput?.value) || 0) * 100)) / 100;

                var qTextarea = qBox.querySelector('textarea[name$="[question]"]');
                var qHasText = (qTextarea && qTextarea.parentElement)
                    ? hasEditorContent(qTextarea.parentElement, 'textarea[name$="[question]"]')
                    : false;
                if (!qHasText) {
                    issues.push('Question ' + secNum + '.' + qNum + ' text cannot be empty.');
                }

                if (qPts <= 0) {
                    issues.push('Question ' + secNum + '.' + qNum + ' points must be greater than 0.');
                }

                var qLoChecked = qBox.querySelectorAll('input[name*="[lo][]"]:not([name*="[subquestions]"]):checked');
                if (qLoChecked.length === 0) {
                    issues.push('Question ' + secNum + '.' + qNum + ' must have at least one LO selected.');
                }

                var subqBoxes = qBox.querySelectorAll('.js-subquestion-box');
                if (subqBoxes.length > 0) {
                    var subSum = 0;
                    subqBoxes.forEach(function(sqBox) {
                        var sqLetter = sqBox.dataset.sqLetter;
                        var sqPtInput = sqBox.querySelector('input.js-subquestion-points');
                        var sqPts = parseFloat(sqPtInput?.value) || 0;
                        subSum += sqPts;

                        var sqTextarea = sqBox.querySelector('textarea[name$="[text]"]');
                        var sqHasText = (sqTextarea && sqTextarea.parentElement)
                            ? hasEditorContent(sqTextarea.parentElement, 'textarea[name$="[text]"]')
                            : false;
                        if (!sqHasText) {
                            issues.push('Subquestion ' + secNum + '.' + qNum + '.' + sqLetter + ' text cannot be empty.');
                        }

                        if (sqPts <= 0) {
                            issues.push('Subquestion ' + secNum + '.' + qNum + '.' + sqLetter + ' points cannot be empty or 0.');
                        }
                        var sqLoChecked = sqBox.querySelectorAll('input[name*="[lo][]"]:checked');
                        if (sqLoChecked.length === 0) {
                            issues.push('Subquestion ' + secNum + '.' + qNum + '.' + sqLetter + ' must have at least one LO selected.');
                        }
                    });
                    subSum = Math.round(subSum * 100) / 100;
                    if (qPts > 0 && subSum !== qPts) {
                        issues.push('Subquestions for Question ' + secNum + '.' + qNum + ' total ' + subSum + ' points, which must equal Question ' + secNum + '.' + qNum + ' points (' + qPts + ').');
                    }
                }
            });

            return issues;
        }

        // Run once on load to ensure spans and LO checkboxes reflect current inputs
        recalc();
        form.querySelectorAll('.js-section-box').forEach(syncSectionLoAvailability);

        form.addEventListener('change', function(e) {
            if (e.target.matches('input.js-section-lo')) {
                var secBox = e.target.closest('.js-section-box');
                if (secBox) syncSectionLoAvailability(secBox);
            } else if (e.target.matches('input.js-question-lo')) {
                var qBox = e.target.closest('.js-question-box');
                if (qBox) syncQuestionLoAvailability(qBox);
            }
        });

        form.addEventListener('input', function(e) {
            if (e.target.matches('input[name*="[percentage]"]')) {
                autoBalancePercentages(e.target);
                recalc();
            } else if (e.target.matches('input[name*="[points]"]')) {
                recalc();
            }
        });

        async function submitFormWithAction(targetForm, actionVal){
            if (typeof window.syncExamQuillEditors === 'function'){
                window.syncExamQuillEditors();
            }
            if (typeof window.attachFormulaImages === 'function'){
                await window.attachFormulaImages(targetForm);
            }
            var hidden = targetForm.querySelector('input[type="hidden"][name="action"].js-modal-action');
            if (!hidden){
                hidden = document.createElement('input');
                hidden.type = 'hidden';
                hidden.name = 'action';
                hidden.className = 'js-modal-action';
                targetForm.appendChild(hidden);
            }
            hidden.value = actionVal;
            targetForm.submit();
        }

        // Global confirmation handler before submitting to SCC or saving changes
        window.confirmSubmitExam = function(btn) {
            var targetForm = btn.closest('form') || form;
            var errors = collectExamIssues(targetForm);

            if (errors.length > 0) {
                if (typeof window.showBinusModal === 'function') {
                    window.showBinusModal({
                        title: 'Attention!',
                        message: 'Please fix these issues before submitting:',
                        items: errors,
                        confirmText: 'OK'
                    });
                } else {
                    alert("Attention!\n\n" + errors.map(function(e) { return '• ' + e; }).join("\n") + "\n\nPlease fix these issues before submitting.");
                }
                return false;
            }

            var promptMsg = (btn.value === 'submit' && btn.innerText.includes('SCC'))
                ? 'Are you sure you want to submit these exam questions to SCC?'
                : 'Are you sure you want to save changes to this exam?';

            if (typeof window.showBinusModal === 'function') {
                window.showBinusModal({
                    title: 'Confirm Submission',
                    message: promptMsg,
                    showCancel: true,
                    confirmText: 'Submit',
                    cancelText: 'Cancel',
                    onConfirm: function () {
                        submitFormWithAction(targetForm, btn.value || 'submit');
                    }
                });
                return false;
            }

            return confirm(promptMsg);
        };

        document.addEventListener('click', function (e) {
            var link = e.target.closest('a[href]');
            if (!link) return;
            var href = link.getAttribute('href') || '';
            if (!href || href.startsWith('#') || (link.target && link.target !== '_self')) return;
            if (!href.includes('/documents')) return;

            e.preventDefault();
            if (typeof window.showBinusModal === 'function') {
                window.showBinusModal({
                    title: 'Unsaved Changes',
                    message: 'Make sure you save your draft before leaving this page, or any unsaved changes will be lost.',
                    showCancel: true,
                    confirmText: 'Leave Page',
                    cancelText: 'Stay',
                    onConfirm: function () {
                        window.location.href = link.href;
                    }
                });
            } else if (confirm('Make sure you save your draft before leaving this page. Leave anyway?')) {
                window.location.href = link.href;
            }
        });

        var logoutForm = document.querySelector('form[action$="/logout"]');
        if (logoutForm) {
            logoutForm.onsubmit = null;
            logoutForm.addEventListener('submit', function (e) {
                e.preventDefault();
                if (typeof window.showBinusModal === 'function') {
                    window.showBinusModal({
                        title: 'Unsaved Changes',
                        message: 'Make sure you save your draft before logging out, or any unsaved changes will be lost.',
                        showCancel: true,
                        confirmText: 'Log Out',
                        cancelText: 'Stay',
                        onConfirm: function () {
                            logoutForm.submit();
                        }
                    });
                } else if (confirm('Make sure you save your draft before logging out. Log out anyway?')) {
                    logoutForm.submit();
                }
            });
        }
    })();
    </script>
@endpush