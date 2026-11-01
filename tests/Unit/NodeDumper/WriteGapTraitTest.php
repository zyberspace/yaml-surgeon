<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\NodeDumper;

use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\NodeDumper\WriteGapTrait;

/**
 * @internal
 */
#[CoversTrait(WriteGapTrait::class)]
final class WriteGapTraitTest extends TestCase
{
    #[DataProvider('provideWriteGapCases')]
    public function testWriteGap(int $lineBreaks, ?int $spaces, string $expectedGap): void
    {
        $writer = new class {
            use WriteGapTrait;

            public function write(int $lineBreaks, ?int $spaces): string
            {
                return $this->writeGap(
                    lineBreaks: $lineBreaks,
                    spaces: $spaces,
                    sameLineSpaces: 2,
                    minimumSpaces: 1,
                    baseColumn: 4,
                    newLineSpaces: 3,
                );
            }
        };

        $this->assertSame(
            $expectedGap,
            $writer->write($lineBreaks, $spaces),
            'The gap should hold its line breaks and the spaces behind them.',
        );
    }

    /**
     * @return iterable<string, array{lineBreaks: int, spaces: ?int, expectedGap: string}>
     */
    public static function provideWriteGapCases(): iterable
    {
        yield 'usual spacing on the same line' => [
            'lineBreaks' => 0,
            'spaces' => null,
            'expectedGap' => '  ',
        ];

        yield 'spaces on the same line' => [
            'lineBreaks' => 0,
            'spaces' => 3,
            'expectedGap' => '   ',
        ];

        yield 'fewer spaces than the syntax needs' => [
            'lineBreaks' => 0,
            'spaces' => 0,
            'expectedGap' => ' ',
        ];

        yield 'negative spaces on the same line' => [
            'lineBreaks' => 0,
            'spaces' => -2,
            'expectedGap' => ' ',
        ];

        yield 'usual column on a new line' => [
            'lineBreaks' => 1,
            'spaces' => null,
            'expectedGap' => "\n       ",
        ];

        yield 'column right of the base column' => [
            'lineBreaks' => 1,
            'spaces' => 1,
            'expectedGap' => "\n     ",
        ];

        yield 'column left of the base column' => [
            'lineBreaks' => 1,
            'spaces' => -3,
            'expectedGap' => "\n ",
        ];

        yield 'column left of the first column' => [
            'lineBreaks' => 1,
            'spaces' => -6,
            'expectedGap' => "\n",
        ];

        yield 'blank line in front' => [
            'lineBreaks' => 2,
            'spaces' => 0,
            'expectedGap' => "\n\n    ",
        ];
    }
}
