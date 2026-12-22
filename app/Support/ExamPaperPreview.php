<?php

namespace App\Support;

class ExamPaperPreview
{
    public const CAMPUSES = ['Kemanggisan', 'Alam Sutera', 'Bekasi', 'Malang', 'Bandung', 'BINUS Online', 'Semarang', 'Medan', 'BSD'];

    // ---------------------------------------------------------------- Header
    public static function header(?array $item, array $info, array $campuses): array
    {
        $item = $item ?? [];
        $f = $item['flags'] ?? [];
        $period = strtoupper($info['exam_period'] ?? '');
        $acad = strtoupper($info['academic_period'] ?? '');

        $term = null;
        if (str_contains($acad, 'GANJIL') || str_contains($acad, 'ODD')){
            $term = 'Odd';
        } elseif (str_contains($acad, 'GENAP') || str_contains($acad, 'EVEN')){
            $term = 'Even';
        } elseif (preg_match('/ANTARA|PENDEK|COMPACT/', $acad)){
            $term = 'Compact';
        }
        $year = preg_match('/(\d{4})\s*\/\s*(\d{4})/', $acad, $m) ? $m[1] . '/' . $m[2] : null;

        $examType = null;
        if (!empty($f['onsite'])){
            $examType = 'Onsite';
        } elseif (!empty($f['online'])){
            $examType = 'Online';
        } elseif (!empty($f['take_home'])){
            $examType = 'Take Home';
        }

        $variant = strtolower($item['class_variant'] ?? '');
        $classProgram = $item ? (str_contains($variant, 'global') ? 'Global Class' : 'Regular') : null;

        $date = $item['exam_date'] ?? null;
        if ($date && ($dt = \DateTime::createFromFormat('d M Y', trim($date)))){
            $date = $dt->format('l') . ', ' . $dt->format('d M Y');
        }
        $dash = fn ($v) => ($v === null || $v === '-') ? null : $v;

        $drawing = strtoupper(trim((string) ($item['drawing_size'] ?? '')));

        return [
            'examKind' => str_contains($period, 'TENGAH') || str_contains($period, 'MID') ? 'mid'
                : (str_contains($period, 'AKHIR') || str_contains($period, 'FINAL') ? 'final' : null),
            'classProgram' => $classProgram,
            'term' => $term,
            'year' => $year,
            'campuses' => $campuses,
            'examType' => $examType,
            'date' => $dash($date),
            'time' => $dash($item['time_shift'] ?? null),
            'courseLine' => $item ? trim(($item['course_code'] ?? '') . ' - ' . ($item['course_name'] ?? ''), ' -') : null,
            'dept' => $info['gugus'] ?? null,
            'spec' => [
                'open_book' => !empty($f['open_book']), 'closed_book' => !empty($f['closed_book']),
                'open_ebook' => !empty($f['open_ebook']), 'open_notes' => !empty($f['open_notes']),
                'oral' => !empty($f['oral']),
            ],
            'equipment' => [
                'booklet' => !empty($f['booklet']), 'calculator' => !empty($f['calculator']), 'dictionary' => !empty($f['dictionary']),
                'laptop' => !empty($f['laptop']), 'tablet' => !empty($f['tablet']), 'smartphone' => !empty($f['smartphone']),
                'a3' => $drawing === 'A3', 'a2' => $drawing === 'A2',
                'notes' => !empty($f['open_notes']),
                'notes_sheets' => ($n = trim((string) ($item['notes_sheets'] ?? ''))) !== '' && $n !== '-' ? $n : null,
            ],
        ];
    }

