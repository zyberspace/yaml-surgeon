<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\Format;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Format\FlowCollectionFormat;

/**
 * @internal
 */
#[CoversClass(FlowCollectionFormat::class)]
final class FlowCollectionFormatTest extends TestCase
{
    #[DataProvider('provideValidCombinationCases')]
    public function testValidCombination(
        bool $hasBraces,
        bool $hasTrailingComma,
        string $paddingBeforeClosingComment,
        string $paddingBeforeCloser,
    ): void {
        $format = new FlowCollectionFormat(
            hasBraces: $hasBraces,
            hasTrailingComma: $hasTrailingComma,
            paddingBeforeClosingComment: $paddingBeforeClosingComment,
            paddingBeforeCloser: $paddingBeforeCloser,
        );

        $this->assertSame($hasBraces, $format->hasBraces, 'The format should keep the braces it was constructed with.');
        $this->assertSame(
            $hasTrailingComma,
            $format->hasTrailingComma,
            'The format should keep the trailing comma it was constructed with.',
        );
        $this->assertSame(
            $paddingBeforeClosingComment,
            $format->paddingBeforeClosingComment,
            'The format should keep the padding in front of the closing comment it was constructed with.',
        );
        $this->assertSame(
            $paddingBeforeCloser,
            $format->paddingBeforeCloser,
            'The format should keep the padding in front of the closer it was constructed with.',
        );
    }

    /**
     * @return iterable<string, array{
     *     hasBraces: bool,
     *     hasTrailingComma: bool,
     *     paddingBeforeClosingComment: string,
     *     paddingBeforeCloser: string,
     * }>
     */
    public static function provideValidCombinationCases(): iterable
    {
        yield 'the plainest spelling there is' => [
            'hasBraces' => true,
            'hasTrailingComma' => false,
            'paddingBeforeClosingComment' => '',
            'paddingBeforeCloser' => '',
        ];

        yield 'a trailing comma with a space behind it' => [
            'hasBraces' => true,
            'hasTrailingComma' => true,
            'paddingBeforeClosingComment' => '',
            'paddingBeforeCloser' => ' ',
        ];

        yield 'the whole inside of an empty collection' => [
            'hasBraces' => true,
            'hasTrailingComma' => false,
            'paddingBeforeClosingComment' => '',
            'paddingBeforeCloser' => '   ',
        ];

        yield 'a closing comment on a line of its own' => [
            'hasBraces' => true,
            'hasTrailingComma' => true,
            'paddingBeforeClosingComment' => "\n",
            'paddingBeforeCloser' => '  ',
        ];

        yield 'a closing comment behind a carriage return' => [
            'hasBraces' => true,
            'hasTrailingComma' => false,
            'paddingBeforeClosingComment' => "\r",
            'paddingBeforeCloser' => '',
        ];

        yield 'a collection spanning lines' => [
            'hasBraces' => true,
            'hasTrailingComma' => true,
            'paddingBeforeClosingComment' => '',
            'paddingBeforeCloser' => "\n",
        ];

        yield 'a single pair whose brackets belong to the sequence around it' => [
            'hasBraces' => false,
            'hasTrailingComma' => false,
            'paddingBeforeClosingComment' => '',
            'paddingBeforeCloser' => '',
        ];
    }

    #[DataProvider('provideInvalidCombinationCases')]
    public function testInvalidCombination(
        bool $hasBraces,
        bool $hasTrailingComma,
        string $paddingBeforeClosingComment,
        string $paddingBeforeCloser,
        string $expectedMessage,
    ): void {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($expectedMessage);

        new FlowCollectionFormat(
            hasBraces: $hasBraces,
            hasTrailingComma: $hasTrailingComma,
            paddingBeforeClosingComment: $paddingBeforeClosingComment,
            paddingBeforeCloser: $paddingBeforeCloser,
        );
    }

