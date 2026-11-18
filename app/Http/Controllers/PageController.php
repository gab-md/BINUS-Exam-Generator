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
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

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
            ->where(function ($q) use ($period) {
                $q->where('academic_period', $period)
                  ->orWhereNull('academic_period');
            })
            ->latest();

        if ($user->role === 'scc') {
            // SCC only views DDPS
            $query->where('type', 'DDPS');
        } elseif ($user->isLecturer()) {
            // Lecturers view Course Outline (CO)
            $query->where('type', 'CO');
        }

        $documents = $query->get();
        $uploadTypes = $this->uploadTypesFor($user->role);
        $courses = Course::orderBy('name')->get();
        $currentDdpsId = ExamDocument::where('type', 'DDPS')
            ->where(function ($q) use ($period) {
                $q->where('academic_period', $period)
                  ->orWhereNull('academic_period');
            })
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
        $hadDdps = $validated['type'] === 'DDPS' && ExamDocument::where('type', 'DDPS')
            ->where(function ($q) use ($period) {
                $q->where('academic_period', $period)
                  ->orWhereNull('academic_period');
            })->exists();

        ExamDocument::create([
            'type' => $validated['type'],
            'academic_period' => $period,
            'course_id' => $validated['type'] === 'CO' ? ($validated['course_id'] ?? null) : null,
            'title' => null,
            'file_path' => $file->store('documents'),
            'original_name' => $file->getClientOriginalName(),
            'uploaded_by' => auth()->id(),
        ]);

        if ($validated['type'] === 'DDPS') {
            $this->notifyLecturers($hadDdps
                ? 'The DDPS has been updated by the Deputy. Please check the latest version in Documents.'
                : 'The Deputy has uploaded the DDPS. Please check it in Documents.');
        }

        return redirect()->route('documents.index')->with('success', 'Document uploaded.');
    }

    public function viewDocument(ExamDocument $document)
    {
        $user = auth()->user();
        if ($user->role === 'scc') {
            abort_unless($document->type === 'DDPS', 403, 'SCC can only view DDPS documents.');
        } elseif ($user->isLecturer()) {
            abort_unless($document->type === 'CO', 403, 'Lecturers can only view CO documents.');
        }

        // Only the newest document can be viewed
        $latestId = ExamDocument::where('type', $document->type)
            ->where('course_id', $document->course_id)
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

        return Storage::response($document->file_path, $document->original_name);
    }

    private function parseDdpsFile(string $fullPath, string $ext): array
    {
        $schedule = [];
        $meta = [];

        try {
            if ($ext === 'xlsx' || $ext === 'xls') {
                if (class_exists(\PhpOffice\PhpSpreadsheet\IOFactory::class)) {
                    $reader = \PhpOffice\PhpSpreadsheet\IOFactory::createReaderForFile($fullPath);
                    $spreadsheet = $reader->load($fullPath);
                    
                    // The sheet should always be called "DDPS"
                    $sheet = $spreadsheet->getSheetByName('DDPS');
                    if (!$sheet) {
                        // Fallback case-insensitive check
                        foreach ($spreadsheet->getSheetNames() as $sName) {
                            if (strtoupper(trim($sName)) === 'DDPS') {
                                $sheet = $spreadsheet->getSheetByName($sName);
                                break;
                            }
                        }
                    }

                    if ($sheet) {
                        $highestRow = $sheet->getHighestDataRow();

                        for ($r = 1; $r <= $highestRow; $r++) {
                            $noVal = trim((string)$sheet->getCell("A$r")->getValue());
                            
                            // Check if this row is an exam item row (No is numeric, e.g. 1, 2, 3...)
                            if (is_numeric($noVal)) {
                                $courseCode = trim((string)$sheet->getCell("E$r")->getValue());
                                $courseName = trim((string)$sheet->getCell("F$r")->getValue());
                                
                                if ($courseCode !== '' || $courseName !== '') {
                                    $coordCode = trim((string)$sheet->getCell("H$r")->getValue());
                                    $coordName = trim((string)$sheet->getCell("I$r")->getValue());
                                    $coordinator = trim($coordCode . ($coordCode && $coordName ? ' - ' : '') . $coordName);

                                    $classVariant = trim((string)$sheet->getCell("G$r")->getValue());
                                    if ($classVariant === '') {
                                        $classVariant = 'Regular';
                                    }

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
                                    ];
                                }
                            }
                        }
                    }
                }
            } elseif ($ext === 'csv' || $ext === 'txt') {
                $lines = file($fullPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
                $isDdpsSection = false;

                foreach ($lines as $line) {
                    $row = str_getcsv($line);
                    if (empty($row)) continue;

                    $firstCol = trim($row[0] ?? '');
                    if (str_contains($firstCol, 'DAFTAR DOSEN PEMBUAT SOAL (DDPS)')) {
                        $isDdpsSection = true;
                        continue;
                    }

                    // In CSV/txt, detect when DDPS schedule starts with numeric "No"
                    if (($isDdpsSection || count($row) >= 9) && is_numeric($firstCol)) {
                        $courseCode = trim($row[4] ?? '-');
                        $courseName = trim($row[5] ?? '-');
                        $coordCode = trim($row[7] ?? '');
                        $coordName = trim($row[8] ?? '');
                        $coordinator = trim($coordCode . ($coordCode && $coordName ? ' - ' : '') . $coordName);
                        $classVariant = trim($row[6] ?? '');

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
                        ];
                    }
                }
            }
        } catch (\Throwable $e) {
            // Fallback gracefully
        }

        return ['schedule' => $schedule, 'meta' => $meta];
    }

    public function downloadDocument(ExamDocument $document)
    {
        $user = auth()->user();
        if ($user->role === 'scc') {
            abort_unless($document->type === 'DDPS', 403, 'SCC can only view DDPS documents.');
        } elseif ($user->isLecturer()) {
            abort_unless($document->type === 'CO', 403, 'Lecturers can only view CO documents.');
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

    private function notifyLecturers(string $message): void
    {
        $ids = CoursePicAssignment::distinct()->pluck('lecturer_id');
        foreach ($ids as $id) {
            LecturerNotification::create(['user_id' => $id, 'message' => $message]);
        }
    }

    public const MAX_PIC_PER_LECTURER = 3;

    public function syncDdpsVariants()
    {
        $period = $this->currentAcademicPeriod();
        $ddpsDoc = ExamDocument::where('type', 'DDPS')
            ->where(function ($q) use ($period) {
                $q->where('academic_period', $period)
                  ->orWhereNull('academic_period');
            })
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
        // Distribute DDPS variants cleanly among the 3 decoy lecturers
        $decoys = User::whereIn('email', ['dosen1@gmail.com', 'dosen2@gmail.com', 'dosen3@gmail.com'])->get();
        if ($decoys->isEmpty()) {
            $decoyAccounts = [
                ['name' => 'Lecturer 1', 'email' => 'dosen1@gmail.com', 'role' => 'lecturer'],
                ['name' => 'Lecturer 2', 'email' => 'dosen2@gmail.com', 'role' => 'lecturer'],
                ['name' => 'Lecturer 3', 'email' => 'dosen3@gmail.com', 'role' => 'lecturer'],
            ];
            foreach ($decoyAccounts as $acc) {
                User::firstOrCreate(
                    ['email' => $acc['email']],
                    ['name' => $acc['name'], 'role' => $acc['role'], 'password' => 'Exam@12345', 'must_change_password' => false]
                );
            }
            $decoys = User::whereIn('email', ['dosen1@gmail.com', 'dosen2@gmail.com', 'dosen3@gmail.com'])->get();
        }

        $allLecturers = $decoys;
        $decoyCount = $decoys->count();
        $decoyIndex = 0;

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

                $exists = CoursePicAssignment::where('course_id', $courseId)
                    ->where('class_type', $classType)
                    ->exists();

                if (!$exists) {
                    // Assign evenly across the 3 decoy lecturers
                    $lecId = $decoys[$decoyIndex % $decoyCount]->id;
                    $decoyIndex++;

                    if ($lecId) {
                        \Illuminate\Support\Facades\DB::table('course_lecturer')->upsert([
                            'course_id' => $courseId,
                            'user_id' => $lecId,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ], ['course_id', 'user_id'], ['updated_at']);

                        CoursePicAssignment::create([
                            'course_id'   => $courseId,
                            'class_type'  => $classType,
                            'lecturer_id' => $lecId,
                            'assigned_by' => auth()->id(),
                        ]);
                        $syncedCount++;
                    }
                }
            }
        }

        return redirect()->route('pic-assignments.index')->with('success', "Synced $syncedCount variant assignment(s) from DDPS.");
    }

    public function picAssignments()
    {
        $courses = Course::with('lecturers')->orderBy('name')->get();

        // Check if there is a DDPS document uploaded
        $period = $this->currentAcademicPeriod();
        $ddpsDoc = ExamDocument::where('type', 'DDPS')
            ->where(function ($q) use ($period) {
                $q->where('academic_period', $period)
                  ->orWhereNull('academic_period');
            })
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

        // If no assignments exist at all, auto-populate initially from DDPS
        if (CoursePicAssignment::count() === 0 && !empty($ddpsSchedule)) {
            $this->syncDdpsVariants();
        }

        $assignments = CoursePicAssignment::with(['lecturer', 'course'])->get();
        $classTypes = CoursePicAssignment::CLASS_TYPES;

        $assignmentsByCourse = $assignments->groupBy('course_id');

        $multiPics = $assignments
            ->groupBy('lecturer_id')
            ->filter(fn($group) => $group->pluck('course_id')->unique()->count() >= self::MAX_PIC_PER_LECTURER);

        $lecturerLoad = $assignments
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

        // Clean up any dynamically auto-generated @binus.ac.id accounts
        User::where('email', 'like', '%@binus.ac.id')->delete();

        // Target only the 3 decoy lecturer accounts
        $allLecturers = User::whereIn('email', ['dosen1@gmail.com', 'dosen2@gmail.com', 'dosen3@gmail.com'])
            ->orderBy('email')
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

        // Check workload limit: check how many distinct courses this lecturer is assigned to
        $existingAssignedCourses = CoursePicAssignment::where('lecturer_id', $lecturerId)
            ->where(function ($q) use ($courseId, $classType) {
                $q->where('course_id', '!=', $courseId)
                  ->orWhere('class_type', '!=', $classType);
            })
            ->pluck('course_id')
            ->unique();

        $wouldExceedLimit = !$existingAssignedCourses->contains($courseId)
            && $existingAssignedCourses->count() >= self::MAX_PIC_PER_LECTURER;

        CoursePicAssignment::updateOrCreate(
            ['course_id' => $courseId, 'class_type' => $classType],
            ['lecturer_id' => $lecturerId, 'assigned_by' => auth()->id()]
        );

        ExamQuestion::where('course_id', $courseId)
            ->where('class_type', $classType)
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
        $assignment->delete();

        return redirect()->route('pic-assignments.index')->with('success', 'PIC assignment removed.');
    }

    public function deputyVariants()
    {
        $courses = Course::with('lecturers')->orderBy('name')->get();
        $assignments = CoursePicAssignment::with(['lecturer', 'course'])->get();
        $assignmentsByCourse = $assignments->groupBy('course_id');

        $multiPics = $assignments
            ->groupBy('lecturer_id')
            ->filter(fn($group) => $group->pluck('course_id')->unique()->count() >= self::MAX_PIC_PER_LECTURER);

        $lecturerLoad = $assignments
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

        // If target is global: global usually doesn't have multiple variants, so use 'global'
        if ($targetType === 'global') {
            $classType = 'global';
        } else {
            // Calculate next regular variant number for this course (variant_1, variant_2, etc.)
            $existingVariantNums = CoursePicAssignment::where('course_id', $courseId)
                ->where('class_type', 'like', 'variant_%')
                ->pluck('class_type')
                ->map(function ($t) {
                    return preg_match('/^variant_(\d+)$/i', $t, $m) ? (int)$m[1] : 0;
                })
                ->filter();

            $nextNum = $existingVariantNums->isEmpty() ? 1 : ($existingVariantNums->max() + 1);
            $classType = 'variant_' . $nextNum;
        }

        // Check if this variant already exists
        if (CoursePicAssignment::where('course_id', $courseId)->where('class_type', $classType)->exists()) {
            return redirect()->route('deputy.variants')->with('status', 'Variant ' . ucwords(str_replace('_', ' ', $classType)) . ' already exists for this course.');
        }

        // Find existing PIC for this course or first teaching lecturer
        $existingPic = CoursePicAssignment::where('course_id', $courseId)->first()?->lecturer_id;
        $course = Course::with('lecturers')->find($courseId);
        $lecId = $existingPic ?? $course?->lecturers->first()?->id ?? User::whereIn('role', ['lecturer', 'lecturer_pic'])->first()?->id;

        if ($lecId) {
            CoursePicAssignment::create([
                'course_id' => $courseId,
                'class_type' => $classType,
                'lecturer_id' => $lecId,
                'assigned_by' => auth()->id(),
            ]);
        }

        return redirect()->route('deputy.variants')->with('success', 'Added ' . ($targetType === 'global' ? 'Global Class' : 'Variant ' . $nextNum) . ' for ' . $course->name . '.');
    }

    public function deputyDeleteVariant(CoursePicAssignment $assignment)
    {
        $label = $assignment->label();
        $assignment->delete();

        return redirect()->route('deputy.variants')->with('success', "Removed $label.");
    }

    public function questions()
    {
        $questions = ExamQuestion::with('course')
            ->where('lecturer_id', auth()->id())->latest()->get();
        $assignments = $this->myAssignments();

        // Find which assignments already have exams finalized by the Deputy
        $finalizedCourseKeys = ExamQuestion::where('lecturer_id', auth()->id())
            ->where('status', 'finalized')
            ->get()
            ->map(fn($q) => $q->course_id . '-' . $q->class_type)
            ->all();

        return view('questions.index', compact('questions', 'assignments', 'finalizedCourseKeys'));
    }

    public function createQuestion(Request $request)
    {
        $assignments = $this->myAssignments();
        $draft = null;
        $selected = $assignments->first()->id;

        if ($request->filled('draft')) {
            $draft = ExamQuestion::where('id', $request->query('draft'))
                ->where('lecturer_id', auth()->id())->where('status', 'draft')->firstOrFail();
            $match = $assignments->first(fn ($a) => $a->course_id === $draft->course_id && $a->class_type === $draft->class_type);
            $selected = $match?->id ?? $selected;
        } elseif ($request->filled('assignment') && $assignments->contains('id', (int) $request->query('assignment'))) {
            $selected = (int) $request->query('assignment');
        }

        $selectedAssignment = $assignments->firstWhere('id', $selected);
        if ($selectedAssignment) {
            $isFinalized = ExamQuestion::where('course_id', $selectedAssignment->course_id)
                ->where('class_type', $selectedAssignment->class_type)
                ->where('status', 'finalized')
                ->exists();

            abort_if($isFinalized, 403, 'This exam has already been finalized by the Deputy and cannot be edited or filled in further.');
        }

        $sections = $draft?->sections() ?: [ExamQuestion::blankSection()];
        $period = $this->currentAcademicPeriod();
        $ddps = ExamDocument::where('type', 'DDPS')
            ->where(function ($q) use ($period) {
                $q->where('academic_period', $period)
                  ->orWhereNull('academic_period');
            })
            ->latest('id')
            ->first();

        return view('questions.create', compact('assignments', 'draft', 'selected', 'sections', 'ddps'));
    }

    public function storeQuestion(Request $request)
    {
        $assignments = $this->myAssignments();
        $validated = $request->validate(array_merge([
            'draft_id' => ['nullable', 'integer'],
            'assignment_id' => ['required', 'integer', Rule::in($assignments->pluck('id')->all())],
            'action' => ['required', 'string'],
        ], $this->contentRules()));

        $assignment = $assignments->firstWhere('id', (int) $validated['assignment_id']);

        // Check if an exam for this assignment is already finalized by the Deputy
        $isFinalized = ExamQuestion::where('course_id', $assignment->course_id)
            ->where('class_type', $assignment->class_type)
            ->where('status', 'finalized')
            ->exists();

        abort_if($isFinalized, 403, 'This exam has already been finalized by the Deputy and cannot be modified.');

        $sections = $this->readSections($request);
        $action = $validated['action'];

        $draft = null;
        if (!empty($validated['draft_id'])) {
            $draft = ExamQuestion::where('id', $validated['draft_id'])
                ->where('lecturer_id', auth()->id())->where('status', 'draft')->firstOrFail();
        }

        if ($action === 'add_section'
            || str_starts_with($action, 'add_question_')
            || str_starts_with($action, 'add_subquestion_')
            || str_starts_with($action, 'remove_section_')
            || str_starts_with($action, 'remove_question_')
            || str_starts_with($action, 'remove_subquestion_')) {
            $sections = $this->addSlot($sections, $action);
            $draft = $this->saveDraft($draft, $assignment, $sections);

            return redirect()->route('questions.create', ['draft' => $draft->id]);
        }

        if ($action === 'save_draft') {
            $draft = $this->saveDraft($draft, $assignment, $sections);

            return redirect()->route('questions.create', ['draft' => $draft->id])->with('success', 'Draft saved.');
        }

        abort_unless($action === 'submit', 422);

        $clean = $this->stripEmpty($sections);
        $errors = $this->completenessErrors($clean);
        if ($errors) {
            return back()->withErrors($errors)->withInput();
        }

        $draft = $this->saveDraft($draft, $assignment, $clean);
        $draft->update(['status' => 'submitted']);

        return redirect()->route('questions.index')->with('success', 'Exam questions submitted to SCC.');
    }

    private function myAssignments()
    {
        $assignments = CoursePicAssignment::with('course')
            ->where('lecturer_id', auth()->id())->orderBy('course_id')->orderBy('class_type')->get();
        abort_if($assignments->isEmpty(), 403, 'SCC must assign you as PIC first.');

        return $assignments;
    }

    private function saveDraft(?ExamQuestion $draft, CoursePicAssignment $assignment, array $sections): ExamQuestion
    {
        $firstSecTitle = !empty($sections[0]['title']) ? $sections[0]['title'] : 'Exam Questions';
        $title = $assignment->label() . ' - ' . $firstSecTitle;

        $values = [
            'title' => $title,
            'course_id' => $assignment->course_id,
            'class_type' => $assignment->class_type,
            'content' => ['sections' => $sections],
        ];

        if ($draft) {
            $draft->update($values);

            return $draft;
        }

        return ExamQuestion::create($values + ['lecturer_id' => auth()->id(), 'status' => 'draft']);
    }

    public function showQuestion(ExamQuestion $question)
    {
        $user = auth()->user();
        if ($user->isLecturer()) {
            abort_unless($question->lecturer_id === $user->id, 403, 'This is not your exam.');
            if ($question->status === 'draft') {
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

        return view('questions.edit', compact('question', 'sections'));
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

    public function examGenerate()
    {
        return redirect()->route('exam-recheck');
    }

    public function generateQuestion(ExamQuestion $question)
    {
        abort_unless($question->status === 'submitted', 422, 'Only submitted exams can be generated.');

        $period = $this->currentAcademicPeriod();
        $hasDdps = ExamDocument::where('type', 'DDPS')
            ->where(function ($q) use ($period) {
                $q->where('academic_period', $period)
                  ->orWhereNull('academic_period');
            })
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
                ->where('status', 'submitted')->latest()->get();
            $recheckQuestions = ExamQuestion::with(['course', 'lecturer'])
                ->whereIn('status', ['generated', 'revision_requested'])->latest()->get();
            $hasDdps = ExamDocument::where('type', 'DDPS')
                ->where(function ($q) use ($period) {
                    $q->where('academic_period', $period)
                      ->orWhereNull('academic_period');
                })
                ->exists();

            return view('exams.recheck-scc', compact('submittedQuestions', 'recheckQuestions', 'hasDdps'));
        }

        $questions = ExamQuestion::with(['course', 'lecturer', 'copyCenterJob'])
            ->whereIn('status', ['approved', 'finalized'])->latest()->get();

        return view('exams.recheck-deputy', compact('questions'));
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
        $validated = $request->validate(['deputy_notes' => ['required', 'string', 'max:5000']], [
            'deputy_notes.required' => 'Please write what SCC needs to revise.',
        ]);

        $question->update(['status' => 'revision_requested', 'deputy_notes' => $validated['deputy_notes']]);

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
        $jobs = CopyCenterJob::with('examQuestion.course')->latest()->get();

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

            foreach ($section['questions'] as $j => $q) {
                $m = $j + 1;
                $hasSubqs = !empty($q['subquestions']);

                if ($q['question'] === '') {
                    $errors[] = "Question {$n}.{$m} text cannot be empty.";
                }

                if ($hasSubqs) {
                    // Points and LO can be on subquestions
                    $subqPointsTotal = 0;
                    foreach ($q['subquestions'] as $k => $sq) {
                        $sqNum = chr(97 + $k); // a, b, c...
                        $sqPoints = (float) ($sq['points'] ?? 0);
                        $subqPointsTotal += $sqPoints;

                        if ($sq['text'] === '') {
                            $errors[] = "Subquestion {$n}.{$m}.{$sqNum} text cannot be empty.";
                        }
                        if (empty($sq['lo'])) {
                            $errors[] = "Subquestion {$n}.{$m}.{$sqNum} needs at least one Learning Outcome (LO) selected.";
                        }
                        if ($sqPoints <= 0) {
                            $errors[] = "Subquestion {$n}.{$m}.{$sqNum} points must be greater than 0.";
                        }
                    }
                    $totalPoints += $subqPointsTotal;
                } else {
                    $qPoints = (float) ($q['points'] ?? 0);
                    $totalPoints += $qPoints;

                    if (empty($q['lo'])) {
                        $errors[] = "Question {$n}.{$m} needs at least one Learning Outcome (LO) selected.";
                    }
                    if ($qPoints <= 0) {
                        $errors[] = "Question {$n}.{$m} points must be greater than 0.";
                    }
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
