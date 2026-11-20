@push('scripts')
<script>
(function () {
    const PREVIEW_URL = @json(route('questions.preview'));
    const MATHJAX_SRC = 'https://cdn.jsdelivr.net/npm/mathjax@3.2.2/es5/tex-svg.js';
    const PT_PER_EX = 4.31;            // 1 ex of a 10pt font, in pt (mPDF wants absolute units)
    let mathjaxReady = null;

    // MathJax is only loaded the first time someone clicks Preview
    function loadMathJax() {
        if (mathjaxReady) return mathjaxReady;
        window.MathJax = { svg: { fontCache: 'none' }, startup: { typeset: false } };
        mathjaxReady = new Promise(function (resolve, reject) {
            const s = document.createElement('script');
            s.src = MATHJAX_SRC;
            s.async = true;
            s.onload = function () { window.MathJax.startup.promise.then(resolve, reject); };
            s.onerror = function () { reject(new Error('MathJax failed to load')); };
            document.head.appendChild(s);
        });
        return mathjaxReady;
    }

    function formulaToSvg(latex) {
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

    document.addEventListener('click', async function (e) {
        const btn = e.target.closest('.js-preview');
        if (!btn) return;

        const form = btn.form || btn.closest('form');
        // open the tab right away (inside the click) so the browser does not treat it as a pop-up
        const win = window.open('', 'exam-preview');
        if (!win) { alert('Please allow pop-ups for this site to see the preview.'); return; }
        win.document.write('<p style="font-family:sans-serif">Generating preview…</p>');
        btn.disabled = true;

        try {
            // 1. copy each Quill editor into its textarea, exactly like the submit handler does
            const latexSet = new Set();
            form.querySelectorAll('textarea.rich-editor').forEach(function (ta) {
                const container = ta.nextElementSibling && ta.nextElementSibling.nextElementSibling;
                const quill = container && window.Quill ? window.Quill.find(container) : null;
                if (quill) {
                    const html = quill.root.innerHTML;
                    ta.value = (html === '<p><br></p>') ? '' : html;
                }
                new DOMParser().parseFromString(ta.value, 'text/html')
                    .querySelectorAll('.ql-formula').forEach(function (el) {
                        const latex = el.getAttribute('data-value');
                        if (latex) latexSet.add(latex);
                    });
            });

            // 2. formulas -> SVG (if MathJax cannot load, the PDF just shows the LaTeX text)
            const svgs = {};
            if (latexSet.size) {
                try {
                    await loadMathJax();
                    latexSet.forEach(function (latex) {
                        try { svgs[latex] = formulaToSvg(latex); } catch (err) { /* skip this formula */ }
                    });
                } catch (err) { /* no MathJax: fall back to LaTeX text */ }
            }

            // 3. post the form as it is right now (nothing is saved) into the preview tab
            const data = new FormData(form);
            data.set('formula_svgs', JSON.stringify(svgs));
            const f = document.createElement('form');
            f.method = 'POST';
            f.action = PREVIEW_URL;
            f.target = 'exam-preview';
            f.style.display = 'none';
            for (const pair of data.entries()) {
                if (typeof pair[1] !== 'string') continue;
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = pair[0];
                input.value = pair[1];
                f.appendChild(input);
            }
            document.body.appendChild(f);
            f.submit();
            f.remove();
        } finally {
            btn.disabled = false;
        }
    });
})();
</script>
@endpush
