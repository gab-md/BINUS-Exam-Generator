<?php

namespace App\Http\Controllers;

use App\Models\CopyCenterJob;
use App\Models\Course;
use App\Models\CoursePicAssignment;
use App\Models\ExamDocument;
use App\Models\ExamQuestion;
use App\Models\LecturerNotification;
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

    public function documents()
    {
        $user = auth()->user();
        $query = ExamDocument::with(['course', 'uploader'])->latest();

        if ($user->role === 'scc') {
            // SCC only views DDPS
            $query->where('type', 'DDPS');
        } elseif ($user->isLecturer()) {
            // Lecturers only view Course Outline (CO) of courses they are involved in
            $courseIds = $user->taughtCourses()->pluck('courses.id')
                ->merge($user->picAssignments()->pluck('course_id'))
                ->unique();

            $query->where('type', 'CO')->whereIn('course_id', $courseIds);
        }

        $documents = $query->get();
        $uploadTypes = $this->uploadTypesFor($user->role);
        $courses = Course::orderBy('name')->get();
        $currentDdpsId = ExamDocument::where('type', 'DDPS')->latest('id')->value('id');

        return view('documents.index', compact('documents', 'uploadTypes', 'courses', 'currentDdpsId'));
    }

    public function uploadDocument(Request $request)
    {
        $allowed = array_keys($this->uploadTypesFor(auth()->user()->role));

        $validated = $request->validate([
            'type' => ['required', Rule::in($allowed)],
            'course_id' => ['required_if:type,CO', 'nullable', 'integer', 'exists:courses,id'],
            'file' => ['required', 'file', 'max:10240', 'mimes:pdf,doc,docx,xls,xlsx,ppt,pptx,csv,txt'],
        ]);

        $file = $request->file('file');
        $hadDdps = $validated['type'] === 'DDPS' && ExamDocument::where('type', 'DDPS')->exists();

        ExamDocument::create([
            'type' => $validated['type'],
            'course_id' => $validated['type'] === 'CO' ? $validated['course_id'] : null,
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
            $allowed = $document->type === 'CO'
                && ($user->picAssignments()->where('course_id', $document->course_id)->exists()
                    || $user->taughtCourses()->where('courses.id', $document->course_id)->exists());
            abort_unless($allowed, 403, 'Lecturers can only view CO documents for their courses.');
        }

        abort_unless(Storage::exists($document->file_path), 404, 'The file is missing from storage.');

        return Storage::response($document->file_path, $document->original_name);
    }

    public function downloadDocument(ExamDocument $document)
    {
        $user = auth()->user();
        if ($user->role === 'scc') {
            abort_unless($document->type === 'DDPS', 403, 'SCC can only view DDPS documents.');
        } elseif ($user->isLecturer()) {
            $allowed = $document->type === 'CO'
                && ($user->picAssignments()->where('course_id', $document->course_id)->exists()
                    || $user->taughtCourses()->where('courses.id', $document->course_id)->exists());
            abort_unless($allowed, 403, 'Lecturers can only view CO documents for their courses.');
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

    public function picAssignments()
    {
        $courses = Course::with('lecturers')->orderBy('name')->get();
        $assignments = CoursePicAssignment::with('lecturer')->get()
            ->keyBy(fn ($a) => $a->course_id . '-' . $a->class_type);
        $classTypes = CoursePicAssignment::CLASS_TYPES;

        return view('pic-assignments.index', compact('courses', 'assignments', 'classTypes'));
    }

    public function savePicAssignment(Request $request)
    {
        $validated = $request->validate([
            'course_id' => ['required', 'integer', 'exists:courses,id'],
            'class_type' => ['required', Rule::in(array_keys(CoursePicAssignment::CLASS_TYPES))],
            // The lecturer must teach this course.
            'lecturer_id' => [
                'required', 'integer',
                Rule::exists('course_lecturer', 'user_id')->where('course_id', $request->input('course_id')),
            ],
        ], [
            'lecturer_id.exists' => 'That lecturer does not teach this course, so they cannot be its PIC.',
        ]);

        CoursePicAssignment::updateOrCreate(
            ['course_id' => $validated['course_id'], 'class_type' => $validated['class_type']],
            ['lecturer_id' => $validated['lecturer_id'], 'assigned_by' => auth()->id()]
        );

        ExamQuestion::where('course_id', $validated['course_id'])
            ->where('class_type', $validated['class_type'])
            ->whereIn('status', ['draft', 'submitted'])
            ->update(['lecturer_id' => $validated['lecturer_id']]);

        return redirect()->route('pic-assignments.index')->with('success', 'Lecturer PIC assigned.');
    }

    public function deletePicAssignment(CoursePicAssignment $assignment)
    {
        $assignment->delete();

        return redirect()->route('pic-assignments.index')->with('success', 'PIC assignment removed.');
    }

    public function questions()
    {
        $questions = ExamQuestion::with('course')
            ->where('lecturer_id', auth()->id())->latest()->get();
        $assignments = $this->myAssignments();

        return view('questions.index', compact('questions', 'assignments'));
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

        $sections = $draft?->sections() ?: [ExamQuestion::blankSection()];
        $ddps = ExamDocument::where('type', 'DDPS')->latest('id')->first();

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

        if (!ExamDocument::where('type', 'DDPS')->exists()) {
            return back()->with('error', 'The Deputy must upload the DDPS before an exam can be generated.');
        }

        $question->update(['status' => 'generated']);

        return redirect()->route('exam-recheck')->with('popup', 'Successfully generated! Please recheck it and approve.');
    }

    public function examRecheck()
    {
        if (auth()->user()->role === 'scc') {
            $submittedQuestions = ExamQuestion::with(['course', 'lecturer'])
                ->where('status', 'submitted')->latest()->get();
            $recheckQuestions = ExamQuestion::with(['course', 'lecturer'])
                ->whereIn('status', ['generated', 'revision_requested'])->latest()->get();
            $hasDdps = ExamDocument::where('type', 'DDPS')->exists();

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
