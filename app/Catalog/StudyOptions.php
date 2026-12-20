<?php

namespace App\Catalog;

final class StudyOptions
{
    public const YEARS = [1 => 'First year', 'Second year', 'Third year', 'Fourth year', 'Fifth year', 'Sixth year'];

    public const PROGRAMS = [
        'Accountancy' => 'Accountancy (BSA)',
        'Agriculture' => 'Agriculture (BSAgr)',
        'Architecture' => 'Architecture (BS Arch)',
        'Biology' => 'Biology (BS Biology)',
        'Business Administration' => 'Business Administration (BSBA)',
        'Chemistry' => 'Chemistry (BS Chemistry)',
        'Civil Engineering' => 'Civil Engineering (BSCE)',
        'Communication' => 'Communication (BA Communication)',
        'Computer Engineering' => 'Computer Engineering (BSCpE)',
        'Computer Science' => 'Computer Science (BSCS)',
        'Criminology' => 'Criminology (BS Criminology)',
        'Electrical Engineering' => 'Electrical Engineering (BSEE)',
        'Electronics Engineering' => 'Electronics Engineering (BSECE)',
        'Elementary Education' => 'Elementary Education (BEEd)',
        'Hospitality Management' => 'Hospitality Management (BSHM)',
        'Information Systems' => 'Information Systems (BSIS)',
        'Information Technology' => 'Information Technology (BSIT)',
        'Mathematics' => 'Mathematics (BS Mathematics)',
        'Mechanical Engineering' => 'Mechanical Engineering (BSME)',
        'Medical Technology' => 'Medical Technology (BSMT)',
        'Nursing' => 'Nursing (BSN)',
        'Pharmacy' => 'Pharmacy (BS Pharmacy)',
        'Physics' => 'Physics (BS Physics)',
        'Psychology' => 'Psychology (BS Psychology)',
        'Secondary Education' => 'Secondary Education (BSEd)',
        'Social Work' => 'Social Work (BSSW)',
        'Tourism Management' => 'Tourism Management (BSTM)',
    ];

    public static function program(string $value): string
    {
        $normalize = fn (string $s) => mb_strtolower(str_replace([' ', '-', '.'], '', $s));
        $key = $normalize($value);
        if ($key === 'it') {
            return 'Information Technology';
        }
        foreach (self::PROGRAMS as $program => $label) {
            $short = substr(strstr($label, '('), 1, -1);
            if (in_array($key, [$normalize($short), $normalize($program), $normalize($label)], true)) {
                return $program;
            }
        }

        return $value;
    }

    public static function region(string $code): string
    {
        // Philippine Statistics Authority, PSGC regions. Preserve the database codes.
        $name = [
            'NCR' => 'National Capital Region', 'CAR' => 'Cordillera Administrative Region',
            'I' => 'Ilocos Region', 'II' => 'Cagayan Valley', 'III' => 'Central Luzon',
            'IV-A' => 'CALABARZON', 'MIMAROPA' => 'MIMAROPA Region',
            'V' => 'Bicol Region', 'VI' => 'Western Visayas', 'VII' => 'Central Visayas',
            'VIII' => 'Eastern Visayas', 'IX' => 'Zamboanga Peninsula', 'X' => 'Northern Mindanao',
            'XI' => 'Davao Region', 'XII' => 'SOCCSKSARGEN', 'XIII' => 'Caraga',
            'BARMM' => 'Bangsamoro Autonomous Region in Muslim Mindanao', 'NIR' => 'Negros Island Region',
        ][$code] ?? null;

        return $name === null ? $code : $name.' ('.$code.')';
    }
}
