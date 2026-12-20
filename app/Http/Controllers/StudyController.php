<?php

namespace App\Http\Controllers;

use App\Catalog\StudyOptions;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StudyController extends Controller
{
    public function edit(Request $request): View
    {
        $profile = DB::table('student_profiles')->where('user_id', $request->user()->id)->first();
        $programs = StudyOptions::PROGRAMS;
        if ($profile?->academic_program !== null) {
            $programs[$profile->academic_program] ??= $profile->academic_program;
        }

        return view($request->routeIs('profile') ? 'profile' : 'study', [
            'profile' => $profile,
            'programs' => $programs + ['__other__' => 'Other degree, strand or program'],
            'years' => StudyOptions::YEARS,
            'levels' => DB::table('education_levels')->orderBy('id')->pluck('name', 'id')->all(),
            'regions' => DB::table('regions')->orderBy('id')->pluck('name', 'id')->map(StudyOptions::region(...))->all(),
        ]);
    }

    public function save(Request $request): RedirectResponse
    {
        $values = $request->validate([
            'education_level_id' => 'nullable|integer|exists:education_levels,id',
            'region_id' => 'nullable|integer|exists:regions,id',
            'year_level' => 'nullable|string|in:1,2,3,4,5,6',
            'academic_program' => 'nullable|string|max:150',
            'receiving_scholarship' => 'nullable|boolean',
        ]);
        if (($values['academic_program'] ?? null) === '__other__') {
            $values['academic_program'] = $request->validate(['other_program' => 'required|string|max:150|not_in:__other__'])['other_program'];
        }
        $values['receiving_scholarship'] = $request->boolean('receiving_scholarship');
        $values['updated_at'] = now();
        DB::table('student_profiles')->upsert(
            [['user_id' => $request->user()->id, 'created_at' => now(), ...$values]],
            ['user_id'], array_keys($values)
        );

        return redirect()->route('profile')->with('status', 'Study profile saved.');
    }
}
