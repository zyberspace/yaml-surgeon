<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\Format;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Format\FlowSequenceItemFormat;

/**
 * @internal
 */
#[CoversClass(FlowSequenceItemFormat::class)]
final class FlowSequenceItemFormatTest extends TestCase
{
    #[DataProvider('provideValidCombinationCases')]
    public function testValidCombination(
        string $whitespaceBeforeLineComment,
        string $whitespaceBefore,
        string $whitespaceAfter,
    ): void {
        $format = new FlowSequenceItemFormat()
            ->withWhitespaceBeforeLineComment($whitespaceBeforeLineComment)
            ->withWhitespaceBefore($whitespaceBefore)
            ->withWhitespaceAfter($whitespaceAfter)
        ;

        $this->assertSame(
            $whitespaceBeforeLineComment,
            $format->whitespaceBeforeLineComment,
            'The format should keep the whitespace in front of the comment lines it was given.',
        );
        $this->assertSame(
            $whitespaceBefore,
            $format->whitespaceBefore,
            'The format should keep the whitespace in front of the entry it was given.',
        );
        $this->assertSame(
            $whitespaceAfter,
            $format->whitespaceAfter,
            'The format should keep the whitespace behind the entry it was given.',
        );
    }

    /**
     * @return iterable<string, array{
     *     whitespaceBeforeLineComment: string,
     *     whitespaceBefore: string,
     *     whitespaceAfter: string,
     * }>
     */
    public static function provideValidCombinationCases(): iterable
    {
        yield 'the first entry of `[1,2]`' => [
            'whitespaceBeforeLineComment' => '',
            'whitespaceBefore' => '',
            'whitespaceAfter' => '',
        ];

        yield 'the second entry of `[1, 2]`' => [
            'whitespaceBeforeLineComment' => '',
            'whitespaceBefore' => ' ',
            'whitespaceAfter' => '',
        ];

        yield 'an entry of `[ 1 , 2 ]`' => [
            'whitespaceBeforeLineComment' => '',
            'whitespaceBefore' => ' ',
            'whitespaceAfter' => ' ',
        ];

        yield 'an entry of a collection spanning lines' => [
            'whitespaceBeforeLineComment' => '',
            'whitespaceBefore' => "\n  ",
            'whitespaceAfter' => '',
        ];

        yield 'an entry below comment lines on a line of their own' => [
            'whitespaceBeforeLineComment' => "\n",
            'whitespaceBefore' => '  ',
            'whitespaceAfter' => '',
        ];

        yield 'an entry below comment lines that follow a blank line' => [
            'whitespaceBeforeLineComment' => " \r\n\n",
            'whitespaceBefore' => "\n  ",
            'whitespaceAfter' => '',
        ];
    }

    #[DataProvider('provideInvalidCombinationCases')]
    public function testInvalidCombination(
        string $whitespaceBeforeLineComment,
        string $whitespaceBefore,
        string $whitespaceAfter,
        string $expectedMessage,
    ): void {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($expectedMessage);

        new FlowSequenceItemFormat()
            ->withWhitespaceBeforeLineComment($whitespaceBeforeLineComment)
            ->withWhitespaceBefore($whitespaceBefore)
            ->withWhitespaceAfter($whitespaceAfter)
        ;
    }

    /**
     * @return iterable<string, array{
     *     whitespaceBeforeLineComment: string,
     *     whitespaceBefore: string,
     *     whitespaceAfter: string,
     *     expectedMessage: string,
     * }>
     */
    public static function provideInvalidCombinationCases(): iterable
    {
        yield 'the comment itself in front of the comment lines' => [
            'whitespaceBeforeLineComment' => "# c\n",
            'whitespaceBefore' => '',
            'whitespaceAfter' => '',
            'expectedMessage' => 'FlowSequenceItemFormat $whitespaceBeforeLineComment must be whitespace only.',
        ];

        yield 'spaces in front of the comment lines' => [
            'whitespaceBeforeLineComment' => "\n  ",
            'whitespaceBefore' => '',
            'whitespaceAfter' => '',
            'expectedMessage' => 'FlowSequenceItemFormat $whitespaceBeforeLineComment must end in a line break when it '
                .'is not empty.',
        ];

        yield 'the entry itself in front of it' => [
            'whitespaceBeforeLineComment' => '',
            'whitespaceBefore' => ' 1',
            'whitespaceAfter' => '',
            'expectedMessage' => 'FlowSequenceItemFormat $whitespaceBefore must be whitespace only.',
        ];

        yield 'a separator behind it' => [
            'whitespaceBeforeLineComment' => '',
            'whitespaceBefore' => '',
            'whitespaceAfter' => ',',
            'expectedMessage' => 'FlowSequenceItemFormat $whitespaceAfter must be whitespace only.',
        ];
    }

    public function testDefaultValues(): void
    {
        $format = new FlowSequenceItemFormat();

        $this->assertSame(
            '',
            $format->whitespaceBeforeLineComment,
            'A new entry should have no whitespace in front of comment lines.',
        );
        $this->assertSame('', $format->whitespaceBefore, 'A new entry should have no whitespace in front of it.');
        $this->assertFalse(
            $format->isValueCommentBehindProperties,
            'The comment lines of a new value should stand in front of the entry.',
        );
        $this->assertSame('', $format->whitespaceBeforeValue, 'A new value should follow its properties directly.');
        $this->assertSame('', $format->whitespaceAfter, 'A new entry should have no whitespace behind it.');
    }

