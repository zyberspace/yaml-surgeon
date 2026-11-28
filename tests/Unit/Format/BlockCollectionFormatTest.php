<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\Format;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Format\BlockCollectionFormat;

/**
 * @internal
 */
#[CoversClass(BlockCollectionFormat::class)]
final class BlockCollectionFormatTest extends TestCase
{
    #[DataProvider('provideValidValueCases')]
    public function testValidValue(int $indentation): void
    {
        $format = new BlockCollectionFormat()->withIndentation($indentation);

        $this->assertSame($indentation, $format->indentation, 'The format should keep the indentation it was given.');
    }

    /**
     * @return iterable<string, array{indentation: int}>
     */
    public static function provideValidValueCases(): iterable
    {
        yield 'a sequence in the column of its key' => [
            'indentation' => 0,
        ];

        yield 'the default indentation' => [
            'indentation' => 2,
        ];

        yield 'a deeper indentation' => [
            'indentation' => 4,
        ];
    }

    public function testDefaultValues(): void
    {
        $format = new BlockCollectionFormat();

        $this->assertSame(2, $format->indentation, 'A new collection should be indented by two columns.');
    }

    public function testWithIndentation(): void
    {
        $format = new BlockCollectionFormat();

        $newFormat = $format->withIndentation(4);

        $this->assertNotSame($format, $newFormat, 'withIndentation() should return a new format.');
        $this->assertSame(4, $newFormat->indentation, 'The new format should carry the indentation it was given.');
        $this->assertSame(2, $format->indentation, 'The original format should not change.');
    }

    public function testWithIndentationGuardsAgainstANegativeValue(): void
    {
        $format = new BlockCollectionFormat();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs('BlockCollectionFormat $indentation must not be negative.');

        $format->withIndentation(-1);
    }
}