    public static function campusesFromRows(array $rows, string $code, string $date, string $time): array
    {
        if (count($rows) < 2){
            return [];
        }
        $head = array_map(fn ($c) => strtolower(trim((string) $c)), array_values($rows[0]));
        $col = fn (string $name) => ($i = array_search(strtolower($name), $head, true)) === false ? null : $i;
        [$cCode, $cDate, $cShift] = [$col('Course Code'), $col('Exam Date'), $col('Shift')];
        if ($cCode === null || $cDate === null || $cShift === null){
            return [];
        }
        $norm = fn ($t) => preg_replace('/\s+/', ' ', preg_replace('/(\d\d:\d\d):00/', '$1', trim((string) $t)));
        $found = [];
        foreach (array_slice($rows, 1) as $row){
            $row = array_values($row);
            if (trim((string) ($row[$cCode] ?? '')) !== trim($code)
                || strcasecmp(trim((string) ($row[$cDate] ?? '')), trim($date)) !== 0
                || $norm($row[$cShift] ?? '') !== $norm($time)){
                continue;
            }
            foreach (self::CAMPUSES as $campus){
                $i = $col($campus);
                if ($i !== null && (float) ($row[$i] ?? 0) > 0){
                    $found[$campus] = $campus;
                }
            }
        }

        return array_values($found);
    }

    public static function choices(array $options, ?string $selected, string $sep = '/'): string
    {
        $parts = [];
        foreach ($options as $o){
            $e = htmlspecialchars($o, ENT_QUOTES, 'UTF-8');
            $parts[] = ($selected !== null && strcasecmp($o, $selected) !== 0) ? "<s>{$e}</s>" : $e;
        }

        return implode($sep, $parts);
    }

    public static function box(bool $on): string
    {
        return '<span style="font-family:dejavusans;font-weight:normal">' . ($on ? '&#9746;' : '&#9744;') . '</span>';
    }

    // LO
    public static function textFromFile(string $path, string $ext): string
    {
        $ext = strtolower($ext);
        try {
            if ($ext === 'pdf' && class_exists(\Smalot\PdfParser\Parser::class)){
                return (new \Smalot\PdfParser\Parser())->parseFile($path)->getText();
            }
            if ($ext === 'docx' && class_exists(\ZipArchive::class)){
                $zip = new \ZipArchive();
                if ($zip->open($path) === true){
                    $xml = (string) $zip->getFromName('word/document.xml');
                    $zip->close();
                    $xml = preg_replace('#</w:p>#', "\n", $xml);

                    return html_entity_decode(strip_tags($xml), ENT_QUOTES | ENT_XML1, 'UTF-8');
                }
            }
        } catch (\Throwable $e) {

        }

        return '';
    }

    public static function loDescriptions(string $text): array
    {
        $lines = preg_split('/\R/u', $text);
        $out = [];
        foreach ($lines as $i => $line) {
            if (!preg_match('/^[\s•·\-–*]*LO\s*(\d+)\s*[:：]\s*(\S.*)$/u', $line, $m) || isset($out[$m[1]])){
                continue;
            }
            $desc = trim($m[2]);
            for ($j = $i + 1; isset($lines[$j]) && preg_match('/^\s*\p{Ll}/u', $lines[$j]); $j++){
                $desc .= ' ' . trim($lines[$j]);
            }
            $out[$m[1]] = $desc;
        }
        ksort($out, SORT_NUMERIC);

        return $out;
    }

    // Paper
    public static function usedLos(array $sections): array
    {
        $found = [];
        $take = function ($list) use (&$found){
            foreach ((array) $list as $lo){
                if (preg_match('/(\d+)/', (string) $lo, $m)){
                    $found[(int) $m[1]] = (string) (int) $m[1];
                }
            }
        };
        foreach ($sections as $s){
            $take($s['lo'] ?? []);
            foreach ($s['questions'] ?? [] as $q){
                $take($q['lo'] ?? []);
                foreach ($q['subquestions'] ?? [] as $sq){
                    $take($sq['lo'] ?? []);
                }
            }
        }
        ksort($found);

        return array_values($found);
    }

    public static function num($v): string
    {
        return rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.') ?: '0';
    }

    public static function label(array $lo, $points): string
    {
        $nums = [];
        foreach ($lo as $l) {
            if (preg_match('/(\d+)/', (string) $l, $m)){
                $nums[] = (int) $m[1];
            }
        }
        sort($nums);

        return '[LO ' . ($nums ? implode(', ', $nums) : '-') . ' – ' . self::num($points) . ' points]';
    }

