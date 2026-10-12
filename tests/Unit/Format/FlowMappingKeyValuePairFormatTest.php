<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\Format;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Enum\StringType;
use YamlSurgeon\Format\FlowMappingKeyValuePairFormat;

/**
 * @internal
 */
#[CoversClass(FlowMappingKeyValuePairFormat::class)]
final class FlowMappingKeyValuePairFormatTest extends TestCase
{
    #[DataProvider('provideValidCombinationCases')]
    public function testValidCombination(
        StringType $keyType,
        string $whitespaceBeforeLineComment,
        string $whitespaceBefore,
        string $whitespaceBeforeColon,
        string $whitespaceAfterColon,
        string $whitespaceAfter,
    ): void {
        $format = new FlowMappingKeyValuePairFormat()
            ->withKeyType($keyType)
            ->withWhitespaceBeforeLineComment($whitespaceBeforeLineComment)
            ->withWhitespaceBefore($whitespaceBefore)
            ->withWhitespaceBeforeColon($whitespaceBeforeColon)
            ->withWhitespaceAfterColon($whitespaceAfterColon)
            ->withWhitespaceAfter($whitespaceAfter)
        ;

        $this->assertSame($keyType, $format->keyType, 'The format should keep the key type it was given.');
        $this->assertSame(
            $whitespaceBeforeLineComment,
            $format->whitespaceBeforeLineComment,
            'The format should keep the whitespace in front of the comment lines it was given.',
        );
        $this->assertSame(
            $whitespaceBefore,
            $format->whitespaceBefore,
            'The format should keep the whitespace in front of the pair it was given.',
        );
        $this->assertSame(
            $whitespaceBeforeColon,
            $format->whitespaceBeforeColon,
            'The format should keep the whitespace in front of the colon it was given.',
        );
        $this->assertSame(
            $whitespaceAfterColon,
            $format->whitespaceAfterColon,
            'The format should keep the whitespace behind the colon it was given.',
        );
        $this->assertSame(
            $whitespaceAfter,
            $format->whitespaceAfter,
            'The format should keep the whitespace behind the pair it was given.',
        );
    }

    /**
     * @return iterable<string, array{
     *     keyType: StringType,
     *     whitespaceBeforeLineComment: string,
     *     whitespaceBefore: string,
     *     whitespaceBeforeColon: string,
     *     whitespaceAfterColon: string,
     *     whitespaceAfter: string,
     * }>
     */
    public static function provideValidCombinationCases(): iterable
    {
        yield 'the pair of `{a: 1}`' => [
            'keyType' => StringType::PLAIN,
            'whitespaceBeforeLineComment' => '',
            'whitespaceBefore' => '',
            'whitespaceBeforeColon' => '',
            'whitespaceAfterColon' => ' ',
            'whitespaceAfter' => '',
        ];

        yield 'the glued colon of `{"a":1}`' => [
            'keyType' => StringType::DOUBLE_QUOTED,
            'whitespaceBeforeLineComment' => '',
            'whitespaceBefore' => '',
            'whitespaceBeforeColon' => '',
            'whitespaceAfterColon' => '',
            'whitespaceAfter' => '',
        ];

        yield 'a single quoted key' => [
            'keyType' => StringType::SINGLE_QUOTED,
            'whitespaceBeforeLineComment' => '',
            'whitespaceBefore' => ' ',
            'whitespaceBeforeColon' => '',
            'whitespaceAfterColon' => ' ',
            'whitespaceAfter' => '',
        ];

        yield 'the space in front of the colon of `{b : c}`' => [
            'keyType' => StringType::PLAIN,
            'whitespaceBeforeLineComment' => '',
            'whitespaceBefore' => '',
            'whitespaceBeforeColon' => ' ',
            'whitespaceAfterColon' => ' ',
            'whitespaceAfter' => '',
        ];

        yield 'a pair of a mapping spanning lines' => [
            'keyType' => StringType::PLAIN,
            'whitespaceBeforeLineComment' => '',
            'whitespaceBefore' => "\n  ",
            'whitespaceBeforeColon' => '',
            'whitespaceAfterColon' => ' ',
            'whitespaceAfter' => '',
        ];

        yield 'a pair below comment lines on a line of their own' => [
            'keyType' => StringType::PLAIN,
            'whitespaceBeforeLineComment' => "\n",
            'whitespaceBefore' => '  ',
            'whitespaceBeforeColon' => '',
            'whitespaceAfterColon' => ' ',
            'whitespaceAfter' => '',
        ];

        yield 'a quoted key below comment lines that follow a blank line' => [
            'keyType' => StringType::DOUBLE_QUOTED,
            'whitespaceBeforeLineComment' => " \r\n\n",
            'whitespaceBefore' => "\n  ",
            'whitespaceBeforeColon' => '',
            'whitespaceAfterColon' => '',
            'whitespaceAfter' => '',
        ];

        yield 'a key without a value, as in `{b:}`' => [
            'keyType' => StringType::PLAIN,
            'whitespaceBeforeLineComment' => '',
            'whitespaceBefore' => '',
            'whitespaceBeforeColon' => '',
            'whitespaceAfterColon' => '',
            'whitespaceAfter' => '',
        ];
    }

