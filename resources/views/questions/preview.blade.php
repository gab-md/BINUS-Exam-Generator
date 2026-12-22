{{-- Exam paper preview (rendered by mPDF). --}}
@php
    use App\Support\ExamPaperPreview as P;
    $box = fn ($on) => P::box((bool) $on);
    $eq = $h['equipment'];
    $spec = $h['spec'];

    $cpl = 20;
    $courseLines = max(2, (int) ceil(mb_strlen((string) ($h['courseLine'] ?? '')) / $cpl));
    $deptLines = max(2, (int) ceil(mb_strlen('/ ' . ($h['dept'] ?? '')) / $cpl));
    $rowH = round(max(7, ($courseLines * 4.6 + 2.4) / 2), 1);
    $rowDeptH = round(max(7, ($deptLines * 4.6 + 2.4) / 2), 1);
@endphp
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<style>
    @page { margin-top: 19mm; margin-bottom: 26mm; margin-left: 18mm; margin-right: 9mm; margin-header: 12.7mm; margin-footer: 8mm;
            header: html_hdr2; footer: html_ftr; }
    @page :first { header: html_hdr1; }
    body { font-family: benguiatgot, freesans; font-size: 10pt; color: #000; }
    .serif { font-family: timesnewroman, freeserif; }
    .fm { text-align: right; font-size: 8pt; color: #808080; }
    h1 { font-size: 14pt; text-align: center; margin: 0 0 4mm 0; font-family: timesnewroman, freeserif; }
    table { border-collapse: collapse; }
    table.form { width: 100%; border: 1px solid #000; }
    table.form td { vertical-align: top; padding: 1.2mm 2mm; }
    td.bt { border-top: 1px solid #000; }
    td.bl { border-left: 1px solid #000; }
    .b { font-weight: bold; }
    .bi { font-weight: bold; font-style: italic; }
    .small { font-size: 9pt; }
    .lbl td { font-family: timesnewroman, freeserif; font-size: 10pt; padding: 0.3mm 1mm; }
    table.ai { width: 100%; border: 1px solid #000; font-family: timesnewroman, freeserif; font-size: 7pt; }
    table.ai td, table.ai th { border: 1px solid #000; padding: 0.8mm 1.5mm; text-align: center; vertical-align: middle; }
    table.ai th { font-weight: bold; background-color: #D9D9D9; }
    table.q { width: 100%; }
    table.q td { vertical-align: top; padding: 0; }
    td.no { width: 8mm; }
    p { margin: 0; }
    .qb p { margin: 0 0 1mm 0; }
    .qb ol, .qb ul { margin: 0 0 1mm 0; }
</style>
</head>
<body>

<htmlpageheader name="hdr1"><div class="fm">FM-BINUS-AA-FPU-78/V2R7</div></htmlpageheader>
<htmlpageheader name="hdr2"><div class="fm">FM-BINUS-AA-FPU-78/V2R6</div></htmlpageheader>
<htmlpagefooter name="ftr">
    <table style="width:100%"><tr>
        <td style="width:15mm"></td>
        <td style="width:128mm; border:1px solid #000; padding:1mm 1.5mm; font-style:italic; font-size:9pt; color:#808080;">
            Verified by Department,<br><br>
            @if($verifier){{ $verifier['name'] }}<br>{{ $verifier['date'] }}@else<br><br>@endif
        </td>
        <td style="text-align:right; vertical-align:bottom; font-family:timesnewroman,freeserif; font-size:9pt; color:#808080;">Page {PAGENO} of {nb}</td>
    </tr></table>
</htmlpagefooter>

{{-- Form --}}
<h1>BINUS University</h1>

<table class="form">
    <tr>
        <td style="width:57%; border-right:1px solid #000;">
            <div class="b">Academic Career:</div>
            <div class="bi" style="margin-top:2mm">Undergraduate/Master/Doctoral/BINUS Online/ Professional/BINUS-ASO*)</div>
            <div style="height:2mm"></div>
        </td>
        <td>
            <div class="b">Class Program:</div>
            <div class="bi" style="margin-top:2mm">{!! P::choices(['Regular', 'Global Class'], $h['classProgram']) !!}*)</div>
        </td>
    </tr>
    <tr>
        <td class="bt" style="border-right:1px solid #000;">
            <table style="width:100%"><tr>
                <td class="b" style="width:36mm; padding:1.5mm 0">{!! $box($h['examKind'] === 'mid') !!} Mid Exam<br><div style="height:3mm"></div>{!! $box($h['examKind'] === 'final') !!} Final Exam</td>
                <td class="b" style="padding:1.5mm 0">{!! $box(false) !!} Others Exam : ____________</td>
            </tr></table>
        </td>
        <td class="bt b">
            <div>Term : {!! P::choices(['Odd', 'Even', 'Compact'], $h['term']) !!}*)</div>
            <div style="margin-top:3mm">Period (Only for <i>BINUS Online/Master</i>): 1/2*)</div>
        </td>
    </tr>
    <tr>
        <td class="bt" style="border-right:1px solid #000;">
            <table style="width:100%" class="b">
                @foreach([['Kemanggisan', 'Malang', 'Semarang'], ['Alam Sutera', 'Bandung', 'Medan'], ['Bekasi', 'BINUS Online', 'BSD']] as $row)
                    <tr>
                        @foreach($row as $campus)
                            <td style="padding:1.2mm 0">{!! $box(in_array($campus, $h['campuses'], true)) !!} {{ $campus }}</td>
                        @endforeach
                    </tr>
                @endforeach
            </table>
        </td>
        <td class="bt b">
            <div>Academic Year &nbsp;:</div>
            <div style="height:5mm"></div><div style="padding-left:2mm">{{ $h['year'] ?? 'YYYY/ YYYY' }}</div>
        </td>
    </tr>
    {{-- Details --}}
    <tr>
        <td colspan="2" class="bt" style="padding:0">
            <table style="width:100%" class="lbl">
                <tr>
                    <td style="width:33mm; border-top:0; height:{{ $rowDeptH }}mm">Exam Type*</td><td style="width:4mm">:</td>
                    <td style="width:67mm">{!! P::choices(['Onsite', 'Online', 'Take Home'], $h['examType']) !!}</td>
                    <td rowspan="2" style="width:35mm; border-left:1px solid #000; font-family:benguiatgot,freesans; padding-left:2mm">Faculty/Dept.</td>
                    <td rowspan="2" style="width:5mm; font-family:benguiatgot,freesans">:</td>
                    <td rowspan="2" style="font-family:benguiatgot,freesans">{{ $h['dept'] ? '/ ' . $h['dept'] : '/' }}</td>
                </tr>
                <tr>
                    <td style="border-top:1px solid #000; height:{{ $rowDeptH }}mm">AI Use Type*</td><td style="border-top:1px solid #000">:</td>
                    <td style="border-top:1px solid #000; font-size:9pt">Integrated/Partial/Flexible/Limited/ Independent****</td>
                </tr>
                
                <tr>
                    <td style="border-top:1px solid #000; height:{{ $rowH }}mm">Day/Date**</td><td style="border-top:1px solid #000">:</td>
                    <td style="border-top:1px solid #000">{{ $h['date'] }}</td>
                    <td rowspan="2" style="border-left:1px solid #000; border-top:1px solid #000; font-family:benguiatgot,freesans; padding-left:2mm">Code - Course</td>
                    <td rowspan="2" style="border-top:1px solid #000; font-family:benguiatgot,freesans">:</td>
                    <td rowspan="2" style="border-top:1px solid #000; font-family:benguiatgot,freesans">{{ $h['courseLine'] }}</td>
                </tr>
                <tr>
                    <td style="border-top:1px solid #000; height:{{ $rowH }}mm">Time**</td><td style="border-top:1px solid #000">:</td>
                    <td style="border-top:1px solid #000">{{ $h['time'] }}</td>
                </tr>
                <tr>
                    <td style="border-top:1px solid #000">Exam Specification***</td><td style="border-top:1px solid #000">:</td>
                    <td style="border-top:1px solid #000; padding:0">
                        <table style="width:100%" class="lbl">
                            <tr><td style="width:33mm">{!! $box($spec['open_book']) !!} Open Book</td><td>{!! $box($spec['open_notes']) !!} Open Notes</td></tr>
                            <tr><td>{!! $box($spec['closed_book']) !!} Close Book</td><td>{!! $box($spec['oral']) !!} Oral Test</td></tr>
                            <tr><td colspan="2">{!! $box($spec['open_ebook']) !!} Open E-Book</td></tr>
                        </table>
                    </td>
                    <td style="border-left:1px solid #000; border-top:1px solid #000; font-family:benguiatgot,freesans; padding-left:2mm">Class</td><td style="border-top:1px solid #000; font-family:benguiatgot,freesans">:</td>
                    <td style="border-top:1px solid #000"></td>
                </tr>
                <tr>
                    <td colspan="3" style="border-top:1px solid #000; padding:0">
                        <table style="width:100%" class="lbl">
                            <tr><td colspan="4">Equipment***&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;:</td></tr>
                            <tr><td style="width:38mm">{!! $box($eq['booklet']) !!} Examination Booklet</td><td style="width:28mm">{!! $box($eq['laptop']) !!} Laptop</td><td>{!! $box($eq['a3']) !!} Drawing Paper – A3</td></tr>
                            <tr><td>{!! $box($eq['calculator']) !!} Calculator</td><td>{!! $box($eq['tablet']) !!} Tablet</td><td>{!! $box($eq['a2']) !!} Drawing Paper – A2</td></tr>
                            <tr><td>{!! $box($eq['dictionary']) !!} Dictionary</td><td>{!! $box($eq['smartphone']) !!} Smartphone</td><td>{!! $box($eq['notes']) !!} Notes: <u>&nbsp;{{ $eq['notes_sheets'] ?? '____' }}&nbsp;</u> sheet</td></tr>
                        </table>
                    </td>
                    <td colspan="3" style="border-left:1px solid #000; border-top:1px solid #000; padding:0; font-family:benguiatgot,freesans">
                        <table style="width:100%; font-family:benguiatgot,freesans; font-size:10pt">
                            <tr><td style="width:35mm; padding:1mm 1mm 1mm 2mm">Student ID ***</td><td style="width:5mm">:</td><td></td></tr>
                            <tr><td style="border-top:1px solid #000; padding:1mm 1mm 1mm 2mm">Name ***</td><td style="border-top:1px solid #000">:</td><td style="border-top:1px solid #000"></td></tr>
                            <tr><td style="border-top:1px solid #000; padding:1mm 1mm 1mm 2mm">Signature ***</td><td style="border-top:1px solid #000">:</td><td style="border-top:1px solid #000"></td></tr>
                        </table>
                    </td>
                </tr>
            </table>
        </td>
    </tr>
    <tr>
        <td colspan="2" class="bt" style="padding:0.5mm 2mm">
            <table style="width:100%; font-style:italic; font-family:timesnewroman,freeserif; font-size:9.5pt"><tr>
                <td style="width:60%; padding:0">*) Strikethrough the unnecessary items<br>**) For Online Exam, this is the due date</td>
                <td style="padding:0">***) Only for Onsite Exam<br>****) Onsite Exam Type should be Independent</td>
            </tr></table>
        </td>
    </tr>
    <tr>
        <td colspan="2" class="bt" style="padding:0.5mm 2mm 1mm 2mm">
            <div class="serif" style="font-size:8.5pt; margin-bottom:0.5mm">AI Use Type</div>
            <table class="ai">
                <tr><th style="width:15%; background-color:#D9D9D9">Types</th><th style="width:55%; background-color:#D9D9D9">Descriptions</th><th style="background-color:#D9D9D9">Sample Use</th></tr>
                <tr><td>Integrated</td><td>AI use is part of the grading rubric and must be used according to the lecturer’s instructions. The type of AI, usage stages, and assessed aspects must be explicitly stated in the task description. Students may not use AI applications other than those required and must submit a declaration form.</td><td>AI-based final project, e.g., creating prompts, AI ethics evaluation, recommendation systems.</td></tr>
                <tr><td>Partial</td><td>Students may use AI for up to 50% of the work process, including structure, idea development, or visualization. Usage must follow the course guidelines. Students must submit an AI use declaration form.</td><td>Video production, reflective vlog, exploratory essay, design work, final project.</td></tr>
                <tr><td>Flexible</td><td>AI use in task creation is not regulated because it does not affect the assessed aspects of the task. If AI is used, students must submit a declaration.</td><td>Oral exams, venture pitching, class discussions, debates.</td></tr>
                <tr><td>Limited</td><td>AI may only be used in the early stages (e.g., brainstorming or outlining) but not in final content writing or conclusions. Example: brainstorming topic ideas but not writing the final version. Students must submit an AI use declaration form.</td><td>Proposal writing, prototype-generating projects.</td></tr>
                <tr><td>Independent</td><td>Students must complete the task without any AI assistance. All work must be entirely original. No declaration is required because AI use is strictly prohibited. Violations will be treated as academic integrity breaches.</td><td>Written exams.</td></tr>
            </table>
        </td>
    </tr>
    <tr>
        <td colspan="2" style="text-align:center; padding:2.5mm 3mm 1mm 3mm">
            <div class="bi" style="font-size:12pt">Please insert the test paper into the examination booklet and submit both papers after the test.***</div>
            <div class="serif bi" style="font-size:11pt; margin-top:4mm; padding-bottom:3mm">The penalty for CHEATING is DROP OUT!</div>
        </td>
    </tr>
