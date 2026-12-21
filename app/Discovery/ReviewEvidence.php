<?php

namespace App\Discovery;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ReviewEvidence
{
    public static function peers(object $revision, object $cycle)
    {
        $provider = DB::table('scholarship_programs')->where('id', $cycle->program_id)->value('provider_id');
        $normalized = "regexp_replace(lower(r.title),'[^[:alnum:]]','','g')";

        return DB::table('scholarship_revisions as r')
            ->join('scholarships as s', 's.id', '=', 'r.scholarship_id')
            ->join('scholarship_programs as g', 'g.id', '=', 's.program_id')
            ->join('source_snapshots as snap', 'snap.id', '=', 'r.snapshot_id')
            ->where('g.provider_id', $provider)->where('s.cycle', $cycle->cycle)->where('s.id', '<>', $cycle->id)
            ->whereRaw('r.revision_number=(select max(revision_number) from scholarship_revisions where scholarship_id=s.id)')
            ->whereRaw("NOT EXISTS (SELECT FROM review_actions a WHERE a.revision_id=r.id AND a.action IN ('reject','merge'))")
            ->where(function ($q) use ($revision, $normalized) {
                $q->where('snap.content_hash', $revision->content_hash)->orWhere('snap.original_url', $revision->original_url)
                    ->orWhereRaw("$normalized=regexp_replace(lower(?),'[^[:alnum:]]','','g')", [$revision->title])
                    ->orWhereRaw("left($normalized,16)=left(regexp_replace(lower(?),'[^[:alnum:]]','','g'),16)", [$revision->title])
                    ->orWhereRaw("EXISTS (SELECT FROM scholarship_links l JOIN scholarship_links peer ON peer.final_url=l.final_url WHERE l.revision_id=? AND peer.revision_id=r.id AND l.purpose='application' AND peer.purpose='application')", [$revision->id]);
            })->orderBy('r.id')->get(['r.id', 'r.title', 'snap.content_hash', 'snap.original_url']);
    }

    public static function correct(object $revision, int $action, string $field, string $text): int
    {
        $source = DB::table('source_snapshots')->where('id', $revision->snapshot_id)->value('passage');
        if (! in_array($field, ['title', 'summary', 'description', 'benefits', 'instructions', 'eligibility', 'opens_on', 'deadline_date'], true)
            || Collection::suspicious($text) || trim($text) === '' || mb_strlen($text) > 3000
            || ! str_contains($source, $text) || $text === $revision->$field) {
            throw ValidationException::withMessages(['correction' => 'Use a different exact passage from the official snapshot.']);
        }
        $row = (array) DB::table('scholarship_revisions')->where('id', $revision->id)->first();
        unset($row['id']);
        if (in_array($field, ['opens_on', 'deadline_date'], true)) {
            validator(['date' => $text], ['date' => 'required|date_format:Y-m-d'])->validate();
            if ($row['deadline_at'] !== null ||
                ($field === 'opens_on' && $row['deadline_date'] && $text > $row['deadline_date']) ||
                ($field === 'deadline_date' && $row['opens_on'] && $text < $row['opens_on'])) {
                throw ValidationException::withMessages(['correction' => 'Check the application window. Preserve precise deadlines.']);
            }
        }
        $row[$field] = $text;
        $row['revision_number']++;
        $row['created_at'] = now('UTC')->toIso8601String();
        $row['reason'] = 'Extraction correction';
        $id = DB::table('scholarship_revisions')->insertGetId($row);
        DB::table('extraction_corrections')->insert(['revision_id' => $id, 'action_id' => $action]);
        foreach (['revision_requirements', 'revision_levels', 'revision_categories', 'revision_regions', 'revision_programs', 'revision_coverage', 'eligibility_rules', 'scholarship_links'] as $table) {
            // An eligibility correction invalidates the old machine-readable criteria.
            if ($field === 'eligibility' && in_array($table, ['revision_programs', 'revision_regions', 'revision_levels', 'eligibility_rules'], true)) {
                continue;
            }
            $query = DB::table($table)->where('revision_id', $revision->id);
            if ($table === 'eligibility_rules') {
                $query->orderBy('node');
            }
            foreach ($query->get() as $item) {
                $copy = (array) $item;
                $copy['revision_id'] = $id;
                if ($table === 'scholarship_links') {
                    $copy = array_intersect_key($copy, array_flip(['revision_id', 'purpose', 'original_url']));
                }
                DB::table($table)->insert($copy);
            }
        }

        $origin = DB::table('extracted_candidates')->where('revision_id', $revision->id)->first();
        if ($origin) {
            DB::table('extracted_candidates')->insert(['revision_id' => $id] + (array) $origin);
        }

        return $id;
    }
}