    #[DataProvider('provideInvalidCombinationCases')]
    public function testInvalidCombination(
        StringType $keyType,
        string $whitespaceBeforeLineComment,
        string $whitespaceBefore,
        string $whitespaceBeforeColon,
        string $whitespaceAfterColon,
        string $whitespaceAfter,
        string $expectedMessage,
    ): void {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($expectedMessage);

        new FlowMappingKeyValuePairFormat()
            ->withKeyType($keyType)
            ->withWhitespaceBeforeLineComment($whitespaceBeforeLineComment)
            ->withWhitespaceBefore($whitespaceBefore)
            ->withWhitespaceBeforeColon($whitespaceBeforeColon)
            ->withWhitespaceAfterColon($whitespaceAfterColon)
            ->withWhitespaceAfter($whitespaceAfter)
        ;
    }

    /**
     * @return iterable<string, array{
     *     keyType: StringType,
     *     whitespaceBeforeLineComment: string,
     *     whitespaceBefore: string,
     *     whitespaceBeforeColon: string,
     *     whitespaceAfterColon: string,
     *     whitespaceAfter: string,
     *     expectedMessage: string,
     * }>
     */
    public static function provideInvalidCombinationCases(): iterable
    {
        yield 'a literal block scalar as a key' => [
            'keyType' => StringType::LITERAL,
            'whitespaceBeforeLineComment' => '',
            'whitespaceBefore' => '',
            'whitespaceBeforeColon' => '',
            'whitespaceAfterColon' => ' ',
            'whitespaceAfter' => '',
            'expectedMessage' => 'FlowMappingKeyValuePairFormat $keyType must not be LITERAL. A key is never a block '
                .'scalar.',
        ];

        yield 'a folded block scalar as a key' => [
            'keyType' => StringType::FOLDED,
            'whitespaceBeforeLineComment' => '',
            'whitespaceBefore' => '',
            'whitespaceBeforeColon' => '',
            'whitespaceAfterColon' => ' ',
            'whitespaceAfter' => '',
            'expectedMessage' => 'FlowMappingKeyValuePairFormat $keyType must not be FOLDED. A key is never a block '
                .'scalar.',
        ];

        yield 'the comment itself in front of the comment lines' => [
            'keyType' => StringType::PLAIN,
            'whitespaceBeforeLineComment' => "# c\n",
            'whitespaceBefore' => '',
            'whitespaceBeforeColon' => '',
            'whitespaceAfterColon' => ' ',
            'whitespaceAfter' => '',
            'expectedMessage' => 'FlowMappingKeyValuePairFormat $whitespaceBeforeLineComment must be whitespace only.',
        ];

        yield 'spaces in front of the comment lines of a plain key' => [
            'keyType' => StringType::PLAIN,
            'whitespaceBeforeLineComment' => "\n  ",
            'whitespaceBefore' => '',
            'whitespaceBeforeColon' => '',
            'whitespaceAfterColon' => ' ',
            'whitespaceAfter' => '',
            'expectedMessage' => 'FlowMappingKeyValuePairFormat $whitespaceBeforeLineComment must end in a line break '
                .'when it is not empty.',
        ];

        yield 'spaces in front of the comment lines of a single quoted key' => [
            'keyType' => StringType::SINGLE_QUOTED,
            'whitespaceBeforeLineComment' => "\n  ",
            'whitespaceBefore' => '',
            'whitespaceBeforeColon' => '',
            'whitespaceAfterColon' => ' ',
            'whitespaceAfter' => '',
            'expectedMessage' => 'FlowMappingKeyValuePairFormat $whitespaceBeforeLineComment must end in a line break '
                .'when it is not empty.',
        ];

        yield 'spaces in front of the comment lines of a double quoted key' => [
            'keyType' => StringType::DOUBLE_QUOTED,
            'whitespaceBeforeLineComment' => "\n  ",
            'whitespaceBefore' => '',
            'whitespaceBeforeColon' => '',
            'whitespaceAfterColon' => ' ',
            'whitespaceAfter' => '',
            'expectedMessage' => 'FlowMappingKeyValuePairFormat $whitespaceBeforeLineComment must end in a line break '
                .'when it is not empty.',
        ];

        yield 'the pair itself in front of it' => [
            'keyType' => StringType::PLAIN,
            'whitespaceBeforeLineComment' => '',
            'whitespaceBefore' => 'a',
            'whitespaceBeforeColon' => '',
            'whitespaceAfterColon' => ' ',
            'whitespaceAfter' => '',
            'expectedMessage' => 'FlowMappingKeyValuePairFormat $whitespaceBefore must be whitespace only.',
        ];

        yield 'the colon in the whitespace in front of it' => [
            'keyType' => StringType::SINGLE_QUOTED,
            'whitespaceBeforeLineComment' => '',
            'whitespaceBefore' => '',
            'whitespaceBeforeColon' => ':',
            'whitespaceAfterColon' => ' ',
            'whitespaceAfter' => '',
            'expectedMessage' => 'FlowMappingKeyValuePairFormat $whitespaceBeforeColon must be whitespace only.',
        ];

        yield 'the value in the whitespace behind the colon' => [
            'keyType' => StringType::DOUBLE_QUOTED,
            'whitespaceBeforeLineComment' => '',
            'whitespaceBefore' => '',
            'whitespaceBeforeColon' => '',
            'whitespaceAfterColon' => ' 1',
            'whitespaceAfter' => '',
            'expectedMessage' => 'FlowMappingKeyValuePairFormat $whitespaceAfterColon must be whitespace only.',
        ];

        yield 'a separator behind the pair' => [
            'keyType' => StringType::PLAIN,
            'whitespaceBeforeLineComment' => '',
            'whitespaceBefore' => '',
            'whitespaceBeforeColon' => '',
            'whitespaceAfterColon' => ' ',
            'whitespaceAfter' => ',',
            'expectedMessage' => 'FlowMappingKeyValuePairFormat $whitespaceAfter must be whitespace only.',
        ];
    }

