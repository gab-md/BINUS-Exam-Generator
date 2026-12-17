<?php

namespace App\Http\Controllers;

use App\Models\CopyCenterJob;
use App\Models\Course;
use App\Models\CoursePicAssignment;
use App\Models\ExamDocument;
use App\Models\ExamQuestion;
use App\Models\LecturerNotification;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use App\Support\ExamPaperPreview;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\HeaderUtils;

class PageController extends Controller
{
    public function home()
    {
        return match (auth()->user()->role) {
            'scc' => redirect()->route('exam-recheck'),
            'deputy' => redirect()->route('exam-recheck'),
            default => redirect()->route('documents.index'),
        };
    }

    public function currentAcademicPeriod(): string
    {
        if (request()->filled('academic_period')) {
            $period = (string) request('academic_period');
            session(['academic_period' => $period]);

            return $period;
        }

        if (session()->has('academic_period')) {
            return session('academic_period');
        }

        $serverNow = now();
        $month = (int) $serverNow->format('n');
        $year = (int) $serverNow->format('Y');

        if ($month >= 3 && $month <= 8) {
            $curSem = 'Genap';
            $curAy = ($year - 1) . '/' . $year;
        } else {
            $curSem = 'Ganjil';
            $curAy = ($month >= 9) ? $year . '/' . ($year + 1) : ($year - 1) . '/' . $year;
        }

        return "Semester {$curSem} {$curAy}";
    }

    public function documents()
    {
        $user = auth()->user();
        $period = $this->currentAcademicPeriod();
        $query = ExamDocument::with(['course', 'uploader'])
            ->where('academic_period', $period)
            ->latest();

        if ($user->role === 'scc') {
            // SCC views DDPS, plus any documents uploaded by themselves (or of types SCC uploads: CO, EXAM_SCHEDULE)
            $query->where(function ($q) use ($user) {
                $q->where('type', 'DDPS')
                  ->orWhere('uploaded_by', $user->id)
                  ->orWhereIn('type', ['CO', 'EXAM_SCHEDULE']);
            });
        } elseif ($user->role === 'deputy') {
            // Deputy views DDPS and MEETING_LIST, plus any documents uploaded by themselves
            $query->where(function ($q) use ($user) {
                $q->where('uploaded_by', $user->id)
                  ->orWhereIn('type', ['DDPS', 'MEETING_LIST']);
            });
        } elseif ($user->isLecturer()) {
            // Lecturers view Course Outline (CO) strictly for courses where they are CURRENTLY assigned as PIC in this period
            $assignedCourseIds = CoursePicAssignment::where('lecturer_id', $user->id)
                ->where('academic_period', $period)
                ->pluck('course_id')
                ->unique()
                ->filter();

            // DDPS can be viewed by all lecturers
            $query->where(function ($q) use ($assignedCourseIds){
                $q->where('type', 'DDPS')
                ->orWhere(function ($q2) use ($assignedCourseIds){
                    $q2->where('type', 'CO')->whereIn('course_id', $assignedCourseIds);
                });
            });
        }

        $documents = $query->get();
        $uploadTypes = $this->uploadTypesFor($user->role);
        $courses = Course::orderBy('name')->get();
        $currentDdpsId = ExamDocument::where('type', 'DDPS')
            ->where('academic_period', $period)
            ->latest('id')
            ->value('id');

        // Upload history per document
        $history = $documents->sortByDesc('id')
            ->groupBy(fn ($d) => $d->type . '-' . ($d->course_id ?? 0))
            ->map(fn ($group) => $group->take(10)->values()->map(fn ($d) => [
                'id' => $d->id,
                'name' => $d->original_name,
                'uploaded_at' => $d->created_at->toIso8601String(),
                'view_url' => route('documents.view', $d),
                'download_url' => route('documents.download', $d),
            ]));

        $documents = $documents
            ->filter(fn ($d) => $d->id === $history[$d->type . '-' . ($d->course_id ?? 0)][0]['id'])
            ->values();

        return view('documents.index', compact('documents', 'uploadTypes', 'courses', 'currentDdpsId', 'history'));
    }

    public function uploadDocument(Request $request)
    {
        $allowed = array_keys($this->uploadTypesFor(auth()->user()->role));

        $validated = $request->validate([
            'type' => ['required', Rule::in($allowed)],
            'course_id' => ['nullable', 'integer', 'exists:courses,id'],
            'file' => ['required', 'file', 'max:10240', 'mimes:pdf,doc,docx,xls,xlsx,ppt,pptx,csv,txt'],
        ]);

        $file = $request->file('file');
        $period = $this->currentAcademicPeriod();
        $courseId = $validated['course_id'] ?? null;

        // If it's a CO document and course_id wasn't manually selected, or if user uploaded PDF:
        // try to auto-detect course from the PDF content if possible
        if ($validated['type'] === 'CO') {
            $ext = strtolower($file->getClientOriginalExtension());
            if ($ext === 'pdf') {
                $extractedCo = $this->parseCourseOutlinePdf($file->getRealPath());
                if (!$courseId && !empty($extractedCo['course_name'])) {
                    // Match course by name from database
                    $matchedCourse = Course::where('name', 'like', '%' . trim($extractedCo['course_name']) . '%')
                        ->orWhere('name', trim($extractedCo['course_name']))
                        ->first();
                    if ($matchedCourse) {
                        $courseId = $matchedCourse->id;
                    }
                }
            }
        }

        $hadDdps = $validated['type'] === 'DDPS' && ExamDocument::where('type', 'DDPS')
            ->where('academic_period', $period)
            ->exists();

        ExamDocument::create([
            'type' => $validated['type'],
            'academic_period' => $period,
            'course_id' => $validated['type'] === 'CO' ? $courseId : null,
            'title' => null,
            'file_path' => $file->store('documents'),
            'original_name' => $file->getClientOriginalName(),
            'uploaded_by' => auth()->id(),
        ]);

        if ($validated['type'] === 'DDPS') {
            // Automatically extract coordinator lecturers and class variants from the DDPS file
            try {
                $this->syncDdpsVariants();
            } catch (\Throwable $e) {
                // Silently allow upload to proceed if sync encounters issue
            }

            $this->notifyAllUsers($hadDdps
                ? 'The DDPS has been updated by the Deputy. Please check the latest version in Documents.'
                : 'The Deputy has uploaded the DDPS. Please check it in Documents.', auth()->id());
        } else {
            $docLabel = ExamDocument::TYPES[$validated['type']] ?? $validated['type'];
            $uploaderName = auth()->user()?->name ?: 'A user';
            $this->notifyAllUsers($uploaderName . ' uploaded a ' . $docLabel . ' document (' . $file->getClientOriginalName() . ').', auth()->id());
        }

        return redirect()->route('documents.index')->with('success', 'Document uploaded.');
    }

    public function viewDocument(ExamDocument $document)
    {
        $user = auth()->user();
        if ($user->role === 'scc') {
            abort_unless($document->type === 'DDPS' || $document->uploaded_by === $user->id || in_array($document->type, ['CO', 'EXAM_SCHEDULE'], true), 403, 'You do not have permission to view this document.');
        } elseif ($user->role === 'deputy') {
            abort_unless($document->uploaded_by === $user->id || in_array($document->type, ['DDPS', 'MEETING_LIST'], true), 403, 'You do not have permission to view this document.');
        } elseif ($user->isLecturer()){
            if ($document->type !== 'DDPS'){
                abort_unless($document->type === 'CO', 403, 'Lecturers can only view CO and DDPS documents.');
                $period = $this->currentAcademicPeriod();
                $assignedCourseIds = CoursePicAssignment::where('lecturer_id', $user->id)
                    ->where('academic_period', $period)
                    ->pluck('course_id')
                    ->unique()
                    ->filter();
                abort_unless($assignedCourseIds->contains($document->course_id), 403, 'You can only view Course Outlines for courses you are currently assigned as PIC.');
            }
        }

        // Only the newest document for its academic period can be viewed
        $latestId = ExamDocument::where('type', $document->type)
            ->where('course_id', $document->course_id)
            ->where('academic_period', $document->academic_period)
            ->max('id');
        abort_unless((int) $document->id === (int) $latestId, 403, 'Only the latest document can be viewed.');

        abort_unless(Storage::exists($document->file_path), 404, 'The file is missing from storage.');

        // If it's a DDPS document, render a clean interactive summary view
        // instead of raw download/binary dump if it's spreadsheet or CSV
        if ($document->type === 'DDPS') {
            $ext = strtolower(pathinfo($document->original_name, PATHINFO_EXTENSION));
            if (in_array($ext, ['csv', 'xlsx', 'xls', 'txt'], true)) {
                $parsedData = $this->parseDdpsFile(Storage::path($document->file_path), $ext);
                return response()->view('documents.ddps-view', [
                    'document' => $document,
                    'schedule' => $parsedData['schedule'] ?? [],
                    'meta'     => $parsedData['meta'] ?? [],
                ]);
            }
        }

        // If it's a Course Outline (CO) PDF, parse and display Learning Outcomes, Assessment Rubric, Topics, and Schedule
        if ($document->type === 'CO') {
            $ext = strtolower(pathinfo($document->original_name, PATHINFO_EXTENSION));
            if ($ext === 'pdf') {
                $extractedCo = $this->parseCourseOutlinePdf(Storage::path($document->file_path));
                return response()->view('documents.co-view', [
                    'document' => $document,
                    'courseInfo' => $extractedCo['info'] ?? [],
                    'los' => $extractedCo['los'] ?? [],
                    'rubrics' => $extractedCo['rubrics'] ?? [],
                    'topics' => $extractedCo['topics'] ?? [],
                    'coSchedule' => $extractedCo['schedule'] ?? [],
                    'picExamHistory' => $this->picExamHistoryFor($document->course_id),
                ]);
            }
        }

        return Storage::response($document->file_path, $document->original_name);
    }

    private function parseCourseOutlinePdf(string $fullPath): array
    {
        $info = [
            'course_code' => '',
            'course_name' => '',
            'study_program' => '',
            'description' => '',
            'sks' => null,
        ];
        $los = [];
        $rubrics = [];
        $topics = [];
        $schedule = [];
        $evaluationLos = [];

        try {
            if (class_exists(\Smalot\PdfParser\Parser::class) && file_exists($fullPath)) {
                $parser = new \Smalot\PdfParser\Parser();
                $pdf = $parser->parseFile($fullPath);
                $text = $pdf->getText();

                // 1. Extract Course Code, Course Name, and SKS
                if (preg_match('/(?:Course Outline\s+)?([A-Z]{4}\d{7})\s*[-–—]?\s*([^\n\r\|]+)/i', $text, $m)) {
                    $info['course_code'] = trim($m[1]);
                    $info['course_name'] = trim($m[2]);
                }
                if (preg_match('/\b([1-6])\s*(?:SKS|SCU)\b|\(\s*([1-6])\s*\)\s*(?:\r?\n|\s)*Study Program/i', $text, $sksMatch)) {
                    $info['sks'] = (int) ($sksMatch[1] ?: $sksMatch[2]);
                }

                // 2. Study Program
                if (preg_match('/Study Program\s+([^\n\r]+)/i', $text, $sp)) {
                    $info['study_program'] = trim($sp[1]);
                }

                // 3. Course Description
                if (preg_match('/Course Description\s*(.*?)(?:\d+\.\s+Student Outcomes|\Z)/is', $text, $desc)) {
                    $info['description'] = trim(preg_replace('/\s+/', ' ', $desc[1]));
                }

                // 3b. Topics (Section 3. Topics)
                if (preg_match('/3\.\s+Topics\s*(.*?)(?:\d+\.\s+Learning|\Z)/is', $text, $topSec)) {
                    $rawTop = preg_replace('/(?:Course Outline\s+[^\n\r]+|FM\s*-\s*BINUS[^\n\r]+|Study Program[^\n\r]+Bina Nusantara University)/iu', '', $topSec[1]);
                    $lines = preg_split('/[\r\n]+/', $rawTop);
                    foreach ($lines as $line) {
                        $clean = trim(preg_replace('/^[•\-\*\x{00A0}\s]+/u', '', $line));
                        if ($clean !== '' && !preg_match('/^3\.\s*Topics$/i', $clean)) {
                            $topics[] = $clean;
                        }
                    }
                }

                // 4. Learning Outcomes (LO)
                if (preg_match('/Learning Outcomes\s*(?:On successful completion[^\n\r]*)?(.*?)(?:\d+\.\s+Teaching|5\.|\Z)/is', $text, $loSec)) {
                    preg_match_all('/(?:•|\*|-)?\s*(LO\s*\d+)\s*[:\-–]\s*([^\n\r]+)/i', $loSec[1], $loMatches, PREG_SET_ORDER);
                    foreach ($loMatches as $lm) {
                        $los[] = [
                            'code' => trim($lm[1]),
                            'description' => trim($lm[2]),
                        ];
                    }
                }

                // 5. Assessment Rubric, 7. Schedule & 8. Evaluation LOs
                $pages = $pdf->getPages();
                $rubrics = $this->parseCoRubricsFromPages($pages);
                $schedule = $this->parseCoScheduleFromPages($pages);
                $evaluationLos = $this->parseCoEvaluationLosFromPages($pages);

                // Fallback regex parsing if coordinate-based extraction found no rows
                if (empty($rubrics)) {
                    $rubricMatches = preg_split('/(?=\bLO\s*\d+\s*\n\s*\d+\.\d+\.)/i', $text);
                    foreach ($rubricMatches as $part) {
                        $part = trim($part);
                        if (!preg_match('/^LO\s*(\d+)\s*\n\s*(\d+\.\d+\..*)$/is', $part, $m)) {
                            continue;
                        }
                        $lo = 'LO ' . $m[1];
                        $body = $m[2];

                        if (preg_match('/^(.*?)(?=\n\s*(?:The explanation|Explanation is|The distinction|The identification|The constructed|The\b|Explanation\b))/is', $body, $indMatch)) {
                            $indicator = preg_replace('/\s+/', ' ', trim($indMatch[1]));
                            $desc = trim(substr($body, strlen($indMatch[0])));
                        } else {
                            $lines = explode("\n", $body);
                            $indicator = preg_replace('/\s+/', ' ', trim($lines[0]));
                            $desc = trim(implode("\n", array_slice($lines, 1)));
                        }

                        $descLines = array_filter(explode("\n", $desc), function ($l) {
                            $lt = trim($l);
                            return !preg_match('/^(Course Outline|FM - BINUS|Study Program|Assessment Activity|THEORY:|LAB:|8\.\s+Evaluation|9\.\s+Assessment)/i', $lt);
                        });
                        $cleanDesc = preg_replace('/\s+/', ' ', trim(implode(' ', $descLines)));

                        $rubrics[] = [
                            'lo' => $lo,
                            'indicator' => $indicator,
                            'excellent' => '',
                            'good' => '',
                            'average' => '',
                            'poor' => '',
                            'proficiency_summary' => $cleanDesc,
                        ];
                    }
                }
            }
        } catch (\Throwable $e) {
            // Silently fallback if PDF is scanned or malformed
        }

        return [
            'course_name' => $info['course_name'],
            'course_code' => $info['course_code'],
            'info' => $info,
            'los' => $los,
            'rubrics' => $rubrics,
            'topics' => $topics,
            'schedule' => $schedule,
            'evaluation_los' => $evaluationLos,
        ];
    }

