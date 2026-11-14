<?php

namespace Tests\Unit;

use App\Support\CsvCell;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CsvCellTest extends TestCase
{
    public static function cells(): array
    {
        return [
            'formula' => ['=1+1', "'=1+1"],
            'function' => ['+SUM(1,2)', "'+SUM(1,2)"],
            'minus function' => ['-SUM(1,2)', "'-SUM(1,2)"],
            'at function' => ['@SUM(1,2)', "'@SUM(1,2)"],
            'leading tab' => ["\t=1+1", "'\t=1+1"],
            'leading space' => [' =1+1', "' =1+1"],
            'leading bom' => ["\u{FEFF}=1+1", "'\u{FEFF}=1+1"],
            'already escaped' => ["'=1+1", "'=1+1"],
            'ordinary name' => ['Shirt - blue', 'Shirt - blue'],
            'negative number' => [-25.5, -25.5],
            'decimal string' => ['-25.50', '-25.50'],
            'null' => [null, null],
        ];
    }

    #[DataProvider('cells')]
    public function test_formula_text_is_neutralized_without_corrupting_numeric_cells(mixed $value, mixed $expected): void
    {
        $this->assertSame($expected, CsvCell::literal($value));
    }
}