    public function testDefaultValues(): void
    {
        $format = new FlowMappingKeyValuePairFormat();

        $this->assertSame(StringType::PLAIN, $format->keyType, 'A new pair should have a plain key.');
        $this->assertSame(
            '',
            $format->whitespaceBeforeLineComment,
            'A new pair should have no whitespace in front of comment lines.',
        );
        $this->assertSame('', $format->whitespaceBefore, 'A new pair should have no whitespace in front of the key.');
        $this->assertSame('', $format->whitespaceBeforeColon, 'A new pair should have no space in front of the colon.');
        $this->assertSame(' ', $format->whitespaceAfterColon, 'A new pair should have one space behind the colon.');
        $this->assertFalse(
            $format->isValueCommentBehindColon,
            'The comment lines of a new value should stand in front of the pair.',
        );
        $this->assertFalse(
            $format->isValueCommentInFrontOfProperties,
            'The comment lines of a new value should not stand in front of its properties.',
        );
        $this->assertSame('', $format->whitespaceBeforeValue, 'A new value should have no whitespace below the colon.');
        $this->assertSame('', $format->whitespaceAfter, 'A new pair should have no whitespace behind the value.');
    }

    public function testWithKeyType(): void
    {
        $format = new FlowMappingKeyValuePairFormat();

        $newFormat = $format->withKeyType(StringType::DOUBLE_QUOTED);

        $this->assertNotSame($format, $newFormat, 'withKeyType() should return a new format.');
        $this->assertSame(
            StringType::DOUBLE_QUOTED,
            $newFormat->keyType,
            'The new format should carry the key type it was given.',
        );
        $this->assertSame(' ', $newFormat->whitespaceAfterColon, 'withKeyType() should keep the spacing.');
        $this->assertSame(StringType::PLAIN, $format->keyType, 'The original format should not change.');
    }