</table>

{{-- LO & Exam Questions --}}
<pagebreak />
<div style="margin-left:2.7mm">
    <p class="serif"><strong><em>Learning Outcome</em></strong></p>
    <div style="height:3mm"></div>
    @php $italicLo = $h['classProgram'] === 'Regular'; @endphp
    <table class="serif" style="width:100%;">
        @foreach($los as $no => $desc)
            <tr>
                <td style="width:14mm; vertical-align:top; padding:0.3mm 0;"><strong>LO {{ $no }}:</strong></td>
                <td style="vertical-align:top; padding:0.3mm 0;">@if($desc !== null)@if($italicLo)<i>{{ $desc }}</i>@else{{ $desc }}@endif @endif</td>
            </tr>
        @endforeach
    </table>
    <div style="height:5mm"></div>

    @foreach($paper as $section)
        @if(!$loop->first)<div style="height: 6mm;"></div>@endif
        <table class="q" style="margin-bottom:3mm">
            <tr><td class="no" style="padding-bottom:2mm;"><strong>{{ $section['roman'] }}.</strong></td><td style="padding-bottom:2mm;"><strong>{{ $section['title'] }} ({{ $section['percent'] }}%)</strong></td></tr>
            @foreach($section['questions'] as $q)
                <tr><td></td><td>
                    <table class="q"><tr>
                        <td class="no">{{ $q['no'] }}.</td>
                        <td class="qb">{!! $q['html'] !!}
                            @foreach($q['subs'] as $sq)
                                <table class="q"><tr><td class="no">{{ $sq['letter'] }}.</td><td class="qb">{!! $sq['html'] !!}</td></tr></table>
                            @endforeach
                        </td>
                    </tr></table>
                </td></tr>
            @endforeach
        </table>
    @endforeach
</div>

</body>
</html>
