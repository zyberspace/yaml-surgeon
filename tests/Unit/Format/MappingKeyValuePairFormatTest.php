<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\Format;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Enum\StringType;
use YamlSurgeon\Format\MappingKeyValuePairFormat;

/**
 * @internal
 */
#[CoversClass(MappingKeyValuePairFormat::class)]
final class MappingKeyValuePairFormatTest extends TestCase
{
    #[DataProvider('provideValidCombinationCases')]
    public function testValidCombination(
        StringType $keyType,
        string $blankLinesBefore,
        string $whitespaceBeforeColon,
        string $whitespaceAfterColon,
    ): void {
        $format = new MappingKeyValuePairFormat(
            keyType: $keyType,
            blankLinesBefore: $blankLinesBefore,
            whitespaceBeforeColon: $whitespaceBeforeColon,
            whitespaceAfterColon: $whitespaceAfterColon,
        );

        $this->assertSame($keyType, $format->keyType, 'The format should keep the key type it was constructed with.');
        $this->assertSame(
            $blankLinesBefore,
            $format->blankLinesBefore,
            'The format should keep the blank lines it was constructed with.',
        );
        $this->assertSame(
            $whitespaceBeforeColon,
            $format->whitespaceBeforeColon,
            'The format should keep the whitespace in front of the colon it was constructed with.',
        );
        $this->assertSame(
            $whitespaceAfterColon,
            $format->whitespaceAfterColon,
            'The format should keep the whitespace behind the colon it was constructed with.',
        );
    }

    /**
     * @return iterable<string, array{
     *     keyType: StringType,
     *     blankLinesBefore: string,
     *     whitespaceBeforeColon: string,
     *     whitespaceAfterColon: string,
     * }>
     */
    public static function provideValidCombinationCases(): iterable
    {
        yield 'the pair `a: 1`' => [
            'keyType' => StringType::PLAIN,
            'blankLinesBefore' => '',
            'whitespaceBeforeColon' => '',
            'whitespaceAfterColon' => ' ',
        ];

        yield 'the pair `\'a\' :   1`' => [
            'keyType' => StringType::SINGLE_QUOTED,
            'blankLinesBefore' => '',
            'whitespaceBeforeColon' => ' ',
            'whitespaceAfterColon' => '   ',
        ];

        yield 'a double-quoted key behind blank lines' => [
            'keyType' => StringType::DOUBLE_QUOTED,
            'blankLinesBefore' => "\n  \r\n",
            'whitespaceBeforeColon' => '',
            'whitespaceAfterColon' => ' ',
        ];

        yield 'a value below the key' => [
            'keyType' => StringType::PLAIN,
            'blankLinesBefore' => '',
            'whitespaceBeforeColon' => '',
            'whitespaceAfterColon' => "\n  ",
        ];

        yield 'a pair without a value' => [
            'keyType' => StringType::PLAIN,
            'blankLinesBefore' => '',
            'whitespaceBeforeColon' => '',
            'whitespaceAfterColon' => '',
        ];
    }

    #[DataProvider('provideInvalidCombinationCases')]
    public function testInvalidCombination(
        StringType $keyType,
        string $blankLinesBefore,
        string $whitespaceBeforeColon,
        string $whitespaceAfterColon,
        string $expectedMessage,
    ): void {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($expectedMessage);

        new MappingKeyValuePairFormat(
            keyType: $keyType,
            blankLinesBefore: $blankLinesBefore,
            whitespaceBeforeColon: $whitespaceBeforeColon,
            whitespaceAfterColon: $whitespaceAfterColon,
        );
    }