    /**
     * @return iterable<string, array{
     *     hasBraces: bool,
     *     hasTrailingComma: bool,
     *     paddingBeforeClosingComment: string,
     *     paddingBeforeCloser: string,
     *     expectedMessage: string,
     * }>
     */
    public static function provideInvalidCombinationCases(): iterable
    {
        yield 'a comma behind a collection without braces' => [
            'hasBraces' => false,
            'hasTrailingComma' => true,
            'paddingBeforeClosingComment' => '',
            'paddingBeforeCloser' => '',
            'expectedMessage' => 'FlowCollectionFormat $hasTrailingComma must be false when the collection has no '
                .'braces.',
        ];

        yield 'a closing comment in a collection without braces' => [
            'hasBraces' => false,
            'hasTrailingComma' => false,
            'paddingBeforeClosingComment' => "\n",
            'paddingBeforeCloser' => '',
            'expectedMessage' => 'FlowCollectionFormat $paddingBeforeClosingComment must be empty when the collection '
                .'has no braces.',
        ];

        yield 'padding in a collection without braces' => [
            'hasBraces' => false,
            'hasTrailingComma' => false,
            'paddingBeforeClosingComment' => '',
            'paddingBeforeCloser' => ' ',
            'expectedMessage' => 'FlowCollectionFormat $paddingBeforeCloser must be empty when the collection has no '
                .'braces.',
        ];

        yield 'the comment itself in the padding in front of it' => [
            'hasBraces' => true,
            'hasTrailingComma' => false,
            'paddingBeforeClosingComment' => "# c\n",
            'paddingBeforeCloser' => '',
            'expectedMessage' => 'FlowCollectionFormat $paddingBeforeClosingComment must be whitespace only.',
        ];

        yield 'an entry in the padding in front of the closer' => [
            'hasBraces' => true,
            'hasTrailingComma' => false,
            'paddingBeforeClosingComment' => '',
            'paddingBeforeCloser' => ' 1 ',
            'expectedMessage' => 'FlowCollectionFormat $paddingBeforeCloser must be whitespace only.',
        ];

        yield 'padding in front of a closing comment that stays on the line' => [
            'hasBraces' => true,
            'hasTrailingComma' => false,
            'paddingBeforeClosingComment' => ' ',
            'paddingBeforeCloser' => '',
            'expectedMessage' => 'FlowCollectionFormat $paddingBeforeClosingComment must end in a line break when it '
                .'is not empty.',
        ];
    }

    public function testWithHasBracesNormalizesTheOtherProperties(): void
    {
        $format = new FlowCollectionFormat(true, true, "\n", '  ');

        $newFormat = $format->withHasBraces(false);

        $this->assertNotSame($format, $newFormat, 'withHasBraces() should return a new format.');
        $this->assertFalse($newFormat->hasBraces, 'The new format should carry the braces it was given.');
        $this->assertFalse($newFormat->hasTrailingComma, 'A collection without braces carries no trailing comma.');
        $this->assertSame(
            '',
            $newFormat->paddingBeforeClosingComment,
            'A collection without braces carries no closing comment.',
        );
        $this->assertSame('', $newFormat->paddingBeforeCloser, 'A collection without braces carries no padding.');
        $this->assertTrue($format->hasBraces, 'withHasBraces() should leave the original format untouched.');
    }

    public function testWithHasBracesKeepsTheOtherPropertiesWhenBracesAreAddedBack(): void
    {
        $format = new FlowCollectionFormat(false, false, '', '');

        $newFormat = $format->withHasBraces(true);

        $this->assertTrue($newFormat->hasBraces, 'The new format should carry the braces it was given.');
        $this->assertFalse($newFormat->hasTrailingComma, 'withHasBraces() should keep the trailing comma.');
        $this->assertSame(
            '',
            $newFormat->paddingBeforeClosingComment,
            'withHasBraces() should keep the padding in front of the closing comment.',
        );
        $this->assertSame(
            '',
            $newFormat->paddingBeforeCloser,
            'withHasBraces() should keep the padding in front of the closer.',
        );
    }

