<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class ExamImportController extends Controller
{
    private const SHEET = 'Daftar Dosen Rapat UTS';
    private const GREEN = 'FF92D050';

    public function form()
    {
        return view('import');
    }

    public function import(Request $request)
    {
        $request->validate(['file' => 'required|file|mimes:xlsx|max:5120']);

        $defaultPassword = config('app.import_default_password');
        if (!$defaultPassword) {
            return back()->withErrors(['file' => 'IMPORT_DEFAULT_PASSWORD is not set in .env']);
        }

        $sheet = IOFactory::load($request->file('file')->getRealPath())
            ->getSheetByName(self::SHEET);
        if (!$sheet) {
            return back()->withErrors(['file' => 'Sheet "' . self::SHEET . '" not found.']);
        }

        $headers = array_map(
            fn($h) => strtolower(trim((string) $h)),
            $sheet->rangeToArray('A1:' . $sheet->getHighestDataColumn() . '1', null, true, false)[0]
        );
        $emailIdx = array_search('email', $headers, true);
        if ($emailIdx === false) {
            return back()->withErrors(['file' => 'No "Email" column found in row 1.']);
        }
        $emailCol = Coordinate::stringFromColumnIndex($emailIdx + 1);

        $courses = $lecturers = $lecEmail = $emailOwner = $lecturerCourses = $problems = [];

        for ($r = 2; $r <= $sheet->getHighestDataRow(); $r++) {
            $code = trim((string) $sheet->getCell("C$r")->getValue());
            $desc = trim((string) $sheet->getCell("B$r")->getValue());
            $lec  = trim((string) $sheet->getCell("I$r")->getValue());

            if ($code !== '' && $desc !== '') {
                $courses[$code] = [
                    'course_code' => $code,
                    'course_name' => trim(explode(' - ', $desc, 2)[1] ?? $desc),
                ];
            }

            if ($lec === '' || !str_contains($lec, ' - ')) {
                continue;
            }

            [$lcode, $lname] = array_map('trim', explode(' - ', $lec, 2));
            $email = strtolower(trim((string) $sheet->getCell($emailCol . $r)->getValue()));
            $fill  = $sheet->getStyle("I$r")->getFill();
            $isPic = $fill->getFillType() === Fill::FILL_SOLID
                && $fill->getStartColor()->getARGB() === self::GREEN;

            $lecturers[$lcode] = [
                'lecturer_code' => $lcode,
                'lecturer_name' => $lname,
                'is_pic' => (int) (($lecturers[$lcode]['is_pic'] ?? 0) || $isPic),
            ];

            if ($code !== '') {
                $lecturerCourses[$lcode][$code] = true;
            }

            if ($email !== ''){
                if (isset($lecEmail[$lcode]) && $lecEmail[$lcode] !== $email){
                    $problems[] = "Row $r: $lcode has two different emails";
                } elseif (isset($emailOwner[$email]) && $emailOwner[$email] !== $lcode){
                    $problems[] = "Row $r: $email is used by both {$emailOwner[$email]} and $lcode";
                } else{
                    $lecEmail[$lcode] = $email;
                    $emailOwner[$email] = $lcode;
                }
            }
        }

        foreach ($lecturers as $lcode => $l){
            if (!isset($lecEmail[$lcode])){
                $problems[] = "No email for $lcode";
            }
        }

        if ($problems) {
            return back()->withErrors(['file' => $problems]);
        }

        $hash = Hash::make($defaultPassword);
        $now  = now();

        DB::transaction(function () use ($courses, $lecturers, $lecEmail, $lecturerCourses, $hash, $now) {
            DB::table('course_list')->upsert(array_values($courses), ['course_code'], ['course_name']);
            DB::table('lecturer_list')->upsert(array_values($lecturers), ['lecturer_code'], ['lecturer_name', 'is_pic']);

            foreach ($courses as $c) {
                DB::table('courses')->upsert(
                    [['name' => $c['course_name'], 'created_at' => $now, 'updated_at' => $now]],
                    ['name'],
                    ['updated_at']
                );
            }

            $userRows = [];
            foreach ($lecEmail as $lcode => $email) {
                $userRows[] = [
                    'name'                 => $lecturers[$lcode]['lecturer_name'],
                    'email'                => $email,
                    'password'             => $hash,
                    'role'                 => 'lecturer',
                    'must_change_password' => 1,
                    'created_at'           => $now,
                    'updated_at'           => $now,
                ];
            }
            DB::table('users')->upsert($userRows, ['email'], ['name', 'updated_at']);

            foreach ($lecturerCourses as $lcode => $courseCodes) {
                $email = $lecEmail[$lcode] ?? null;
                if (!$email) continue;
                $userId = DB::table('users')->where('email', $email)->value('id');
                if (!$userId) continue;

                foreach (array_keys($courseCodes) as $courseCode) {
                    $courseName = $courses[$courseCode]['course_name'] ?? null;
                    if (!$courseName) continue;
                    $courseId = DB::table('courses')->where('name', $courseName)->value('id');
                    if (!$courseId) continue;

                    DB::table('course_lecturer')->upsert(
                        [['course_id' => $courseId, 'user_id' => $userId, 'created_at' => $now, 'updated_at' => $now]],
                        ['course_id', 'user_id'],
                        ['updated_at']
                    );
                }
            }
        });

        return back()->with('status', count($courses) . ' courses, ' . count($lecturers) . ' lecturers imported.');
    }
}
