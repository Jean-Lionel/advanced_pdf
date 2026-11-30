<?php

namespace Tests\Unit;

use App\Pdf\PageRange;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PageRangeTest extends TestCase
{
    public static function valid(): array
    {
        return [
            'single' => ['3', 10, [3]],
            'range' => ['2-4', 10, [2, 3, 4]],
            'list' => ['1,3,5', 10, [1, 3, 5]],
            'mixed with spaces' => ['2-4, 8 10', 10, [2, 3, 4, 8, 10]],
            'end keyword' => ['8-end', 10, [8, 9, 10]],
            'z keyword' => ['9-z', 10, [9, 10]],
            'last alone' => ['last', 10, [10]],
            'french fin' => ['9-fin', 10, [9, 10]],
            'descending' => ['3-1', 10, [3, 2, 1]],
            'order kept' => ['5,1', 10, [5, 1]],
        ];
    }

    #[DataProvider('valid')]
    public function test_it_parses_valid_selections(string $input, int $count, array $expected): void
    {
        $this->assertSame($expected, PageRange::parse($input, $count));
    }

    public static function invalid(): array
    {
        return [['', 5], ['0', 5], ['6', 5], ['1-6', 5], ['a', 5], ['1--2', 5], ['-3', 5], ['2-', 5]];
    }

    #[DataProvider('invalid')]
    public function test_it_rejects_invalid_selections(string $input, int $count): void
    {
        $this->expectException(InvalidArgumentException::class);
        PageRange::parse($input, $count);
    }

    public function test_it_builds_compact_qpdf_ranges(): void
    {
        $this->assertSame('1-3,5,7-8', PageRange::toQpdf([1, 2, 3, 5, 7, 8]));
        $this->assertSame('5,1', PageRange::toQpdf([5, 1]));
        $this->assertSame('3,2,1', PageRange::toQpdf([3, 2, 1]));
    }
}
