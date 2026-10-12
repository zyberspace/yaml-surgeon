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
    public function testValidValue(int $indentation, string $blankLinesBehindLastEntry): void
    {
        $format = new BlockCollectionFormat()
            ->withIndentation($indentation)
            ->withBlankLinesBehindLastEntry($blankLinesBehindLastEntry)
        ;

        $this->assertSame($indentation, $format->indentation, 'The format should keep the indentation it was given.');
        $this->assertSame(
            $blankLinesBehindLastEntry,
            $format->blankLinesBehindLastEntry,
            'The format should keep the blank lines it was given.',
        );
    }

    /**
     * @return iterable<string, array{indentation: int, blankLinesBehindLastEntry: string}>
     */
    public static function provideValidValueCases(): iterable
    {
        yield 'a sequence in the column of its key' => ['indentation' => 0, 'blankLinesBehindLastEntry' => ''];

        yield 'nothing behind the last entry' => ['indentation' => 2, 'blankLinesBehindLastEntry' => ''];

        yield 'one blank line' => ['indentation' => 2, 'blankLinesBehindLastEntry' => "\n"];

        yield 'blank lines with spaces and carriage returns' => [
            'indentation' => 4,
            'blankLinesBehindLastEntry' => "\r\n  \r\n",
        ];
    }

    public function testDefaultValues(): void
    {
        $format = new BlockCollectionFormat();

        $this->assertSame(2, $format->indentation, 'A new collection should be indented by two columns.');
        $this->assertSame('', $format->blankLinesBehindLastEntry, 'A new collection should have no blank lines.');
    }

    #[DataProvider('provideInvalidValueCases')]
    public function testInvalidValue(int $indentation, string $blankLinesBehindLastEntry, string $expectedMessage): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($expectedMessage);

        new BlockCollectionFormat()
            ->withIndentation($indentation)
            ->withBlankLinesBehindLastEntry($blankLinesBehindLastEntry)
        ;
    }

    /**
     * @return iterable<string, array{indentation: int, blankLinesBehindLastEntry: string, expectedMessage: string}>
     */
    public static function provideInvalidValueCases(): iterable
    {
        yield 'a negative indentation' => [
            'indentation' => -1,
            'blankLinesBehindLastEntry' => '',
            'expectedMessage' => 'BlockCollectionFormat $indentation must not be negative.',
        ];

        yield 'a comment in the blank lines' => [
            'indentation' => 2,
            'blankLinesBehindLastEntry' => "# c\n",
            'expectedMessage' => 'BlockCollectionFormat $blankLinesBehindLastEntry must be whitespace only.',
        ];

        yield 'spaces behind the last blank line' => [
            'indentation' => 2,
            'blankLinesBehindLastEntry' => "\n  ",
            'expectedMessage' => 'BlockCollectionFormat $blankLinesBehindLastEntry must end in a line break when it is '
                .'not empty.',
        ];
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
        $this->expectExceptionMessage('BlockCollectionFormat $indentation must not be negative.');

        $format->withIndentation(-1);
    }

    public function testWithBlankLinesBehindLastEntry(): void
    {
        $format = new BlockCollectionFormat();

        $newFormat = $format->withBlankLinesBehindLastEntry("\n\n");

        $this->assertNotSame($format, $newFormat, 'withBlankLinesBehindLastEntry() should return a new format.');
        $this->assertSame(
            "\n\n",
            $newFormat->blankLinesBehindLastEntry,
            'The new format should carry the blank lines it was given.',
        );
        $this->assertSame('', $format->blankLinesBehindLastEntry, 'The original format should not change.');
    }

    public function testWithBlankLinesBehindLastEntryGuardsAgainstSpacesAtTheEnd(): void
    {
        $format = new BlockCollectionFormat()->withBlankLinesBehindLastEntry("\n");

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'BlockCollectionFormat $blankLinesBehindLastEntry must end in a line break when it is not empty.',
        );

        $format->withBlankLinesBehindLastEntry(' ');
    }
}
