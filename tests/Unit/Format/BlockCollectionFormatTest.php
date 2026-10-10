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
    public function testValidValue(string $blankLinesBehindLastEntry): void
    {
        $format = new BlockCollectionFormat(blankLinesBehindLastEntry: $blankLinesBehindLastEntry);

        $this->assertSame(
            $blankLinesBehindLastEntry,
            $format->blankLinesBehindLastEntry,
            'The format should keep the blank lines it was constructed with.',
        );
    }

    /**
     * @return iterable<string, array{blankLinesBehindLastEntry: string}>
     */
    public static function provideValidValueCases(): iterable
    {
        yield 'nothing behind the last entry' => ['blankLinesBehindLastEntry' => ''];

        yield 'one blank line' => ['blankLinesBehindLastEntry' => "\n"];

        yield 'blank lines with spaces and carriage returns' => ['blankLinesBehindLastEntry' => "\r\n  \r\n"];
    }

    #[DataProvider('provideInvalidValueCases')]
    public function testInvalidValue(string $blankLinesBehindLastEntry, string $expectedMessage): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($expectedMessage);

        new BlockCollectionFormat(blankLinesBehindLastEntry: $blankLinesBehindLastEntry);
    }

    /**
     * @return iterable<string, array{blankLinesBehindLastEntry: string, expectedMessage: string}>
     */
    public static function provideInvalidValueCases(): iterable
    {
        yield 'a comment in the blank lines' => [
            'blankLinesBehindLastEntry' => "# c\n",
            'expectedMessage' => 'BlockCollectionFormat $blankLinesBehindLastEntry must be whitespace only.',
        ];

        yield 'spaces behind the last blank line' => [
            'blankLinesBehindLastEntry' => "\n  ",
            'expectedMessage' => 'BlockCollectionFormat $blankLinesBehindLastEntry must end in a line break when it is '
                .'not empty.',
        ];
    }

    public function testWithBlankLinesBehindLastEntry(): void
    {
        $format = new BlockCollectionFormat('');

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
        $format = new BlockCollectionFormat("\n");

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'BlockCollectionFormat $blankLinesBehindLastEntry must end in a line break when it is not empty.',
        );

        $format->withBlankLinesBehindLastEntry(' ');
    }
}
