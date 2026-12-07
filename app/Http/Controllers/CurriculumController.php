<?php

namespace App\Http\Controllers;

use App\Support\CurriculumParser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class CurriculumController extends Controller
{
    public function index()
    {
        $files = DB::table('curriculum_files')
            ->leftJoin('users', 'users.id', '=', 'curriculum_files.uploaded_by')
            ->orderByDesc('catalog_year')
            ->get(['curriculum_files.*', 'users.name as uploader_name']);

        $counts = DB::table('curriculum_courses')
            ->select('catalog_year', DB::raw('count(*) as total'))
            ->groupBy('catalog_year')
            ->pluck('total', 'catalog_year');

        $years = range(now()->year + 1, 2020);

        return view('curriculum.index', compact('files', 'counts', 'years'));
    }

    /* 1. Parse the PDF and show what was found */
    public function preview(Request $request)
    {
        $data = $request->validate([
            'catalog_year' => ['nullable', 'integer', 'between:2000,2100'],
            'file' => ['required', 'file', 'mimes:pdf', 'max:20480'],
        ]);

        try {
            $parsed = CurriculumParser::parseFile($request->file('file')->getRealPath());
        } catch (\Throwable $e){
            return back()->withErrors(['file' => 'This PDF could not be read.'])->withInput();
        }

        $year = $data['catalog_year'] ?? $parsed['catalog_year'];
        if (!$year){
            return back()->withErrors(['catalog_year' => 'The catalog year could not be detected. Please pick it from the list.'])->withInput();
        }
        if (empty($parsed['courses'])){
            return back()->withErrors(['file' => 'No courses were found in the Course Structure table of this file.'])->withInput();
        }
        if ($error = $this->lockedMessage((int) $year)){
            return back()->withErrors(['file' => $error])->withInput();
        }

        if ($old = session('curriculum_pending')){
            Storage::delete($old['path']);
        }

        $file = $request->file('file');
        session(['curriculum_pending' => [
            'path' => $file->store('curriculum/pending'),
            'name' => $file->getClientOriginalName(),
            'year' => (int) $year,
        ]]);

        $existing = DB::table('curriculum_files')->where('catalog_year', $year)->first();

        return view('curriculum.preview', [
            'year' => (int) $year,
            'fileName' => $file->getClientOriginalName(),
            'courses' => $parsed['courses'],
            'warnings' => $parsed['warnings'],
            'existing' => $existing,
            'yearWasDetected' => empty($data['catalog_year']),
        ]);
    }

    /* 2. Save the courses the uploader kept ticked. */
    public function confirm(Request $request)
    {
        $pending = session('curriculum_pending');
        if (!$pending || !Storage::exists($pending['path'])){
            return redirect()->route('curriculum.index')->withErrors(['file' => 'The upload expired. Please upload the file again.']);
        }

        $request->validate([
            'codes' => ['required', 'array', 'min:1'],
            'codes.*' => ['string', 'max:20'],
        ], ['codes.required' => 'Select at least one course to save.']);

        $year = (int) $pending['year'];
        if ($error = $this->lockedMessage($year)){
            Storage::delete($pending['path']);
            session()->forget('curriculum_pending');

            return redirect()->route('curriculum.index')->withErrors(['file' => $error]);
        }

        $parsed = CurriculumParser::parseFile(Storage::path($pending['path']));
        $chosen = collect($parsed['courses'])->whereIn('code', $request->input('codes'))->values();

        DB::transaction(function () use ($pending, $year, $chosen){
            $existing = DB::table('curriculum_files')->where('catalog_year', $year)->first();
            $finalPath = 'curriculum/' . $year . '-' . basename($pending['path']);
            Storage::move($pending['path'], $finalPath);
            if ($existing && $existing->file_path !== $finalPath){
                Storage::delete($existing->file_path);
            }

            DB::table('curriculum_files')->upsert([[
                'catalog_year' => $year,
                'file_path' => $finalPath,
                'original_name' => $pending['name'],
                'uploaded_by' => auth()->id(),
                'uploaded_by_role' => auth()->user()->role,
                'created_at' => now(),
                'updated_at' => now(),
            ]], ['catalog_year'], ['file_path', 'original_name', 'uploaded_by', 'uploaded_by_role', 'updated_at']);

            // This year's list is replaced by the new file.
            DB::table('curriculum_courses')->where('catalog_year', $year)->delete();
            foreach ($chosen->chunk(200) as $chunk) {
                DB::table('curriculum_courses')->insert($chunk->map(fn ($c) => [
                    'catalog_year' => $year,
                    'course_code' => $c['code'],
                    'course_name' => $c['name'],
                    'created_at' => now(),
                    'updated_at' => now(),
                ])->all());
            }

            $this->syncCourseList($chosen->pluck('code')->all());
        });

        session()->forget('curriculum_pending');

        return redirect()->route('curriculum.index')
            ->with('success', "Curriculum {$year} saved: {$chosen->count()} courses.");
    }

    public function cancel()
    {
        if ($pending = session('curriculum_pending')){
            Storage::delete($pending['path']);
            session()->forget('curriculum_pending');
        }

        return redirect()->route('curriculum.index');
    }

    public function show(int $year)
    {
        $file = DB::table('curriculum_files')->where('catalog_year', $year)->first();
        abort_unless($file, 404);

        $courses = DB::table('curriculum_courses')->where('catalog_year', $year)->orderBy('id')->get();

        return view('curriculum.show', compact('year', 'file', 'courses'));
    }

    /* SCC may only upload for a catalog year that has no curriculum yet. The Deputy can always replace it. */
    private function lockedMessage(int $year): ?string
    {
        if (auth()->user()->role !== 'scc'){
            return null;
        }

        return DB::table('curriculum_files')->where('catalog_year', $year)->exists()
            ? "A curriculum for {$year} already exists. Only the Deputy can replace it."
            : null;
    }

    /* Insert/update course_list (course_code, course_name). If a code exists in several catalog years, the newest year's name wins. */
    private function syncCourseList(array $codes): void
    {
        if (!$codes){
            return;
        }

        $rows = DB::table('curriculum_courses as cc')
            ->whereIn('cc.course_code', $codes)
            ->whereRaw('cc.catalog_year = (select max(x.catalog_year) from curriculum_courses x where x.course_code = cc.course_code)')
            ->get(['cc.course_code', 'cc.course_name']);

        $timestamps = Schema::hasColumn('course_list', 'created_at') && Schema::hasColumn('course_list', 'updated_at');

        foreach ($rows->chunk(200) as $chunk){
            $data = $chunk->map(fn ($r) => array_filter([
                'course_code' => $r->course_code,
                'course_name' => $r->course_name,
                'created_at' => $timestamps ? now() : null,
                'updated_at' => $timestamps ? now() : null,
            ], fn ($v) => $v !== null))->all();

            DB::table('course_list')->upsert($data, ['course_code'], $timestamps ? ['course_name', 'updated_at'] : ['course_name']);
        }
    }
}