    public function testWithHasTrailingComma(): void
    {
        $format = new FlowCollectionFormat(true, false, '', '');

        $newFormat = $format->withHasTrailingComma(true);

        $this->assertNotSame($format, $newFormat, 'withHasTrailingComma() should return a new format.');
        $this->assertTrue($newFormat->hasTrailingComma, 'The new format should carry the comma it was given.');
        $this->assertTrue($newFormat->hasBraces, 'withHasTrailingComma() should keep the braces.');
        $this->assertFalse($format->hasTrailingComma, 'The original format should not change.');
    }

    public function testWithHasTrailingCommaGuardsAgainstACollectionWithoutBraces(): void
    {
        $format = new FlowCollectionFormat(false, false, '', '');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'FlowCollectionFormat $hasTrailingComma must be false when the collection has no braces.',
        );

        $format->withHasTrailingComma(true);
    }

    public function testWithPaddingBeforeClosingComment(): void
    {
        $format = new FlowCollectionFormat(true, false, '', '  ');

        $newFormat = $format->withPaddingBeforeClosingComment("\n");

        $this->assertNotSame($format, $newFormat, 'withPaddingBeforeClosingComment() should return a new format.');
        $this->assertSame(
            "\n",
            $newFormat->paddingBeforeClosingComment,
            'The new format should carry the padding it was given.',
        );
        $this->assertSame(
            '  ',
            $newFormat->paddingBeforeCloser,
            'withPaddingBeforeClosingComment() should keep the padding in front of the closer.',
        );
        $this->assertSame('', $format->paddingBeforeClosingComment, 'The original format should not change.');
    }

    public function testWithPaddingBeforeClosingCommentGuardsAgainstPaddingThatEndsNoLine(): void
    {
        $format = new FlowCollectionFormat(true, false, '', '');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'FlowCollectionFormat $paddingBeforeClosingComment must end in a line break when it is not empty.',
        );

        $format->withPaddingBeforeClosingComment('  ');
    }

    public function testWithPaddingBeforeCloser(): void
    {
        $format = new FlowCollectionFormat(true, true, '', '');

        $newFormat = $format->withPaddingBeforeCloser(' ');

        $this->assertNotSame($format, $newFormat, 'withPaddingBeforeCloser() should return a new format.');
        $this->assertSame(' ', $newFormat->paddingBeforeCloser, 'The new format should carry the padding it was given.');
        $this->assertTrue($newFormat->hasTrailingComma, 'withPaddingBeforeCloser() should keep the trailing comma.');
        $this->assertSame('', $format->paddingBeforeCloser, 'The original format should not change.');
    }

    public function testWithPaddingBeforeCloserGuardsAgainstPaddingThatIsNoWhitespace(): void
    {
        $format = new FlowCollectionFormat(true, false, '', '');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('FlowCollectionFormat $paddingBeforeCloser must be whitespace only.');

        $format->withPaddingBeforeCloser('1');
    }

    public function testARejectedChangeLeavesTheOriginalFormatUntouched(): void
    {
        $format = new FlowCollectionFormat(true, true, "\n", '  ');

        try {
            $format->withPaddingBeforeCloser('junk');
        } catch (\InvalidArgumentException) {
            // The point of the test is what the original format looks like afterwards
        }

        $this->assertTrue($format->hasBraces, 'A rejected change should not touch the braces.');
        $this->assertTrue($format->hasTrailingComma, 'A rejected change should not touch the trailing comma.');
        $this->assertSame(
            "\n",
            $format->paddingBeforeClosingComment,
            'A rejected change should not touch the padding in front of the closing comment.',
        );
        $this->assertSame(
            '  ',
            $format->paddingBeforeCloser,
            'A rejected change should not touch the padding in front of the closer.',
        );
    }
}