    public static function buildPaper(array $sections, array $svgs, ?string $imageDir): array
    {
        $paper = [];
        foreach (array_values($sections) as $i => $s){
            $qs = [];
            foreach (array_values($s['questions'] ?? []) as $j => $q){
                $subs = [];
                foreach (array_values($q['subquestions'] ?? []) as $k => $sq){
                    $subs[] = [
                        'letter' => chr(97 + $k % 26),
                        'html' => self::prependLabel(self::cleanHtml((string) ($sq['text'] ?? ''), $svgs, $imageDir), self::label($sq['lo'] ?? [], $sq['points'] ?? 0)),
                    ];
                }
                $stem = self::cleanHtml((string) ($q['question'] ?? ''), $svgs, $imageDir);
                $qs[] = [
                    'no' => $j + 1,
                    'html' => self::prependLabel($stem, self::label($q['lo'] ?? [], $q['points'] ?? 0)),
                    'subs' => $subs,
                ];
            }
            $paper[] = [
                'roman' => self::roman($i + 1),
                'title' => (string) ($s['title'] ?? ''),
                'percent' => self::num($s['percentage'] ?? 0),
                'questions' => $qs,
            ];
        }

        return $paper;
    }

    public static function roman(int $n): string
    {
        $map = ['M' => 1000, 'CM' => 900, 'D' => 500, 'CD' => 400, 'C' => 100, 'XC' => 90, 'L' => 50, 'XL' => 40, 'X' => 10, 'IX' => 9, 'V' => 5, 'IV' => 4, 'I' => 1];
        $r = '';
        foreach ($map as $sym => $v){
            while ($n >= $v){
                $r .= $sym;
                $n -= $v;
            }
        }

        return $r;
    }

    public static function prependLabel(string $html, string $label): string
    {
        $label = '<strong>' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</strong>';
        if (preg_match('/<(?:img|table)\b/i', $html)){
            return '<p>' . $label . '</p>' . $html;
        }
        if (preg_match('/^\s*<p[^>]*>/i', $html)){
            return preg_replace('/^\s*(<p[^>]*>)/i', '$1' . $label . ' ', $html, 1);
        }

        return '<p>' . $label . '</p>' . $html;
    }

    private const ALLOWED = ['p', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'sub', 'sup', 'ol', 'ul', 'li', 'table', 'thead', 'tbody',
        'tr', 'td', 'th', 'col', 'colgroup', 'img', 'h1', 'h2', 'h3', 'h4', 'blockquote', 'pre', 'code', 'div', 'span'];

    public static function cleanHtml(string $html, array $svgs = [], ?string $imageDir = null): string
    {
        $html = trim($html);
        if ($html === ''){
            return '';
        }

        $doc = new \DOMDocument('1.0', 'UTF-8');
        $prev = libxml_use_internal_errors(true);
        $doc->loadHTML('<meta charset="utf-8"><div id="root">' . $html . '</div>');
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        $xp = new \DOMXPath($doc);
        $root = $doc->getElementById('root');
        if (!$root){
            return '';
        }

        // Converts formulas to images
        foreach (iterator_to_array($xp->query('//*[contains(concat(" ", normalize-space(@class), " "), " ql-formula ")]')) as $node){
            $latex = $node->getAttribute('data-value');
            $svg = $svgs[$latex] ?? null;
            $repl = null;
            if (is_array($svg) && self::safeSvg($svg['svg'] ?? '')){
            $clean = str_replace(
                '<g stroke="currentColor" fill="currentColor" stroke-width="0"',
                '<g stroke="none" fill="#000000"',
                $svg['svg']
            );
            $clean = preg_replace('/<(line|path|polyline|rect|circle)\b([^>]*\sstroke-width="(?!0")[^"]+")/', '<$1 stroke="#000000"$2', $clean);
            $clean = str_replace('currentColor', '#000000', $clean);
                $clean = self::centerOnMathAxis($clean);
                $repl = $doc->createElement('img');
                $repl->setAttribute('src', 'data:image/svg+xml;base64,' . base64_encode($clean));
                $repl->setAttribute('style', 'vertical-align:middle');
            } else{
                $repl = $doc->createElement('i', $latex);
            }
            $node->parentNode->replaceChild($repl, $node);
        }

        // 2. Images -> embedded uploads only
        foreach (iterator_to_array($doc->getElementsByTagName('img')) as $img){
            $src = $img->getAttribute('src');
            if (str_starts_with($src, 'data:image/svg+xml;base64,')){
                continue;
            }
            $uri = self::embedUpload($src, $imageDir);
            if ($uri === null){
                $img->parentNode->removeChild($img);
                continue;
            }
            $img->setAttribute('src', $uri);
        }

        // 3. Bullet lists
        foreach (iterator_to_array($doc->getElementsByTagName('ol')) as $ol){
            $items = $xp->query('./li', $ol);
            $bullets = true;
            foreach ($items as $li){
                $bullets = $bullets && $li->getAttribute('data-list') === 'bullet';
            }
            if ($items->length && $bullets){
                $ul = $doc->createElement('ul');
                while ($ol->firstChild){
                    $ul->appendChild($ol->firstChild);
                }
                $ol->parentNode->replaceChild($ul, $ol);
            }
        }

        self::scrub($root);

        $out = '';
        foreach ($root->childNodes as $n){
            $out .= $doc->saveHTML($n);
        }

        return $out;
    }