    /**
     * @return iterable<string, array{
     *     keyType: StringType,
     *     blankLinesBefore: string,
     *     whitespaceBeforeColon: string,
     *     whitespaceAfterColon: string,
     *     expectedMessage: string,
     * }>
     */
    public static function provideInvalidCombinationCases(): iterable
    {
        foreach ([StringType::LITERAL, StringType::FOLDED] as $keyType) {
            yield $keyType->name.' key' => [
                'keyType' => $keyType,
                'blankLinesBefore' => '',
                'whitespaceBeforeColon' => '',
                'whitespaceAfterColon' => ' ',
                'expectedMessage' => \sprintf(
                    'MappingKeyValuePairFormat $keyType must not be %s. A key is never a block scalar.',
                    $keyType->name,
                ),
            ];
        }

        foreach ([StringType::PLAIN, StringType::SINGLE_QUOTED, StringType::DOUBLE_QUOTED] as $keyType) {
            yield $keyType->name.' key with a comment in the blank lines' => [
                'keyType' => $keyType,
                'blankLinesBefore' => "# c\n",
                'whitespaceBeforeColon' => '',
                'whitespaceAfterColon' => ' ',
                'expectedMessage' => 'MappingKeyValuePairFormat $blankLinesBefore must be whitespace only.',
            ];

            yield $keyType->name.' key with spaces behind the last blank line' => [
                'keyType' => $keyType,
                'blankLinesBefore' => "\n  ",
                'whitespaceBeforeColon' => '',
                'whitespaceAfterColon' => ' ',
                'expectedMessage' => 'MappingKeyValuePairFormat $blankLinesBefore must end in a line break when it is '
                    .'not empty.',
            ];

            yield $keyType->name.' key with content in front of the colon' => [
                'keyType' => $keyType,
                'blankLinesBefore' => '',
                'whitespaceBeforeColon' => ' b',
                'whitespaceAfterColon' => ' ',
                'expectedMessage' => 'MappingKeyValuePairFormat $whitespaceBeforeColon must be whitespace only.',
            ];

            yield $keyType->name.' key with a line break in front of the colon' => [
                'keyType' => $keyType,
                'blankLinesBefore' => '',
                'whitespaceBeforeColon' => "\n",
                'whitespaceAfterColon' => ' ',
                'expectedMessage' => 'MappingKeyValuePairFormat $whitespaceBeforeColon must not hold a line break.',
            ];

            yield $keyType->name.' key with the value behind the colon' => [
                'keyType' => $keyType,
                'blankLinesBefore' => '',
                'whitespaceBeforeColon' => '',
                'whitespaceAfterColon' => ' 1',
                'expectedMessage' => 'MappingKeyValuePairFormat $whitespaceAfterColon must be whitespace only.',
            ];
        }
    }

    public function testWithKeyType(): void
    {
        $format = new MappingKeyValuePairFormat(
            blankLinesBefore: "\n",
            whitespaceBeforeColon: ' ',
            whitespaceAfterColon: '  ',
        );

        $newFormat = $format->withKeyType(StringType::DOUBLE_QUOTED);

        $this->assertNotSame($format, $newFormat, 'withKeyType() should return a new format.');
        $this->assertSame(
            StringType::DOUBLE_QUOTED,
            $newFormat->keyType,
            'The new format should carry the key type it was given.',
        );
        $this->assertSame('  ', $newFormat->whitespaceAfterColon, 'withKeyType() should keep the spacing.');
        $this->assertSame(StringType::PLAIN, $format->keyType, 'The original format should not change.');
    }

    public function testWithKeyTypeGuardsAgainstABlockScalar(): void
    {
        $format = new MappingKeyValuePairFormat();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'MappingKeyValuePairFormat $keyType must not be FOLDED. A key is never a block scalar.',
        );

