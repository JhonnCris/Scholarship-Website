<?php

namespace Tests\Unit;

use App\Catalog\Eligibility;
use PHPUnit\Framework\TestCase;

final class EligibilityTest extends TestCase
{
    public function test_nested_alternatives_and_exclusions_preserve_unknowns(): void
    {
        $rules = [];
        foreach ([[null, 'and', null, null], [1, 'or', null, null], [2, 'eq', 'region_id', '2'], [2, 'gte', 'year_level', '3'], [1, 'not', null, null], [5, 'eq', 'receiving_scholarship', 'true']] as $i => [$parent,$operation,$field,$operand]) {
            $rules[] = (object) (compact('parent', 'operation', 'field', 'operand') + ['node' => $i + 1, 'original' => 'test']);
        }
        $service = new Eligibility;
        self::assertSame('unknown', $service->evaluate($rules, ['year_level' => 4])[0]);
        self::assertSame('yes', $service->evaluate($rules, ['year_level' => 4, 'receiving_scholarship' => false])[0]);
        self::assertSame('no', $service->evaluate($rules, ['region_id' => 2, 'receiving_scholarship' => true])[0]);
    }
}
