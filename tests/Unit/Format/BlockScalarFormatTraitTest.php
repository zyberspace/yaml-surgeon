<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\Format;

use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Format\BlockScalarFormatTrait;
use YamlSurgeon\Format\StringFormat;

/**
 * @internal
 */
#[CoversTrait(BlockScalarFormatTrait::class)]
#[UsesClass(StringFormat::class)]
final class BlockScalarFormatTraitTest extends TestCase
{
    public function testAFormatIsWrittenOnOneLineByDefault(): void
    {
        $format = new class {
            use BlockScalarFormatTrait;
        };

        $this->assertNull($format->blockScalar, 'A value should be written on one line by default.');
    }

    #[DataProvider('provideWithBlockScalarSetsTheBlockScalarCases')]
    public function testWithBlockScalarSetsTheBlockScalar(?StringFormat $blockScalar): void
    {
        $format = new class {
            use BlockScalarFormatTrait;
        };

        $this->assertSame(
            $blockScalar,
            $format->withBlockScalar($blockScalar)->blockScalar,
            'The format should hold the block scalar it was given.',
        );
    }

    /**
     * @return iterable<string, array{blockScalar: ?StringFormat}>
     */
    public static function provideWithBlockScalarSetsTheBlockScalarCases(): iterable
    {
        yield 'literal' => [
            'blockScalar' => new StringFormat()->asLiteral(),
        ];

        yield 'folded' => [
            'blockScalar' => new StringFormat()->asFolded(),
        ];

        yield 'none' => [
            'blockScalar' => null,
        ];
    }

    #[DataProvider('provideWithBlockScalarThrowsOnAFormatOnOneLineCases')]
    public function testWithBlockScalarThrowsOnAFormatOnOneLine(StringFormat $blockScalar): void
    {
        $format = new class {
            use BlockScalarFormatTrait;
        };

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs(
            new \ReflectionClass($format)->getShortName().' $blockScalar must be a StringFormat of type LITERAL or FOLDED.',
        );

        $format->withBlockScalar($blockScalar);
    }

    /**
     * @return iterable<string, array{blockScalar: StringFormat}>
     */
    public static function provideWithBlockScalarThrowsOnAFormatOnOneLineCases(): iterable
    {
        yield 'plain' => [
            'blockScalar' => new StringFormat(),
        ];

        yield 'single-quoted' => [
            'blockScalar' => new StringFormat()->asSingleQuoted(),
        ];

        yield 'double-quoted' => [
            'blockScalar' => new StringFormat()->asDoubleQuoted(),
        ];
    }
}