        $format->withKeyType(StringType::FOLDED);
    }

    public function testWithBlankLinesBefore(): void
    {
        $format = new MappingKeyValuePairFormat();

        $newFormat = $format->withBlankLinesBefore("\n\n");

        $this->assertNotSame($format, $newFormat, 'withBlankLinesBefore() should return a new format.');
        $this->assertSame(
            "\n\n",
            $newFormat->blankLinesBefore,
            'The new format should carry the blank lines it was given.',
        );
        $this->assertSame('', $format->blankLinesBefore, 'The original format should not change.');
    }

    public function testWithWhitespaceBeforeColon(): void
    {
        $format = new MappingKeyValuePairFormat();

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
        $format = new MappingKeyValuePairFormat();

        $newFormat = $format->withWhitespaceAfterColon("\n  ");

        $this->assertNotSame($format, $newFormat, 'withWhitespaceAfterColon() should return a new format.');
        $this->assertSame(
            "\n  ",
            $newFormat->whitespaceAfterColon,
            'The new format should carry the whitespace it was given.',
        );
        $this->assertSame(' ', $format->whitespaceAfterColon, 'The original format should not change.');
    }

    public function testDefaultValues(): void
    {
        $format = new MappingKeyValuePairFormat();

        $this->assertSame(StringType::PLAIN, $format->keyType, 'A new pair should have a plain key.');
        $this->assertSame('', $format->blankLinesBefore, 'A new pair should follow the line above directly.');
        $this->assertSame('', $format->whitespaceBeforeColon, 'A new pair should have no space in front of the colon.');
        $this->assertSame(' ', $format->whitespaceAfterColon, 'A new pair should have one space behind the colon.');
        $this->assertFalse(
            $format->isValueCommentBehindKey,
            'The comment lines of a new value should stand in front of the key.',
        );
        $this->assertFalse(
            $format->isValueCommentInFrontOfProperties,
            'The comment lines of a new value should not stand in front of its properties.',
        );
        $this->assertFalse(
            $format->isValueTrailingCommentBehindKey,
            'The trailing comment of a new value should stand behind its properties.',
        );
        $this->assertSame('', $format->whitespaceBeforeValue, 'A new value should have no whitespace below the key.');
    }

    public function testTheValueCommentAndTheWhitespaceBeforeTheValueAreKept(): void
    {
        $format = new MappingKeyValuePairFormat(isValueCommentBehindKey: true, whitespaceBeforeValue: "\n  ");

        $this->assertTrue(
            $format->isValueCommentBehindKey,
            'The format should keep the place of the comment lines it was constructed with.',
        );
        $this->assertSame(
            "\n  ",
            $format->whitespaceBeforeValue,
            'The format should keep the whitespace in front of the value it was constructed with.',
        );
    }

    public function testWithIsValueCommentBehindKey(): void
    {
        $format = new MappingKeyValuePairFormat();

        $newFormat = $format->withIsValueCommentBehindKey(true);

        $this->assertNotSame($format, $newFormat, 'withIsValueCommentBehindKey() should return a new format.');
        $this->assertTrue(
            $newFormat->isValueCommentBehindKey,
            'The new format should carry the place of the comment lines it was given.',
        );
        $this->assertFalse($format->isValueCommentBehindKey, 'The original format should not change.');
    }

    public function testWithIsValueCommentInFrontOfProperties(): void
    {
        $format = new MappingKeyValuePairFormat();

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

    public function testWithIsValueTrailingCommentBehindKey(): void
    {
        $format = new MappingKeyValuePairFormat();

        $newFormat = $format->withIsValueTrailingCommentBehindKey(true);

        $this->assertNotSame(
            $format,
            $newFormat,
            'withIsValueTrailingCommentBehindKey() should return a new format.',
        );
        $this->assertTrue(
            $newFormat->isValueTrailingCommentBehindKey,
            'The new format should carry the place of the trailing comment it was given.',
        );
        $this->assertFalse($format->isValueTrailingCommentBehindKey, 'The original format should not change.');
    }

    public function testWithWhitespaceBeforeValue(): void
    {
        $format = new MappingKeyValuePairFormat();

        $newFormat = $format->withWhitespaceBeforeValue('  ');

        $this->assertNotSame($format, $newFormat, 'withWhitespaceBeforeValue() should return a new format.');
        $this->assertSame(
            '  ',
            $newFormat->whitespaceBeforeValue,
            'The new format should carry the whitespace it was given.',
        );
        $this->assertSame('', $format->whitespaceBeforeValue, 'The original format should not change.');
    }

    #[DataProvider('provideEveryWhitespaceSetterValidatesItsValueCases')]
    public function testEveryWhitespaceSetterValidatesItsValue(string $setter, string $expectedMessage): void
    {
        $format = new MappingKeyValuePairFormat();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($expectedMessage);

        $format->{$setter}('1');
    }

    /**
     * @return iterable<string, array{setter: string, expectedMessage: string}>
     */
    public static function provideEveryWhitespaceSetterValidatesItsValueCases(): iterable
    {
        yield 'blank lines in front of the pair' => [
            'setter' => 'withBlankLinesBefore',
            'expectedMessage' => 'MappingKeyValuePairFormat $blankLinesBefore must be whitespace only.',
        ];

        yield 'in front of the colon' => [
            'setter' => 'withWhitespaceBeforeColon',
            'expectedMessage' => 'MappingKeyValuePairFormat $whitespaceBeforeColon must be whitespace only.',
        ];

        yield 'behind the colon' => [
            'setter' => 'withWhitespaceAfterColon',
            'expectedMessage' => 'MappingKeyValuePairFormat $whitespaceAfterColon must be whitespace only.',
        ];

        yield 'in front of the value' => [
            'setter' => 'withWhitespaceBeforeValue',
            'expectedMessage' => 'MappingKeyValuePairFormat $whitespaceBeforeValue must be whitespace only.',
        ];
    }
}
