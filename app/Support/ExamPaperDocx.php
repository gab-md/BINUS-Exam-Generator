<?php

namespace App\Support;

use PhpOffice\PhpWord\Element\AbstractContainer;
use PhpOffice\PhpWord\Element\Header;
use PhpOffice\PhpWord\Element\Table;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Shared\Html;
use PhpOffice\PhpWord\SimpleType\Jc;
use PhpOffice\PhpWord\Style\Table as TableStyle;

class ExamPaperDocx
{
    private const BEN = 'BenguiatGot Bk BT';
    private const TNR = 'Times New Roman';
    private const BOXFONT = 'MS Gothic';
    private const GREY = '808080';
    private const CONTENT_MM = 183;
    private const LINE = 6;

    public static function mm(float $mm): int
    {
        return (int) round($mm * 56.6929);
    }

    // Formula
    public static function embedFormulaImages(array $sections, array $pngs): array
    {
        if (!$pngs){
            return $sections;
        }
        $swap = function (string $html) use ($pngs): string {
            if ($html === '' || !str_contains($html, 'ql-formula')){
                return $html;
            }
            $doc = new \DOMDocument('1.0', 'UTF-8');
            $prev = libxml_use_internal_errors(true);
            $doc->loadHTML('<meta charset="utf-8"><div id="root">' . $html . '</div>');
            libxml_clear_errors();
            libxml_use_internal_errors($prev);
            $xp = new \DOMXPath($doc);
            foreach (iterator_to_array($xp->query('//*[contains(concat(" ", normalize-space(@class), " "), " ql-formula ")]')) as $node){
                $p = $pngs[$node->getAttribute('data-value')] ?? null;
                if (!is_array($p) || !preg_match('#^data:image/png;base64,[A-Za-z0-9+/=]+$#', (string) ($p['png'] ?? ''))){
                    continue;
                }
                $img = $doc->createElement('img');
                $img->setAttribute('src', $p['png']);
                if (($p['w'] ?? 0) > 0 && ($p['h'] ?? 0) > 0){
                    $img->setAttribute('width', (string) round($p['w'] / 0.75));
                    $img->setAttribute('height', (string) round($p['h'] / 0.75));
                }
                $node->parentNode->replaceChild($img, $node);
            }
            $out = '';
            foreach ($doc->getElementById('root')->childNodes as $n){
                $out .= $doc->saveHTML($n);
            }

            return $out;
        };

        foreach ($sections as $si => $s){
            foreach ($s['questions'] ?? [] as $qi => $q){
                $sections[$si]['questions'][$qi]['question'] = $swap((string) ($q['question'] ?? ''));
                foreach ($q['subquestions'] ?? [] as $ki => $sq){
                    $sections[$si]['questions'][$qi]['subquestions'][$ki]['text'] = $swap((string) ($sq['text'] ?? ''));
                }
            }
        }

        return $sections;
    }

    // HTML helpers
    private static function prepareHtml(string $html, int $maxWidthPx): string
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
        $root = $doc->getElementById('root');

        foreach (iterator_to_array($root->getElementsByTagName('s')) as $s){
            $span = $doc->createElement('span');
            $span->setAttribute('style', 'text-decoration:line-through');
            while ($s->firstChild){
                $span->appendChild($s->firstChild);
            }
            $s->parentNode->replaceChild($span, $s);
        }

        // Table
        foreach (iterator_to_array($root->getElementsByTagName('table')) as $table){
            $cols = [];
            foreach ($table->getElementsByTagName('col') as $col){
                $cols[] = (float) $col->getAttribute('width');
            }
            foreach ($table->getElementsByTagName('tr') as $tr){
                $i = 0;
                foreach ($tr->childNodes as $td){
                    if (!$td instanceof \DOMElement || !in_array($td->tagName, ['td', 'th'], true)){
                        continue;
                    }
                    $span = max(1, (int) $td->getAttribute('colspan'));
                    $wpx = array_sum(array_slice($cols, $i, $span));
                    $td->setAttribute('style', ($wpx > 0 ? 'width:' . round($wpx) . 'px;' : '') . 'border:1px #000000 solid');
                    $i += $span;
                }
            }
        }

