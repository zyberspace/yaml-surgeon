<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\Format;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Format\SequenceItemFormat;

/**
 * @internal
 */
#[CoversClass(SequenceItemFormat::class)]
final class SequenceItemFormatTest extends TestCase
{
    #[DataProvider('provideValidCombinationCases')]
    public function testValidCombination(int $blankLinesBefore, string $whitespaceAfterIndicator): void
    {
        $format = new SequenceItemFormat()
            ->withBlankLinesBefore($blankLinesBefore)
            ->withWhitespaceAfterIndicator($whitespaceAfterIndicator)
        ;

        $this->assertSame(
            $blankLinesBefore,
            $format->blankLinesBefore,
            'The format should keep the number of blank lines it was given.',
        );
        $this->assertSame(
            $whitespaceAfterIndicator,
            $format->whitespaceAfterIndicator,
            'The format should keep the whitespace behind the indicator it was given.',
        );
    }

    /**
     * @return iterable<string, array{blankLinesBefore: int, whitespaceAfterIndicator: string}>
     */
    public static function provideValidCombinationCases(): iterable
    {
        yield 'the entry `- a`' => ['blankLinesBefore' => 0, 'whitespaceAfterIndicator' => ' '];

        yield 'the entry `-   a`' => ['blankLinesBefore' => 0, 'whitespaceAfterIndicator' => '   '];

        yield 'an entry behind blank lines' => ['blankLinesBefore' => 2, 'whitespaceAfterIndicator' => ' '];

        yield 'a value below the indicator' => ['blankLinesBefore' => 0, 'whitespaceAfterIndicator' => "\n  "];

        yield 'an entry without a value' => ['blankLinesBefore' => 0, 'whitespaceAfterIndicator' => ''];
    }

    #[DataProvider('provideInvalidCombinationCases')]
    public function testInvalidCombination(
        int $blankLinesBefore,
        string $whitespaceAfterIndicator,
        string $expectedMessage,
    ): void {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($expectedMessage);

        new SequenceItemFormat()
            ->withBlankLinesBefore($blankLinesBefore)
            ->withWhitespaceAfterIndicator($whitespaceAfterIndicator)
        ;
    }

    /**
     * @return iterable<string, array{
     *     blankLinesBefore: int,
     *     whitespaceAfterIndicator: string,
     *     expectedMessage: string,
     * }>
     */
    public static function provideInvalidCombinationCases(): iterable
    {
        yield 'a negative number of blank lines' => [
            'blankLinesBefore' => -1,
            'whitespaceAfterIndicator' => ' ',
            'expectedMessage' => 'SequenceItemFormat $blankLinesBefore must not be negative.',
        ];

        yield 'the value behind the indicator' => [
            'blankLinesBefore' => 0,
            'whitespaceAfterIndicator' => ' a',
            'expectedMessage' => 'SequenceItemFormat $whitespaceAfterIndicator must be whitespace only.',
        ];
    }

    public function testWithBlankLinesBefore(): void
    {
        $format = new SequenceItemFormat()->withWhitespaceAfterIndicator('  ');

        $newFormat = $format->withBlankLinesBefore(1);

        $this->assertNotSame($format, $newFormat, 'withBlankLinesBefore() should return a new format.');
        $this->assertSame(
            1,
            $newFormat->blankLinesBefore,
            'The new format should carry the number of blank lines it was given.',
        );
        $this->assertSame(
            '  ',
            $newFormat->whitespaceAfterIndicator,
            'withBlankLinesBefore() should keep the whitespace behind the indicator.',
        );
        $this->assertSame(0, $format->blankLinesBefore, 'The original format should not change.');
    }

    public function testWithBlankLinesBeforeGuardsAgainstANegativeNumber(): void
    {
        $format = new SequenceItemFormat();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('SequenceItemFormat $blankLinesBefore must not be negative.');

        $format->withBlankLinesBefore(-1);
    }

    public function testWithWhitespaceAfterIndicator(): void
    {
        $format = new SequenceItemFormat()->withBlankLinesBefore(1);

        $newFormat = $format->withWhitespaceAfterIndicator("\n  ");

        $this->assertNotSame($format, $newFormat, 'withWhitespaceAfterIndicator() should return a new format.');
        $this->assertSame(
            "\n  ",
            $newFormat->whitespaceAfterIndicator,
            'The new format should carry the whitespace it was given.',
        );
        $this->assertSame(
            1,
            $newFormat->blankLinesBefore,
            'withWhitespaceAfterIndicator() should keep the blank lines.',
        );
        $this->assertSame(' ', $format->whitespaceAfterIndicator, 'The original format should not change.');
    }

