<?php

namespace App\Catalog;

use Illuminate\Support\Facades\DB;

final class Eligibility
{
    /** Use the same published education levels and rule tree on cards and details. */
    public function assess(iterable $items, array $profile): void
    {
        $ids = collect($items)->pluck('revision_id')->unique();
        if ($ids->isEmpty()) {
            return;
        }
        // One snapshot for the rules and education tags. Keep rule order and numeric IDs.
        $criteria = DB::selectOne(<<<'SQL'
            WITH selected AS (SELECT jsonb_array_elements_text(?::jsonb)::bigint AS id)
            SELECT
                (SELECT json_agg(r ORDER BY r.node) FROM eligibility_rules r JOIN selected s ON s.id = r.revision_id) AS rules,
                (SELECT json_agg(t) FROM revision_levels t JOIN selected s ON s.id = t.revision_id) AS tags,
                (SELECT json_object_agg(id, name ORDER BY id) FROM education_levels) AS levels
            SQL, [$ids->values()->toJson()]);
        $rules = collect(json_decode($criteria->rules ?? '[]', false, 512, JSON_THROW_ON_ERROR))->groupBy('revision_id');
        $tags = collect(json_decode($criteria->tags ?? '[]', false, 512, JSON_THROW_ON_ERROR))->groupBy('revision_id');
        $levels = collect(json_decode($criteria->levels ?? '{}', true, 512, JSON_THROW_ON_ERROR));
        foreach ($items as $item) {
            $nodes = $rules->get($item->revision_id, collect());
            [$match, $reasons] = $this->evaluate($nodes->all(), $profile);
            $allowed = $tags->get($item->revision_id, collect())->pluck('value_id')->all();
            if (! $allowed && ($id = $levels->search(trim($item->eligibility ?? ''), true)) !== false) {
                $allowed = [$id];
            }
            $names = $levels->only($allowed)->values()->all();
            $level = $profile['education_level_id'] ?? null;
            $year = (int) ($profile['year_level'] ?? 0);
            $item->levelLabel = implode(' or ', $names);
            $item->hasYearRule = $nodes->contains('field', 'year_level');
            if ($allowed) {
                $conflict = ($level && ! in_array((int) $level, $allowed, true))
                    || ($year >= 3 && $names === ['Senior high school']);
                if ($conflict) {
                    $match = 'no';
                    array_unshift($reasons, ['Education level required: '.$item->levelLabel, 'no']);
                } elseif (! $level && $match === 'yes' && ! $nodes->contains('field', 'education_level_id')) {
                    $match = 'unknown';
                }
            }
            $item->match = $match;
            $item->reasons = $reasons;
        }
    }

    public function evaluate(array $nodes, array $profile): array
    {
        $children = [];
        $reasons = [];
        if (count($nodes) > 256) {
            return ['clarify', []];
        }
        foreach (array_reverse($nodes) as $n) {
            $values = $children[$n->node] ?? [];
            $value = $profile[$n->field ?? ''] ?? null;
            if (($n->field ?? '') === 'academic_program' && $n->operation === 'eq' && is_string($value)) {
                $value = StudyOptions::program($value);
                $operand = StudyOptions::program($n->operand);
            } else {
                $operand = $n->operand ?? null;
            }
            $result = match ($n->operation) {
                'and','or' => $this->group($n->operation, $values),
                'not' => count($values) !== 1 ? 'clarify' : match ($values[0]) {
                    'yes' => 'no','no' => 'yes',default => $values[0]
                },
                'clarify' => 'clarify',
                default => $values ? 'clarify' : $this->compare($value, $n->operation, $operand),
            };
            $children[$n->parent ?? 0][] = $result;
            $reasons[] = [$n->original, $result];
        }

        return [$children[0][0] ?? 'unknown', array_reverse($reasons)];
    }

    private function group(string $op, array $values): string
    {
        if (! $values) {
            return 'clarify';
        }
        $decisive = $op === 'and' ? 'no' : 'yes';
        if (in_array($decisive, $values, true)) {
            return $decisive;
        }
        foreach (['clarify', 'unknown'] as $state) {
            if (in_array($state, $values, true)) {
                return $state;
            }
        }

        return $op === 'and' ? 'yes' : 'no';
    }

    private function compare(mixed $value, string $op, string $operand): string
    {
        if ($value === null || $value === '') {
            return 'unknown';
        }
        if (is_bool($value)) {
            $value = $value ? 'true' : 'false';
        }
        if ($op === 'eq') {
            return mb_strtolower((string) $value) === mb_strtolower($operand) ? 'yes' : 'no';
        }
        if (! is_numeric($value) || ! is_numeric($operand)) {
            return 'clarify';
        }

        return ($op === 'gte' ? $value >= $operand : $value <= $operand) ? 'yes' : 'no';
    }
}