    public function testWithWhitespaceBeforeLineComment(): void
    {
        $format = new FlowSequenceItemFormat()->withWhitespaceBefore(' ')->withWhitespaceAfter(' ');

        $newFormat = $format->withWhitespaceBeforeLineComment("\n");

        $this->assertNotSame($format, $newFormat, 'withWhitespaceBeforeLineComment() should return a new format.');
        $this->assertSame(
            "\n",
            $newFormat->whitespaceBeforeLineComment,
            'The new format should carry the whitespace it was given.',
        );
        $this->assertSame(
            ' ',
            $newFormat->whitespaceBefore,
            'withWhitespaceBeforeLineComment() should keep the whitespace in front of the entry.',
        );
        $this->assertSame('', $format->whitespaceBeforeLineComment, 'The original format should not change.');
    }

    public function testWithWhitespaceBeforeLineCommentGuardsAgainstSpacesAtTheEnd(): void
    {
        $format = new FlowSequenceItemFormat();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'FlowSequenceItemFormat $whitespaceBeforeLineComment must end in a line break when it is not empty.',
        );

        $format->withWhitespaceBeforeLineComment(' ');
    }

    public function testWithWhitespaceBefore(): void
    {
        $format = new FlowSequenceItemFormat()->withWhitespaceAfter(' ');

        $newFormat = $format->withWhitespaceBefore("\n  ");

        $this->assertNotSame($format, $newFormat, 'withWhitespaceBefore() should return a new format.');
        $this->assertSame(
            "\n  ",
            $newFormat->whitespaceBefore,
            'The new format should carry the whitespace it was given.',
        );
        $this->assertSame(
            ' ',
            $newFormat->whitespaceAfter,
            'withWhitespaceBefore() should keep the whitespace behind the entry.',
        );
        $this->assertSame('', $format->whitespaceBefore, 'The original format should not change.');
    }

    public function testWithWhitespaceBeforeGuardsAgainstContent(): void
    {
        $format = new FlowSequenceItemFormat();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('FlowSequenceItemFormat $whitespaceBefore must be whitespace only.');

        $format->withWhitespaceBefore('1');
    }

    public function testWithIsValueCommentBehindProperties(): void
    {
        $format = new FlowSequenceItemFormat();

        $newFormat = $format->withIsValueCommentBehindProperties(true);

        $this->assertNotSame(
            $format,
            $newFormat,
            'withIsValueCommentBehindProperties() should return a new format.',
        );
        $this->assertTrue(
            $newFormat->isValueCommentBehindProperties,
            'The new format should carry the place of the comment lines it was given.',
        );
        $this->assertFalse($format->isValueCommentBehindProperties, 'The original format should not change.');
    }

    public function testWithWhitespaceBeforeValue(): void
    {
        $format = new FlowSequenceItemFormat();

        $newFormat = $format->withWhitespaceBeforeValue("\n  ");

        $this->assertNotSame($format, $newFormat, 'withWhitespaceBeforeValue() should return a new format.');
        $this->assertSame(
            "\n  ",
            $newFormat->whitespaceBeforeValue,
            'The new format should carry the whitespace it was given.',
        );
        $this->assertSame('', $format->whitespaceBeforeValue, 'The original format should not change.');
    }

    public function testWithWhitespaceBeforeValueGuardsAgainstContent(): void
    {
        $format = new FlowSequenceItemFormat();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('FlowSequenceItemFormat $whitespaceBeforeValue must be whitespace only.');

        $format->withWhitespaceBeforeValue('1');
    }

    public function testWithWhitespaceAfter(): void
    {
        $format = new FlowSequenceItemFormat()->withWhitespaceBefore(' ');

        $newFormat = $format->withWhitespaceAfter(' ');

        $this->assertNotSame($format, $newFormat, 'withWhitespaceAfter() should return a new format.');
        $this->assertSame(' ', $newFormat->whitespaceAfter, 'The new format should carry the whitespace it was given.');
        $this->assertSame(
            ' ',
            $newFormat->whitespaceBefore,
            'withWhitespaceAfter() should keep the whitespace in front of the entry.',
        );
        $this->assertSame('', $format->whitespaceAfter, 'The original format should not change.');
    }

    public function testWithWhitespaceAfterGuardsAgainstContent(): void
    {
        $format = new FlowSequenceItemFormat();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('FlowSequenceItemFormat $whitespaceAfter must be whitespace only.');

        $format->withWhitespaceAfter('1');
    }

    public function testARejectedChangeLeavesTheOriginalFormatUntouched(): void
    {
        $format = new FlowSequenceItemFormat()->withWhitespaceBefore(' ')->withWhitespaceAfter("\n");

        try {
            $format->withWhitespaceBefore('junk');
        } catch (\InvalidArgumentException) {
            // The point of the test is what the original format looks like afterwards
        }

        $this->assertSame(
            ' ',
            $format->whitespaceBefore,
            'A rejected change should not touch the whitespace in front of the entry.',
        );
        $this->assertSame(
            "\n",
            $format->whitespaceAfter,
            'A rejected change should not touch the whitespace behind the entry.',
        );
    }
}