    private static function scrub(\DOMNode $node): void
    {
        foreach (iterator_to_array($node->childNodes) as $child){
            if (!$child instanceof \DOMElement){
                continue;
            }
            $tag = strtolower($child->tagName);
            if (in_array($tag, ['script', 'style', 'iframe', 'object', 'embed', 'link', 'meta', 'svg', 'math', 'form', 'input'], true)){
                $node->removeChild($child);
                continue;
            }
            self::scrub($child);
            if (!in_array($tag, self::ALLOWED, true)){
                while ($child->firstChild) {
                    $node->insertBefore($child->firstChild, $child);
                }
                $node->removeChild($child);
                continue;
            }
            self::restyle($child, $tag);
        }
    }

    private static function restyle(\DOMElement $el, string $tag): void
    {
        $classes = ' ' . $el->getAttribute('class') . ' ';
        $keep = [];
        foreach (['colspan', 'rowspan'] as $a){
            if (ctype_digit($el->getAttribute($a))){
                $keep[$a] = $el->getAttribute($a);
            }
        }
        $w = null;
        if (preg_match('/width:\s*(\d+(?:\.\d+)?)px/i', $el->getAttribute('style'), $m)){
            $w = $m[1];
        }
        if ($tag === 'col' && ctype_digit($el->getAttribute('width'))){
            $keep['width'] = $el->getAttribute('width');
        }
        if ($tag === 'img'){
            $keep['src'] = $el->getAttribute('src');
            $styleVal = $el->getAttribute('style') ?: '';
            if ($el->hasAttribute('width')) {
                $keep['width'] = $el->getAttribute('width');
            }
            if ($el->hasAttribute('height')) {
                $keep['height'] = $el->getAttribute('height');
            }
            $keep['style'] = $styleVal . ($styleVal ? ';' : '') . 'max-width:100%';
        }

        $style = [];
        if (preg_match('/ql-align-(center|right|justify)/', $classes, $m)){
            $style[] = 'text-align:' . $m[1];
        }
        if (preg_match('/ql-indent-(\d+)/', $classes, $m)){
            $style[] = 'margin-left:' . ((int) $m[1] * 1.5) . 'em';
        }
        if ($tag === 'table'){
            $style[] = 'border-collapse:collapse';
            if ($w) {
                $style[] = 'width:' . $w . 'px';
            }
        }
        if (in_array($tag, ['td', 'th'], true)){
            $style[] = 'border:1px solid #000000;padding:2px 4px;vertical-align:top';
        }
        $rawStyle = $el->getAttribute('style') ?: '';
        if (preg_match('/font-family:\s*([a-zA-Z0-9\s,\'"-]+);?/i', $rawStyle, $fm)) {
            $fontRaw = trim(str_replace(['"', "'"], '', $fm[1]));
            $fontKey = strtolower($fontRaw);
            $fontMap = [
                'times new roman' => 'timesnewroman, freeserif',
                'georgia' => 'freeserif',
                'courier new' => 'dejavusansmono, monospace',
                'verdana' => 'freesans, sans-serif',
                'tahoma' => 'freesans, sans-serif',
            ];
            $style[] = 'font-family:' . ($fontMap[$fontKey] ?? $fontRaw);
        }
        if (preg_match('/font-size:\s*(\d+(?:\.\d+)?(?:pt|px|em));?/i', $rawStyle, $fs)) {
            $style[] = 'font-size:' . trim($fs[1]);
        }
        if (in_array($tag, ['pre'], true) || str_contains($classes, ' ql-code-block ')){
            $style[] = 'font-family:dejavusansmono;font-size:8.5pt;white-space:pre-wrap';
        }
        if ($style){
            $keep['style'] = ($keep['style'] ?? '') . ';' . implode(';', $style);
        }

        while ($el->attributes->length){
            $el->removeAttributeNode($el->attributes->item(0));
        }
        foreach ($keep as $k => $v){
            $el->setAttribute($k, ltrim($v, ';'));
        }
    }

