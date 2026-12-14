@push('scripts')
<script>
(function () {
    const PREVIEW_URL = @json(route('questions.preview'));
    const DOCX_URL = @json(route('questions.preview.docx'));
    const MATHJAX_SRC = 'https://cdn.jsdelivr.net/npm/mathjax@3.2.2/es5/tex-svg.js';
    const PT_PER_EX = 4.31;
    let mathjaxReady = null;

    function loadMathJax(){
        if (mathjaxReady) return mathjaxReady;
        window.MathJax = { svg: { fontCache: 'none' }, startup: { typeset: false } };
        mathjaxReady = new Promise(function (resolve, reject){
            const s = document.createElement('script');
            s.src = MATHJAX_SRC;
            s.async = true;
            s.onload = function () { window.MathJax.startup.promise.then(resolve, reject); };
            s.onerror = function () { reject(new Error('MathJax failed to load')); };
            document.head.appendChild(s);
        });
        return mathjaxReady;
    }

    function formulaToSvg(latex){
        const svg = window.MathJax.tex2svg(latex, { display: false }).querySelector('svg');
        const w = parseFloat(svg.getAttribute('width'));
        const h = parseFloat(svg.getAttribute('height'));
        const va = parseFloat((svg.style.verticalAlign || '0').replace('ex', '')) || 0;
        svg.setAttribute('width', (w * PT_PER_EX).toFixed(2) + 'pt');
        svg.setAttribute('height', (h * PT_PER_EX).toFixed(2) + 'pt');
        svg.removeAttribute('style');
        svg.setAttribute('xmlns', 'http://www.w3.org/2000/svg');
        return { svg: svg.outerHTML, va: va * PT_PER_EX };
    }

    function svgToPng(svgText){
        const w = parseFloat((svgText.match(/\swidth="([\d.]+)pt"/) || [])[1]);
        const h = parseFloat((svgText.match(/\sheight="([\d.]+)pt"/) || [])[1]);
        if (!w || !h) return Promise.reject(new Error('no size'));
        const scale = 4 * 96 / 72;
        return new Promise(function (resolve, reject){
            const img = new Image();
            img.onload = function () {
                const c = document.createElement('canvas');
                c.width = Math.max(1, Math.round(w * scale));
                c.height = Math.max(1, Math.round(h * scale));
                c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
                resolve({ png: c.toDataURL('image/png'), w: w, h: h });
            };
            img.onerror = function () { reject(new Error('svg render failed')); };
            img.src = 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(svgText.replace(/currentColor/g, '#000000'));
        });
    }

    document.addEventListener('click', async function (e){
        const btn = e.target.closest('.js-preview, .js-preview-docx');
        if (!btn) return;

        const asDocx = btn.classList.contains('js-preview-docx');
        const form = btn.form || btn.closest('form');
        let win = null;
        if (!asDocx){
            win = window.open('', 'exam-preview');
            if (!win) { alert('Please allow pop-ups for this site to see the preview.'); return; }
            win.document.write('<p style="font-family:sans-serif">Generating preview…</p>');
        }
        btn.disabled = true;

        try {
            const latexSet = new Set();
            form.querySelectorAll('textarea.rich-editor').forEach(function (ta){
                const container = ta.nextElementSibling && ta.nextElementSibling.nextElementSibling;
                const quill = container && window.Quill ? window.Quill.find(container) : null;
                if (quill){
                    const html = quill.root.innerHTML;
                    ta.value = (html === '<p><br></p>') ? '' : html;
                }
                new DOMParser().parseFromString(ta.value, 'text/html')
                    .querySelectorAll('.ql-formula').forEach(function (el){
                        const latex = el.getAttribute('data-value');
                        if (latex) latexSet.add(latex);
                    });
            });

            const svgs = {};
            if (latexSet.size){
                try {
                    await loadMathJax();
                    latexSet.forEach(function (latex){
                        try { svgs[latex] = formulaToSvg(latex); } catch (err) {  }
                    });
                } catch (err){  }
            }

            function submitFormTo(actionUrl, targetName, extraKey, extraVal) {
                const f = document.createElement('form');
                f.method = 'POST';
                f.action = actionUrl;
                if (targetName) f.target = targetName;
                f.style.display = 'none';
                for (const pair of data.entries()){
                    if (typeof pair[1] !== 'string') continue;
                    const input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = pair[0];
                    input.value = pair[1];
                    f.appendChild(input);
                }
                if (extraKey) {
                    const extra = document.createElement('input');
                    extra.type = 'hidden';
                    extra.name = extraKey;
                    extra.value = extraVal;
                    f.appendChild(extra);
                }
                document.body.appendChild(f);
                f.submit();
                f.remove();
            }

            function ensureIframe(name) {
                let frame = document.querySelector('iframe[name="' + name + '"]');
                if (!frame) {
                    frame = document.createElement('iframe');
                    frame.name = name;
                    frame.style.display = 'none';
                    document.body.appendChild(frame);
                }
                return name;
            }

            const data = new FormData(form);
            if (asDocx){
                const pngs = {};
                for (const latex of Object.keys(svgs)){
                    try { pngs[latex] = await svgToPng(svgs[latex].svg); } catch (err) {  }
                }
                const pdfSep = PREVIEW_URL.indexOf('?') === -1 ? '?download=1' : '&download=1';
                submitFormTo(PREVIEW_URL + pdfSep, ensureIframe('exam-dl-pdf'), 'formula_svgs', JSON.stringify(svgs));
                setTimeout(function () {
                    submitFormTo(DOCX_URL, ensureIframe('exam-dl-docx'), 'formula_pngs', JSON.stringify(pngs));
                }, 350);
            } else{
                submitFormTo(PREVIEW_URL, 'exam-preview', 'formula_svgs', JSON.stringify(svgs));
            }
        } finally{
            btn.disabled = false;
        }
    });

    function setHiddenField(form, name, value){
        let input = form.querySelector('input[type="hidden"][data-generated="' + name + '"]');
        if (!input){
            input = document.createElement('input');
            input.type = 'hidden';
            input.name = name;
            input.dataset.generated = name;
            form.appendChild(input);
        }
        input.value = value;
    }

    // Renders every formula in the form and puts the images into hidden inputs
    window.attachFormulaImages = async function (form){
        const latexSet = new Set();
        form.querySelectorAll('textarea.rich-editor').forEach(function (ta){
            const container = ta.nextElementSibling && ta.nextElementSibling.nextElementSibling;
            const quill = container && window.Quill ? window.Quill.find(container) : null;
            if (quill){
                const html = quill.root.innerHTML;
                ta.value = (html === '<p><br></p>') ? '' : html;
            }
            new DOMParser().parseFromString(ta.value, 'text/html')
                .querySelectorAll('.ql-formula').forEach(function (el){
                    const latex = el.getAttribute('data-value');
                    if (latex) latexSet.add(latex);
                });
        });

        const svgs = {}, pngs = {};
        if (latexSet.size){
            try {
                await loadMathJax();
                for (const latex of latexSet){
                    try {
                        svgs[latex] = formulaToSvg(latex);
                        pngs[latex] = await svgToPng(svgs[latex].svg);
                    } catch (err) { }
                }
            } catch (err) { }
        }
        setHiddenField(form, 'formula_svgs', JSON.stringify(svgs));
        setHiddenField(form, 'formula_pngs', JSON.stringify(pngs));
    };

    // Save draft and add/remove slot buttons
    document.addEventListener('submit', async function (e){
        const form = e.target;
        if (e.defaultPrevented || !form.querySelector || !form.querySelector('textarea.rich-editor')) return;
        e.preventDefault();
        const submitter = e.submitter;
        await window.attachFormulaImages(form);

        if (submitter && submitter.name) setHiddenField(form, submitter.name, submitter.value);
        form.submit();
    });
})();
</script>
@endpush