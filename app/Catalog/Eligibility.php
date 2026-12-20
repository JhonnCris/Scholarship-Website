<?php

namespace App\Catalog;

final class Eligibility
{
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
            $result = match ($n->operation) {
                'and','or' => $this->group($n->operation, $values),
                'not' => count($values) !== 1 ? 'clarify' : match ($values[0]) {
                    'yes' => 'no','no' => 'yes',default => $values[0]
                },
                'clarify' => 'clarify',
                default => $values ? 'clarify' : $this->compare($value, $n->operation, $n->operand),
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
