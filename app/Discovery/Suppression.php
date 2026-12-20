<?php

namespace App\Discovery;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class Suppression
{
    // Outer aliases refer to scholarship, program and source evidence in Catalog.
    public static function active(Builder $query): void
    {
        // Resolve active holds once per statement, preserving the current transaction snapshot.
        $query->from(DB::raw('(WITH active AS MATERIALIZED (
            SELECT prior.id, prior.cycle, oldg.provider_id, olde.content_hash,
                   olde.source_id, olde.original_url, oldrev.id AS revision_id
            FROM scholarship_suppressions hold
            JOIN review_actions act ON act.id = hold.action_id
            JOIN scholarship_revisions oldrev ON oldrev.id = act.revision_id
            JOIN scholarships prior ON prior.id = oldrev.scholarship_id
            JOIN scholarship_programs oldg ON oldg.id = prior.program_id
            JOIN source_snapshots olde ON olde.id = oldrev.snapshot_id
            WHERE hold.clearance_id IS NULL
        ) SELECT * FROM active) AS held'))
            ->whereRaw("(held.id=s.id OR (held.cycle=s.cycle AND held.provider_id=g.provider_id AND
                (held.content_hash=e.content_hash OR
                (held.source_id=e.source_id AND split_part(split_part(held.original_url,'?',1),'#',1)=split_part(split_part(e.original_url,'?',1),'#',1))
                OR EXISTS (SELECT FROM scholarship_links previous JOIN scholarship_links candidate ON
                    split_part(previous.final_url,'?',1)=split_part(candidate.final_url,'?',1)
                    WHERE previous.revision_id=held.revision_id AND candidate.revision_id=r.id
                    AND previous.purpose='application' AND candidate.purpose='application'))))");
    }
}