    /**
     * Try extracting MID EXAM / FINAL EXAM LOs from Section 8 (Evaluation).
     */
    private function parseCoEvaluationLosFromPages(array $pages): array
    {
        $result = ['UTS' => [], 'UAS' => []];
        $inEval = false;

        foreach ($pages as $page) {
            try {
                $dataTm = $page->getDataTm();
            } catch (\Throwable $e) {
                continue;
            }

            $items = [];
            foreach ($dataTm as $entry) {
                $x = (float) ($entry[0][4] ?? 0);
                $y = (float) ($entry[0][5] ?? 0);
                $txt = trim(str_replace("\xC2\xA0", ' ', (string) ($entry[1] ?? '')));
                if ($txt !== '') {
                    $items[] = ['x' => $x, 'y' => $y, 'text' => $txt];
                }
            }

            $loCols = [];
            $midYs = [];
            $finalYs = [];

            foreach ($items as $it) {
                $t = $it['text'];
                if (preg_match('/^8\.\s+Evaluation/i', $t)) {
                    $inEval = true;
                    continue;
                }
                if ($inEval && preg_match('/^9\.\s+Assessment/i', $t)) {
                    $inEval = false;
                    break;
                }
                if (!$inEval) {
                    continue;
                }
                if ($it['x'] > 250 && preg_match('/^\d+$/', $t)) {
                    $loCols[$t] = $it['x'];
                } elseif (preg_match('/MID\s*EXAM/i', $t)) {
                    $midYs[] = $it['y'];
                } elseif (preg_match('/FINAL\s*EXAM/i', $t)) {
                    $finalYs[] = $it['y'];
                }
            }

            if ($loCols && ($midYs || $finalYs)) {
                // 1. Check embedded PDF image icons (e.g. checkmark 13x13 vs dash 10x13) in Contents stream
                $contents = $page->get('Contents');
                $rawStream = is_array($contents)
                    ? implode("\n", array_map(fn ($c) => $c->getContent(), $contents))
                    : ($contents ? $contents->getContent() : '');

                $iconCalls = [];
                if ($rawStream !== '' && preg_match_all('/([\d.\-]+)\s+[\d.\-]+\s+[\d.\-]+\s+([\d.\-]+)\s+([\d.\-]+)\s+([\d.\-]+)\s+cm\s+\/(\S+)\s+Do/s', $rawStream, $imgMatches, PREG_SET_ORDER)) {
                    foreach ($imgMatches as $im) {
                        $w = (float) $im[1];
                        $h = (float) $im[2];
                        if ($w >= 8 && $w <= 22 && $h >= 8 && $h <= 22) {
                            $iconCalls[] = ['w' => $w, 'x' => (float) $im[3], 'y' => (float) $im[4], 'name' => $im[5]];
                        }
                    }
                }

                if ($iconCalls) {
                    $maxW = max(array_column($iconCalls, 'w'));
                    $minW = min(array_column($iconCalls, 'w'));
                    foreach (['UTS' => $midYs, 'UAS' => $finalYs] as $kind => $ys) {
                        foreach ($ys as $rowY) {
                            foreach ($iconCalls as $ic) {
                                if (abs($ic['y'] - $rowY) > 8.0) {
                                    continue;
                                }
                                // Checked box icon is wider (13x13) than dash icon (10x13)
                                $isChecked = ($maxW > $minW) ? ($ic['w'] >= $maxW - 0.5) : true;
                                if (!$isChecked) {
                                    continue;
                                }
                                $bestLo = null;
                                $bestDist = 18.0;
                                foreach ($loCols as $loNum => $colX) {
                                    $d = abs($ic['x'] - $colX);
                                    if ($d < $bestDist) {
                                        $bestDist = $d;
                                        $bestLo = $loNum;
                                    }
                                }
                                if ($bestLo !== null && !in_array($bestLo, $result[$kind], true)) {
                                    $result[$kind][] = $bestLo;
                                }
                            }
                        }
                    }
                }

                // 2. Fallback: text-based checkmarks in getDataTm()
                foreach (['UTS' => $midYs, 'UAS' => $finalYs] as $kind => $ys) {
                    if (!empty($result[$kind])) {
                        continue;
                    }
                    foreach ($ys as $rowY) {
                        foreach ($items as $it) {
                            if (abs($it['y'] - $rowY) > 6.0) {
                                continue;
                            }
                            if (preg_match('/^[✓✔√xX●•vV]$/u', $it['text'])) {
                                $bestLo = null;
                                $bestDist = 18.0;
                                foreach ($loCols as $loNum => $colX) {
                                    $d = abs($it['x'] - $colX);
                                    if ($d < $bestDist) {
                                        $bestDist = $d;
                                        $bestLo = $loNum;
                                    }
                                }
                                if ($bestLo !== null && !in_array($bestLo, $result[$kind], true)) {
                                    $result[$kind][] = $bestLo;
                                }
                            }
                        }
                    }
                }
            }
        }

        sort($result['UTS'], SORT_NATURAL);
        sort($result['UAS'], SORT_NATURAL);

        return $result;
    }

    /**
     * Determine default LO numbers for UTS/UAS from CO Evaluation (first) or Schedule (fallback).
     */
    private function defaultExamLosFromCo(?array $extractedCo, ?string $examKind): array
    {
        if (!$extractedCo || !$examKind) {
            return [];
        }

        $evalLos = $extractedCo['evaluation_los'][$examKind] ?? [];
        if (!empty($evalLos)) {
            return array_values(array_unique(array_map(fn ($n) => 'LO' . preg_replace('/\D+/', '', (string) $n), $evalLos)));
        }

        $schedule = $extractedCo['schedule'] ?? [];
        if (empty($schedule)) {
            return [];
        }

        $sks = $extractedCo['info']['sks'] ?? null;
        if (!$sks) {
            $maxSession = 0;
            foreach ($schedule as $group) {
                foreach ($group['rows'] ?? [] as $row) {
                    $maxSession = max($maxSession, (int) ($row['session'] ?? 0));
                }
            }
            $sks = $maxSession > 14 ? 4 : 2;
        }

        if ($examKind === 'UTS') {
            [$minS, $maxS] = $sks >= 4 ? [1, 14] : [1, 7];
        } else {
            [$minS, $maxS] = $sks >= 4 ? [15, 26] : [8, 13];
        }

        $found = [];
        foreach ($schedule as $group) {
            foreach ($group['rows'] ?? [] as $row) {
                $sess = (int) ($row['session'] ?? 0);
                if ($sess < $minS || $sess > $maxS) {
                    continue;
                }
                foreach ($row['los'] ?? [] as $loText) {
                    if (preg_match('/(\d+)/', (string) $loText, $m)) {
                        $found[(int) $m[1]] = 'LO' . ((int) $m[1]);
                    }
                }
            }
        }
        ksort($found);

        return array_values($found);
    }

    /**
     * Extract Section 7 (Schedule) grouped by Lecture/Lab type using PDF text coordinates.
     */
    private function parseCoScheduleFromPages(array $pages): array
    {
        $groups = [];
        $currentGroupIdx = null;
        $inSchedule = false;

        foreach ($pages as $page) {
            try {
                $dataTm = $page->getDataTm();
            } catch (\Throwable $e) {
                continue;
            }

            $items = [];
            foreach ($dataTm as $entry) {
                $x = (float) ($entry[0][4] ?? 0);
                $y = (float) ($entry[0][5] ?? 0);
                $txt = trim(str_replace("\xC2\xA0", ' ', (string) ($entry[1] ?? '')));
                if ($txt === '' || $y > 780.0 || $y < 40.0) {
                    continue;
                }
                if (preg_match('/^(Course Outline|FM\s*-\s*BINUS|Study Program\s+.+Bina Nusantara University)/iu', $txt)) {
                    continue;
                }
                $items[] = ['x' => $x, 'y' => $y, 'text' => $txt];
            }

            // Sort top-to-bottom (Y desc), then left-to-right (X asc)
            usort($items, function ($a, $b) {
                if (abs($a['y'] - $b['y']) > 2.5) {
                    return $b['y'] <=> $a['y'];
                }
                return $a['x'] <=> $b['x'];
            });

            // Detect section start/end and group headers + session anchor Y positions
            $sessionAnchors = [];
            $stopPage = false;

            foreach ($items as $it) {
                $t = $it['text'];
                if (preg_match('/^7\.\s+Schedule/i', $t)) {
                    $inSchedule = true;
                    continue;
                }
                if ($inSchedule && preg_match('/^(8\.\s+Evaluation|9\.\s+Assessment)/i', $t)) {
                    $inSchedule = false;
                    $stopPage = true;
                    break;
                }
                if (!$inSchedule) {
                    continue;
                }
                // Group subheading (e.g. "Lecture Reguler", "Laboratory Reguler")
                if ($it['x'] < 65.0 && !preg_match('/^(Session\/Mode|Related LO|Topics|References)$/i', $t)) {
                    $groups[] = ['title' => $t, 'rows' => []];
                    $currentGroupIdx = count($groups) - 1;
                    continue;
                }
                // Session number in Session/Mode column
                if ($it['x'] >= 55.0 && $it['x'] < 130.0 && preg_match('/^\d{1,2}$/', $t)) {
                    $sessionAnchors[] = [
                        'y' => $it['y'],
                        'session' => $t,
                        'group_idx' => $currentGroupIdx,
                    ];
                }
            }

            if (empty($sessionAnchors)) {
                continue;
            }

            // Ensure a group exists if no explicit subheading was caught
            if ($currentGroupIdx === null) {
                $groups[] = ['title' => 'Schedule', 'rows' => []];
                $currentGroupIdx = 0;
            }

            // Assign items to each session row based on Y interval
            foreach ($sessionAnchors as $idx => $anchor) {
                $yTop = $anchor['y'] + 4.0;
                $yBottom = isset($sessionAnchors[$idx + 1]) ? ($sessionAnchors[$idx + 1]['y'] + 4.0) : -INF;
                $gIdx = $anchor['group_idx'] ?? $currentGroupIdx;

                $modeParts = [];
                $loParts = [];
                $topicParts = [];
                $refParts = [];

                foreach ($items as $it) {
                    if ($it['y'] > $yTop || $it['y'] <= $yBottom) {
                        continue;
                    }
                    $t = $it['text'];
                    if (preg_match('/^(Session\/Mode|Related LO|Topics|References|7\.\s+Schedule)$/i', $t)) {
                        continue;
                    }
                    if ($it['x'] < 65.0) {
                        continue;
                    }
                    if ($it['x'] < 130.0) {
                        if ($t !== $anchor['session']) {
                            $modeParts[] = $t;
                        }
                    } elseif ($it['x'] < 185.0) {
                        $loParts[] = $t;
                    } elseif ($it['x'] < 430.0) {
                        $topicParts[] = $t;
                    } else {
                        $refParts[] = $t;
                    }
                }

                $groups[$gIdx]['rows'][] = [
                    'session' => $anchor['session'],
                    'mode' => trim(implode(' ', $modeParts)),
                    'los' => $loParts,
                    'topic_lines' => $topicParts,
                    'references' => trim(implode(' ', $refParts)),
                ];
            }

            if ($stopPage) {
                break;
            }
        }

        return array_values(array_filter($groups, fn ($g) => !empty($g['rows'])));
    }

    /**
     * Extract Assessment Rubric rows split into LO, Indicators, and 4 Proficiency Level columns
     * using PDF text coordinates (getDataTm).
     */
    private function parseCoRubricsFromPages(array $pages): array
    {
        $rubrics = [];
        $inRubric = false;
        $colBounds = [
            'ind_min'  => 91.0,
            'exc_min'  => 265.0,
            'good_min' => 343.0,
            'avg_min'  => 417.0,
            'poor_min' => 495.0,
        ];

        foreach ($pages as $page) {
            $pageText = $page->getText();
            if (!$inRubric && stripos($pageText, 'Assessment Rubric') === false) {
                continue;
            }

            $tm = $page->getDataTm();
            if (empty($tm)) {
                continue;
            }

            $headerBottomY = null;
            if (stripos($pageText, 'Assessment Rubric') !== false) {
                $inRubric = true;
                foreach ($tm as $item) {
                    $t = trim($item[1]);
                    $x = (float) $item[0][4];
                    $y = (float) $item[0][5];
                    if (strcasecmp($t, 'Excellent') === 0) $colBounds['exc_min'] = $x - 20;
                    if (strcasecmp($t, 'Good') === 0) $colBounds['good_min'] = $x - 25;
                    if (strcasecmp($t, 'Average') === 0) $colBounds['avg_min'] = $x - 20;
                    if (strcasecmp($t, 'Poor') === 0) $colBounds['poor_min'] = $x - 25;
                    if (preg_match('/^\(85\s*-\s*100\)$|^\(<=\s*64\)$/i', $t)) {
                        $headerBottomY = $headerBottomY === null ? $y : min($headerBottomY, $y);
                    }
                }
            }

            $items = [];
            $rowStarts = [];
            foreach ($tm as $item) {
                $t = trim($item[1]);
                if ($t === '') {
                    continue;
                }
                $x = (float) $item[0][4];
                $y = (float) $item[0][5];

                if ($y > 760 || $y < 60) {
                    continue;
                }
                if ($headerBottomY !== null && $y >= $headerBottomY - 5) {
                    continue;
                }
                if (preg_match('/^(Course Outline|FM - BINUS|Study Program|Prepared by|Approved by|Checked by|Acknowledged by|Subject Master|Subject Content|Head of Program)/i', $t)) {
                    continue;
                }

                if ($x >= $colBounds['ind_min'] && $x < $colBounds['exc_min'] && preg_match('/^\d+\.\d+\./', $t)) {
                    $rowStarts[] = $y;
                }
                $items[] = ['x' => $x, 'y' => $y, 'text' => $t];
            }

            if (empty($rowStarts)) {
                continue;
            }

            rsort($rowStarts);
            $uniqueStarts = [];
            foreach ($rowStarts as $ry) {
                if (empty($uniqueStarts) || abs(end($uniqueStarts) - $ry) > 8) {
                    $uniqueStarts[] = $ry;
                }
            }

            foreach ($uniqueStarts as $idx => $topY) {
                $maxY = $topY + 6;
                $minY = isset($uniqueStarts[$idx + 1]) ? ($uniqueStarts[$idx + 1] + 6) : 55;

                $rowItems = array_filter($items, fn($it) => $it['y'] <= $maxY && $it['y'] > $minY);
                usort($rowItems, fn($a, $b) => ($b['y'] <=> $a['y']) ?: ($a['x'] <=> $b['x']));

                $cols = ['lo' => [], 'indicator' => [], 'excellent' => [], 'good' => [], 'average' => [], 'poor' => []];
                foreach ($rowItems as $it) {
                    $x = $it['x'];
                    if ($x < $colBounds['ind_min']) {
                        $cols['lo'][] = $it['text'];
                    } elseif ($x < $colBounds['exc_min']) {
                        $cols['indicator'][] = $it['text'];
                    } elseif ($x < $colBounds['good_min']) {
                        $cols['excellent'][] = $it['text'];
                    } elseif ($x < $colBounds['avg_min']) {
                        $cols['good'][] = $it['text'];
                    } elseif ($x < $colBounds['poor_min']) {
                        $cols['average'][] = $it['text'];
                    } else {
                        $cols['poor'][] = $it['text'];
                    }
                }

                $lo = preg_replace('/\s+/', ' ', trim(implode(' ', $cols['lo'])));
                $indicator = preg_replace('/\s+/', ' ', trim(implode(' ', $cols['indicator'])));
                if ($indicator !== '') {
                    $excellent = preg_replace('/\s+/', ' ', trim(implode(' ', $cols['excellent'])));
                    $good      = preg_replace('/\s+/', ' ', trim(implode(' ', $cols['good'])));
                    $average   = preg_replace('/\s+/', ' ', trim(implode(' ', $cols['average'])));
                    $poor      = preg_replace('/\s+/', ' ', trim(implode(' ', $cols['poor'])));

                    $rubrics[] = [
                        'lo'                  => $lo,
                        'indicator'           => $indicator,
                        'excellent'           => $excellent,
                        'good'                => $good,
                        'average'             => $average,
                        'poor'                => $poor,
                        'proficiency_summary' => trim(implode(' | ', array_filter([$excellent, $good, $average, $poor]))),
                    ];
                }
            }
        }

        return $rubrics;
    }