        // Image
        foreach (iterator_to_array($root->getElementsByTagName('img')) as $img){
            $src = $img->getAttribute('src');
            $w = (float) $img->getAttribute('width');
            $h = (float) $img->getAttribute('height');
            if (!$w || !$h){
                $bin = preg_match('#^data:image/\w+;base64,(.+)$#', $src, $m) ? base64_decode($m[1], true) : false;
                $size = $bin ? @getimagesizefromstring($bin) : false;
                if (!$size){
                    $img->parentNode->removeChild($img);
                    continue;
                }
                [$w, $h] = [(float) $size[0], (float) $size[1]];
            }
            if ($w > $maxWidthPx){
                $h = $h * $maxWidthPx / $w;
                $w = $maxWidthPx;
            }
            $img->setAttribute('width', (string) round($w));
            $img->setAttribute('height', (string) round($h));
            $img->removeAttribute('style');
        }

        $out = '';
        foreach ($root->childNodes as $n){
            $out .= $doc->saveXML($n);
        }

        return $out;
    }

    private static function html(AbstractContainer $cell, string $html, int $maxWidthPx): void
    {
        $xhtml = self::prepareHtml($html, $maxWidthPx);
        if ($xhtml === ''){
            $cell->addText('');

            return;
        }
        Html::addHtml($cell, $xhtml, false, false);
    }

    // Table helpers
    private static function table(AbstractContainer $parent, float $widthMm, array $extra = []): Table
    {
        return $parent->addTable($extra + [
            'width' => self::mm($widthMm),
            'unit' => \PhpOffice\PhpWord\SimpleType\TblWidth::TWIP,
            'layout' => TableStyle::LAYOUT_FIXED,
            'cellMarginTop' => 0, 'cellMarginBottom' => 0, 'cellMarginLeft' => 0, 'cellMarginRight' => 0,
        ]);
    }

    private static function cell(Table|\PhpOffice\PhpWord\Element\Row $row, float $widthMm, string $b = '', array $pad = [0.4, 1, 0.4, 1], array $opt = [])
    {
        $style = ['valign' => 'top',
            'marginTop' => self::mm($pad[0]), 'marginRight' => self::mm($pad[1]), 'marginBottom' => self::mm($pad[2]), 'marginLeft' => self::mm($pad[3])];
        foreach (['t' => 'Top', 'l' => 'Left', 'b' => 'Bottom', 'r' => 'Right'] as $k => $name){
            if (str_contains($b, $k)){
                $style["border{$name}Size"] = self::LINE;
                $style["border{$name}Color"] = '000000';
            }
        }

        return $row->addCell(self::mm($widthMm), $opt + $style);
    }

    private static function box(bool $on): array
    {
        return [$on ? "\u{2612}" : "\u{2610}", ['name' => self::BOXFONT, 'size' => 10]];
    }

    private static function boxLabel(AbstractContainer $cell, bool $on, string $label, array $font, array $para = []): void
    {
        $run = $cell->addTextRun($para);
        $run->addText(self::box($on)[0], self::box($on)[1]);
        $run->addText(' ' . $label, $font);
    }

    private static function choices(AbstractContainer $cell, array $options, ?string $selected, array $font, string $suffix = '', string $sep = '/'): void
    {
        $run = $cell->addTextRun();
        foreach ($options as $i => $o){
            $struck = $selected !== null && strcasecmp($o, $selected) !== 0;
            $run->addText($o, $font + ['strikethrough' => $struck]);
            if ($i < count($options) - 1){
                $run->addText($sep, $font);
            }
        }
        if ($suffix !== ''){
            $run->addText($suffix, $font);
        }
    }

    // Build
    public static function build(array $h, array $paper, array $los, string $courseName, ?array $verifier): string
    {
        \PhpOffice\PhpWord\Settings::setOutputEscapingEnabled(true);
        $w = new PhpWord();
        $w->setDefaultFontName(self::BEN);
        $w->setDefaultFontSize(10);
        $w->setDefaultParagraphStyle(['spaceBefore' => 0, 'spaceAfter' => 0, 'lineHeight' => 1.0]);
        $w->getSettings()->setThemeFontLang(new \PhpOffice\PhpWord\Style\Language('en-US'));

        $section = $w->addSection([
            'paperSize' => 'A4',
            'marginTop' => self::mm(19), 'marginBottom' => self::mm(26),
            'marginLeft' => self::mm(18), 'marginRight' => self::mm(9),
            'headerHeight' => self::mm(12.7), 'footerHeight' => self::mm(8),
        ]);

        // Headers and footers
        $hdr = ['name' => self::BEN, 'size' => 8, 'color' => self::GREY];
        $section->addHeader(Header::FIRST)->addText('FM-BINUS-AA-FPU-78/V2R7', $hdr, ['alignment' => Jc::END]);
        $section->addHeader(Header::AUTO)->addText('FM-BINUS-AA-FPU-78/V2R6', $hdr, ['alignment' => Jc::END]);
        foreach ([Header::FIRST, Header::AUTO] as $type){
            self::footer($section->addFooter($type), $verifier);
        }

        self::form($section, $h);

        $section->addPageBreak();
        self::questions($section, $paper, $los, $courseName, $h['classProgram']);

        $base = tempnam(sys_get_temp_dir(), 'exam');
        $tmp = $base . '.docx';
        try {
            $w->save($tmp, 'Word2007');

            return (string) file_get_contents($tmp);
        } finally {
            @unlink($tmp);
            @unlink($base);
        }
    }

    private static function footer(\PhpOffice\PhpWord\Element\Footer $footer, ?array $verifier): void
    {
        $t = self::table($footer, self::CONTENT_MM);
        $r = $t->addRow();
        self::cell($r, 15);
        $box = self::cell($r, 128, 'tlbr', [1, 1.5, 1, 1.5]);
        $it = ['name' => self::BEN, 'size' => 9, 'italic' => true, 'color' => self::GREY];
        $box->addText('Verified by Department,', $it);
        $box->addTextBreak(1, $it);
        if ($verifier){
            $box->addText((string) $verifier['name'], $it);
            $box->addText((string) $verifier['date'], $it);
        } else{
            $box->addTextBreak(2, $it);
        }
        $pg = self::cell($r, self::CONTENT_MM - 143, '', [0, 0, 0, 0], ['valign' => 'bottom']);
        $pg->addPreserveText('Page {PAGE} of {NUMPAGES}', ['name' => self::TNR, 'size' => 9, 'color' => self::GREY], ['alignment' => Jc::END]);
    }

    private static function form(AbstractContainer $section, array $h): void
    {
        $b = ['name' => self::BEN, 'size' => 10, 'bold' => true];
        $bi = $b + ['italic' => true];
        $tnr = ['name' => self::TNR, 'size' => 10];
        $eq = $h['equipment'];
        $spec = $h['spec'];

        $section->addText('BINUS University', ['name' => self::TNR, 'size' => 14, 'bold' => true], ['alignment' => Jc::CENTER, 'spaceAfter' => self::mm(4) / 20]);

        $cpl = 20;
        $courseLines = max(2, (int) ceil(mb_strlen((string) ($h['courseLine'] ?? '')) / $cpl));
        $deptLines = max(2, (int) ceil(mb_strlen('/ ' . ($h['dept'] ?? '')) / $cpl));
        $rowH = round(max(7, ($courseLines * 4.6 + 2.4) / 2), 1);
        $rowDeptH = round(max(7, ($deptLines * 4.6 + 2.4) / 2), 1);

        $f = self::table($section, self::CONTENT_MM, ['borderSize' => self::LINE, 'borderColor' => '000000']);
        $L = 104.3;
        $R = self::CONTENT_MM - $L;
        $pad = [1.2, 2, 1.2, 2];

        // Row 1
        $r = $f->addRow();
        $c = self::cell($r, $L, 'r', $pad);
        $c->addText('Academic Career:', $b);
        $c->addText('Undergraduate/Master/Doctoral/BINUS Online/ Professional/BINUS-ASO*)', $bi, ['spaceBefore' => 57]);
        $c = self::cell($r, $R, '', $pad);
        $c->addText('Class Program:', $b);
        $run = $c->addTextRun(['spaceBefore' => 57]);
        foreach (['Regular', 'Global Class'] as $i => $o){
            $struck = $h['classProgram'] !== null && strcasecmp($o, $h['classProgram']) !== 0;
            $run->addText($o, $bi + ['strikethrough' => $struck]);
            if ($i === 0){
                $run->addText('/', $bi);
            }
        }
        $run->addText('*)', $bi);

        // Row 2
        $r = $f->addRow();
        $c = self::cell($r, $L, 'tr', $pad);
        $t = self::table($c, 100);
        $tr = $t->addRow();
        $x = self::cell($tr, 36, '', [1.5, 0, 1.5, 0]);
        self::boxLabel($x, $h['examKind'] === 'mid', 'Mid Exam', $b);
        $x->addTextBreak(1, ['size' => 6]);
        self::boxLabel($x, $h['examKind'] === 'final', 'Final Exam', $b);
        $x = self::cell($tr, 64, '', [1.5, 0, 1.5, 0]);
        self::boxLabel($x, false, 'Others Exam : ____________', $b);
        $c = self::cell($r, $R, 't', $pad);
        $run = $c->addTextRun();
        $run->addText('Term : ', $b);
        foreach (['Odd', 'Even', 'Compact'] as $i => $o){
            $struck = $h['term'] !== null && strcasecmp($o, $h['term']) !== 0;
            $run->addText($o, $b + ['strikethrough' => $struck]);
            if ($i < 2){
                $run->addText('/', $b);
            }
        }
        $run->addText('*)', $b);
        $run = $c->addTextRun(['spaceBefore' => 170]);
        $run->addText('Period (Only for ', $b);
        $run->addText('BINUS Online/Master', $bi);
        $run->addText('): 1/2*)', $b);

        // Row 3
        $r = $f->addRow();
        $c = self::cell($r, $L, 'tr', $pad);
        $t = self::table($c, 100);
        foreach ([['Kemanggisan', 'Malang', 'Semarang'], ['Alam Sutera', 'Bandung', 'Medan'], ['Bekasi', 'BINUS Online', 'BSD']] as $row){
            $tr = $t->addRow();
            foreach ($row as $i => $campus){
                $x = self::cell($tr, [34, 33, 33][$i], '', [1.2, 0, 1.2, 0]);
                self::boxLabel($x, in_array($campus, $h['campuses'], true), $campus, $b);
            }
        }
        $c = self::cell($r, $R, 't', $pad);
        $c->addText('Academic Year  :', $b);
        $c->addTextBreak(1, ['size' => 10]);
        $c->addText($h['year'] ?? 'YYYY/ YYYY', $b, ['indentation' => ['left' => self::mm(2)]]);

        // Row 4
        $r = $f->addRow();
        $c = self::cell($r, self::CONTENT_MM, 't', [0, 0, 0, 0], ['gridSpan' => 2]);
        self::details($c, $h, $rowH, $rowDeptH, $tnr, $b, $eq, $spec);

        // Row 5
        $r = $f->addRow();
        $c = self::cell($r, self::CONTENT_MM, 't', [0.5, 2, 0.5, 2], ['gridSpan' => 2]);
        $t = self::table($c, 179);
        $tr = $t->addRow();
        $fn = ['name' => self::TNR, 'size' => 9.5, 'italic' => true];
        $x = self::cell($tr, 107, '', [0, 0, 0, 0]);
        $x->addText('*) Strikethrough the unnecessary items', $fn);
        $x->addText('**) For Online Exam, this is the due date', $fn);
        $x = self::cell($tr, 72, '', [0, 0, 0, 0]);
        $x->addText('***) Only for Onsite Exam', $fn);
        $x->addText('****) Onsite Exam Type should be Independent', $fn);

        // Row 6
        $r = $f->addRow();
        $c = self::cell($r, self::CONTENT_MM, 't', [0.5, 2, 1, 2], ['gridSpan' => 2]);
        $c->addText('AI Use Type', ['name' => self::TNR, 'size' => 8.5], ['spaceAfter' => 10]);
        self::aiTable($c);

        // Row 7
        $r = $f->addRow();
        $c = self::cell($r, self::CONTENT_MM, '', [2.5, 3, 1, 3], ['gridSpan' => 2]);
        $c->addText('Please insert the test paper into the examination booklet and submit both papers after the test.***', $bi + ['size' => 12], ['alignment' => Jc::CENTER]);
        $c->addText('The penalty for CHEATING is DROP OUT!', ['name' => self::TNR, 'size' => 11, 'bold' => true, 'italic' => true], ['alignment' => Jc::CENTER, 'spaceBefore' => 227, 'spaceAfter' => 170]);
    }

    private static function details(AbstractContainer $c, array $h, float $rowH, float $rowDeptH, array $tnr, array $b, array $eq, array $spec): void
    {
        $ben = ['name' => self::BEN, 'size' => 10];
        $pad = [0.3, 1, 0.3, 1];
        $padL = [0.3, 1, 0.3, 2];
        $t = self::table($c, 182);

        // Exam Type + Faculty/Dept
        $r = $t->addRow(self::mm($rowDeptH));
        $x = self::cell($r, 33, '', $pad);
        $x->addText('Exam Type*', $tnr);
        $x = self::cell($r, 4, '', $pad);
        $x->addText(':', $tnr);
        $x = self::cell($r, 67, '', $pad);
        self::choices($x, ['Onsite', 'Online', 'Take Home'], $h['examType'], $tnr);
        $x = self::cell($r, 35, 'l', $padL, ['vMerge' => 'restart']);
        $x->addText('Faculty/Dept.', $ben);
        $x = self::cell($r, 5, '', $pad, ['vMerge' => 'restart']);
        $x->addText(':', $ben);
        $x = self::cell($r, 38, '', $pad, ['vMerge' => 'restart']);
        $x->addText($h['dept'] ? '/ ' . $h['dept'] : '/', $ben);

        // AI Use Type
        $r = $t->addRow(self::mm($rowDeptH));
        $x = self::cell($r, 33, 't', $pad);
        $x->addText('AI Use Type*', $tnr);
        $x = self::cell($r, 4, 't', $pad);
        $x->addText(':', $tnr);
        $x = self::cell($r, 67, 't', $pad);
        $x->addText('Integrated/Partial/Flexible/Limited/ Independent****', $tnr + ['size' => 9]);
        self::cell($r, 35, 'l', $padL, ['vMerge' => 'continue'])->addText('');
        self::cell($r, 5, '', $pad, ['vMerge' => 'continue'])->addText('');
        self::cell($r, 38, '', $pad, ['vMerge' => 'continue'])->addText('');

        // Day/Date + Code - Course
        $r = $t->addRow(self::mm($rowH));
        $x = self::cell($r, 33, 't', $pad);
        $x->addText('Day/Date**', $tnr);
        $x = self::cell($r, 4, 't', $pad);
        $x->addText(':', $tnr);
        $x = self::cell($r, 67, 't', $pad);
        $x->addText((string) $h['date'], $tnr);
        $x = self::cell($r, 35, 'lt', $padL, ['vMerge' => 'restart']);
        $x->addText('Code - Course', $ben);
        $x = self::cell($r, 5, 't', $pad, ['vMerge' => 'restart']);
        $x->addText(':', $ben);
        $x = self::cell($r, 38, 't', $pad, ['vMerge' => 'restart']);
        $x->addText((string) $h['courseLine'], $ben);

        // Time
        $r = $t->addRow(self::mm($rowH));
        $x = self::cell($r, 33, 't', $pad);
        $x->addText('Time**', $tnr);
        $x = self::cell($r, 4, 't', $pad);
        $x->addText(':', $tnr);
        $x = self::cell($r, 67, 't', $pad);
        $x->addText((string) $h['time'], $tnr);
        self::cell($r, 35, 'l', $padL, ['vMerge' => 'continue'])->addText('');
        self::cell($r, 5, '', $pad, ['vMerge' => 'continue'])->addText('');
        self::cell($r, 38, '', $pad, ['vMerge' => 'continue'])->addText('');

        // Exam Specification + Class
        $r = $t->addRow();
        $x = self::cell($r, 33, 't', $pad);
        $x->addText('Exam Specification***', $tnr);
        $x = self::cell($r, 4, 't', $pad);
        $x->addText(':', $tnr);
        $x = self::cell($r, 67, 't', [0, 0, 0, 0]);
        $st = self::table($x, 67);
        $sr = $st->addRow();
        self::boxLabel(self::cell($sr, 33, '', [0.3, 0, 0.3, 1]), $spec['open_book'], 'Open Book', $tnr);
        self::boxLabel(self::cell($sr, 34, '', [0.3, 0, 0.3, 0]), $spec['open_notes'], 'Open Notes', $tnr);
        $sr = $st->addRow();
        self::boxLabel(self::cell($sr, 33, '', [0.3, 0, 0.3, 1]), $spec['closed_book'], 'Close Book', $tnr);
        self::boxLabel(self::cell($sr, 34, '', [0.3, 0, 0.3, 0]), $spec['oral'], 'Oral Test', $tnr);
        $sr = $st->addRow();
        self::boxLabel(self::cell($sr, 67, '', [0.3, 0, 0.3, 1], ['gridSpan' => 2]), $spec['open_ebook'], 'Open E-Book', $tnr);
        $x = self::cell($r, 35, 'lt', $padL);
        $x->addText('Class', $ben);
        $x = self::cell($r, 5, 't', $pad);
        $x->addText(':', $ben);
        self::cell($r, 38, 't', $pad)->addText('');

        // Equipment | Student block
        $r = $t->addRow();
        $x = self::cell($r, 104, 't', [0, 0, 0, 0], ['gridSpan' => 3]);
        $x->addText('Equipment***          :', $tnr, ['indentation' => ['left' => self::mm(1)]]);
        $et = self::table($x, 104);
        $rows = [
            [['booklet', 'Examination Booklet'], ['laptop', 'Laptop'], ['a3', 'Drawing Paper – A3']],
            [['calculator', 'Calculator'], ['tablet', 'Tablet'], ['a2', 'Drawing Paper – A2']],
            [['dictionary', 'Dictionary'], ['smartphone', 'Smartphone'], ['notes', 'Notes:']],
        ];
        foreach ($rows as $row){
            $er = $et->addRow();
            foreach ($row as $i => [$key, $label]){
                $cell = self::cell($er, [38, 28, 38][$i], '', [0.3, 0, 0.3, 1]);
                if ($key === 'notes'){
                    $run = $cell->addTextRun();
                    $run->addText(self::box($eq['notes'])[0], self::box($eq['notes'])[1]);
                    $run->addText(' Notes: ', $tnr);
                    $run->addText(' ' . ($eq['notes_sheets'] ?? '    ') . ' ', $tnr + ['underline' => 'single']);
                    $run->addText(' sheet', $tnr);
                } else{
                    self::boxLabel($cell, (bool) $eq[$key], $label, $tnr);
                }
            }
        }
        $x = self::cell($r, 78, 'lt', [0, 0, 0, 0], ['gridSpan' => 3]);
        $st = self::table($x, 78);
        foreach ([['Student ID ***', ''], ['Name ***', 't'], ['Signature ***', 't']] as [$label, $bd]){
            $sr = $st->addRow(self::mm(7));
            self::cell($sr, 35, $bd, [1, 1, 1, 2])->addText($label, $ben);
            self::cell($sr, 5, $bd, [1, 0, 1, 0])->addText(':', $ben);
            self::cell($sr, 38, $bd, [1, 0, 1, 0])->addText('');
        }
    }

    private static function aiTable(AbstractContainer $c): void
    {
        $rows = [
            ['Integrated', 'AI use is part of the grading rubric and must be used according to the lecturer’s instructions. The type of AI, usage stages, and assessed aspects must be explicitly stated in the task description. Students may not use AI applications other than those required and must submit a declaration form.', 'AI-based final project, e.g., creating prompts, AI ethics evaluation, recommendation systems.'],
            ['Partial', 'Students may use AI for up to 50% of the work process, including structure, idea development, or visualization. Usage must follow the course guidelines. Students must submit an AI use declaration form.', 'Video production, reflective vlog, exploratory essay, design work, final project.'],
            ['Flexible', 'AI use in task creation is not regulated because it does not affect the assessed aspects of the task. If AI is used, students must submit a declaration.', 'Oral exams, venture pitching, class discussions, debates.'],
            ['Limited', 'AI may only be used in the early stages (e.g., brainstorming or outlining) but not in final content writing or conclusions. Example: brainstorming topic ideas but not writing the final version. Students must submit an AI use declaration form.', 'Proposal writing, prototype-generating projects.'],
            ['Independent', 'Students must complete the task without any AI assistance. All work must be entirely original. No declaration is required because AI use is strictly prohibited. Violations will be treated as academic integrity breaches.', 'Written exams.'],
        ];
        $font = ['name' => self::TNR, 'size' => 8];
        $t = self::table($c, 179, ['borderSize' => self::LINE, 'borderColor' => '000000']);
        $widths = [27, 98, 54];
        $r = $t->addRow();
        foreach (['Types', 'Descriptions', 'Sample Use'] as $i => $head){
            $x = self::cell($r, $widths[$i], 'tlbr', [0.8, 1.5, 0.8, 1.5], ['bgColor' => 'D9D9D9', 'valign' => 'center']);
            $x->addText($head, $font + ['bold' => true], ['alignment' => Jc::CENTER]);
        }
        foreach ($rows as $row){
            $r = $t->addRow();
            foreach ($row as $i => $text){
                $x = self::cell($r, $widths[$i], 'tlbr', [0.8, 1.5, 0.8, 1.5], ['valign' => 'center']);
                $x->addText($text, $font, ['alignment' => Jc::CENTER]);
            }
        }
    }

    // LOs and questions
    private static function questions(AbstractContainer $section, array $paper, array $los, string $courseName, ?string $classProgram): void
    {
        $indent = ['indentation' => ['left' => self::mm(2.7)]];
        $section->addText('Learning Outcome', ['name' => self::TNR, 'bold' => true, 'italic' => true], $indent);
        $section->addTextBreak(1, ['size' => 8]);
        foreach ($los as $no => $desc){
            $run = $section->addTextRun($indent);
            $run->addText('LO ' . $no . ':  ', ['name' => self::TNR, 'bold' => true]);
            if ($desc !== null){
                $run->addText($desc, ['name' => self::TNR, 'italic' => $classProgram === 'Regular']);
            }
        }
        $section->addTextBreak(2, ['size' => 10]);

        // Grid
        $g = [8, 8, 8];
        $textW = self::CONTENT_MM - 2.7 - array_sum($g);
        $px = fn (float $mm) => (int) floor($mm / 25.4 * 96);
        foreach ($paper as $s){
            $t = self::table($section, self::CONTENT_MM - 2.7, ['indent' => new \PhpOffice\PhpWord\ComplexType\TblWidth(self::mm(2.7))]);
            
            $r = $t->addRow(20, ['exactHeight' => true]);
            foreach ([$g[0], $g[1], $g[2], $textW] as $wd){
                self::cell($r, $wd, '', [0, 0, 0, 0])->addText('', ['size' => 1]);
            }

            $r = $t->addRow();
            self::cell($r, $g[0], '', [0, 0, 0, 0])->addText($s['roman'] . '.', ['bold' => true]);
            self::cell($r, $g[1] + $g[2] + $textW, '', [0, 0, 0, 0], ['gridSpan' => 3])
                ->addText($s['title'] . ' (' . $s['percent'] . '%)', ['bold' => true]);

            foreach ($s['questions'] as $q){
                $r = $t->addRow();
                self::cell($r, $g[0], '', [0, 0, 0, 0])->addText('');
                self::cell($r, $g[1], '', [0, 0, 0, 0])->addText($q['no'] . '.');
                $x = self::cell($r, $g[2] + $textW, '', [0, 0, 0, 1], ['gridSpan' => 2]);
                self::html($x, $q['html'], $px($textW + $g[2] - 2));
                foreach ($q['subs'] as $sq){
                    $r = $t->addRow();
                    self::cell($r, $g[0] + $g[1], '', [0, 0, 0, 0], ['gridSpan' => 2])->addText('');
                    self::cell($r, $g[2], '', [0, 0, 0, 0])->addText($sq['letter'] . '.');
                    $x = self::cell($r, $textW, '', [0, 0, 0, 1]);
                    self::html($x, $sq['html'], $px($textW - 2));
                }
            }
            $section->addTextBreak(2, ['size' => 10]);
        }
    }
}
