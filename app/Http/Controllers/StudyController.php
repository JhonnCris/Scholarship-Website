<?php

namespace App\Http\Controllers;

use App\Catalog\StudyOptions;
use App\Identity\StudyConsent;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StudyController extends Controller
{
    public function edit(Request $request): View
    {
        $id = $request->user()->id;
        $revision = StudyConsent::revision($id);
        $profile = StudyConsent::profile($id);
        $programs = StudyOptions::PROGRAMS;
        if ($profile?->academic_program !== null) {
            $programs[$profile->academic_program] ??= $profile->academic_program;
        }

        return view($request->routeIs('profile') ? 'profile' : 'study', [
            'profile' => $profile, 'revision' => $revision, 'acknowledged' => StudyConsent::acknowledged($id),
            'programs' => $programs + ['__other__' => 'Other degree, strand or program'],
            'years' => StudyOptions::YEARS,
            'levels' => DB::table('education_levels')->orderBy('id')->pluck('name', 'id')->all(),
            'regions' => DB::table('regions')->orderBy('id')->pluck('name', 'id')->map(StudyOptions::region(...))->all(),
        ]);
    }

    public function withdraw(Request $request): RedirectResponse
    {
        DB::transaction(function () use ($request) {
            StudyConsent::lockStudent($request->user());
            $id = $request->user()->id;
            if (DB::table('student_profiles')->where('user_id', $id)->delete()) {
                StudyConsent::record($id, 'study_withdrawn');
            }
        }, 3);

        return redirect()->route('privacy')->with('status', 'Study details removed. Personalized matching is off.');
    }

    public function save(Request $request): RedirectResponse
    {
        $request->validate(['study_consent' => 'accepted', 'revision' => 'required|integer|min:0']);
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
        DB::transaction(function () use ($request, $values) {
            StudyConsent::lockStudent($request->user());
            $id = $request->user()->id;
            abort_unless(StudyConsent::revision($id) === $request->integer('revision'), 409, 'Your privacy choices changed. Reload the study form.');
            if (! StudyConsent::acknowledged($id)) {
                $request->validate(['adult' => ['required', 'string', 'in:1'], 'terms' => 'accepted']);
                StudyConsent::record($id, 'adult_terms');
            }
            // Do not merge a pre-consent legacy profile into a new choice.
            if (! StudyConsent::profile($id)) {
                DB::table('student_profiles')->where('user_id', $id)->delete();
                StudyConsent::record($id, 'study_granted');
            }
            DB::table('student_profiles')->upsert(
                [['user_id' => $request->user()->id, 'created_at' => now(), ...$values]],
                ['user_id'], array_keys($values)
            );

        }, 3);

        return redirect()->route('profile')->with('status', 'Study profile saved.');
    }
}