    private static function centerOnMathAxis(string $svg): string
    {
        if (!preg_match('/viewBox="(-?[\d.]+) (-?[\d.]+) ([\d.]+) ([\d.]+)"/', $svg, $vb)
            || !preg_match('/\sheight="([\d.]+)pt"/', $svg, $hp)){
            return $svg;
        }
        [$minY, $h] = [(float) $vb[2], (float) $vb[4]];
        if ($h <= 0){
            return $svg;
        }
        $axis = -250.0;
        $half = max($axis - $minY, ($minY + $h) - $axis);
        $newH = 2 * $half;
        $svg = str_replace($vb[0], 'viewBox="' . $vb[1] . ' ' . round($axis - $half, 1) . ' ' . $vb[3] . ' ' . round($newH, 1) . '"', $svg);

        return preg_replace('/\sheight="[\d.]+pt"/', ' height="' . round((float) $hp[1] * $newH / $h, 2) . 'pt"', $svg, 1);
    }

    private static function safeSvg(string $svg): bool
    {
        return str_starts_with(ltrim($svg), '<svg')
            && !preg_match('/<\s*(script|image|foreignObject|iframe|style)|\son\w+\s*=|href\s*=\s*["\'](?!#)/i', $svg)
            && strlen($svg) < 200000;
    }

    private static function embedUpload(string $src, ?string $imageDir): ?string
    {
        if (str_starts_with($src, 'data:image/') && preg_match('#^data:image/(png|jpeg|gif|webp);base64,[A-Za-z0-9+/=]+$#', $src)){
            return $src;
        }
        $path = parse_url($src, PHP_URL_PATH) ?: '';
        // Match /storage/question-images/... or storage/question-images/...
        if (!preg_match('#(?:^|/)storage/question-images/([A-Za-z0-9._-]+)$#', $path, $m)){
            return null;
        }
        $filename = $m[1];
        $file = null;
        if ($imageDir && is_file(rtrim($imageDir, '/\\') . DIRECTORY_SEPARATOR . $filename)) {
            $file = rtrim($imageDir, '/\\') . DIRECTORY_SEPARATOR . $filename;
        } elseif (\Illuminate\Support\Facades\Storage::disk('public')->exists('question-images/' . $filename)) {
            $file = \Illuminate\Support\Facades\Storage::disk('public')->path('question-images/' . $filename);
        }

        if (!$file || !is_file($file)) {
            return null;
        }

        $mime = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp'][strtolower(pathinfo($file, PATHINFO_EXTENSION))] ?? null;
        if (!$mime){
            return null;
        }

        return 'data:' . $mime . ';base64,' . base64_encode((string) file_get_contents($file));
    }
}
