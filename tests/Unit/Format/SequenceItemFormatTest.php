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
    public function testValidCombination(string $blankLinesBefore, string $whitespaceAfterIndicator): void
    {
        $format = new SequenceItemFormat(
            blankLinesBefore: $blankLinesBefore,
            whitespaceAfterIndicator: $whitespaceAfterIndicator,
        );

        $this->assertSame(
            $blankLinesBefore,
            $format->blankLinesBefore,
            'The format should keep the blank lines it was constructed with.',
        );
        $this->assertSame(
            $whitespaceAfterIndicator,
            $format->whitespaceAfterIndicator,
            'The format should keep the whitespace behind the indicator it was constructed with.',
        );
    }

    /**
     * @return iterable<string, array{blankLinesBefore: string, whitespaceAfterIndicator: string}>
     */
    public static function provideValidCombinationCases(): iterable
    {
        yield 'the entry `- a`' => ['blankLinesBefore' => '', 'whitespaceAfterIndicator' => ' '];

        yield 'the entry `-   a`' => ['blankLinesBefore' => '', 'whitespaceAfterIndicator' => '   '];

        yield 'an entry behind blank lines' => ['blankLinesBefore' => "\n  \r\n", 'whitespaceAfterIndicator' => ' '];

        yield 'a value below the indicator' => ['blankLinesBefore' => '', 'whitespaceAfterIndicator' => "\n  "];

        yield 'an entry without a value' => ['blankLinesBefore' => '', 'whitespaceAfterIndicator' => ''];
    }

    #[DataProvider('provideInvalidCombinationCases')]
    public function testInvalidCombination(
        string $blankLinesBefore,
        string $whitespaceAfterIndicator,
        string $expectedMessage,
    ): void {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($expectedMessage);

        new SequenceItemFormat(
            blankLinesBefore: $blankLinesBefore,
            whitespaceAfterIndicator: $whitespaceAfterIndicator,
        );
    }

    /**
     * @return iterable<string, array{
     *     blankLinesBefore: string,
     *     whitespaceAfterIndicator: string,
     *     expectedMessage: string,
     * }>
     */
    public static function provideInvalidCombinationCases(): iterable
    {
        yield 'a comment in the blank lines' => [
            'blankLinesBefore' => "# c\n",
            'whitespaceAfterIndicator' => ' ',
            'expectedMessage' => 'SequenceItemFormat $blankLinesBefore must be whitespace only.',
        ];

        yield 'spaces behind the last blank line' => [
            'blankLinesBefore' => "\n  ",
            'whitespaceAfterIndicator' => ' ',
            'expectedMessage' => 'SequenceItemFormat $blankLinesBefore must end in a line break when it is not empty.',
        ];

        yield 'the value behind the indicator' => [
            'blankLinesBefore' => '',
            'whitespaceAfterIndicator' => ' a',
            'expectedMessage' => 'SequenceItemFormat $whitespaceAfterIndicator must be whitespace only.',
        ];
    }

    public function testWithBlankLinesBefore(): void
    {
        $format = new SequenceItemFormat('', '  ');

        $newFormat = $format->withBlankLinesBefore("\n");

        $this->assertNotSame($format, $newFormat, 'withBlankLinesBefore() should return a new format.');
        $this->assertSame(
            "\n",
            $newFormat->blankLinesBefore,
            'The new format should carry the blank lines it was given.',
        );
        $this->assertSame(
            '  ',
            $newFormat->whitespaceAfterIndicator,
            'withBlankLinesBefore() should keep the whitespace behind the indicator.',
        );
        $this->assertSame('', $format->blankLinesBefore, 'The original format should not change.');
    }

    public function testWithBlankLinesBeforeGuardsAgainstSpacesAtTheEnd(): void
    {
        $format = new SequenceItemFormat('', ' ');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'SequenceItemFormat $blankLinesBefore must end in a line break when it is not empty.',
        );

        $format->withBlankLinesBefore(' ');
    }

    public function testWithWhitespaceAfterIndicator(): void
    {
        $format = new SequenceItemFormat("\n", ' ');

        $newFormat = $format->withWhitespaceAfterIndicator("\n  ");

        $this->assertNotSame($format, $newFormat, 'withWhitespaceAfterIndicator() should return a new format.');
        $this->assertSame(
            "\n  ",
            $newFormat->whitespaceAfterIndicator,
            'The new format should carry the whitespace it was given.',
        );
        $this->assertSame(
            "\n",
            $newFormat->blankLinesBefore,
            'withWhitespaceAfterIndicator() should keep the blank lines.',
        );
        $this->assertSame(' ', $format->whitespaceAfterIndicator, 'The original format should not change.');
    }

    public function testWithWhitespaceAfterIndicatorGuardsAgainstContent(): void
    {
        $format = new SequenceItemFormat('', ' ');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('SequenceItemFormat $whitespaceAfterIndicator must be whitespace only.');

        $format->withWhitespaceAfterIndicator('a');
    }
}