    private function parseDdpsFile(string $fullPath, string $ext): array
    {
        $schedule = [];
        $meta = [];
        $header = [];

        try{
            if ($ext === 'xlsx' || $ext === 'xls'){
                if (class_exists(\PhpOffice\PhpSpreadsheet\IOFactory::class)){
                    $reader = \PhpOffice\PhpSpreadsheet\IOFactory::createReaderForFile($fullPath);
                    $spreadsheet = $reader->load($fullPath);

                    $sheet = $spreadsheet->getSheetByName('DDPS');
                    if (!$sheet){
                        foreach ($spreadsheet->getSheetNames() as $sName){
                            if (strtoupper(trim($sName)) === 'DDPS') {
                                $sheet = $spreadsheet->getSheetByName($sName);
                                break;
                            }
                        }
                    }

                    if ($sheet){
                        $highestRow = $sheet->getHighestDataRow();

                        // Title lines at the top
                        $headerRows = [];
                        for ($r = 1; $r <= min(15, $highestRow); $r++){
                            $headerRows[] = array_map(
                                fn ($c) => trim((string) $sheet->getCell("$c$r")->getValue()),
                                ['A', 'B', 'C', 'D', 'E', 'F']
                            );
                        }
                        $header = $this->ddpsHeaderInfo($headerRows);

                        for ($r = 1; $r <= $highestRow; $r++){
                            $noVal = trim((string)$sheet->getCell("A$r")->getValue());

                            if (is_numeric($noVal)){
                                $courseCode = trim((string)$sheet->getCell("E$r")->getValue());
                                $courseName = trim((string)$sheet->getCell("F$r")->getValue());

                                if ($courseCode !== '' || $courseName !== ''){
                                    $coordCode = trim((string)$sheet->getCell("H$r")->getValue());
                                    $coordName = trim((string)$sheet->getCell("I$r")->getValue());
                                    $coordinator = trim($coordCode . ($coordCode && $coordName ? ' - ' : '') . $coordName);

                                    $classVariant = trim((string)$sheet->getCell("G$r")->getValue());
                                    if ($classVariant === ''){
                                        $classVariant = 'Regular';
                                    }

                                    $yn = fn (string $col) => strtoupper(trim((string) $sheet->getCell("$col$r")->getValue())) === 'Y';

                                    $schedule[] = [
                                        'no'            => (int) $noVal,
                                        'exam_date'     => trim((string)$sheet->getCell("B$r")->getValue()) ?: '-',
                                        'time_shift'    => trim((string)$sheet->getCell("C$r")->getValue()) ?: '-',
                                        'duration'      => trim((string)$sheet->getCell("D$r")->getValue()) ?: '-',
                                        'course_code'   => $courseCode ?: '-',
                                        'course_name'   => $courseName ?: '-',
                                        'class_variant' => $classVariant,
                                        'coordinator'   => $coordinator ?: '-',
                                        'room_type'     => trim((string)$sheet->getCell("J$r")->getValue()) ?: '-',

                                        'flags' => [
                                            'onsite' => $yn('K'), 'take_home' => $yn('L'), 'submit_project' => $yn('M'), 'online' => $yn('N'),
                                            'closed_book' => $yn('O'), 'open_book' => $yn('P'), 'open_ebook' => $yn('Q'), 'oral' => $yn('R'), 'open_notes' => $yn('S'),
                                            'booklet' => $yn('U'), 'calculator' => $yn('V'), 'dictionary' => $yn('W'),
                                            'laptop' => $yn('X'), 'tablet' => $yn('Y'), 'smartphone' => $yn('Z'),
                                        ],
                                        'notes_sheets'  => trim((string)$sheet->getCell("T$r")->getValue()),
                                        'drawing_size'  => trim((string)$sheet->getCell("AA$r")->getValue()),
                                    ];
                                }
                            }
                        }
                    }
                }
            } elseif ($ext === 'csv' || $ext === 'txt'){
                $lines = file($fullPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
                $isDdpsSection = false;
                $headerRows = [];

                foreach ($lines as $line){
                    $row = str_getcsv($line);
                    if (empty($row)) continue;

                    $firstCol = trim($row[0] ?? '');
                    if (!is_numeric($firstCol) && count($headerRows) < 15){
                        $headerRows[] = array_map('trim', $row);
                    }
                    if (str_contains($firstCol, 'DAFTAR DOSEN PEMBUAT SOAL (DDPS)')){
                        $isDdpsSection = true;
                        continue;
                    }

                    // Detects when DDPS schedule starts with numeric "No"
                    if (($isDdpsSection || count($row) >= 9) && is_numeric($firstCol)){
                        $courseCode = trim($row[4] ?? '-');
                        $courseName = trim($row[5] ?? '-');
                        $coordCode = trim($row[7] ?? '');
                        $coordName = trim($row[8] ?? '');
                        $coordinator = trim($coordCode . ($coordCode && $coordName ? ' - ' : '') . $coordName);
                        $classVariant = trim($row[6] ?? '');
                        $yn = fn (int $i) => strtoupper(trim($row[$i] ?? '')) === 'Y';

                        $schedule[] = [
                            'no'            => (int) $firstCol,
                            'exam_date'     => trim($row[1] ?? '-'),
                            'time_shift'    => trim($row[2] ?? '-'),
                            'duration'      => trim($row[3] ?? '-'),
                            'course_code'   => $courseCode,
                            'course_name'   => $courseName,
                            'class_variant' => $classVariant !== '' ? $classVariant : 'Regular',
                            'coordinator'   => $coordinator ?: '-',
                            'room_type'     => trim($row[9] ?? '-'),
                            'flags' => [
                                'onsite' => $yn(10), 'take_home' => $yn(11), 'submit_project' => $yn(12), 'online' => $yn(13),
                                'closed_book' => $yn(14), 'open_book' => $yn(15), 'open_ebook' => $yn(16), 'oral' => $yn(17), 'open_notes' => $yn(18),
                                'booklet' => $yn(20), 'calculator' => $yn(21), 'dictionary' => $yn(22),
                                'laptop' => $yn(23), 'tablet' => $yn(24), 'smartphone' => $yn(25),
                            ],
                            'notes_sheets'  => trim($row[19] ?? ''),
                            'drawing_size'  => trim($row[26] ?? ''),
                        ];
                    }
                }
                $header = $this->ddpsHeaderInfo($headerRows);
            }
        } catch (\Throwable $e) {

        }

        return ['schedule' => $schedule, 'meta' => $meta, 'header' => $header];
    }

    public function downloadDocument(ExamDocument $document)
    {
        $user = auth()->user();
        if ($user->role === 'scc') {
            abort_unless($document->type === 'DDPS' || $document->uploaded_by === $user->id || in_array($document->type, ['CO', 'EXAM_SCHEDULE'], true), 403, 'You do not have permission to download this document.');
        } elseif ($user->role === 'deputy') {
            abort_unless($document->uploaded_by === $user->id || in_array($document->type, ['DDPS', 'MEETING_LIST'], true), 403, 'You do not have permission to download this document.');
        } elseif ($user->isLecturer()){
            if ($document->type !== 'DDPS'){
                abort_unless($document->type === 'CO', 403, 'Lecturers can only view CO and DDPS documents.');
                $period = $this->currentAcademicPeriod();
                $assignedCourseIds = CoursePicAssignment::where('lecturer_id', $user->id)
                    ->where('academic_period', $period)
                    ->pluck('course_id')
                    ->unique()
                    ->filter();
                abort_unless($assignedCourseIds->contains($document->course_id), 403, 'You can only view Course Outlines for courses you are currently assigned as PIC.');
            }
        }

        abort_unless(Storage::exists($document->file_path), 404, 'The file is missing from storage.');

        return Storage::download($document->file_path, $document->original_name);
    }

    public function dismissNotification(LecturerNotification $notification)
    {
        abort_unless($notification->user_id === auth()->id(), 403);
        $notification->update(['read_at' => now()]);

        return back();
    }

    private function uploadTypesFor(string $role): array
    {
        return match ($role) {
            'scc' => [
                'CO' => ExamDocument::TYPES['CO'],
                'EXAM_SCHEDULE' => ExamDocument::TYPES['EXAM_SCHEDULE'],
            ],
            'deputy' => [
                'DDPS' => ExamDocument::TYPES['DDPS'],
                'MEETING_LIST' => ExamDocument::TYPES['MEETING_LIST'],
            ],
            default => [],
        };
    }

    private function notifyAllUsers(string $message, ?int $excludeUserId = null): void
    {
        $ids = User::when($excludeUserId, fn ($q) => $q->where('id', '!=', $excludeUserId))
            ->pluck('id');
        foreach ($ids as $id) {
            LecturerNotification::create(['user_id' => $id, 'message' => $message]);
        }
    }

    private function notifyLecturers(string $message): void
    {
        $period = $this->currentAcademicPeriod();
        $ids = CoursePicAssignment::where('academic_period', $period)
            ->whereNotNull('lecturer_id')
            ->distinct()
            ->pluck('lecturer_id');
        foreach ($ids as $id) {
            LecturerNotification::create(['user_id' => $id, 'message' => $message]);
        }
    }

    public const MAX_PIC_PER_LECTURER = 3;

    public function syncDdpsVariants()
    {
        $period = $this->currentAcademicPeriod();
        $ddpsDoc = ExamDocument::where('type', 'DDPS')
            ->where('academic_period', $period)
            ->latest('id')
            ->first();
        if (!$ddpsDoc || !Storage::exists($ddpsDoc->file_path)) {
            return redirect()->route('pic-assignments.index')->with('status', 'No DDPS document found to sync.');
        }

        $courses = Course::with('lecturers')->orderBy('name')->get();
        $ext = strtolower(pathinfo($ddpsDoc->original_name, PATHINFO_EXTENSION));
        $parsed = $this->parseDdpsFile(Storage::path($ddpsDoc->file_path), $ext);
        $ddpsSchedule = $parsed['schedule'] ?? [];

        if (empty($ddpsSchedule)) {
            return redirect()->route('pic-assignments.index')->with('status', 'No exam items found in DDPS.');
        }

        $courseMap = $courses->keyBy(fn($c) => strtolower(trim($c->name)));
        $allLecturers = User::whereIn('role', ['lecturer', 'lecturer_pic'])->get();

        $ddpsByCourse = [];
        foreach ($ddpsSchedule as $item) {
            $cName = strtolower(trim($item['course_name'] ?? ''));
            $matched = $courseMap->get($cName);
            if (!$matched) {
                $matched = $courses->first(fn($c) => str_contains(strtolower($c->name), $cName));
            }
            if ($matched) {
                $ddpsByCourse[$matched->id][] = $item;
            }
        }

        $syncedCount = 0;
        foreach ($ddpsByCourse as $courseId => $items) {
            $hasMultiple = count($items) > 1;
            $regularCounter = 0;
            $globalCounter = 0;

            foreach ($items as $item) {
                $isGlobal = str_contains(strtolower($item['class_variant'] ?? ''), 'global');

                if ($isGlobal) {
                    $globalCounter++;
                    $classType = $globalCounter === 1 ? 'global' : 'global_variant_' . $globalCounter;
                } else {
                    $regularCounter++;
                    $classType = $hasMultiple ? 'variant_' . $regularCounter : 'regular';
                }

                // Try to resolve lecturer coordinator from DDPS item if present
                $coordString = trim($item['coordinator'] ?? '');
                $matchedLecId = null;

                if ($coordString !== '' && $coordString !== '-') {
                    // Extract code and name from "D4689 - Rulyna, S.Kom., M.M." or similar
                    $parts = explode('-', $coordString, 2);
                    $coordCode = trim($parts[0]);
                    $coordName = trim($parts[1] ?? '');

                    // Clean titles from name (e.g. "Rulyna, S.Kom., M.M." -> "Rulyna")
                    $cleanName = preg_replace('/,.*$/', '', $coordName);
                    $cleanName = trim($cleanName);

                    // 0. Match by lecturer code first
                    $matchedLecturer = $coordCode !== ''
                        ? $allLecturers->first(fn ($lec) => strcasecmp((string) $lec->lecturer_code, $coordCode) === 0)
                        : null;

                    // 1. Try matching by exact name
                    if (!$matchedLecturer){
                        $matchedLecturer = $allLecturers->first(function ($lec) use ($cleanName, $coordName){
                            return strcasecmp($lec->name, $cleanName) === 0 || strcasecmp($lec->name, $coordName) === 0;
                        });
                    }

                    // 2. Try partial name match
                    if (!$matchedLecturer && strlen($cleanName) >= 3) {
                        $matchedLecturer = $allLecturers->first(function ($lec) use ($cleanName) {
                            return stripos($lec->name, $cleanName) !== false || stripos($cleanName, $lec->name) !== false;
                        });
                    }

                    // 3. Fallback: match by code/email or create a lecturer account for them
                    if (!$matchedLecturer) {
                        $email = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $coordCode ?: $cleanName)) . '@binus.ac.id';
                        $displayName = $coordName ?: ($coordCode ?: 'Lecturer');
                        $matchedLecturer = User::firstOrCreate(
                            ['email' => $email],
                            [
                                'name' => $displayName,
                                'lecturer_code' => $coordCode ?: null,
                                'role' => 'lecturer',
                                'password' => 'Exam@12345',
                                'must_change_password' => false,
                            ]
                        );
                        $allLecturers->push($matchedLecturer);
                    }

                    if ($matchedLecturer && $coordCode !== '' && empty($matchedLecturer->lecturer_code)){
                        $matchedLecturer->update(['lecturer_code' => $coordCode]);
                    }

                    if ($matchedLecturer) {
                        $matchedLecId = $matchedLecturer->id;
                        \Illuminate\Support\Facades\DB::table('course_lecturer')->upsert([
                            'course_id' => $courseId,
                            'user_id' => $matchedLecId,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ], ['course_id', 'user_id'], ['updated_at']);
                    }
                }

                $assignment = CoursePicAssignment::where('course_id', $courseId)
                    ->where('class_type', $classType)
                    ->where('academic_period', $period)
                    ->first();

                if ($assignment) {
                    // Update the existing assignment with extracted coordinator if found
                    $updateData = ['academic_period' => $period];
                    if ($matchedLecId && $assignment->lecturer_id !== $matchedLecId) {
                        $updateData['lecturer_id'] = $matchedLecId;
                        $updateData['assigned_by'] = auth()->id();
                        $syncedCount++;
                    }
                    $assignment->update($updateData);
                } else {
                    CoursePicAssignment::create([
                        'course_id'       => $courseId,
                        'class_type'      => $classType,
                        'academic_period' => $period,
                        'lecturer_id'     => $matchedLecId,
                        'assigned_by'     => auth()->id(),
                    ]);
                    $syncedCount++;
                }
            }
        }

