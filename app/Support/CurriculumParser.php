<?php

namespace App\Support;

use Smalot\PdfParser\Parser;

class CurriculumParser
{
    private const CODE = '/^\s*(?:\d{1,2}\s+)?([A-Z]{4}\d{7})\b\s*(.*)$/';

    private const STOP = '/^\s*(Stream\b|Streaming\b|SCHEME\b|This scheme\b|Foreign Language\b|Minor Program\b|Free Elective|Elective Courses\b|General Course|Students can\b|Multidisciplinary\b|Enrichment Program\b|\d{1,2}\s+Enrichment Program\b|TOTAL CREDITS\b)/i';

    public static function parseFile(string $path): array
    {
        $pdf = (new Parser())->parseFile($path);
        $text = '';
        foreach ($pdf->getPages() as $page){
            $text .= $page->getText() . "\n";
        }

        return self::parseText($text);
    }

    public static function parseText(string $text): array
    {
        $text = str_replace("\xC2\xA0", ' ', $text);

        $year = null;
        if (preg_match('/CATALOG\s+(\d{4})\s*\/\s*\d{4}/i', $text, $m)){
            $year = (int) $m[1];
        }

        $lines = [];
        foreach (preg_split('/\R/', $text) as $line){
            $line = trim($line);
            if ($line === '' || preg_match('/^(CATALOG\s+\d{4}|\(BINUSIAN\s+\d{4}\)|Sem\s+Code\b)/i', $line)){
                continue;
            }
            $lines[] = $line;
        }

        $courses = [];
        $warnings = [];
        $inTable = false;
        $skipping = false;
        $open = null;
        $prev = '';

        $flush = function () use (&$open, &$courses, &$warnings){
            if (!$open){
                return;
            }
            $name = self::cleanName($open['parts']);
            if ($name === ''){
                $warnings[] = "Could not read a name for {$open['code']}.";
            } elseif (!isset($courses[$open['code']])){
                $courses[$open['code']] = ['code' => $open['code'], 'name' => $name];
            }
            $open = null;
        };

        foreach ($lines as $line){
            if (!$inTable){
                if (preg_match('/^Course Structure$/i', $line)){
                    $inTable = true;
                }
                $prev = $line;
                continue;
            }

            if (preg_match('/^TOTAL CREDITS\b/i', $line)){
                $flush();
                break;
            }

            if (preg_match('/^SCHEME\s+(\d+)\s*:/i', $line, $m)){
                $flush();
                $skipping = ((int) $m[1]) !== 1;
                $prev = $line;
                continue;
            }

            if ($skipping){
                $semesterMarker = preg_match('/^\d$/', $line) && preg_match('/^Foreign Language/i', $prev);
                if ($semesterMarker || preg_match('/^(?:\d\s+)?Enrichment Program I\b/i', $line)){
                    $skipping = false;
                }
                $prev = $line;
                continue;
            }

            if (preg_match(self::CODE, $line, $m)){
                $flush();
                $open = ['code' => $m[1], 'parts' => [$m[2]]];
            } elseif (preg_match(self::STOP, $line)){
                $flush();
            } elseif ($open && count($open['parts']) < 8){
                $open['parts'][] = $line;
            }

            $prev = $line;
        }
        $flush();

        if (!$inTable){
            $warnings[] = 'The "Course Structure" table was not found in this file.';
        }

        return [
            'catalog_year' => $year,
            'courses' => array_values($courses),
            'warnings' => $warnings,
        ];
    }

    private static function cleanName(array $parts): string
    {
        $name = str_replace("\t", ' ', implode(' ', $parts));
        $name = preg_replace('/\(\s*AOL\s*\)/i', ' ', $name);
        $name = preg_replace('/[\d\s&\/*]+$/', '', $name);

        return trim(preg_replace('/\s+/', ' ', $name));
    }
}
