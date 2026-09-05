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
    public function testValidCombination(string $whitespaceBefore, string $whitespaceAfter): void
    {
        $format = new FlowSequenceItemFormat(
            whitespaceBefore: $whitespaceBefore,
            whitespaceAfter: $whitespaceAfter,
        );

        $this->assertSame(
            $whitespaceBefore,
            $format->whitespaceBefore,
            'The format should keep the whitespace in front of the entry it was constructed with.',
        );
        $this->assertSame(
            $whitespaceAfter,
            $format->whitespaceAfter,
            'The format should keep the whitespace behind the entry it was constructed with.',
        );
    }

    /**
     * @return iterable<string, array{whitespaceBefore: string, whitespaceAfter: string}>
     */
    public static function provideValidCombinationCases(): iterable
    {
        yield 'the first entry of `[1,2]`' => ['whitespaceBefore' => '', 'whitespaceAfter' => ''];

        yield 'the second entry of `[1, 2]`' => ['whitespaceBefore' => ' ', 'whitespaceAfter' => ''];

        yield 'an entry of `[ 1 , 2 ]`' => ['whitespaceBefore' => ' ', 'whitespaceAfter' => ' '];

        yield 'an entry of a collection spanning lines' => [
            'whitespaceBefore' => "\n  ",
            'whitespaceAfter' => '',
        ];
    }

    #[DataProvider('provideInvalidCombinationCases')]
    public function testInvalidCombination(
        string $whitespaceBefore,
        string $whitespaceAfter,
        string $expectedMessage,
    ): void {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($expectedMessage);

        new FlowSequenceItemFormat(
            whitespaceBefore: $whitespaceBefore,
            whitespaceAfter: $whitespaceAfter,
        );
    }

    /**
     * @return iterable<string, array{
     *     whitespaceBefore: string,
     *     whitespaceAfter: string,
     *     expectedMessage: string,
     * }>
     */
    public static function provideInvalidCombinationCases(): iterable
    {
        yield 'the entry itself in front of it' => [
            'whitespaceBefore' => ' 1',
            'whitespaceAfter' => '',
            'expectedMessage' => 'FlowSequenceItemFormat $whitespaceBefore must be whitespace only.',
        ];

        yield 'a separator behind it' => [
            'whitespaceBefore' => '',
            'whitespaceAfter' => ',',
            'expectedMessage' => 'FlowSequenceItemFormat $whitespaceAfter must be whitespace only.',
        ];
    }

    public function testWithWhitespaceBefore(): void
    {
        $format = new FlowSequenceItemFormat('', ' ');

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
        $format = new FlowSequenceItemFormat('', '');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('FlowSequenceItemFormat $whitespaceBefore must be whitespace only.');

        $format->withWhitespaceBefore('1');
    }

    public function testWithWhitespaceAfter(): void
    {
        $format = new FlowSequenceItemFormat(' ', '');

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
        $format = new FlowSequenceItemFormat('', '');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('FlowSequenceItemFormat $whitespaceAfter must be whitespace only.');

        $format->withWhitespaceAfter('1');
    }

    public function testARejectedChangeLeavesTheOriginalFormatUntouched(): void
    {
        $format = new FlowSequenceItemFormat(' ', "\n");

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