    public function testWithWhitespaceAfterIndicatorGuardsAgainstContent(): void
    {
        $format = new SequenceItemFormat();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('SequenceItemFormat $whitespaceAfterIndicator must be whitespace only.');

        $format->withWhitespaceAfterIndicator('a');
    }

    public function testDefaultValues(): void
    {
        $format = new SequenceItemFormat();

        $this->assertSame(0, $format->blankLinesBefore, 'A new entry should follow the line above directly.');
        $this->assertSame(' ', $format->whitespaceAfterIndicator, 'A new entry should have one space behind the "-".');
        $this->assertFalse(
            $format->isValueCommentBehindIndicator,
            'The comment lines of a new value should stand in front of the "-".',
        );
        $this->assertFalse(
            $format->isValueCommentInFrontOfProperties,
            'The comment lines of a new value should not stand in front of its properties.',
        );
        $this->assertFalse(
            $format->isValueTrailingCommentBehindIndicator,
            'The trailing comment of a new value should stand behind its properties.',
        );
        $this->assertSame('', $format->whitespaceBeforeValue, 'A new value should have no whitespace below the "-".');
    }

    public function testTheValueCommentAndTheWhitespaceBeforeTheValueAreKept(): void
    {
        $format = new SequenceItemFormat()->withIsValueCommentBehindIndicator(true)->withWhitespaceBeforeValue("\n  ");

        $this->assertTrue(
            $format->isValueCommentBehindIndicator,
            'The format should keep the place of the comment lines it was given.',
        );
        $this->assertSame(
            "\n  ",
            $format->whitespaceBeforeValue,
            'The format should keep the whitespace in front of the value it was given.',
        );
    }

    public function testWithIsValueCommentBehindIndicator(): void
    {
        $format = new SequenceItemFormat();

        $newFormat = $format->withIsValueCommentBehindIndicator(true);

        $this->assertNotSame($format, $newFormat, 'withIsValueCommentBehindIndicator() should return a new format.');
        $this->assertTrue(
            $newFormat->isValueCommentBehindIndicator,
            'The new format should carry the place of the comment lines it was given.',
        );
        $this->assertFalse($format->isValueCommentBehindIndicator, 'The original format should not change.');
    }

    public function testWithIsValueCommentInFrontOfProperties(): void
    {
        $format = new SequenceItemFormat();

        $newFormat = $format->withIsValueCommentInFrontOfProperties(true);

        $this->assertNotSame(
            $format,
            $newFormat,
            'withIsValueCommentInFrontOfProperties() should return a new format.',
        );
        $this->assertTrue(
            $newFormat->isValueCommentInFrontOfProperties,
            'The new format should carry the place of the comment lines it was given.',
        );
        $this->assertFalse($format->isValueCommentInFrontOfProperties, 'The original format should not change.');
    }

    public function testWithIsValueTrailingCommentBehindIndicator(): void
    {
        $format = new SequenceItemFormat();

        $newFormat = $format->withIsValueTrailingCommentBehindIndicator(true);

        $this->assertNotSame(
            $format,
            $newFormat,
            'withIsValueTrailingCommentBehindIndicator() should return a new format.',
        );
        $this->assertTrue(
            $newFormat->isValueTrailingCommentBehindIndicator,
            'The new format should carry the place of the trailing comment it was given.',
        );
        $this->assertFalse($format->isValueTrailingCommentBehindIndicator, 'The original format should not change.');
    }

    public function testWithWhitespaceBeforeValue(): void
    {
        $format = new SequenceItemFormat();

        $newFormat = $format->withWhitespaceBeforeValue('  ');

        $this->assertNotSame($format, $newFormat, 'withWhitespaceBeforeValue() should return a new format.');
        $this->assertSame(
            '  ',
            $newFormat->whitespaceBeforeValue,
            'The new format should carry the whitespace it was given.',
        );
        $this->assertSame('', $format->whitespaceBeforeValue, 'The original format should not change.');
    }

    public function testWithWhitespaceBeforeValueGuardsAgainstContent(): void
    {
        $format = new SequenceItemFormat();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('SequenceItemFormat $whitespaceBeforeValue must be whitespace only.');

        $format->withWhitespaceBeforeValue('1');
    }
}