    public function testWithKeyTypeGuardsAgainstABlockScalar(): void
    {
        $format = new FlowMappingKeyValuePairFormat();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'FlowMappingKeyValuePairFormat $keyType must not be LITERAL. A key is never a block scalar.',
        );

        $format->withKeyType(StringType::LITERAL);
    }

    public function testWithWhitespaceBeforeLineComment(): void
    {
        $format = new FlowMappingKeyValuePairFormat();

        $newFormat = $format->withWhitespaceBeforeLineComment("\n");

        $this->assertNotSame($format, $newFormat, 'withWhitespaceBeforeLineComment() should return a new format.');
        $this->assertSame(
            "\n",
            $newFormat->whitespaceBeforeLineComment,
            'The new format should carry the whitespace it was given.',
        );
        $this->assertSame('', $format->whitespaceBeforeLineComment, 'The original format should not change.');
    }

    public function testWithWhitespaceBefore(): void
    {
        $format = new FlowMappingKeyValuePairFormat();

        $newFormat = $format->withWhitespaceBefore(' ');

        $this->assertNotSame($format, $newFormat, 'withWhitespaceBefore() should return a new format.');
        $this->assertSame(' ', $newFormat->whitespaceBefore, 'The new format should carry the whitespace it was given.');
        $this->assertSame('', $format->whitespaceBefore, 'The original format should not change.');
    }

    public function testWithWhitespaceBeforeColon(): void
    {
        $format = new FlowMappingKeyValuePairFormat();

        $newFormat = $format->withWhitespaceBeforeColon(' ');

        $this->assertNotSame($format, $newFormat, 'withWhitespaceBeforeColon() should return a new format.');
        $this->assertSame(
            ' ',
            $newFormat->whitespaceBeforeColon,
            'The new format should carry the whitespace it was given.',
        );
        $this->assertSame('', $format->whitespaceBeforeColon, 'The original format should not change.');
    }

    public function testWithWhitespaceAfterColon(): void
    {
        $format = new FlowMappingKeyValuePairFormat()
            ->withKeyType(StringType::DOUBLE_QUOTED)
            ->withWhitespaceAfterColon('')
        ;

        $newFormat = $format->withWhitespaceAfterColon(' ');

        $this->assertNotSame($format, $newFormat, 'withWhitespaceAfterColon() should return a new format.');
        $this->assertSame(
            ' ',
            $newFormat->whitespaceAfterColon,
            'The new format should carry the whitespace it was given.',
        );
        $this->assertSame('', $format->whitespaceAfterColon, 'The original format should not change.');
    }

    public function testWithIsValueCommentBehindColon(): void
    {
        $format = new FlowMappingKeyValuePairFormat();

        $newFormat = $format->withIsValueCommentBehindColon(true);

        $this->assertNotSame(
            $format,
            $newFormat,
            'withIsValueCommentBehindColon() should return a new format.',
        );
        $this->assertTrue(
            $newFormat->isValueCommentBehindColon,
            'The new format should carry the place of the comment lines it was given.',
        );
        $this->assertFalse($format->isValueCommentBehindColon, 'The original format should not change.');
    }

    public function testWithIsValueCommentInFrontOfProperties(): void
    {
        $format = new FlowMappingKeyValuePairFormat();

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

    public function testWithWhitespaceBeforeValue(): void
    {
        $format = new FlowMappingKeyValuePairFormat();

        $newFormat = $format->withWhitespaceBeforeValue("\n  ");

        $this->assertNotSame($format, $newFormat, 'withWhitespaceBeforeValue() should return a new format.');
        $this->assertSame(
            "\n  ",
            $newFormat->whitespaceBeforeValue,
            'The new format should carry the whitespace it was given.',
        );
        $this->assertSame('', $format->whitespaceBeforeValue, 'The original format should not change.');
    }

    public function testWithWhitespaceAfter(): void
    {
        $format = new FlowMappingKeyValuePairFormat();

        $newFormat = $format->withWhitespaceAfter(' ');

        $this->assertNotSame($format, $newFormat, 'withWhitespaceAfter() should return a new format.');
        $this->assertSame(' ', $newFormat->whitespaceAfter, 'The new format should carry the whitespace it was given.');
        $this->assertSame('', $format->whitespaceAfter, 'The original format should not change.');
    }

    #[DataProvider('provideEveryWhitespaceSetterValidatesItsValueCases')]
    public function testEveryWhitespaceSetterValidatesItsValue(string $setter, string $expectedMessage): void
    {
        $format = new FlowMappingKeyValuePairFormat();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($expectedMessage);

        $format->{$setter}('1');
    }

    /**
     * @return iterable<string, array{setter: string, expectedMessage: string}>
     */
    public static function provideEveryWhitespaceSetterValidatesItsValueCases(): iterable
    {
        yield 'in front of the comment lines' => [
            'setter' => 'withWhitespaceBeforeLineComment',
            'expectedMessage' => 'FlowMappingKeyValuePairFormat $whitespaceBeforeLineComment must be whitespace only.',
        ];

        yield 'in front of the pair' => [
            'setter' => 'withWhitespaceBefore',
            'expectedMessage' => 'FlowMappingKeyValuePairFormat $whitespaceBefore must be whitespace only.',
        ];

        yield 'in front of the colon' => [
            'setter' => 'withWhitespaceBeforeColon',
            'expectedMessage' => 'FlowMappingKeyValuePairFormat $whitespaceBeforeColon must be whitespace only.',
        ];

        yield 'behind the colon' => [
            'setter' => 'withWhitespaceAfterColon',
            'expectedMessage' => 'FlowMappingKeyValuePairFormat $whitespaceAfterColon must be whitespace only.',
        ];

        yield 'in front of the value' => [
            'setter' => 'withWhitespaceBeforeValue',
            'expectedMessage' => 'FlowMappingKeyValuePairFormat $whitespaceBeforeValue must be whitespace only.',
        ];

        yield 'behind the pair' => [
            'setter' => 'withWhitespaceAfter',
            'expectedMessage' => 'FlowMappingKeyValuePairFormat $whitespaceAfter must be whitespace only.',
        ];
    }

    public function testARejectedChangeLeavesTheOriginalFormatUntouched(): void
    {
        $format = new FlowMappingKeyValuePairFormat()
            ->withKeyType(StringType::SINGLE_QUOTED)
            ->withWhitespaceBefore(' ')
        ;

        try {
            $format->withKeyType(StringType::FOLDED);
        } catch (\InvalidArgumentException) {
            // The point of the test is what the original format looks like afterwards
        }

        $this->assertSame(StringType::SINGLE_QUOTED, $format->keyType, 'A rejected change should not touch the type.');
        $this->assertSame(' ', $format->whitespaceBefore, 'A rejected change should not touch the spacing.');
        $this->assertSame(
            '',
            $format->whitespaceBeforeColon,
            'A rejected change should not touch the spacing in front of the colon.',
        );
        $this->assertSame(
            ' ',
            $format->whitespaceAfterColon,
            'A rejected change should not touch the spacing behind the colon.',
        );
        $this->assertSame(
            '',
            $format->whitespaceAfter,
            'A rejected change should not touch the spacing behind the pair.',
        );
    }
}