        return redirect()->route('pic-assignments.index')->with('success', "Synced $syncedCount variant assignment(s) from DDPS.");
    }

    public function picAssignments()
    {
        $courses = Course::with('lecturers')->orderBy('name')->get();

        // Check if there is a DDPS document uploaded for current period
        $period = $this->currentAcademicPeriod();
        $ddpsDoc = ExamDocument::where('type', 'DDPS')
            ->where('academic_period', $period)
            ->latest('id')
            ->first();
        $ddpsSchedule = [];
        if ($ddpsDoc && Storage::exists($ddpsDoc->file_path)) {
            $ext = strtolower(pathinfo($ddpsDoc->original_name, PATHINFO_EXTENSION));
            $parsed = $this->parseDdpsFile(Storage::path($ddpsDoc->file_path), $ext);
            $ddpsSchedule = $parsed['schedule'] ?? [];
        }

        // Clean up legacy var_1, var_7, etc. from earlier runs if any
        CoursePicAssignment::where('class_type', 'like', 'var_%')->delete();

        // Ensure every course has at least 1 default Regular variant for this period
        foreach ($courses as $c) {
            CoursePicAssignment::firstOrCreate(
                ['course_id' => $c->id, 'class_type' => 'regular', 'academic_period' => $period],
                ['lecturer_id' => null, 'assigned_by' => null]
            );
        }

        $assignments = CoursePicAssignment::with(['lecturer', 'course'])
            ->where('academic_period', $period)
            ->get();
        $classTypes = CoursePicAssignment::CLASS_TYPES;

        $assignmentsByCourse = $assignments->groupBy('course_id');

        $multiPics = $assignments
            ->filter(fn($a) => !empty($a->lecturer_id))
            ->groupBy('lecturer_id')
            ->filter(fn($group) => $group->pluck('course_id')->unique()->count() >= self::MAX_PIC_PER_LECTURER);

        $lecturerLoad = $assignments
            ->filter(fn($a) => !empty($a->lecturer_id))
            ->groupBy('lecturer_id')
            ->map(fn($group) => $group->pluck('course_id')->unique()->count());

        // Seed/ensure our 3 standard decoy lecturer accounts exist
        $decoyAccounts = [
            ['name' => 'Lecturer 1', 'email' => 'dosen1@gmail.com', 'role' => 'lecturer'],
            ['name' => 'Lecturer 2', 'email' => 'dosen2@gmail.com', 'role' => 'lecturer'],
            ['name' => 'Lecturer 3', 'email' => 'dosen3@gmail.com', 'role' => 'lecturer'],
        ];
        foreach ($decoyAccounts as $acc) {
            User::firstOrCreate(
                ['email' => $acc['email']],
                [
                    'name' => $acc['name'],
                    'role' => $acc['role'],
                    'password' => 'Exam@12345',
                    'must_change_password' => false,
                ]
            );
        }

        // Get all available lecturers (both seeded decoys and any imported lecturers)
        $allLecturers = User::whereIn('role', ['lecturer', 'lecturer_pic'])
            ->orderBy('name')
            ->get();

        return view('pic-assignments.index', compact('courses', 'assignments', 'assignmentsByCourse', 'classTypes', 'multiPics', 'lecturerLoad', 'ddpsDoc', 'ddpsSchedule', 'allLecturers'));
    }

    public function savePicAssignment(Request $request)
    {
        $validated = $request->validate([
            'course_id' => ['required', 'integer', 'exists:courses,id'],
            'class_type' => ['nullable', 'string', 'max:50'],
            'custom_variant' => ['nullable', 'string', 'max:50'],
            'lecturer_id' => [
                'required', 'integer', 'exists:users,id',
            ],
        ]);

        $lecturerId = (int) $validated['lecturer_id'];
        $courseId = (int) $validated['course_id'];

        // Automatically ensure lecturer is associated with the course
        \Illuminate\Support\Facades\DB::table('course_lecturer')->upsert([
            'course_id' => $courseId,
            'user_id' => $lecturerId,
            'created_at' => now(),
            'updated_at' => now(),
        ], ['course_id', 'user_id'], ['updated_at']);
        
        // Determine variant key (either chosen preset or custom string normalized)
        $rawVariant = !empty($validated['custom_variant'])
            ? trim($validated['custom_variant'])
            : ($validated['class_type'] ?? 'regular');

        $classType = strtolower(str_replace([' ', '-'], '_', $rawVariant));

        // Check workload limit: check how many distinct courses this lecturer is assigned to in this period
        $period = $this->currentAcademicPeriod();
        $existingAssignedCourses = CoursePicAssignment::where('lecturer_id', $lecturerId)
            ->where('academic_period', $period)
            ->where(function ($q) use ($courseId, $classType) {
                $q->where('course_id', '!=', $courseId)
                  ->orWhere('class_type', '!=', $classType);
            })
            ->pluck('course_id')
            ->unique();

        $wouldExceedLimit = !$existingAssignedCourses->contains($courseId)
            && $existingAssignedCourses->count() >= self::MAX_PIC_PER_LECTURER;

        // Find or create assignment scoped to current period
        $assignment = CoursePicAssignment::where('course_id', $courseId)
            ->where('class_type', $classType)
            ->where('academic_period', $period)
            ->first();

        if ($assignment) {
            $assignment->update([
                'lecturer_id' => $lecturerId,
                'assigned_by' => auth()->id(),
            ]);
        } else {
            CoursePicAssignment::create([
                'course_id'       => $courseId,
                'class_type'      => $classType,
                'academic_period' => $period,
                'lecturer_id'     => $lecturerId,
                'assigned_by'     => auth()->id(),
            ]);
        }

        ExamQuestion::where('course_id', $courseId)
            ->where('class_type', $classType)
            ->where('academic_period', $period)
            ->whereIn('status', ['draft', 'submitted'])
            ->update(['lecturer_id' => $lecturerId]);

        $variantLabel = CoursePicAssignment::CLASS_TYPES[$classType] ?? ucwords(str_replace('_', ' ', $classType));
        $message = "Lecturer PIC assigned for variant: {$variantLabel}.";
        if ($wouldExceedLimit) {
            $message .= ' Notice: This lecturer has ' . self::MAX_PIC_PER_LECTURER . ' or more courses assigned.';
        }

        return redirect()->route('pic-assignments.index')->with('success', $message);
    }

    public function deletePicAssignment(CoursePicAssignment $assignment)
    {
        // If the variant exists (e.g. global class or specific variant), unassign the lecturer
        // so the variant row remains intact, but the lecturer is no longer PIC
        $assignment->update([
            'lecturer_id' => null,
            'assigned_by' => auth()->id(),
        ]);

        return redirect()->route('pic-assignments.index')->with('success', 'PIC removed from ' . $assignment->label() . ' (variant retained).');
    }

    public function deputyVariants()
    {
        $courses = Course::with('lecturers')->orderBy('name')->get();
        $period = $this->currentAcademicPeriod();

        // Ensure every course has at least 1 default Regular variant (with no PIC by default) for current period
        foreach ($courses as $c) {
            CoursePicAssignment::firstOrCreate(
                ['course_id' => $c->id, 'class_type' => 'regular', 'academic_period' => $period],
                ['lecturer_id' => null, 'assigned_by' => null]
            );
        }

        $assignments = CoursePicAssignment::with(['lecturer', 'course'])
            ->where('academic_period', $period)
            ->get();
        $assignmentsByCourse = $assignments->groupBy('course_id');

        $multiPics = $assignments
            ->filter(fn($a) => !empty($a->lecturer_id))
            ->groupBy('lecturer_id')
            ->filter(fn($group) => $group->pluck('course_id')->unique()->count() >= self::MAX_PIC_PER_LECTURER);

        $lecturerLoad = $assignments
            ->filter(fn($a) => !empty($a->lecturer_id))
            ->groupBy('lecturer_id')
            ->map(fn($group) => $group->pluck('course_id')->unique()->count());

        return view('deputy.variants', compact('courses', 'assignments', 'assignmentsByCourse', 'multiPics', 'lecturerLoad'));
    }

    public function deputyAddVariant(Request $request)
    {
        $validated = $request->validate([
            'course_id' => ['required', 'integer', 'exists:courses,id'],
            'target_type' => ['required', Rule::in(['regular', 'global'])],
        ]);

        $courseId = (int) $validated['course_id'];
        $targetType = $validated['target_type'];
        $period = $this->currentAcademicPeriod();

        // If target is global: global usually doesn't have multiple variants, so use 'global'
        if ($targetType === 'global') {
            $classType = 'global';
        } else {
            // Calculate next regular variant number for this course (variant_1, variant_2, etc.)
            $existingVariantNums = CoursePicAssignment::where('course_id', $courseId)
                ->where('academic_period', $period)
                ->where('class_type', 'like', 'variant_%')
                ->pluck('class_type')
                ->map(function ($t) {
                    return preg_match('/^variant_(\d+)$/i', $t, $m) ? (int)$m[1] : 0;
                })
                ->filter();

            $nextNum = $existingVariantNums->isEmpty() ? 1 : ($existingVariantNums->max() + 1);
            $classType = 'variant_' . $nextNum;
        }

        // Check if this variant already exists for current period
        if (CoursePicAssignment::where('course_id', $courseId)
            ->where('class_type', $classType)
            ->where('academic_period', $period)
            ->exists()) {
            return redirect()->route('deputy.variants')->with('status', 'Variant ' . ucwords(str_replace('_', ' ', $classType)) . ' already exists for this course.');
        }

        $course = Course::findOrFail($courseId);

        CoursePicAssignment::create([
            'course_id'       => $courseId,
            'class_type'      => $classType,
            'academic_period' => $period,
            'lecturer_id'     => null,
            'assigned_by'     => auth()->id(),
        ]);

        return redirect()->route('deputy.variants')->with('success', 'Added ' . ($targetType === 'global' ? 'Global Class' : 'Variant ' . $nextNum) . ' for ' . $course->name . '.');
    }

    public function deputyDeleteVariant(CoursePicAssignment $assignment)
    {
        // Prevent removal of the default Regular variant
        if ($assignment->class_type === 'regular') {
            return redirect()->route('deputy.variants')->with('status', 'The regular variant is mandatory and cannot be removed.');
        }

        $label = $assignment->label();
        $assignment->delete();

        return redirect()->route('deputy.variants')->with('success', "Removed $label.");
    }

    public function questions()
    {
        $period = $this->currentAcademicPeriod();
        $questions = ExamQuestion::with('course')
            ->where('lecturer_id', auth()->id())
            ->where('academic_period', $period)
            ->latest()
            ->get();

        $assignments = CoursePicAssignment::with('course')
            ->where('lecturer_id', auth()->id())
            ->where('academic_period', $period)
            ->orderBy('course_id')
            ->orderBy('class_type')
            ->get();

        // Find which assignments already have exams finalized by the Deputy in this period
        $finalizedCourseKeys = ExamQuestion::where('lecturer_id', auth()->id())
            ->where('academic_period', $period)
            ->where('status', 'finalized')
            ->get()
            ->map(fn($q) => $q->course_id . '-' . $q->class_type)
            ->all();

        $hasDdps = ExamDocument::where('type', 'DDPS')
            ->where('academic_period', $period)
            ->exists();

        $coCourseIds = ExamDocument::where('type', 'CO')
            ->where('academic_period', $period)
            ->whereNotNull('course_id')
            ->pluck('course_id')
            ->unique()
            ->all();

        $questionByCourseKey = $questions
            ->groupBy(fn($q) => $q->course_id . '-' . $q->class_type)
            ->map(fn($group) => $group->filter(fn($q) => $q->status !== 'draft')
                ->sortByDesc('updated_at')
                ->first() ?? $group->sortByDesc('updated_at')->first());

        return view('questions.index', compact('questions', 'assignments', 'finalizedCourseKeys', 'hasDdps', 'coCourseIds', 'questionByCourseKey'));
    }

    public function createQuestion(Request $request)
    {
        $period = $this->currentAcademicPeriod();
        $assignments = $this->myAssignments();

        $hasDdps = ExamDocument::where('type', 'DDPS')
            ->where('academic_period', $period)
            ->exists();

        $coCourseIds = ExamDocument::where('type', 'CO')
            ->where('academic_period', $period)
            ->whereNotNull('course_id')
            ->pluck('course_id')
            ->unique()
            ->all();

        $readyAssignments = $hasDdps
            ? $assignments->filter(fn ($a) => in_array($a->course_id, $coCourseIds, true))->values()
            : collect();

        $draft = null;
        $selected = $readyAssignments->first()?->id;

        if ($request->filled('draft')) {
            $draft = ExamQuestion::where('id', $request->query('draft'))
                ->where('lecturer_id', auth()->id())
                ->where('academic_period', $period)
                ->whereIn('status', ['draft', 'revision_requested'])
                ->firstOrFail();

            abort_unless(
                $hasDdps && in_array($draft->course_id, $coCourseIds, true),
                403,
                'You cannot access this course or fill in exam questions until both the DDPS and its Course Outline (CO) have been uploaded.'
            );

            $match = $readyAssignments->first(fn ($a) => $a->course_id === $draft->course_id && $a->class_type === $draft->class_type);
            $selected = $match?->id ?? $selected;
        } elseif ($request->filled('assignment') && $assignments->contains('id', (int) $request->query('assignment'))) {
            $requestedId = (int) $request->query('assignment');
            $requested = $assignments->firstWhere('id', $requestedId);

            abort_unless(
                $requested && $hasDdps && in_array($requested->course_id, $coCourseIds, true),
                403,
                'You cannot access this course or fill in exam questions until both the DDPS and its Course Outline (CO) have been uploaded.'
            );

            $selected = $requestedId;
        }

        abort_if(
            $readyAssignments->isEmpty(),
            403,
            'You cannot access any assigned course yet. Both the DDPS and the Course Outline (CO) must be uploaded first.'
        );

        $assignments = $readyAssignments;

        $selectedAssignment = $assignments->firstWhere('id', $selected);
        if ($selectedAssignment) {
            $isFinalized = ExamQuestion::where('course_id', $selectedAssignment->course_id)
                ->where('class_type', $selectedAssignment->class_type)
                ->where('academic_period', $period)
                ->where('status', 'finalized')
                ->exists();

            abort_if($isFinalized, 403, 'This exam has already been finalized by the Deputy and cannot be edited or filled in further.');

            abort_if(
                $this->hasSubmittedExamForAssignment($selectedAssignment, $period, $draft),
                403,
                'Exam questions for this assignment have already been submitted to SCC.'
            );
        }

        $sections = $draft?->sections() ?: [ExamQuestion::blankSection()];
        $ddps = ExamDocument::where('type', 'DDPS')
            ->where('academic_period', $period)
            ->latest('id')
            ->first();

        // Find CO document for this course in current period
        $coDocument = null;
        $extractedCo = null;
        if ($selectedAssignment) {
            $coDocument = ExamDocument::where('type', 'CO')
                ->where('course_id', $selectedAssignment->course_id)
                ->where('academic_period', $period)
                ->latest('id')
                ->first();

            if ($coDocument && Storage::exists($coDocument->file_path)) {
                $ext = strtolower(pathinfo($coDocument->original_name, PATHINFO_EXTENSION));
                if ($ext === 'pdf') {
                    $extractedCo = $this->parseCourseOutlinePdf(Storage::path($coDocument->file_path));
                }
            }
        }

        if (!$draft && $extractedCo) {
            $examKind = $this->detectExamKindForPeriod($period) ?? 'UTS';
            $defaultLos = $this->defaultExamLosFromCo($extractedCo, $examKind);
            if (!empty($defaultLos)) {
                $sections[0]['lo'] = $defaultLos;
            }
        }

        return view('questions.create', compact('assignments', 'draft', 'selected', 'sections', 'ddps', 'coDocument', 'extractedCo'));
    }

    public function storeQuestion(Request $request)
    {
        $assignments = $this->myAssignments();
        $validated = $request->validate(array_merge([
            'draft_id' => ['nullable', 'integer'],
            'assignment_id' => ['required', 'integer', Rule::in($assignments->pluck('id')->all())],
            'action' => ['required', 'string'],
            'formula_svgs' => ['nullable', 'string', 'max:3000000'],
            'formula_pngs' => ['nullable', 'string', 'max:6000000'],
        ], $this->contentRules()));

        $assignment = $assignments->firstWhere('id', (int) $validated['assignment_id']);

        // Ensure both DDPS and CO have been uploaded for this course in this period
        $period = $this->currentAcademicPeriod();
        $hasDdps = ExamDocument::where('type', 'DDPS')
            ->where('academic_period', $period)
            ->exists();
        $hasCo = ExamDocument::where('type', 'CO')
            ->where('course_id', $assignment->course_id)
            ->where('academic_period', $period)
            ->exists();

        abort_unless(
            $hasDdps && $hasCo,
            403,
            'You cannot access this course or fill in exam questions until both the DDPS and its Course Outline (CO) have been uploaded.'
        );

        // Check if an exam for this assignment is already finalized by the Deputy in this period
        $isFinalized = ExamQuestion::where('course_id', $assignment->course_id)
            ->where('class_type', $assignment->class_type)
            ->where('academic_period', $period)
            ->where('status', 'finalized')
            ->exists();

        abort_if($isFinalized, 403, 'This exam has already been finalized by the Deputy and cannot be modified.');

        $sections = $this->readSections($request);
        $action = $validated['action'];

        $draft = null;
        if (!empty($validated['draft_id'])) {
            $draft = ExamQuestion::where('id', $validated['draft_id'])
                ->where('lecturer_id', auth()->id())
                ->where('academic_period', $period)
                ->whereIn('status', ['draft', 'revision_requested'])
                ->firstOrFail();
        }

        abort_if(
            $this->hasSubmittedExamForAssignment($assignment, $period, $draft),
            403,
            'Exam questions for this assignment have already been submitted to SCC.'
        );

        if ($action === 'add_section'
            || str_starts_with($action, 'add_question_')
            || str_starts_with($action, 'add_subquestion_')
            || str_starts_with($action, 'remove_section_')
            || str_starts_with($action, 'remove_question_')
            || str_starts_with($action, 'remove_subquestion_')) {
            $sections = $this->addSlot($sections, $action);
            $draft = $this->saveDraft($draft, $assignment, $sections);
            $this->storeFormulaImages($draft, $request);

            return redirect()->route('questions.create', ['draft' => $draft->id]);
        }

        if ($action === 'save_draft') {
            $draft = $this->saveDraft($draft, $assignment, $sections);
            $this->storeFormulaImages($draft, $request);

            return redirect()->route('questions.create', ['draft' => $draft->id])->with('success', 'Draft saved.');
        }

        abort_unless($action === 'submit', 422);

        $clean = $this->stripEmpty($sections);
        $errors = $this->completenessErrors($clean);
        if ($errors) {
            return back()->withErrors($errors)->withInput();
        }

        $draft = $this->saveDraft($draft, $assignment, $clean);
        $this->storeFormulaImages($draft, $request);
        $draft->update(['status' => 'submitted', 'deputy_notes' => null]);

        return redirect()->route('questions.index')->with('success', 'Exam questions submitted to SCC.');
    }

    public function deleteDraft(ExamQuestion $question)
    {
        abort_unless($question->lecturer_id === auth()->id(), 403, 'This is not your exam.');
        abort_unless($question->status === 'draft', 422, 'Only drafts can be deleted.');

        $question->delete();

        return redirect()->route('questions.index')->with('success', 'Draft deleted.');
    }

    private function ddpsHeaderInfo(array $rows): array
    {
        $patterns = [
            'academic_period' => '/PERIODE\s+AKADEMIK\s*:?\s*(.*)$/iu',
            'exam_period'     => '/PERIODE\s+UJIAN\s*:?\s*(.*)$/iu',
            'gugus'           => '/Gugus\s+Matakuliah\s*:?\s*(.*)$/iu',
        ];
        $info = [];
        foreach ($rows as $cells){
            foreach ($cells as $i => $cell){
                foreach ($patterns as $key => $re){
                    if (isset($info[$key]) || !preg_match($re, (string) $cell, $m)){
                        continue;
                    }
                    $value = trim($m[1]);
                    if ($value === ''){
                        foreach (array_slice($cells, $i + 1) as $next){
                            if (trim((string) $next) !== ''){
                                $value = trim((string) $next);
                                break;
                            }
                        }
                    }
                    if ($value !== ''){
                        $info[$key] = $value;
                    }
                }
            }
        }

        return $info;
    }

    private function picExamHistoryFor(?int $courseId): array
    {
        if (!$courseId) {
            return [];
        }

        $questions = ExamQuestion::with('lecturer')
            ->where('course_id', $courseId)
            ->orderByDesc('academic_period')
            ->orderByDesc('updated_at')
            ->get();

        $assignments = CoursePicAssignment::with('lecturer')
            ->where('course_id', $courseId)
            ->whereNotNull('lecturer_id')
            ->orderByDesc('academic_period')
            ->orderBy('class_type')
            ->get();

        // Cache UTS/UAS detection from the DDPS header per academic_period
        $ddpsExamKindByPeriod = [];
        $periodsNeeded = $questions->pluck('academic_period')
            ->merge($assignments->pluck('academic_period'))
            ->filter()
            ->unique();

        foreach ($periodsNeeded as $period) {
            $ddpsExamKindByPeriod[$period] = $this->detectExamKindForPeriod($period);
        }

        $formatClassType = static function (?string $type): string {
            $type = (string) $type;
            if (isset(CoursePicAssignment::CLASS_TYPES[$type])) {
                return CoursePicAssignment::CLASS_TYPES[$type];
            }
            if (preg_match('/^(?:variant|var)_(\d+)$/i', $type, $m)) {
                return 'Variant ' . $m[1];
            }
            return $type !== '' ? ucwords(str_replace('_', ' ', $type)) : '-';
        };

        $detectFromText = static function (?string $text): ?string {
            $upper = strtoupper((string) $text);
            if ($upper === '') {
                return null;
            }
            if (preg_match('/\bUTS\b|TENGAH|\bMID(?:\s*TERM)?\b/', $upper)) {
                return 'UTS';
            }
            if (preg_match('/\bUAS\b|AKHIR|\bFINAL\b/', $upper)) {
                return 'UAS';
            }
            return null;
        };

        $history = [];
        $seenAssignmentKeys = [];

        foreach ($questions as $q) {
            $period = $q->academic_period ?? '-';
            $examType = $detectFromText($q->title) ?? ($ddpsExamKindByPeriod[$period] ?? null) ?? '-';
            $seenKey = $period . '|' . $q->class_type . '|' . $q->lecturer_id;
            $seenAssignmentKeys[$seenKey] = true;

            $history[] = [
                'academic_period' => $period,
                'exam_type'       => $examType,
                'class_label'     => $formatClassType($q->class_type),
                'lecturer_id'     => $q->lecturer_id,
                'lecturer_name'   => $q->lecturer?->name ?? '-',
                'lecturer_code'   => $q->lecturer?->lecturer_code ?? '',
                'exam_title'      => $q->title ?: 'Untitled draft',
                'status_label'    => $q->statusLabel(),
                'raw_status'      => $q->status,
                'updated_at'      => ($q->finalized_at ?? $q->approved_at ?? $q->updated_at)?->format('d M Y') ?? '-',
                'question_id'     => $q->id,
            ];
        }

        foreach ($assignments as $a) {
            $period = $a->academic_period ?? '-';
            $seenKey = $period . '|' . $a->class_type . '|' . $a->lecturer_id;
            if (isset($seenAssignmentKeys[$seenKey])) {
                continue;
            }

            $history[] = [
                'academic_period' => $period,
                'exam_type'       => $ddpsExamKindByPeriod[$period] ?? '-',
                'class_label'     => $formatClassType($a->class_type),
                'lecturer_id'     => $a->lecturer_id,
                'lecturer_name'   => $a->lecturer?->name ?? '-',
                'lecturer_code'   => $a->lecturer?->lecturer_code ?? '',
                'exam_title'      => 'No exam created yet',
                'status_label'    => 'PIC Assigned',
                'raw_status'      => 'assigned',
                'updated_at'      => $a->updated_at?->format('d M Y') ?? '-',
                'question_id'     => null,
            ];
        }

        return $history;
    }

    private function detectExamKindForPeriod(string $period): ?string
    {
        $doc = ExamDocument::where('type', 'DDPS')
            ->where('academic_period', $period)
            ->latest('id')
            ->first();

        if (!$doc || !Storage::exists($doc->file_path)) {
            return null;
        }

        try {
            $ext = strtolower(pathinfo($doc->original_name, PATHINFO_EXTENSION));
            $parsed = $this->parseDdpsFile(Storage::path($doc->file_path), $ext);
            $examPeriod = strtoupper((string) ($parsed['header']['exam_period'] ?? ''));

            if ($examPeriod !== '') {
                if (preg_match('/\bUTS\b|TENGAH|\bMID\b/', $examPeriod)) {
                    return 'UTS';
                }
                if (preg_match('/\bUAS\b|AKHIR|\bFINAL\b/', $examPeriod)) {
                    return 'UAS';
                }
            }
        } catch (\Throwable $e) {
            return null;
        }

        return null;
    }

    private function ddpsContextFor(CoursePicAssignment $assignment): array
    {
        $period = $assignment->academic_period ?? $this->currentAcademicPeriod();
        $doc = ExamDocument::where('type', 'DDPS')
            ->where('academic_period', $period)
            ->latest('id')
            ->first();
        if (!$doc || !Storage::exists($doc->file_path)){
            return [null, []];
        }
        $ext = strtolower(pathinfo($doc->original_name, PATHINFO_EXTENSION));
        $parsed = $this->parseDdpsFile(Storage::path($doc->file_path), $ext);
        $info = $parsed['header'] ?? [];

        $name = strtolower(trim($assignment->course->name ?? ''));
        $items = array_values(array_filter($parsed['schedule'] ?? [], function ($it) use ($name){
            $n = strtolower(trim($it['course_name'] ?? ''));

            return $n !== '' && ($n === $name || str_contains($name, $n));
        }));

        $hasMultiple = count($items) > 1;
        $regular = 0;
        $global = 0;
        foreach ($items as $it){
            if (str_contains(strtolower($it['class_variant'] ?? ''), 'global')){
                $global++;
                $type = $global === 1 ? 'global' : 'global_variant_' . $global;
            } else{
                $regular++;
                $type = $hasMultiple ? 'variant_' . $regular : 'regular';
            }
            if ($type === $assignment->class_type){
                return [$it, $info];
            }
        }

        return [$items[0] ?? null, $info];
    }

    private function campusesFor(?array $item): array
    {
        if (!$item || !class_exists(\PhpOffice\PhpSpreadsheet\IOFactory::class)){
            return [];
        }
        $docs = ExamDocument::whereIn('type', ['DDPS', 'EXAM_SCHEDULE'])->latest('id')->get()->unique('type');
        foreach ($docs as $doc){
            try {
                if (!Storage::exists($doc->file_path) || !in_array(strtolower(pathinfo($doc->original_name, PATHINFO_EXTENSION)), ['xlsx', 'xls'], true)){
                    continue;
                }
                $path = Storage::path($doc->file_path);
                $reader = \PhpOffice\PhpSpreadsheet\IOFactory::createReaderForFile($path);
                $reader->setReadDataOnly(true);
                $sheetName = collect($reader->listWorksheetNames($path))->first(fn ($n) => preg_match('/jadwal\s+ujian/i', $n));
                if (!$sheetName){
                    continue;
                }
                $reader->setLoadSheetsOnly([$sheetName]);
                $rows = $reader->load($path)->getSheetByName($sheetName)->toArray(null, false, false, false);

                return ExamPaperPreview::campusesFromRows($rows, $item['course_code'] ?? '', $item['exam_date'] ?? '', $item['time_shift'] ?? '');
            } catch (\Throwable $e){
                continue;
            }
        }

        return [];
    }

    private function loDescriptionsFor(int $courseId, array $used): array
    {
        $descriptions = [];
        $co = ExamDocument::where('type', 'CO')->where('course_id', $courseId)->latest('id')->first();
        if ($co && Storage::exists($co->file_path)){
            $text = ExamPaperPreview::textFromFile(Storage::path($co->file_path), pathinfo($co->original_name, PATHINFO_EXTENSION));
            $descriptions = ExamPaperPreview::loDescriptions($text);
        }

        $out = [];
        foreach ($used as $no){
            $out[$no] = $descriptions[$no] ?? null;
        }

        return $out;
    }

    public function previewQuestion(Request $request)
    {
        $token = Str::uuid()->toString();

        Cache::put("exam_preview:$token", [
            'user' => auth()->id(),
            'data' => $request->input(),
        ], now()->addMinutes(30));

        return redirect()->route('questions.preview.show', $token);
    }

    public function showPreview(Request $request, string $token)
    {
        $payload = Cache::get("exam_preview:$token");
        abort_unless($payload && $payload['user'] === auth()->id(), 404);

        $request->merge($payload['data']);
    
        $assignments = $this->myAssignments();
        $validated = $request->validate(array_merge([
            'assignment_id' => ['required', 'integer', Rule::in($assignments->pluck('id')->all())],
            'formula_svgs' => ['nullable', 'string', 'max:3000000'],
        ], $this->contentRules()));

        $assignment = $assignments->firstWhere('id', (int) $validated['assignment_id']);
        $sections = $this->stripEmpty($this->readSections($request));
        $svgs = json_decode($validated['formula_svgs'] ?? '', true);

        return $this->renderExamPdf($assignment, $sections, is_array($svgs) ? $svgs : [], $request->boolean('download'));
    }

    public function previewSavedQuestion(Request $request, ExamQuestion $question)
    {
        abort_if($question->status === 'draft', 404);

        $user = auth()->user();
        if ($user->isLecturer() && $question->lecturer_id !== $user->id) {
            abort(403, 'Unauthorized to view preview for this exam.');
        }

        if ($question->custom_file_path && Storage::exists($question->custom_file_path)) {
            $fullPath = Storage::path($question->custom_file_path);
            $ext = strtolower(pathinfo($fullPath, PATHINFO_EXTENSION));
            $filename = $this->examFilename(
                $question->courseLabel(),
                $this->detectExamKindForPeriod($question->academic_period ?? $this->currentAcademicPeriod()),
                'pdf'
            );
            if ($ext === 'pdf') {
                return response()->file($fullPath, [
                    'Content-Type' => 'application/pdf',
                    'Content-Disposition' => $this->examFileDisposition($request->boolean('download'), $filename),
                    'Cache-Control' => 'no-store, no-cache, must-revalidate',
                ]);
            }
            if (in_array($ext, ['docx', 'doc'], true)) {
                $pdfPath = preg_replace('/\.docx?$/i', '.pdf', $fullPath);
                if (!is_file($pdfPath)) {
                    $this->convertDocxToPdf($fullPath, $pdfPath);
                }
                if (is_file($pdfPath)) {
                    return response()->file($pdfPath, [
                        'Content-Type' => 'application/pdf',
                        'Content-Disposition' => $this->examFileDisposition($request->boolean('download'), $filename),
                        'Cache-Control' => 'no-store, no-cache, must-revalidate',
                    ]);
                }
                abort(500, 'The uploaded Word file could not be converted to PDF for preview.');
            }
        }

        $assignment = CoursePicAssignment::with('course')
            ->where('course_id', $question->course_id)
            ->where('class_type', $question->class_type)
            ->when($question->academic_period, fn ($q) => $q->where('academic_period', $question->academic_period))
            ->firstOrFail();

        $svgs = json_decode((string) $question->formula_svgs, true);
        
        return $this->renderExamPdf($assignment, $question->sections(), is_array($svgs) ? $svgs : [], $request->boolean('download'));
    }

    private function renderExamPdf(CoursePicAssignment $assignment, array $sections, array $svgs = [], bool $download = false)
    {
        [$item, $info] = $this->ddpsContextFor($assignment);
        $header = ExamPaperPreview::header($item, $info, $this->campusesFor($item));

        $paper = ExamPaperPreview::buildPaper($sections, $svgs, Storage::disk('public')->path('question-images'));
        $los = $this->loDescriptionsFor($assignment->course_id, ExamPaperPreview::usedLos($sections));

        $user = auth()->user();
        $verifier = ($user && $user->role === 'scc')
            ? ['name' => $user->name, 'date' => now()->format('d F Y')]
            : null;

        $html = view('questions.preview', [
            'h' => $header,
            'paper' => $paper,
            'los' => $los,
            'courseName' => $assignment->course->name ?? '',
            'verifier' => $verifier,
        ])->render();

        $tempDir = storage_path('app/mpdf');
        \Illuminate\Support\Facades\File::ensureDirectoryExists($tempDir);
        
        set_error_handler(fn ($no, $msg, $file) => str_contains($file, DIRECTORY_SEPARATOR . 'mpdf' . DIRECTORY_SEPARATOR));
        try {
            $cfg = (new \Mpdf\Config\ConfigVariables())->getDefaults();
            $fontCfg = (new \Mpdf\Config\FontVariables())->getDefaults();
            $fontDir = storage_path('fonts');

            $extraFonts = [];
            if (is_file($fontDir . '/times.ttf')){
                $extraFonts['timesnewroman'] = ['R' => 'times.ttf', 'B' => 'timesbd.ttf', 'I' => 'timesi.ttf', 'BI' => 'timesbi.ttf'];
            }
            if (is_file($fontDir . '/BenguiatGotBkBT.ttf')){
                $extraFonts['benguiatgot'] = ['R' => 'BenguiatGotBkBT.ttf'];
            }

            $mpdf = new \Mpdf\Mpdf([
                'mode' => 'utf-8',
                'format' => 'A4',
                'default_font' => 'freesans',
                'tempDir' => $tempDir,
                'fontDir' => array_merge($cfg['fontDir'], [$fontDir]),
                'fontdata' => $fontCfg['fontdata'] + $extraFonts,
            ]);
            $mpdf->SetTitle('Exam preview');
            ini_set('pcre.backtrack_limit', '10000000');
            $mpdf->WriteHTML($html);
            $pdf = $mpdf->Output('', 'S');
        } finally {
            restore_error_handler();
        }

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => $this->examFileDisposition(
                $download,
                $this->examFilename($assignment->label(), $info['exam_period'] ?? null, 'pdf')
            ),
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }

    public function previewQuestionDocx(Request $request)
    {
        $assignments = $this->myAssignments();
        $validated = $request->validate(array_merge([
            'assignment_id' => ['required', 'integer', Rule::in($assignments->pluck('id')->all())],
            'formula_pngs' => ['nullable', 'string', 'max:6000000'],
        ], $this->contentRules()));

        $assignment = $assignments->firstWhere('id', (int) $validated['assignment_id']);
        $sections = $this->stripEmpty($this->readSections($request));
        $pngs = json_decode($validated['formula_pngs'] ?? '', true);

        return $this->renderExamDocx($assignment, $sections, is_array($pngs) ? $pngs : []);
    }

    public function previewSavedQuestionDocx(ExamQuestion $question)
    {
        abort_if($question->status === 'draft', 404);

        $user = auth()->user();
        if ($user->isLecturer() && $question->lecturer_id !== $user->id){
            abort(403, 'Unauthorized to view preview for this exam.');
        }

        if ($question->custom_file_path && Storage::exists($question->custom_file_path)) {
            $ext = strtolower(pathinfo($question->custom_file_path, PATHINFO_EXTENSION));
            if ($ext === 'docx') {
                $filename = $this->examFilename(
                    $question->courseLabel(),
                    $this->detectExamKindForPeriod($question->academic_period ?? $this->currentAcademicPeriod()),
                    'docx'
                );

                return response()->download(Storage::path($question->custom_file_path), $filename);
            }
        }

        $assignment = CoursePicAssignment::with('course')
            ->where('course_id', $question->course_id)
            ->where('class_type', $question->class_type)
            ->when($question->academic_period, fn ($q) => $q->where('academic_period', $question->academic_period))
            ->firstOrFail();

        $pngs = json_decode((string) $question->formula_pngs, true);

        return $this->renderExamDocx($assignment, $question->sections(), is_array($pngs) ? $pngs : []);
    }

    private function renderExamDocx(CoursePicAssignment $assignment, array $sections, array $pngs = [])
    {
        [$item, $info] = $this->ddpsContextFor($assignment);
        $header = ExamPaperPreview::header($item, $info, $this->campusesFor($item));

        $sections = \App\Support\ExamPaperDocx::embedFormulaImages($sections, $pngs);
        $paper = ExamPaperPreview::buildPaper($sections, [], Storage::disk('public')->path('question-images'));
        $los = $this->loDescriptionsFor($assignment->course_id, ExamPaperPreview::usedLos($sections));

        $user = auth()->user();
        $verifier = ($user && $user->role === 'scc')
            ? ['name' => $user->name, 'date' => now()->format('d F Y')]
            : null;

        $docx = \App\Support\ExamPaperDocx::build($header, $paper, $los, $assignment->course->name ?? '', $verifier);

        return response($docx, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'Content-Disposition' => $this->examFileDisposition(
                true,
                $this->examFilename($assignment->label(), $info['exam_period'] ?? null, 'docx')
            ),
        ]);
    }

    private function examFilename(string $title, ?string $examPeriod, string $extension): string
    {
        $period = strtoupper((string) $examPeriod);
        $examName = preg_match('/\bUTS\b|TENGAH|\bMID\b/', $period)
            ? 'Midterms'
            : (preg_match('/\bUAS\b|AKHIR|\bFINAL\b/', $period) ? 'Finals' : 'Exam');
        $filename = trim($title) . ' ' . $examName . '.' . $extension;

        return str_replace(['/', '\\', ':', '*', '?', '"', '<', '>', '|'], '-', $filename);
    }

    private function examFileDisposition(bool $download, string $filename): string
    {
        $fallback = preg_replace('/[^A-Za-z0-9._-]+/', '-', Str::ascii($filename));
        $fallback = trim((string) $fallback, '-.');

        return HeaderUtils::makeDisposition(
            $download ? 'attachment' : 'inline',
            $filename,
            $fallback !== '' ? $fallback : 'exam'
        );
    }

    private function myAssignments()
    {
        $period = $this->currentAcademicPeriod();
        $assignments = CoursePicAssignment::with('course')
            ->where('lecturer_id', auth()->id())
            ->where('academic_period', $period)
            ->orderBy('course_id')
            ->orderBy('class_type')
            ->get();
        abort_if($assignments->isEmpty(), 403, 'SCC must assign you as PIC first.');

        return $assignments;
    }

    private function saveDraft(?ExamQuestion $draft, CoursePicAssignment $assignment, array $sections): ExamQuestion
    {
        $firstSecTitle = !empty($sections[0]['title']) ? $sections[0]['title'] : 'Exam Questions';
        $title = $assignment->label() . ' - ' . $firstSecTitle;
        $period = $assignment->academic_period ?? $this->currentAcademicPeriod();

        $values = [
            'title' => $title,
            'course_id' => $assignment->course_id,
            'class_type' => $assignment->class_type,
            'academic_period' => $period,
            'content' => ['sections' => $sections],
        ];

        if ($draft) {
            $draft->update($values);

            return $draft;
        }

        return ExamQuestion::create($values + ['lecturer_id' => auth()->id(), 'status' => 'draft']);
    }

    private function storeFormulaImages(ExamQuestion $question, Request $request): void
    {
        $values = [];
        foreach (['formula_svgs', 'formula_pngs'] as $key){
            $new = json_decode((string) $request->input($key), true);
            if (is_array($new) && $new){
                $values[$key] = json_encode($new);
            }
        }
        if ($values){
            $question->update($values);
        }
    }

    public function showQuestion(ExamQuestion $question)
    {
        $user = auth()->user();
        if ($user->isLecturer()) {
            abort_unless($question->lecturer_id === $user->id, 403, 'This is not your exam.');
            if (in_array($question->status, ['draft', 'revision_requested'], true)) {
                return redirect()->route('questions.create', ['draft' => $question->id]);
            }
        } else {
            abort_if($question->status === 'draft', 404);
        }

        $question->load(['course', 'lecturer', 'copyCenterJob']);
        $canEdit = $this->canEdit($question);

        return view('questions.show', compact('question', 'canEdit'));
    }

    public function editQuestion(ExamQuestion $question)
    {
        abort_unless($this->canEdit($question), 403, 'This exam cannot be edited at its current stage.');
        $question->load('course');

        $sections = $question->sections() ?: [ExamQuestion::blankSection()];

        // Find CO document for this course
        $period = $question->academic_period ?? $this->currentAcademicPeriod();
        $coDocument = ExamDocument::where('type', 'CO')
            ->where('course_id', $question->course_id)
            ->where('academic_period', $period)
            ->latest('id')
            ->first();

        $extractedCo = null;
        if ($coDocument && Storage::exists($coDocument->file_path)) {
            $ext = strtolower(pathinfo($coDocument->original_name, PATHINFO_EXTENSION));
            if ($ext === 'pdf') {
                $extractedCo = $this->parseCourseOutlinePdf(Storage::path($coDocument->file_path));
            }
        }

        $ddps = ExamDocument::where('type', 'DDPS')
            ->where('academic_period', $period)
            ->latest('id')
            ->first();

        return view('questions.edit', compact('question', 'sections', 'ddps', 'coDocument', 'extractedCo'));
    }

    public function updateQuestion(Request $request, ExamQuestion $question)
    {
        abort_unless($this->canEdit($question), 403, 'This exam cannot be edited at its current stage.');

        $validated = $request->validate(array_merge(['action' => ['required', 'string']], $this->contentRules()));
        $sections = $this->readSections($request);
        $action = $validated['action'];

        if ($action === 'add_section'
            || str_starts_with($action, 'add_question_')
            || str_starts_with($action, 'add_subquestion_')
            || str_starts_with($action, 'remove_section_')
            || str_starts_with($action, 'remove_question_')
            || str_starts_with($action, 'remove_subquestion_')) {
            $sections = $this->addSlot($sections, $action);
            $question->update(['content' => ['sections' => $sections]]);

            return redirect()->route('questions.edit', $question);
        }

        $clean = $this->stripEmpty($sections);
        $errors = $this->completenessErrors($clean);
        if ($errors) {
            return back()->withErrors($errors)->withInput();
        }

        $question->update(['content' => ['sections' => $clean]]);

        return redirect()->route('questions.show', $question)->with('success', 'Exam updated.');
    }

    private function canEdit(ExamQuestion $question): bool
    {
        $role = auth()->user()->role;

        if ($role === 'scc') {
            return in_array($question->status, ['submitted', 'generated', 'revision_requested'], true);
        }

        if ($role === 'deputy') {
            if (!in_array($question->status, ['approved', 'finalized'], true)) {
                return false;
            }
            $job = $question->copyCenterJob;

            return !$job || $job->status === 'ready';
        }

        return false;
    }

    private function hasSubmittedExamForAssignment(
        CoursePicAssignment $assignment,
        string $period,
        ?ExamQuestion $except = null
    ): bool {
        $query = ExamQuestion::where('course_id', $assignment->course_id)
            ->where('class_type', $assignment->class_type)
            ->where('academic_period', $period)
            ->whereIn('status', ['submitted', 'generated', 'approved', 'revision_requested', 'finalized']);

        if ($except) {
            $query->where('id', '!=', $except->id);
        }

        return $query->exists();
    }

    public function examGenerate()
    {
        return redirect()->route('exam-recheck');
    }

    public function generateQuestion(ExamQuestion $question)
    {
        abort_unless($question->status === 'submitted', 422, 'Only submitted exams can be generated.');

        $period = $this->currentAcademicPeriod();
        $hasDdps = ExamDocument::where('type', 'DDPS')
            ->where('academic_period', $period)
            ->exists();

        if (!$hasDdps) {
            return back()->with('error', 'The Deputy must upload the DDPS before an exam can be generated.');
        }

        $question->update(['status' => 'generated']);

        return redirect()->route('exam-recheck')->with('popup', 'Successfully generated! Please recheck it and approve.');
    }

    public function examRecheck()
    {
        $period = $this->currentAcademicPeriod();
        if (auth()->user()->role === 'scc') {
            $submittedQuestions = ExamQuestion::with(['course', 'lecturer'])
                ->where('academic_period', $period)
                ->where('status', 'submitted')
                ->latest()
                ->get();
            $recheckQuestions = ExamQuestion::with(['course', 'lecturer'])
                ->where('academic_period', $period)
                ->whereIn('status', ['generated', 'revision_requested'])
                ->latest()
                ->get();
            $finalizedQuestions = ExamQuestion::with(['course', 'lecturer', 'copyCenterJob'])
                ->where('academic_period', $period)
                ->where('status', 'finalized')
                ->latest('finalized_at')
                ->latest()
                ->get();
            $hasDdps = ExamDocument::where('type', 'DDPS')
                ->where('academic_period', $period)
                ->exists();

            return view('exams.recheck-scc', compact('submittedQuestions', 'recheckQuestions', 'finalizedQuestions', 'hasDdps'));
        }

        $questions = ExamQuestion::with(['course', 'lecturer', 'copyCenterJob'])
            ->where('academic_period', $period)
            ->whereIn('status', ['approved', 'finalized'])
            ->latest()
            ->get();

        return view('exams.recheck-deputy', compact('questions'));
    }

    public function sendBackToLecturer(Request $request, ExamQuestion $question)
    {
        abort_unless(in_array($question->status, ['submitted', 'generated', 'revision_requested'], true), 422, 'Only submitted or generated exams can be sent back to the lecturer.');

        $validated = $request->validate([
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $note = trim((string) ($validated['notes'] ?? ''));
        $oldPath = $question->custom_file_path;
        $question->update([
            'status' => 'draft',
            'deputy_notes' => $note !== '' ? $note : 'Please revise the exam and resubmit it to SCC.',
            'custom_file_path' => null,
        ]);
        if ($oldPath){
            $oldPdf = preg_replace('/\.docx?$/i', '.pdf', $oldPath);
            Storage::delete(array_filter([$oldPath, $oldPdf !== $oldPath ? $oldPdf : null]));
        }

        if ($question->lecturer_id) {
            $sccName = auth()->user()?->name ?: 'SCC';
            LecturerNotification::create([
                'user_id' => $question->lecturer_id,
                'message' => $sccName . ' sent back "' . ($question->title ?: $question->courseLabel()) . '" for revision' . ($note !== '' ? ': ' . $note : '.'),
            ]);
        }

        return redirect()->route('exam-recheck')->with('success', 'Exam sent back to the lecturer.');
    }

    public function reuploadExam(Request $request, ExamQuestion $question)
    {
        abort_unless(in_array($question->status, ['generated', 'revision_requested'], true), 422, 'Only generated or revision-requested exams can be reuploaded.');

        $request->validate([
            'file' => ['required', 'file', 'mimes:doc,docx', 'max:10240'],
        ]);

        $path = $request->file('file')->store('custom-exams');
        if (!$path) {
            return redirect()->route('questions.show', $question)
                ->with('error', 'The Word file could not be saved. Please try again.');
        }

        $fullDocx = Storage::path($path);
        $fullPdf = preg_replace('/\.docx?$/i', '.pdf', $fullDocx);
        $relativePdf = preg_replace('/\.docx?$/i', '.pdf', $path);
        if (!$this->convertDocxToPdf($fullDocx, $fullPdf)) {
            Storage::delete([$path, $relativePdf]);

            return redirect()->route('questions.show', $question)
                ->with('error', 'The new Word file could not be converted to PDF, so the existing preview was kept. Please try again or contact an administrator.');
        }

        $oldPath = $question->custom_file_path;
        $question->update(['custom_file_path' => $path]);
        if ($oldPath && $oldPath !== $path && Storage::exists($oldPath)) {
            $oldPdf = preg_replace('/\.docx?$/i', '.pdf', $oldPath);
            Storage::delete($oldPath);
            if ($oldPdf && $oldPdf !== $oldPath && Storage::exists($oldPdf)) {
                Storage::delete($oldPdf);
            }
        }

        $sccName = auth()->user()?->name ?: 'SCC';
        $this->notifyAllUsers($sccName . ' reuploaded an edited exam file for "' . ($question->title ?: $question->courseLabel()) . '".', auth()->id());

        $message = 'Edited exam file uploaded.';
        if ($this->pdfFromFallback) {
            $message .= ' Word could not render the PDF preview, so a simplified preview was generated. Its formatting may differ from the Word file.';
        }

        return redirect()->route('questions.show', $question)->with('success', $message);
    }

    /** True when the last PDF was made by the PHPWord fallback instead of Word. */
    private bool $pdfFromFallback = false;

    private function convertDocxToPdf(string $docxPath, string $pdfPath): bool
    {
        $source = $docxPath;
        $fontCopy = null;

        // If BenguiatGot is not installed, convert a temporary copy that uses Times New Roman instead.
        // The stored Word file itself is never changed.
        if (is_file($docxPath)
            && strtolower(pathinfo($docxPath, PATHINFO_EXTENSION)) === 'docx'
            && !$this->benguiatFontInstalled()) {
            $fontCopy = $this->docxWithTimesFont($docxPath);
            $source = $fontCopy ?? $docxPath;
        }

        try {
            return $this->runDocxToPdf($source, $pdfPath);
        } finally {
            if ($fontCopy) {
                @unlink($fontCopy);
            }
        }
    }

    private function runDocxToPdf(string $docxPath, string $pdfPath): bool
    {
        if (!is_file($docxPath)) {
            return false;
        }

        // LibreOffice first: it is quick, needs no Word, and keeps the layout. Word and PHPWord are fallbacks.
        if ($this->convertDocxWithLibreOffice($docxPath, $pdfPath)) {
            return true;
        }

        // Word automation only exists on Windows.
        if (PHP_OS_FAMILY !== 'Windows') {
            return strtolower(pathinfo($docxPath, PATHINFO_EXTENSION)) === 'docx'
                && $this->convertDocxWithPhpWord($docxPath, $pdfPath);
        }

        @set_time_limit(120);
        $in = str_replace('/', '\\', $docxPath);
        $out = str_replace('/', '\\', $pdfPath);
        @unlink($pdfPath);
        $vbs = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'w2p_' . uniqid('', true) . '.vbs';
        $script = "On Error Resume Next\r\n"
            . "Set word = CreateObject(\"Word.Application\")\r\n"
            . "If Err.Number <> 0 Then Fail 1\r\n"
            . "If Not IsObject(word) Then Fail 1\r\n"
            . "word.Visible = False\r\n"
            . "word.DisplayAlerts = 0\r\n"
            . "word.AutomationSecurity = 3\r\n"
            . "If Err.Number <> 0 Then Fail 1\r\n"
            . "Set doc = word.Documents.Open(WScript.Arguments(0), False, True, False, \"\", \"\", True, \"\", \"\", 0, 0, False, False, 0, True)\r\n"
            . "If Err.Number <> 0 Then Fail 2\r\n"
            . "If Not IsObject(doc) Then Fail 2\r\n"
            . "doc.ExportAsFixedFormat WScript.Arguments(1), 17\r\n"
            . "If Err.Number <> 0 Then Fail 3\r\n"
            . "doc.Close False\r\n"
            . "word.Quit\r\n";
        $script .= "If Err.Number <> 0 Then Fail 4\r\n"
            . "WScript.Quit 0\r\n"
            . "Sub Fail(stage)\r\n"
            . "  errorNumber = Err.Number\r\n"
            . "  errorDescription = Err.Description\r\n"
            . "  If errorNumber = 0 Then errorDescription = \"COM automation returned no object at this stage\"\r\n"
            . "  WScript.StdErr.WriteLine CStr(stage) & \":\" & CStr(errorNumber) & \" \" & errorDescription\r\n"
            . "  Err.Clear\r\n"
            . "  On Error Resume Next\r\n"
            . "  If IsObject(doc) Then doc.Close False\r\n"
            . "  If IsObject(word) Then word.Quit\r\n"
            . "  WScript.Quit stage\r\n"
            . "End Sub\r\n";
        if (file_put_contents($vbs, $script) === false) {
            logger()->error('DOCX to PDF conversion script could not be written.', ['script_path' => $vbs]);

            return false;
        }

        $timedOut = false;
        $process = null;
        for ($attempt = 1; $attempt <= 2; $attempt++) {
            @unlink($pdfPath);
            $timedOut = false;
            $wordBefore = $this->wordPids();
            try {
                $process = new \Symfony\Component\Process\Process([
                    'cscript.exe', '//NoLogo', $vbs, $in, $out,
                ]);
                $process->setTimeout(45);
                $process->run();
            } catch (\Symfony\Component\Process\Exception\ProcessTimedOutException $e) {
                $timedOut = true;
                $this->killNewWordProcesses($wordBefore);
                logger()->warning('DOCX to PDF conversion timed out.', ['attempt' => $attempt]);
                $process = null;
                continue;
            } catch (\Throwable $e) {
                @unlink($vbs);
                logger()->error('DOCX to PDF conversion process failed.', ['exception' => $e]);

                return false;
            }

            $pdfSignature = is_file($pdfPath) ? file_get_contents($pdfPath, false, null, 0, 5) : false;
            if ($process->isSuccessful() && $pdfSignature === '%PDF-') {
                @unlink($vbs);

                return true;
            }

            // Only closes Word instances started by this attempt, never the user's own open Word windows.
            $this->killNewWordProcesses($wordBefore);
            $errorOutput = trim($process->getErrorOutput());
            logger()->warning('DOCX to PDF conversion did not produce a PDF.', [
                'attempt' => $attempt,
                'exit_code' => $process->getExitCode(),
                'error_output' => $errorOutput,
                'hint' => str_contains($errorOutput, '-2147023170')
                    ? 'RPC failed (0x800706BE): Word crashed/hung, or Word and PHP run at different privilege levels.'
                    : null,
                'output_exists' => is_file($pdfPath),
                'output_size' => is_file($pdfPath) ? filesize($pdfPath) : 0,
            ]);
            if ($attempt < 2) {
                usleep(1500000);
            }
        }
        @unlink($vbs);

        if ($timedOut) {
            return false;
        }

        return strtolower(pathinfo($docxPath, PATHINFO_EXTENSION)) === 'docx'
            && $this->convertDocxWithPhpWord($docxPath, $pdfPath);
    }

    private function benguiatFontInstalled(): bool
    {
        try {
            if (PHP_OS_FAMILY === 'Windows') {
                foreach (['HKLM', 'HKCU'] as $hive) {
                    $query = new \Symfony\Component\Process\Process([
                        'reg', 'query', $hive . '\\SOFTWARE\\Microsoft\\Windows NT\\CurrentVersion\\Fonts', '/f', 'BenguiatGot',
                    ]);
                    $query->setTimeout(10);
                    $query->run();
                    if ($query->isSuccessful()) {
                        return true;
                    }
                }

                return false;
            }

            $list = new \Symfony\Component\Process\Process(['fc-list', ':family=BenguiatGot Bk BT']);
            $list->setTimeout(10);
            $list->run();

            return $list->isSuccessful() && trim($list->getOutput()) !== '';
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** Temporary copy of the docx with every BenguiatGot font name replaced by Times New Roman. */
    private function docxWithTimesFont(string $docxPath): ?string
    {
        $copy = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'font_' . uniqid('', true) . '.docx';
        if (!@copy($docxPath, $copy)) {
            return null;
        }

        $zip = new \ZipArchive();
        if ($zip->open($copy) !== true) {
            @unlink($copy);

            return null;
        }
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if (!preg_match('#^word/[^/]+\.xml$#', $name)) {
                continue;
            }
            $xml = $zip->getFromIndex($i);
            $replaced = preg_replace('/BenguiatGot(?: Bk BT)?/i', 'Times New Roman', $xml);
            if ($replaced !== null && $replaced !== $xml) {
                $zip->addFromString($name, $replaced);
            }
        }
        $zip->close();

        return $copy;
    }

    /** Environment variables LibreOffice needs on Windows, filled in when PHP did not inherit them. */
    private function windowsEnvironment(): ?array
    {
        if (PHP_OS_FAMILY !== 'Windows') {
            return null;
        }

        $user = getenv('USERNAME') ?: get_current_user();
        $profile = getenv('USERPROFILE') ?: 'C:\\Users\\' . $user;
        $root = getenv('SystemRoot') ?: 'C:\\Windows';

        return [
            'SystemRoot' => $root,
            'windir' => $root,
            'ComSpec' => getenv('ComSpec') ?: $root . '\\System32\\cmd.exe',
            'USERPROFILE' => $profile,
            'APPDATA' => getenv('APPDATA') ?: $profile . '\\AppData\\Roaming',
            'LOCALAPPDATA' => getenv('LOCALAPPDATA') ?: $profile . '\\AppData\\Local',
            'TEMP' => sys_get_temp_dir(),
            'TMP' => sys_get_temp_dir(),
            'HOMEDRIVE' => getenv('HOMEDRIVE') ?: 'C:',
            'HOMEPATH' => getenv('HOMEPATH') ?: '\\Users\\' . $user,
            'PATH' => getenv('PATH') ?: $root . '\\System32;' . $root,
        ];
    }

    /** What PHP can see about its own launch context, to explain why soffice/Word fail only from PHP. */
    private function launchContext(): array
    {
        $names = ['SystemRoot', 'windir', 'ComSpec', 'USERPROFILE', 'APPDATA', 'LOCALAPPDATA', 'TEMP', 'HOMEDRIVE', 'HOMEPATH', 'PATH'];
        $context = [
            'sapi' => PHP_SAPI,
            'username' => getenv('USERNAME') ?: null,
            'env_present' => array_combine($names, array_map(fn ($n) => getenv($n) !== false && getenv($n) !== '', $names)),
        ];

        try {
            $who = new \Symfony\Component\Process\Process(['whoami', '/groups']);
            $who->setTimeout(10);
            $who->run();
            $context['elevated'] = str_contains($who->getOutput(), 'S-1-16-12288');
        } catch (\Throwable $e) {
            $context['elevated'] = null;
        }

        return $context;
    }

    private function findLibreOffice(): ?string
    {
        $candidates = array_filter([
            env('LIBREOFFICE_PATH'),
            'C:\\Program Files\\LibreOffice\\program\\soffice.exe',
            'C:\\Program Files (x86)\\LibreOffice\\program\\soffice.exe',
            '/usr/bin/soffice',
            '/usr/bin/libreoffice',
            '/opt/libreoffice/program/soffice',
        ]);
        foreach ($candidates as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    private function convertDocxWithLibreOffice(string $docxPath, string $pdfPath): bool
    {
        $soffice = $this->findLibreOffice();
        if (!$soffice) {
            logger()->warning('LibreOffice was not found, skipping it for DOCX to PDF conversion.');

            return false;
        }

        $outDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'lo_out_' . uniqid('', true);
        $profileUri = 'file:///' . ltrim(str_replace([' ', '\\'], ['%20', '/'], sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'lo_profile'), '/');
        $generated = $outDir . DIRECTORY_SEPARATOR . pathinfo($docxPath, PATHINFO_FILENAME) . '.pdf';
        @mkdir($outDir, 0777, true);

        try {
            $args = [$soffice, '--headless', '--norestore'];
            if (PHP_OS_FAMILY !== 'Windows') {
                $args[] = '-env:UserInstallation=' . $profileUri;
            }
            $process = new \Symfony\Component\Process\Process(
                array_merge($args, ['--convert-to', 'pdf', '--outdir', $outDir, $docxPath]),
                null,
                $this->windowsEnvironment()
            );
            $process->setTimeout(90);
            $process->run();

            $signature = is_file($generated) ? file_get_contents($generated, false, null, 0, 5) : false;
            if ($signature === '%PDF-' && @copy($generated, $pdfPath)) {
                logger()->info('DOCX converted to PDF with LibreOffice.');

                return true;
            }

            logger()->warning('LibreOffice did not produce a PDF.', [
                'exit_code' => $process->getExitCode(),
                'error_output' => trim($process->getErrorOutput()),
                'output' => trim($process->getOutput()),
                'command' => $process->getCommandLine(),
                'files_in_out_dir' => is_dir($outDir) ? array_values(array_diff(scandir($outDir), ['.', '..'])) : [],
            ]);
            logger()->warning('LibreOffice launch context.', $this->launchContext());

            return false;
        } catch (\Throwable $e) {
            logger()->warning('LibreOffice DOCX-to-PDF conversion failed.', ['exception' => $e]);

            return false;
        } finally {
            @unlink($generated);
            @rmdir($outDir);
        }
    }

    /** PIDs of the WINWORD.EXE processes running right now. */
    private function wordPids(): array
    {
        try {
            $list = new \Symfony\Component\Process\Process(['tasklist', '/FI', 'IMAGENAME eq WINWORD.EXE', '/FO', 'CSV', '/NH']);
            $list->setTimeout(10);
            $list->run();
        } catch (\Throwable) {
            return [];
        }
        preg_match_all('/"WINWORD\.EXE","(\d+)"/i', $list->getOutput(), $m);

        return array_map('intval', $m[1]);
    }

    private function killNewWordProcesses(array $before): void
    {
        foreach (array_diff($this->wordPids(), $before) as $pid) {
            try {
                (new \Symfony\Component\Process\Process(['taskkill', '/F', '/PID', (string) $pid]))->setTimeout(10)->run();
            } catch (\Throwable) {
            }
        }
    }

    private function convertDocxWithPhpWord(string $docxPath, string $pdfPath): bool
    {
        try {
            $document = \PhpOffice\PhpWord\IOFactory::load($docxPath, 'Word2007');
            $html = \PhpOffice\PhpWord\IOFactory::createWriter($document, 'HTML')->getContent();
            $html = preg_replace('/\bpage\s*:\s*page\d+\s*;?/i', '', $html);
            // Remove PHPWord's global table/td border & giant paragraph margin rules
            $html = preg_replace('/<style>.*?<\/style>/is', '', $html, 1);
            $html = str_ireplace(["'BenguiatGot Bk BT'", '"BenguiatGot Bk BT"', 'BenguiatGot Bk BT'], 'benguiatgot, freesans', $html);
            $html = str_ireplace(["'Times New Roman'", '"Times New Roman"', 'Times New Roman'], 'timesnewroman, freeserif', $html);
            $cleanCss = '<style>
                @page { margin: 15mm 10mm 18mm 15mm; }
                body { font-family: benguiatgot, freesans, sans-serif; font-size: 10pt; color: #000; }
                table { border-collapse: collapse; width: 100%; margin-bottom: 4pt; border: none; }
                td, th { vertical-align: top; padding: 2pt 4pt; border: none; }
                p { margin: 0 0 2pt 0; }
            </style>';
            $html = preg_replace('/<\/head>/i', $cleanCss . '</head>', $html, 1) ?: ($cleanCss . $html);

            $tempDir = storage_path('app/mpdf');
            \Illuminate\Support\Facades\File::ensureDirectoryExists($tempDir);
            set_error_handler(fn ($no, $msg, $file) => str_contains($file, DIRECTORY_SEPARATOR . 'mpdf' . DIRECTORY_SEPARATOR));
            try {
                $cfg = (new \Mpdf\Config\ConfigVariables())->getDefaults();
                $fontCfg = (new \Mpdf\Config\FontVariables())->getDefaults();
                $fontDir = storage_path('fonts');
                $extraFonts = [];
                if (is_file($fontDir . '/times.ttf')) {
                    $extraFonts['timesnewroman'] = ['R' => 'times.ttf', 'B' => 'timesbd.ttf', 'I' => 'timesi.ttf', 'BI' => 'timesbi.ttf'];
                }
                if (is_file($fontDir . '/BenguiatGotBkBT.ttf')) {
                    $extraFonts['benguiatgot'] = ['R' => 'BenguiatGotBkBT.ttf'];
                }

                $mpdf = new \Mpdf\Mpdf([
                    'mode' => 'utf-8',
                    'format' => 'A4',
                    'default_font' => 'freesans',
                    'tempDir' => $tempDir,
                    'fontDir' => array_merge($cfg['fontDir'], [$fontDir]),
                    'fontdata' => $fontCfg['fontdata'] + $extraFonts,
                ]);
                $mpdf->SetTitle('Exam preview');
                ini_set('pcre.backtrack_limit', '10000000');
                $mpdf->WriteHTML($html);
                $pdf = $mpdf->Output('', 'S');
            } finally {
                restore_error_handler();
            }
            $written = file_put_contents($pdfPath, $pdf);
            if (!str_starts_with($pdf, '%PDF-') || $written !== strlen($pdf)) {
                throw new \RuntimeException('The PHPWord fallback did not produce a complete PDF.');
            }

            $this->pdfFromFallback = true;
            logger()->info('DOCX converted to PDF with PHPWord after Word automation failed.');

            return true;
        } catch (\Throwable $e) {
            @unlink($pdfPath);
            logger()->warning('PHPWord DOCX-to-PDF fallback failed.', ['exception' => $e]);

            return false;
        }
    }

    public function approveQuestion(ExamQuestion $question)
    {
        abort_unless(in_array($question->status, ['generated', 'revision_requested'], true), 422, 'This exam cannot be approved at its current stage.');

        $question->update(['status' => 'approved', 'approved_at' => now()]);

        return redirect()->route('exam-recheck')->with('success', 'Exam approved and sent to the Deputy.');
    }

    public function requestRevision(Request $request, ExamQuestion $question)
    {
        abort_unless(in_array($question->status, ['approved', 'finalized'], true), 422, 'Only approved or finalized exams can be sent back to SCC.');
        $validated = $request->validate(['deputy_notes' => ['nullable', 'string', 'max:5000']]);

        $question->update(['status' => 'revision_requested', 'deputy_notes' => trim((string) ($validated['deputy_notes'] ?? '')) ?: null]);

        // If it was already in copy center, update copy center job status or keep it noted
        if ($question->copyCenterJob) {
            $question->copyCenterJob->update(['notes' => 'Revision requested by Deputy: ' . $validated['deputy_notes']]);
        }

        return redirect()->route('exam-recheck')->with('success', 'Sent back to SCC for revision.');
    }

    public function finalizeQuestion(ExamQuestion $question)
    {
        abort_unless($question->status === 'approved', 422, 'Only approved exams can be finalized.');

        $question->update(['status' => 'finalized', 'finalized_at' => now()]);

        CopyCenterJob::firstOrCreate(['exam_question_id' => $question->id], ['status' => 'ready']);

        return redirect()->route('exam-recheck')->with('success', 'Exam finalized and marked Ready in the Copy Center.');
    }

    public function copyCenter()
    {
        $period = $this->currentAcademicPeriod();
        $jobs = CopyCenterJob::with('examQuestion.course')
            ->whereHas('examQuestion', fn($q) => $q->where('academic_period', $period))
            ->latest()
            ->get();

        return view('copy-center.index', compact('jobs'));
    }

    public function showCopyCenterJob(CopyCenterJob $job)
    {
        $job->load('examQuestion.course', 'examQuestion.lecturer');
        $question = $job->examQuestion;
        $canEdit = $this->canEdit($question);

        return view('copy-center.show', compact('job', 'question', 'canEdit'));
    }

    public function updateCopyCenterJob(Request $request, CopyCenterJob $job)
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(array_keys(CopyCenterJob::STATUSES))],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);

        $job->update($validated);

        return redirect()->route('copy-center.show', $job)->with('success', 'Copy Center status updated.');
    }

    private function contentRules(): array
    {
        return [
            'sections' => ['nullable', 'array', 'max:20'],
            'sections.*.title' => ['nullable', 'string', 'max:255'],
            'sections.*.percentage' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'sections.*.lo' => ['nullable', 'array'],
            'sections.*.lo.*' => ['string'],
            'sections.*.questions' => ['nullable', 'array', 'max:50'],
            'sections.*.questions.*.question' => ['nullable', 'string', 'max:10000'],
            'sections.*.questions.*.points' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'sections.*.questions.*.lo' => ['nullable', 'array'],
            'sections.*.questions.*.lo.*' => ['string'],
            'sections.*.questions.*.subquestions' => ['nullable', 'array', 'max:50'],
            'sections.*.questions.*.subquestions.*.text' => ['nullable', 'string', 'max:10000'],
            'sections.*.questions.*.subquestions.*.points' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'sections.*.questions.*.subquestions.*.lo' => ['nullable', 'array'],
            'sections.*.questions.*.subquestions.*.lo.*' => ['string'],
        ];
    }

    private function readSections(Request $request): array
    {
        $sections = [];
        foreach ((array) $request->input('sections', []) as $secData) {
            // Support backward compatibility if 'subsections' was used previously
            $qList = $secData['questions'] ?? $secData['subsections'] ?? [];
            $questions = [];

            foreach ((array) $qList as $qData) {
                $subquestions = [];
                foreach ((array) ($qData['subquestions'] ?? []) as $sqData) {
                    $sqLo = is_array($sqData['lo'] ?? null)
                        ? array_values($sqData['lo'])
                        : (empty($sqData['lo']) ? [] : [(string)$sqData['lo']]);

                    $subquestions[] = [
                        'text' => trim((string) ($sqData['text'] ?? '')),
                        'points' => (float) ($sqData['points'] ?? 0),
                        'lo' => $sqLo,
                    ];
                }

                $qLo = is_array($qData['lo'] ?? null)
                    ? array_values($qData['lo'])
                    : (empty($qData['lo']) ? [] : [(string)$qData['lo']]);

                $questions[] = [
                    'question' => trim((string) ($qData['question'] ?? '')),
                    'points' => (float) ($qData['points'] ?? 0),
                    'lo' => $qLo,
                    'subquestions' => $subquestions,
                ];
            }

            $secLo = is_array($secData['lo'] ?? null)
                ? array_values($secData['lo'])
                : (empty($secData['lo']) ? [] : [(string)$secData['lo']]);

            $sections[] = [
                'title' => trim((string) ($secData['title'] ?? '')),
                'percentage' => (float) ($secData['percentage'] ?? 0),
                'lo' => $secLo,
                'questions' => $questions,
            ];
        }

        return $sections;
    }

    private function addSlot(array $sections, string $action): array
    {
        if ($action === 'add_section') {
            $newSec = ExamQuestion::blankSection();
            if (count($sections) > 0) {
                $newSec['percentage'] = 0;
            }
            $sections[] = $newSec;
        } elseif (preg_match('/^add_question_(\d+)$/', $action, $m) && isset($sections[(int) $m[1]])) {
            $sections[(int) $m[1]]['questions'][] = ExamQuestion::blankQuestion();
        } elseif (preg_match('/^add_subquestion_(\d+)_(\d+)$/', $action, $m)
            && isset($sections[(int) $m[1]]['questions'][(int) $m[2]])) {
            $sections[(int) $m[1]]['questions'][(int) $m[2]]['subquestions'][] = ExamQuestion::blankSubquestion();
        } elseif (preg_match('/^remove_section_(\d+)$/', $action, $m)) {
            $index = (int) $m[1];
            if (isset($sections[$index])) {
                array_splice($sections, $index, 1);
                if (count($sections) === 1 && $sections[0]['percentage'] == 0) {
                    $sections[0]['percentage'] = 100;
                }
            }
        } elseif (preg_match('/^remove_question_(\d+)_(\d+)$/', $action, $m)) {
            $secIndex = (int) $m[1];
            $qIndex = (int) $m[2];
            if (isset($sections[$secIndex]['questions'][$qIndex])) {
                array_splice($sections[$secIndex]['questions'], $qIndex, 1);
            }
        } elseif (preg_match('/^remove_subquestion_(\d+)_(\d+)_(\d+)$/', $action, $m)) {
            $secIndex = (int) $m[1];
            $qIndex = (int) $m[2];
            $sqIndex = (int) $m[3];
            if (isset($sections[$secIndex]['questions'][$qIndex]['subquestions'][$sqIndex])) {
                array_splice($sections[$secIndex]['questions'][$qIndex]['subquestions'], $sqIndex, 1);
            }
        }

        return array_values($sections);
    }

    private function stripEmpty(array $sections): array
    {
        $result = [];
        foreach ($sections as $section) {
            $questions = [];
            foreach ($section['questions'] as $q) {
                $subqs = array_values(array_filter(
                    $q['subquestions'] ?? [],
                    fn ($sq) => $sq['text'] !== '' || !empty($sq['lo']) || ($sq['points'] ?? 0) > 0
                ));

                if ($q['question'] === '' && empty($q['lo']) && ($q['points'] ?? 0) == 0 && empty($subqs)) {
                    continue;
                }

                $q['subquestions'] = $subqs;
                $questions[] = $q;
            }

            if ($section['title'] === '' && empty($section['lo']) && ($section['percentage'] ?? 0) == 0 && empty($questions)) {
                continue;
            }

            $section['questions'] = $questions;
            $result[] = $section;
        }

        return $result;
    }

    private function completenessErrors(array $sections): array
    {
        $errors = [];
        if (!$sections) {
            $errors[] = 'Add at least one section with questions.';
            return $errors;
        }

        $totalPercentage = 0;
        $totalPoints = 0;
        $multipleSections = count($sections) > 1;

        foreach ($sections as $i => $section) {
            $n = $i + 1;
            $secPercentage = (float) ($section['percentage'] ?? 0);
            $totalPercentage += $secPercentage;

            if ($section['title'] === '') {
                $errors[] = "Section {$n} needs a title.";
            }

            if ($multipleSections && $secPercentage <= 0) {
                $errors[] = "Section {$n} percentage cannot be 0%. Please reassign the percentages.";
            }

            if (empty($section['lo'])) {
                $errors[] = "Section {$n} needs at least one Learning Outcome (LO) selected.";
            }

            if (empty($section['questions'])) {
                $errors[] = "Section {$n} needs at least one question.";
            }

            $coveredQuestionLos = [];
            foreach ($section['questions'] as $j => $q) {
                $m = $j + 1;
                $hasSubqs = !empty($q['subquestions']);
                $qPoints = (float) ($q['points'] ?? 0);
                $totalPoints += $qPoints;

                foreach ($q['lo'] ?? [] as $qLoVal) {
                    $coveredQuestionLos[] = (string) $qLoVal;
                }

                $qTextPlain = trim(html_entity_decode(strip_tags((string) $q['question']), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                if ($qTextPlain === '' && !str_contains((string) $q['question'], '<img')) {
                    $errors[] = "Question {$n}.{$m} text cannot be empty.";
                }

                if (empty($q['lo'])) {
                    $errors[] = "Question {$n}.{$m} needs at least one Learning Outcome (LO) selected.";
                } elseif (!empty($section['lo']) && array_diff($q['lo'], $section['lo'])) {
                    $errors[] = "Question {$n}.{$m} can only select LOs that are checked in Section {$n}.";
                }

                if ($qPoints <= 0) {
                    $errors[] = "Question {$n}.{$m} points must be greater than 0.";
                }

                if ($hasSubqs) {
                    $subqPointsTotal = 0;
                    foreach ($q['subquestions'] as $k => $sq) {
                        $sqNum = chr(97 + $k); // a, b, c...
                        $sqPoints = (float) ($sq['points'] ?? 0);
                        $subqPointsTotal += $sqPoints;

                        $sqTextPlain = trim(html_entity_decode(strip_tags((string) $sq['text']), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                        if ($sqTextPlain === '' && !str_contains((string) $sq['text'], '<img')) {
                            $errors[] = "Subquestion {$n}.{$m}.{$sqNum} text cannot be empty.";
                        }
                        if ($sqPoints <= 0) {
                            $errors[] = "Subquestion {$n}.{$m}.{$sqNum} points cannot be empty or 0.";
                        }
                        if (empty($sq['lo'])) {
                            $errors[] = "Subquestion {$n}.{$m}.{$sqNum} needs at least one Learning Outcome (LO) selected.";
                        } elseif (!empty($q['lo']) && array_diff($sq['lo'], $q['lo'])) {
                            $errors[] = "Subquestion {$n}.{$m}.{$sqNum} can only select LOs that are checked in Question {$n}.{$m}.";
                        }
                    }

                    if ($qPoints > 0 && round($subqPointsTotal, 2) != round($qPoints, 2)) {
                        $errors[] = "Subquestions for Question {$n}.{$m} total {$subqPointsTotal} points, which must equal Question {$n}.{$m} points ({$qPoints}).";
                    }
                }
            }

            if (!empty($section['lo'])) {
                $missingSectionLos = array_diff(array_map('strval', $section['lo']), array_unique($coveredQuestionLos));
                if ($missingSectionLos) {
                    $errors[] = "Section {$n} must cover all selected Section LOs in its questions (missing: " . implode(', ', $missingSectionLos) . ").";
                }
            }
        }

        if (round($totalPercentage, 2) != 100) {
            $errors[] = "Total section percentages must add up to 100% (currently {$totalPercentage}%).";
        }

        if (round($totalPoints, 2) != 100) {
            $errors[] = "Total points must add up to 100 (currently {$totalPoints}).";
        }

        return $errors;
    }
}