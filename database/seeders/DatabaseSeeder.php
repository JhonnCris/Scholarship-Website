<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $references = [
            'roles' => ['student', 'reviewer', 'administrator', 'super_administrator'],
            'education_levels' => ['Senior high school', 'Undergraduate', 'Graduate'],
            'scholarship_categories' => ['Government', 'Private foundations', 'University', 'Local government'],
            'regions' => ['NCR', 'CAR', 'I', 'II', 'III', 'IV-A', 'MIMAROPA', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII', 'XIII', 'BARMM', 'NIR'],
            'coverage_types' => ['Tuition', 'Allowance', 'Full scholarship', 'Partial scholarship'],
            'provider_types' => ['Government agency', 'Educational institution', 'Foundation', 'Private organization', 'Local government'],
        ];
        foreach ($references as $table => $names) {
            DB::table($table)->insertOrIgnore(array_map(fn ($name) => ['name' => $name], $names));
        }
        $this->call(PermissionSeeder::class);
    }
}
