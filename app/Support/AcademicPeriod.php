<?php

namespace App\Support;

class AcademicPeriod
{
    // Current semester + the next 5
    public static function options(int $count = 6): array
    {
        $now = now('Asia/Jakarta');
        $isOdd = $now->month >= 9 || $now->month < 2; // Odd: Sep-Jan, Even: Feb-Aug
        $year = $now->month >= 9 ? $now->year : $now->year - 1;

        $options = [];
        for ($i = 0; $i < $count; $i++){
            $options[] = 'Semester ' . ($isOdd ? 'Ganjil' : 'Genap') . " $year/" . ($year + 1);
            if (!$isOdd){
                $year++;
            }
            $isOdd = !$isOdd;
        }

        return $options;
    }

    // The chosen period, falling back to the current one if it's not allowed
    public static function selected(): string
    {
        $options = self::options();
        $period = request()->filled('academic_period')
            ? (string) request('academic_period')
            : session('academic_period');

        if (!in_array($period, $options, true)){
            $period = $options[0];
        }
        session(['academic_period' => $period]);

        return $period;
    }

    // "GANJIL 2026/2027" -> "Semester Ganjil 2026/2027"
    public static function fromDdps(?string $text): ?string
    {
        if (!preg_match('/(GANJIL|GENAP|ODD|EVEN)\D*(\d{4})\s*\/\s*(\d{4})/i', (string) $text, $m)){
            return null;
        }
        $semester = in_array(strtoupper($m[1]), ['GANJIL', 'ODD']) ? 'Ganjil' : 'Genap';

        return "Semester $semester $m[2]/$m[3]";
    }
}