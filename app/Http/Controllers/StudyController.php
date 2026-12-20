<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StudyController extends Controller
{
    public function edit(Request $request): View
    {
        return view('account', [
            'page' => 'study',
            'profile' => DB::table('student_profiles')->where('user_id', $request->user()->id)->first(),
            'levels' => DB::table('education_levels')->pluck('name', 'id')->all(),
            'regions' => DB::table('regions')->pluck('name', 'id')->all(),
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
        $values['receiving_scholarship'] = $request->boolean('receiving_scholarship');
        $values['updated_at'] = now();
        DB::table('student_profiles')->upsert(
            [['user_id' => $request->user()->id, 'created_at' => now(), ...$values]],
            ['user_id'], array_keys($values)
        );

        return redirect()->route('profile')->with('status', 'Study profile saved.');
    }
}
