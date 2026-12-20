<?php

namespace App\Catalog;

use App\Discovery\Suppression;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class Catalog
{
    public const FILTERS = ['levels' => 'education_levels', 'categories' => 'scholarship_categories',
        'regions' => 'regions'];

    public function visible(bool $search = false, bool $recent = false): Builder
    {
        $now = now('UTC')->format('Y-m-d H:i:sP');
        $today = now('Asia/Manila')->toDateString();
        $deadline = "coalesce(r.deadline_date,(r.deadline_at AT TIME ZONE 'Asia/Manila')::date)";
        $availability = "CASE WHEN r.deadline_date < ?::date OR r.deadline_at <= ?::timestamptz OR r.confirmed_open=false THEN 'closed'
          WHEN r.opens_on > ?::date THEN 'upcoming'
          WHEN r.confirmed_open AND $deadline IS NOT NULL THEN 'open' ELSE 'unknown' END";
        $publications = DB::table('publication_state as pub');
        if (config('discovery.directory_only')) {
            // Fail closed for every database listing, including old direct and outbound URLs.
            $publications->whereRaw('false');
        }
        if ($recent) {
            $publications = DB::query()->fromSub($publications->where('status', 'published')->where('published_at', '<=', $now)
                ->orderByDesc('published_at')->orderByDesc('scholarship_id')->limit(64), 'pub');
        }
        $rows = $publications
            ->join('scholarships as s', 's.id', '=', 'pub.scholarship_id')
            ->join('scholarship_programs as g', 'g.id', '=', 's.program_id')
            ->join('scholarship_providers as p', 'p.id', '=', 'g.provider_id')
            ->join('provider_types as t', 't.id', '=', 'p.provider_type_id');
        if ($search) {
            // Resolve the unique published version before joining shared source evidence.
            $rows->crossJoin(DB::raw('LATERAL (SELECT * FROM scholarship_revisions
                WHERE scholarship_id = pub.scholarship_id AND revision_number = pub.revision_number LIMIT 1) AS r'));
        } else {
            $rows->join('scholarship_revisions as r', fn ($j) => $j->on('r.scholarship_id', '=', 's.id')->on('r.revision_number', '=', 'pub.revision_number'));
        }
        if ($search) {
            // A shared announcement can cover thousands of cycles. Read its evidence
            // only after selecting the published revision, even with stale statistics.
            $rows->crossJoin(DB::raw('LATERAL (SELECT * FROM source_snapshots WHERE id = r.snapshot_id LIMIT 1) AS e'));
        } else {
            $rows->join('source_snapshots as e', 'e.id', '=', 'r.snapshot_id');
        }
        $rows
            ->join('scholarship_sources as src', 'src.id', '=', 'e.source_id')
            ->whereColumn('src.provider_id', 'p.id')
            ->crossJoin(DB::raw('LATERAL (SELECT method, status, checked_at, expires_at FROM scholarship_verification_records
                WHERE revision_id=r.id ORDER BY checked_at DESC,id DESC LIMIT 1) AS v'))
            ->where('v.status', 'verified')->where('v.checked_at', '<=', $now)->where('v.expires_at', '>', $now)
            ->where('p.approval', 'approved')->where('src.approval', 'approved')
            ->where('p.valid_until', '>', $now)->where('src.valid_until', '>', $now)
            ->where('pub.status', 'published')->where('pub.published_at', '<=', $now)
            ->whereNotExists(fn ($q) => Suppression::active($q))
            ->whereNotExists(fn ($q) => $q->from('scholarship_risk_findings')->whereColumn('scholarship_id', 's.id')->whereNull('resolved_at')->where('severity', 'blocking'))
            ->whereNotExists(fn ($q) => $q->from('scholarship_links')->whereColumn('revision_id', 'r.id')->whereIn('health', ['blocked', 'suspicious']))
            ->select('s.id', 's.slug', 's.cycle', 'r.id as revision_id', 'r.revision_number', 'r.title', 'r.description', 'r.summary',
                'r.benefits', 'r.eligibility', 'r.instructions', 'r.deadline_at', 'r.created_at', 'pub.published_at',
                'p.id as provider_id', 'p.name as provider', 't.name as provider_type', 't.id as type_id', 'v.method', 'v.checked_at')
            ->selectRaw("$deadline as deadline, $availability as availability", [$today, $now, $today]);

        return DB::query()->fromSub($rows, 'listing');
    }

    public function forSlug(string $slug): Builder
    {
        // Resolve the unique cycle before evaluating the publication and trust joins.
        $id = DB::table('scholarships')->select('id')->where('slug', $slug);

        return $this->visible(true)->where('id', $id);
    }

    public function options(): array
    {
        $values = [];
        foreach (self::FILTERS + ['type' => 'provider_types'] as $key => $table) {
            $values[$key] = DB::table($table)->orderBy('id')->pluck('name', 'id')->all();
        }

        return $values;
    }

    public function validate(array $input): array
    {
        $rules = ['q' => 'nullable|string|max:150', 'program' => 'prohibited', 'coverage' => 'prohibited', 'editing' => 'prohibited', 'provider' => 'nullable|string|max:150',
            'cycle' => 'nullable|string|max:80', 'by' => 'nullable|date_format:Y-m-d', 'sort' => 'nullable|in:newest,deadline,updated,relevance',
            'page' => 'nullable|integer|min:1|max:10000', 'status' => 'array|max:4', 'status.*' => 'in:open,upcoming,closed,unknown'];
        foreach (self::FILTERS + ['type' => 'provider_types'] as $key => $table) {
            $rules[$key] = 'array|max:25';
            $rules[$key.'.*'] = ['integer', 'min:1', 'max:2147483647', Rule::exists($table, 'id')];
        }
        $validator = validator($input, $rules);
        abort_if($validator->fails(), 422, 'Invalid search filters. Clear filters and try again.');

        return $validator->validated();
    }

    public function search(array $f, bool $recent = false): Builder
    {
        $query = $this->visible(true, $recent);
        $term = trim($f['q'] ?? '');
        if ($term !== '') {
            $query->whereRaw("strpos(lower(concat_ws(' ',title,provider,summary,eligibility)),lower(?))>0", [$term]);
        }
        foreach (['cycle', 'provider'] as $column) {
            if (! empty($f[$column])) {
                $query->whereRaw("strpos(lower($column),lower(?))>0", [$f[$column]]);
            }
        }
        foreach (self::FILTERS as $key => $table) {
            if (! empty($f[$key])) {
                $query->whereExists(fn ($q) => $q->from("revision_$key as x")->whereColumn('x.revision_id', 'listing.revision_id')->whereIn('value_id', $f[$key]));
            }
        }
        if (! empty($f['by'])) {
            $query->where('deadline', '<=', $f['by']);
        }
        if (! empty($f['status'])) {
            $query->whereIn('availability', $f['status']);
        }
        if (! empty($f['type'])) {
            $query->whereIn('type_id', $f['type']);
        }
        match ($f['sort'] ?? 'newest') {
            'deadline' => $query->orderByRaw('deadline ASC NULLS LAST, deadline_at ASC NULLS LAST'),
            'updated' => $query->orderByDesc('created_at'),
            'relevance' => $query->orderByRaw('strpos(lower(title),lower(?))>0 DESC, published_at DESC', [$term]),
            default => $query->orderByDesc('published_at'),
        };

        return $query->orderByDesc('id');
    }
}
