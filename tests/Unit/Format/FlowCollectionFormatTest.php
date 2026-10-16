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
    /**
     * @param 'asBraced'|'asBraceless' $method
     */
    #[DataProvider('provideValidCombinationCases')]
    public function testValidCombination(
        string $method,
        bool $hasTrailingComma,
        string $paddingBeforeClosingComment,
        string $paddingBeforeCloser,
    ): void {
        $format = new FlowCollectionFormat()
            ->{$method}()
            ->withHasTrailingComma($hasTrailingComma)
            ->withPaddingBeforeClosingComment($paddingBeforeClosingComment)
            ->withPaddingBeforeCloser($paddingBeforeCloser)
        ;

        $this->assertSame(
            $hasTrailingComma,
            $format->hasTrailingComma,
            'The format should keep the trailing comma it was given.',
        );
        $this->assertSame(
            $paddingBeforeClosingComment,
            $format->paddingBeforeClosingComment,
            'The format should keep the padding in front of the closing comment it was given.',
        );
        $this->assertSame(
            $paddingBeforeCloser,
            $format->paddingBeforeCloser,
            'The format should keep the padding in front of the closer it was given.',
        );
    }

    /**
     * @return iterable<string, array{
     *     method: 'asBraced'|'asBraceless',
     *     hasTrailingComma: bool,
     *     paddingBeforeClosingComment: string,
     *     paddingBeforeCloser: string,
     * }>
     */
    public static function provideValidCombinationCases(): iterable
    {
        yield 'the plainest spelling there is' => [
            'method' => 'asBraced',
            'hasTrailingComma' => false,
            'paddingBeforeClosingComment' => '',
            'paddingBeforeCloser' => '',
        ];

        yield 'a trailing comma with a space behind it' => [
            'method' => 'asBraced',
            'hasTrailingComma' => true,
            'paddingBeforeClosingComment' => '',
            'paddingBeforeCloser' => ' ',
        ];

        yield 'the whole inside of an empty collection' => [
            'method' => 'asBraced',
            'hasTrailingComma' => false,
            'paddingBeforeClosingComment' => '',
            'paddingBeforeCloser' => '   ',
        ];

        yield 'a closing comment on a line of its own' => [
            'method' => 'asBraced',
            'hasTrailingComma' => true,
            'paddingBeforeClosingComment' => "\n",
            'paddingBeforeCloser' => '  ',
        ];

        yield 'a closing comment behind a carriage return' => [
            'method' => 'asBraced',
            'hasTrailingComma' => false,
            'paddingBeforeClosingComment' => "\r",
            'paddingBeforeCloser' => '',
        ];

        yield 'a collection spanning lines' => [
            'method' => 'asBraced',
            'hasTrailingComma' => true,
            'paddingBeforeClosingComment' => '',
            'paddingBeforeCloser' => "\n",
        ];

        yield 'a single pair whose brackets belong to the sequence around it' => [
            'method' => 'asBraceless',
            'hasTrailingComma' => false,
            'paddingBeforeClosingComment' => '',
            'paddingBeforeCloser' => '',
        ];
    }

    /**
     * @param 'asBraced'|'asBraceless' $method
     */
    #[DataProvider('provideInvalidCombinationCases')]
    public function testInvalidCombination(
        string $method,
        bool $hasTrailingComma,
        string $paddingBeforeClosingComment,
        string $paddingBeforeCloser,
        string $expectedMessage,
    ): void {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($expectedMessage);

        new FlowCollectionFormat()
            ->{$method}()
            ->withHasTrailingComma($hasTrailingComma)
            ->withPaddingBeforeClosingComment($paddingBeforeClosingComment)
            ->withPaddingBeforeCloser($paddingBeforeCloser)
        ;
    }

    /**
     * @return iterable<string, array{
     *     method: 'asBraced'|'asBraceless',
     *     hasTrailingComma: bool,
     *     paddingBeforeClosingComment: string,
     *     paddingBeforeCloser: string,
     *     expectedMessage: string,
     * }>
     */
    public static function provideInvalidCombinationCases(): iterable
    {
        yield 'a comma behind a collection without braces' => [
            'method' => 'asBraceless',
            'hasTrailingComma' => true,
            'paddingBeforeClosingComment' => '',
            'paddingBeforeCloser' => '',
            'expectedMessage' => 'FlowCollectionFormat $hasTrailingComma must be false when the collection has no '
                .'braces.',
        ];

        yield 'a closing comment in a collection without braces' => [
            'method' => 'asBraceless',
            'hasTrailingComma' => false,
            'paddingBeforeClosingComment' => "\n",
            'paddingBeforeCloser' => '',
            'expectedMessage' => 'FlowCollectionFormat $paddingBeforeClosingComment must be empty when the collection '
                .'has no braces.',
        ];

        yield 'padding in a collection without braces' => [
            'method' => 'asBraceless',
            'hasTrailingComma' => false,
            'paddingBeforeClosingComment' => '',
            'paddingBeforeCloser' => ' ',
            'expectedMessage' => 'FlowCollectionFormat $paddingBeforeCloser must be empty when the collection has no '
                .'braces.',
        ];

        yield 'the comment itself in the padding in front of it' => [
            'method' => 'asBraced',
            'hasTrailingComma' => false,
            'paddingBeforeClosingComment' => "# c\n",
            'paddingBeforeCloser' => '',
            'expectedMessage' => 'FlowCollectionFormat $paddingBeforeClosingComment must be whitespace only.',
        ];

        yield 'an entry in the padding in front of the closer' => [
            'method' => 'asBraced',
            'hasTrailingComma' => false,
            'paddingBeforeClosingComment' => '',
            'paddingBeforeCloser' => ' 1 ',
            'expectedMessage' => 'FlowCollectionFormat $paddingBeforeCloser must be whitespace only.',
        ];

        yield 'padding in front of a closing comment that stays on the line' => [
            'method' => 'asBraced',
            'hasTrailingComma' => false,
            'paddingBeforeClosingComment' => ' ',
            'paddingBeforeCloser' => '',
            'expectedMessage' => 'FlowCollectionFormat $paddingBeforeClosingComment must end in a line break when it '
                .'is not empty.',
        ];
    }

    #[DataProvider('provideIndentationCases')]
    public function testIndentation(int $indentation): void
    {
        $format = new FlowCollectionFormat()->withIndentation($indentation);

        $this->assertSame($indentation, $format->indentation, 'The format should keep the indentation it was given.');
    }

    /**
     * @return iterable<string, array{indentation: int}>
     */
    public static function provideIndentationCases(): iterable
    {
        yield 'entries in the column of the key' => ['indentation' => 0];

        yield 'entries four columns to the right of the key' => ['indentation' => 4];
    }

    public function testDefaultValues(): void
    {
        $format = new FlowCollectionFormat();

        $this->assertSame(2, $format->indentation, 'A new collection should be indented by two columns.');
        $this->assertTrue($format->hasBraces, 'A new collection should write its own brackets.');
        $this->assertFalse($format->hasTrailingComma, 'A new collection should have no comma behind its last entry.');
        $this->assertSame(
            '',
            $format->paddingBeforeClosingComment,
            'A new collection should have no padding in front of a closing comment.',
        );
        $this->assertSame(
            '',
            $format->paddingBeforeCloser,
            'A new collection should have no padding in front of its closer.',
        );
    }

    /**
     * @param 'asBraced'|'asBraceless' $method
     */
    #[DataProvider('provideNegativeIndentationCases')]
    public function testNegativeIndentation(string $method): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('FlowCollectionFormat $indentation must not be negative.');

        new FlowCollectionFormat()->{$method}()->withIndentation(-1);
    }

    /**
     * @return iterable<string, array{method: 'asBraced'|'asBraceless'}>
     */
    public static function provideNegativeIndentationCases(): iterable
    {
        yield 'with braces' => ['method' => 'asBraced'];

        yield 'without braces' => ['method' => 'asBraceless'];
    }

    public function testAsBracelessDropsWhatOnlyBracesCanHold(): void
    {
        $format = new FlowCollectionFormat()
            ->withIndentation(4)
            ->withHasTrailingComma(true)
            ->withPaddingBeforeClosingComment("\n")
            ->withPaddingBeforeCloser('  ')
        ;

        $newFormat = $format->asBraceless();

        $this->assertNotSame($format, $newFormat, 'asBraceless() should return a new format.');
        $this->assertFalse($newFormat->hasBraces, 'The new format should have no braces.');
        $this->assertFalse($newFormat->hasTrailingComma, 'A collection without braces carries no trailing comma.');
        $this->assertSame(
            '',
            $newFormat->paddingBeforeClosingComment,
            'A collection without braces carries no closing comment.',
        );
        $this->assertSame('', $newFormat->paddingBeforeCloser, 'A collection without braces carries no padding.');
        $this->assertSame(4, $newFormat->indentation, 'asBraceless() should keep the indentation.');
        $this->assertTrue($format->hasBraces, 'asBraceless() should leave the original format untouched.');
    }

    public function testAsBracedKeepsTheOtherProperties(): void
    {
        $format = new FlowCollectionFormat()->withIndentation(4)->asBraceless();

        $newFormat = $format->asBraced();

        $this->assertNotSame($format, $newFormat, 'asBraced() should return a new format.');
        $this->assertTrue($newFormat->hasBraces, 'The new format should have braces.');
        $this->assertFalse($newFormat->hasTrailingComma, 'asBraced() should keep the trailing comma.');
        $this->assertSame(
            '',
            $newFormat->paddingBeforeClosingComment,
            'asBraced() should keep the padding in front of the closing comment.',
        );
        $this->assertSame(
            '',
            $newFormat->paddingBeforeCloser,
            'asBraced() should keep the padding in front of the closer.',
        );
        $this->assertSame(4, $newFormat->indentation, 'asBraced() should keep the indentation.');
    }

    public function testWithHasTrailingComma(): void
    {
        $format = new FlowCollectionFormat();

        $newFormat = $format->withHasTrailingComma(true);

        $this->assertNotSame($format, $newFormat, 'withHasTrailingComma() should return a new format.');
        $this->assertTrue($newFormat->hasTrailingComma, 'The new format should carry the comma it was given.');
        $this->assertTrue($newFormat->hasBraces, 'withHasTrailingComma() should keep the braces.');
        $this->assertFalse($format->hasTrailingComma, 'The original format should not change.');
    }

    public function testWithHasTrailingCommaGuardsAgainstACollectionWithoutBraces(): void
    {
        $format = new FlowCollectionFormat()->asBraceless();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'FlowCollectionFormat $hasTrailingComma must be false when the collection has no braces.',
        );

        $format->withHasTrailingComma(true);
    }

    public function testWithPaddingBeforeClosingComment(): void
    {
        $format = new FlowCollectionFormat()->withPaddingBeforeCloser('  ');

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
        $format = new FlowCollectionFormat();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'FlowCollectionFormat $paddingBeforeClosingComment must end in a line break when it is not empty.',
        );

        $format->withPaddingBeforeClosingComment('  ');
    }

    public function testWithPaddingBeforeCloser(): void
    {
        $format = new FlowCollectionFormat()->withHasTrailingComma(true);

        $newFormat = $format->withPaddingBeforeCloser(' ');

        $this->assertNotSame($format, $newFormat, 'withPaddingBeforeCloser() should return a new format.');
        $this->assertSame(
            ' ',
            $newFormat->paddingBeforeCloser,
            'The new format should carry the padding it was given.',
        );
        $this->assertTrue($newFormat->hasTrailingComma, 'withPaddingBeforeCloser() should keep the trailing comma.');
        $this->assertSame('', $format->paddingBeforeCloser, 'The original format should not change.');
    }

    public function testWithPaddingBeforeCloserGuardsAgainstPaddingThatIsNoWhitespace(): void
    {
        $format = new FlowCollectionFormat();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('FlowCollectionFormat $paddingBeforeCloser must be whitespace only.');

        $format->withPaddingBeforeCloser('1');
    }

    public function testWithIndentation(): void
    {
        $format = new FlowCollectionFormat()->withHasTrailingComma(true)->withPaddingBeforeCloser(' ');

        $newFormat = $format->withIndentation(4);

        $this->assertNotSame($format, $newFormat, 'withIndentation() should return a new format.');
        $this->assertSame(4, $newFormat->indentation, 'The new format should carry the indentation it was given.');
        $this->assertSame(' ', $newFormat->paddingBeforeCloser, 'withIndentation() should keep the padding.');
        $this->assertSame(2, $format->indentation, 'The original format should not change.');
    }

    public function testWithIndentationGuardsAgainstANegativeValue(): void
    {
        $format = new FlowCollectionFormat();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('FlowCollectionFormat $indentation must not be negative.');

        $format->withIndentation(-1);
    }

    public function testARejectedChangeLeavesTheOriginalFormatUntouched(): void
    {
        $format = new FlowCollectionFormat()
            ->withHasTrailingComma(true)
            ->withPaddingBeforeClosingComment("\n")
            ->withPaddingBeforeCloser('  ')
        ;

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
