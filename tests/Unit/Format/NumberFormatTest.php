<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\Format;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Enum\LetterCase;
use YamlSurgeon\Enum\NumberSign;
use YamlSurgeon\Enum\NumberType;
use YamlSurgeon\Format\NumberFormat;

/**
 * @internal
 */
#[CoversClass(NumberFormat::class)]
final class NumberFormatTest extends TestCase
{
    #[DataProvider('provideValidCombinationCases')]
    public function testValidCombination(
        NumberType $type,
        NumberSign $sign,
        bool $splitByUnderscore,
        ?LetterCase $letterCase,
        ?NumberSign $exponentSign,
    ): void {
        $format = new NumberFormat(
            type: $type,
            sign: $sign,
            splitByUnderscore: $splitByUnderscore,
            letterCase: $letterCase,
            exponentSign: $exponentSign,
        );

        $this->assertSame(
            $sign,
            $format->sign,
            'The format should keep the sign it was constructed with.',
        );
        $this->assertSame(
            $type,
            $format->type,
            'The format should keep the type it was constructed with.',
        );
        $this->assertSame(
            $splitByUnderscore,
            $format->splitByUnderscore,
            'The format should keep the underscore flag it was constructed with.',
        );
        $this->assertSame(
            $letterCase,
            $format->letterCase,
            'The format should keep the letter casing it was constructed with.',
        );
        $this->assertSame(
            $exponentSign,
            $format->exponentSign,
            'The format should keep the exponent sign it was constructed with.',
        );
    }

    /**
     * @return iterable<string, array{
     *     type: NumberType,
     *     sign: NumberSign,
     *     splitByUnderscore: bool,
     *     letterCase: null|LetterCase,
     *     exponentSign: null|NumberSign,
     * }>
     */
    public static function provideValidCombinationCases(): iterable
    {
        yield 'integer' => [
            'type' => NumberType::INTEGER,
            'sign' => NumberSign::NONE,
            'splitByUnderscore' => false,
            'letterCase' => null,
            'exponentSign' => null,
        ];

        yield 'signed integer split by an underscore' => [
            'type' => NumberType::INTEGER,
            'sign' => NumberSign::POSITIVE,
            'splitByUnderscore' => true,
            'letterCase' => null,
            'exponentSign' => null,
        ];

        yield 'float' => [
            'type' => NumberType::FLOAT,
            'sign' => NumberSign::NEGATIVE,
            'splitByUnderscore' => true,
            'letterCase' => null,
            'exponentSign' => null,
        ];

        yield 'exponential' => [
            'type' => NumberType::EXPONENTIAL,
            'sign' => NumberSign::NEGATIVE,
            'splitByUnderscore' => true,
            'letterCase' => LetterCase::LOWERCASE,
            'exponentSign' => NumberSign::NEGATIVE,
        ];

        yield 'octal' => [
            'type' => NumberType::OCTAL,
            'sign' => NumberSign::NONE,
            'splitByUnderscore' => true,
            'letterCase' => null,
            'exponentSign' => null,
        ];

        yield 'hexadecimal' => [
            'type' => NumberType::HEXADECIMAL,
            'sign' => NumberSign::NONE,
            'splitByUnderscore' => true,
            'letterCase' => LetterCase::UPPERCASE,
            'exponentSign' => null,
        ];

        yield 'infinity' => [
            'type' => NumberType::INFINITY,
            'sign' => NumberSign::NEGATIVE,
            'splitByUnderscore' => false,
            'letterCase' => LetterCase::UPPERCASE,
            'exponentSign' => null,
        ];

        yield 'capitalized infinity' => [
            'type' => NumberType::INFINITY,
            'sign' => NumberSign::NONE,
            'splitByUnderscore' => false,
            'letterCase' => LetterCase::CAPITALIZED,
            'exponentSign' => null,
        ];

        yield 'not a number' => [
            'type' => NumberType::NOT_A_NUMBER,
            'sign' => NumberSign::NONE,
            'splitByUnderscore' => false,
            'letterCase' => LetterCase::LOWERCASE,
            'exponentSign' => null,
        ];

        yield 'capitalized not a number' => [
            'type' => NumberType::NOT_A_NUMBER,
            'sign' => NumberSign::NONE,
            'splitByUnderscore' => false,
            'letterCase' => LetterCase::CAPITALIZED,
            'exponentSign' => null,
        ];
    }

    #[DataProvider('provideInvalidCombinationThrowsCases')]
    public function testInvalidCombinationThrows(
        NumberType $type,
        NumberSign $sign,
        bool $splitByUnderscore,
        ?LetterCase $letterCase,
        ?NumberSign $exponentSign,
        string $expectedMessage,
    ): void {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($expectedMessage);

        new NumberFormat(
            type: $type,
            sign: $sign,
            splitByUnderscore: $splitByUnderscore,
            letterCase: $letterCase,
            exponentSign: $exponentSign,
        );
    }

    /**
     * @return iterable<string, array{
     *     type: NumberType,
     *     sign: NumberSign,
     *     splitByUnderscore: bool,
     *     letterCase: null|LetterCase,
     *     exponentSign: null|NumberSign,
     *     expectedMessage: string,
     * }>
     */
    public static function provideInvalidCombinationThrowsCases(): iterable
    {
        yield 'integer with an exponent sign' => [
            'type' => NumberType::INTEGER,
            'sign' => NumberSign::NONE,
            'splitByUnderscore' => false,
            'letterCase' => null,
            'exponentSign' => NumberSign::NONE,
            'expectedMessage' => 'NumberFormat $exponentSign must be null unless $type is EXPONENTIAL.',
        ];

        yield 'integer with a letter casing' => [
            'type' => NumberType::INTEGER,
            'sign' => NumberSign::NONE,
            'splitByUnderscore' => false,
            'letterCase' => LetterCase::LOWERCASE,
            'exponentSign' => null,
            'expectedMessage' => 'NumberFormat $letterCase must be null when $type is INTEGER.',
        ];

        yield 'float with an exponent sign' => [
            'type' => NumberType::FLOAT,
            'sign' => NumberSign::NONE,
            'splitByUnderscore' => false,
            'letterCase' => null,
            'exponentSign' => NumberSign::POSITIVE,
            'expectedMessage' => 'NumberFormat $exponentSign must be null unless $type is EXPONENTIAL.',
        ];

        yield 'float with a letter casing' => [
            'type' => NumberType::FLOAT,
            'sign' => NumberSign::NONE,
            'splitByUnderscore' => false,
            'letterCase' => LetterCase::UPPERCASE,
            'exponentSign' => null,
            'expectedMessage' => 'NumberFormat $letterCase must be null when $type is FLOAT.',
        ];

        yield 'exponential without an exponent sign' => [
            'type' => NumberType::EXPONENTIAL,
            'sign' => NumberSign::NONE,
            'splitByUnderscore' => false,
            'letterCase' => LetterCase::LOWERCASE,
            'exponentSign' => null,
            'expectedMessage' => 'NumberFormat $exponentSign must not be null when $type is EXPONENTIAL.',
        ];

        yield 'exponential without a letter casing' => [
            'type' => NumberType::EXPONENTIAL,
            'sign' => NumberSign::NONE,
            'splitByUnderscore' => false,
            'letterCase' => null,
            'exponentSign' => NumberSign::NONE,
            'expectedMessage' => 'NumberFormat $letterCase must not be null when $type is EXPONENTIAL.',
        ];

        yield 'capitalized exponential' => [
            'type' => NumberType::EXPONENTIAL,
            'sign' => NumberSign::NONE,
            'splitByUnderscore' => false,
            'letterCase' => LetterCase::CAPITALIZED,
            'exponentSign' => NumberSign::NONE,
            'expectedMessage' => 'NumberFormat $letterCase must not be CAPITALIZED when $type is EXPONENTIAL.',
        ];

        yield 'octal with a positive sign' => [
            'type' => NumberType::OCTAL,
            'sign' => NumberSign::POSITIVE,
            'splitByUnderscore' => false,
            'letterCase' => null,
            'exponentSign' => null,
            'expectedMessage' => 'NumberFormat $sign must be NONE when $type is OCTAL.',
        ];

        yield 'octal with a negative sign' => [
            'type' => NumberType::OCTAL,
            'sign' => NumberSign::NEGATIVE,
            'splitByUnderscore' => false,
            'letterCase' => null,
            'exponentSign' => null,
            'expectedMessage' => 'NumberFormat $sign must be NONE when $type is OCTAL.',
        ];

        yield 'octal with an exponent sign' => [
            'type' => NumberType::OCTAL,
            'sign' => NumberSign::NONE,
            'splitByUnderscore' => false,
            'letterCase' => null,
            'exponentSign' => NumberSign::NONE,
            'expectedMessage' => 'NumberFormat $exponentSign must be null unless $type is EXPONENTIAL.',
        ];

        yield 'octal with a letter casing' => [
            'type' => NumberType::OCTAL,
            'sign' => NumberSign::NONE,
            'splitByUnderscore' => false,
            'letterCase' => LetterCase::LOWERCASE,
            'exponentSign' => null,
            'expectedMessage' => 'NumberFormat $letterCase must be null when $type is OCTAL.',
        ];

        yield 'hexadecimal with a sign' => [
            'type' => NumberType::HEXADECIMAL,
            'sign' => NumberSign::NEGATIVE,
            'splitByUnderscore' => false,
            'letterCase' => LetterCase::UPPERCASE,
            'exponentSign' => null,
            'expectedMessage' => 'NumberFormat $sign must be NONE when $type is HEXADECIMAL.',
        ];

        yield 'hexadecimal with an exponent sign' => [
            'type' => NumberType::HEXADECIMAL,
            'sign' => NumberSign::NONE,
            'splitByUnderscore' => false,
            'letterCase' => LetterCase::UPPERCASE,
            'exponentSign' => NumberSign::NONE,
            'expectedMessage' => 'NumberFormat $exponentSign must be null unless $type is EXPONENTIAL.',
        ];

        yield 'hexadecimal without a letter casing' => [
            'type' => NumberType::HEXADECIMAL,
            'sign' => NumberSign::NONE,
            'splitByUnderscore' => false,
            'letterCase' => null,
            'exponentSign' => null,
            'expectedMessage' => 'NumberFormat $letterCase must not be null when $type is HEXADECIMAL.',
        ];

        yield 'capitalized hexadecimal' => [
            'type' => NumberType::HEXADECIMAL,
            'sign' => NumberSign::NONE,
            'splitByUnderscore' => false,
            'letterCase' => LetterCase::CAPITALIZED,
            'exponentSign' => null,
            'expectedMessage' => 'NumberFormat $letterCase must not be CAPITALIZED when $type is HEXADECIMAL.',
        ];

        yield 'infinity with an exponent sign' => [
            'type' => NumberType::INFINITY,
            'sign' => NumberSign::NONE,
            'splitByUnderscore' => false,
            'letterCase' => LetterCase::LOWERCASE,
            'exponentSign' => NumberSign::NONE,
            'expectedMessage' => 'NumberFormat $exponentSign must be null unless $type is EXPONENTIAL.',
        ];

        yield 'infinity without a letter casing' => [
            'type' => NumberType::INFINITY,
            'sign' => NumberSign::NONE,
            'splitByUnderscore' => false,
            'letterCase' => null,
            'exponentSign' => null,
            'expectedMessage' => 'NumberFormat $letterCase must not be null when $type is INFINITY.',
        ];

        yield 'infinity split by an underscore' => [
            'type' => NumberType::INFINITY,
            'sign' => NumberSign::NONE,
            'splitByUnderscore' => true,
            'letterCase' => LetterCase::LOWERCASE,
            'exponentSign' => null,
            'expectedMessage' => 'NumberFormat $splitByUnderscore must be false when $type is INFINITY.',
        ];

        yield 'not a number with a sign' => [
            'type' => NumberType::NOT_A_NUMBER,
            'sign' => NumberSign::POSITIVE,
            'splitByUnderscore' => false,
            'letterCase' => LetterCase::LOWERCASE,
            'exponentSign' => null,
            'expectedMessage' => 'NumberFormat $sign must be NONE when $type is NOT_A_NUMBER.',
        ];

        yield 'not a number with an exponent sign' => [
            'type' => NumberType::NOT_A_NUMBER,
            'sign' => NumberSign::NONE,
            'splitByUnderscore' => false,
            'letterCase' => LetterCase::LOWERCASE,
            'exponentSign' => NumberSign::NEGATIVE,
            'expectedMessage' => 'NumberFormat $exponentSign must be null unless $type is EXPONENTIAL.',
        ];

        yield 'not a number without a letter casing' => [
            'type' => NumberType::NOT_A_NUMBER,
            'sign' => NumberSign::NONE,
            'splitByUnderscore' => false,
            'letterCase' => null,
            'exponentSign' => null,
            'expectedMessage' => 'NumberFormat $letterCase must not be null when $type is NOT_A_NUMBER.',
        ];

        yield 'not a number split by an underscore' => [
            'type' => NumberType::NOT_A_NUMBER,
            'sign' => NumberSign::NONE,
            'splitByUnderscore' => true,
            'letterCase' => LetterCase::LOWERCASE,
            'exponentSign' => null,
            'expectedMessage' => 'NumberFormat $splitByUnderscore must be false when $type is NOT_A_NUMBER.',
        ];
    }

    public function testWithSignReturnsANewFormatWithOnlyTheSignChanged(): void
    {
        $format = new NumberFormat(
            type: NumberType::INTEGER,
            sign: NumberSign::NONE,
            splitByUnderscore: true,
            letterCase: null,
            exponentSign: null,
        );

        $changed = $format->withSign(NumberSign::NEGATIVE);

        $this->assertNotSame($format, $changed, 'withSign() should return a new format.');
        $this->assertSame(NumberSign::NEGATIVE, $changed->sign, 'withSign() should change the sign.');
        $this->assertSame(NumberType::INTEGER, $changed->type, 'withSign() should keep the type.');
        $this->assertTrue($changed->splitByUnderscore, 'withSign() should keep the underscore flag.');
        $this->assertNull($changed->letterCase, 'withSign() should keep the letter casing.');
        $this->assertNull($changed->exponentSign, 'withSign() should keep the exponent sign.');
        $this->assertSame(NumberSign::NONE, $format->sign, 'withSign() should leave the original format untouched.');
    }

    public function testWithTypeReturnsANewFormatWithOnlyTheTypeChanged(): void
    {
        $format = new NumberFormat(
            type: NumberType::INTEGER,
            sign: NumberSign::NEGATIVE,
            splitByUnderscore: true,
            letterCase: null,
            exponentSign: null,
        );

        $changed = $format->withType(NumberType::FLOAT);

        $this->assertNotSame($format, $changed, 'withType() should return a new format.');
        $this->assertSame(NumberType::FLOAT, $changed->type, 'withType() should change the type.');
        $this->assertSame(NumberSign::NEGATIVE, $changed->sign, 'withType() should keep the sign.');
        $this->assertTrue($changed->splitByUnderscore, 'withType() should keep the underscore flag.');
        $this->assertNull($changed->letterCase, 'withType() should keep the letter casing.');
        $this->assertNull($changed->exponentSign, 'withType() should keep the exponent sign.');
        $this->assertSame(
            NumberType::INTEGER,
            $format->type,
            'withType() should leave the original format untouched.',
        );
    }

    public function testWithSplitByUnderscoreReturnsANewFormatWithOnlyTheUnderscoreFlagChanged(): void
    {
        $format = new NumberFormat(
            type: NumberType::HEXADECIMAL,
            sign: NumberSign::NONE,
            splitByUnderscore: false,
            letterCase: LetterCase::UPPERCASE,
            exponentSign: null,
        );

        $changed = $format->withSplitByUnderscore(true);

        $this->assertNotSame($format, $changed, 'withSplitByUnderscore() should return a new format.');
        $this->assertTrue($changed->splitByUnderscore, 'withSplitByUnderscore() should change the underscore flag.');
        $this->assertSame(NumberSign::NONE, $changed->sign, 'withSplitByUnderscore() should keep the sign.');
        $this->assertSame(NumberType::HEXADECIMAL, $changed->type, 'withSplitByUnderscore() should keep the type.');
        $this->assertSame(
            LetterCase::UPPERCASE,
            $changed->letterCase,
            'withSplitByUnderscore() should keep the letter casing.',
        );
        $this->assertNull($changed->exponentSign, 'withSplitByUnderscore() should keep the exponent sign.');
        $this->assertFalse(
            $format->splitByUnderscore,
            'withSplitByUnderscore() should leave the original format untouched.',
        );
    }

    public function testWithLetterCaseReturnsANewFormatWithOnlyTheLetterCasingChanged(): void
    {
        $format = new NumberFormat(
            type: NumberType::HEXADECIMAL,
            sign: NumberSign::NONE,
            splitByUnderscore: true,
            letterCase: LetterCase::LOWERCASE,
            exponentSign: null,
        );

        $changed = $format->withLetterCase(LetterCase::UPPERCASE);

        $this->assertNotSame($format, $changed, 'withLetterCase() should return a new format.');
        $this->assertSame(
            LetterCase::UPPERCASE,
            $changed->letterCase,
            'withLetterCase() should change the letter casing.',
        );
        $this->assertSame(NumberSign::NONE, $changed->sign, 'withLetterCase() should keep the sign.');
        $this->assertSame(NumberType::HEXADECIMAL, $changed->type, 'withLetterCase() should keep the type.');
        $this->assertTrue($changed->splitByUnderscore, 'withLetterCase() should keep the underscore flag.');
        $this->assertNull($changed->exponentSign, 'withLetterCase() should keep the exponent sign.');
        $this->assertSame(
            LetterCase::LOWERCASE,
            $format->letterCase,
            'withLetterCase() should leave the original format untouched.',
        );
    }

    public function testWithExponentSignReturnsANewFormatWithOnlyTheExponentSignChanged(): void
    {
        $format = new NumberFormat(
            type: NumberType::EXPONENTIAL,
            sign: NumberSign::POSITIVE,
            splitByUnderscore: true,
            letterCase: LetterCase::UPPERCASE,
            exponentSign: NumberSign::NONE,
        );

        $changed = $format->withExponentSign(NumberSign::NEGATIVE);

        $this->assertNotSame($format, $changed, 'withExponentSign() should return a new format.');
        $this->assertSame(
            NumberSign::NEGATIVE,
            $changed->exponentSign,
            'withExponentSign() should change the exponent sign.',
        );
        $this->assertSame(NumberSign::POSITIVE, $changed->sign, 'withExponentSign() should keep the sign.');
        $this->assertSame(NumberType::EXPONENTIAL, $changed->type, 'withExponentSign() should keep the type.');
        $this->assertTrue($changed->splitByUnderscore, 'withExponentSign() should keep the underscore flag.');
        $this->assertSame(
            LetterCase::UPPERCASE,
            $changed->letterCase,
            'withExponentSign() should keep the letter casing.',
        );
        $this->assertSame(
            NumberSign::NONE,
            $format->exponentSign,
            'withExponentSign() should leave the original format untouched.',
        );
    }

    #[DataProvider('provideWithTypeNormalizesTheOtherPropertiesCases')]
    public function testWithTypeNormalizesTheOtherProperties(
        NumberFormat $format,
        NumberType $type,
        NumberSign $expectedSign,
        bool $expectedSplitByUnderscore,
        ?LetterCase $expectedLetterCase,
        ?NumberSign $expectedExponentSign,
    ): void {
        $changed = $format->withType($type);

        $this->assertSame($type, $changed->type, 'withType() should change the type.');
        $this->assertSame($expectedSign, $changed->sign, 'withType() should drop a sign the new type can not carry.');
        $this->assertSame(
            $expectedSplitByUnderscore,
            $changed->splitByUnderscore,
            'withType() should drop the underscore flag on a type without digits.',
        );
        $this->assertSame(
            $expectedLetterCase,
            $changed->letterCase,
            'withType() should give the new type the letter casing it needs and drop the one it can not have.',
        );
        $this->assertSame(
            $expectedExponentSign,
            $changed->exponentSign,
            'withType() should give the new type the exponent sign it needs and drop the one it can not have.',
        );
    }

    /**
     * @return iterable<string, array{
     *     format: NumberFormat,
     *     type: NumberType,
     *     expectedSign: NumberSign,
     *     expectedSplitByUnderscore: bool,
     *     expectedLetterCase: null|LetterCase,
     *     expectedExponentSign: null|NumberSign,
     * }>
     */
    public static function provideWithTypeNormalizesTheOtherPropertiesCases(): iterable
    {
        $integer = new NumberFormat(
            type: NumberType::INTEGER,
            sign: NumberSign::NEGATIVE,
            splitByUnderscore: true,
            letterCase: null,
            exponentSign: null,
        );

        $exponential = new NumberFormat(
            type: NumberType::EXPONENTIAL,
            sign: NumberSign::POSITIVE,
            splitByUnderscore: true,
            letterCase: LetterCase::UPPERCASE,
            exponentSign: NumberSign::NEGATIVE,
        );

        $capitalizedInfinity = new NumberFormat(
            type: NumberType::INFINITY,
            sign: NumberSign::NEGATIVE,
            splitByUnderscore: false,
            letterCase: LetterCase::CAPITALIZED,
            exponentSign: null,
        );

        yield 'integer to float' => [
            'format' => $integer,
            'type' => NumberType::FLOAT,
            'expectedSign' => NumberSign::NEGATIVE,
            'expectedSplitByUnderscore' => true,
            'expectedLetterCase' => null,
            'expectedExponentSign' => null,
        ];

        yield 'integer to exponential' => [
            'format' => $integer,
            'type' => NumberType::EXPONENTIAL,
            'expectedSign' => NumberSign::NEGATIVE,
            'expectedSplitByUnderscore' => true,
            'expectedLetterCase' => LetterCase::LOWERCASE,
            'expectedExponentSign' => NumberSign::NONE,
        ];

        yield 'integer to octal' => [
            'format' => $integer,
            'type' => NumberType::OCTAL,
            'expectedSign' => NumberSign::NONE,
            'expectedSplitByUnderscore' => true,
            'expectedLetterCase' => null,
            'expectedExponentSign' => null,
        ];

        yield 'integer to hexadecimal' => [
            'format' => $integer,
            'type' => NumberType::HEXADECIMAL,
            'expectedSign' => NumberSign::NONE,
            'expectedSplitByUnderscore' => true,
            'expectedLetterCase' => LetterCase::LOWERCASE,
            'expectedExponentSign' => null,
        ];

        yield 'integer to infinity' => [
            'format' => $integer,
            'type' => NumberType::INFINITY,
            'expectedSign' => NumberSign::NEGATIVE,
            'expectedSplitByUnderscore' => false,
            'expectedLetterCase' => LetterCase::LOWERCASE,
            'expectedExponentSign' => null,
        ];

        yield 'integer to not a number' => [
            'format' => $integer,
            'type' => NumberType::NOT_A_NUMBER,
            'expectedSign' => NumberSign::NONE,
            'expectedSplitByUnderscore' => false,
            'expectedLetterCase' => LetterCase::LOWERCASE,
            'expectedExponentSign' => null,
        ];

        yield 'exponential to integer' => [
            'format' => $exponential,
            'type' => NumberType::INTEGER,
            'expectedSign' => NumberSign::POSITIVE,
            'expectedSplitByUnderscore' => true,
            'expectedLetterCase' => null,
            'expectedExponentSign' => null,
        ];

        yield 'exponential to hexadecimal keeps the letter casing' => [
            'format' => $exponential,
            'type' => NumberType::HEXADECIMAL,
            'expectedSign' => NumberSign::NONE,
            'expectedSplitByUnderscore' => true,
            'expectedLetterCase' => LetterCase::UPPERCASE,
            'expectedExponentSign' => null,
        ];

        yield 'exponential to infinity keeps the letter casing' => [
            'format' => $exponential,
            'type' => NumberType::INFINITY,
            'expectedSign' => NumberSign::POSITIVE,
            'expectedSplitByUnderscore' => false,
            'expectedLetterCase' => LetterCase::UPPERCASE,
            'expectedExponentSign' => null,
        ];

        yield 'exponential to not a number keeps the letter casing' => [
            'format' => $exponential,
            'type' => NumberType::NOT_A_NUMBER,
            'expectedSign' => NumberSign::NONE,
            'expectedSplitByUnderscore' => false,
            'expectedLetterCase' => LetterCase::UPPERCASE,
            'expectedExponentSign' => null,
        ];

        yield 'exponential to exponential keeps the exponent sign' => [
            'format' => $exponential,
            'type' => NumberType::EXPONENTIAL,
            'expectedSign' => NumberSign::POSITIVE,
            'expectedSplitByUnderscore' => true,
            'expectedLetterCase' => LetterCase::UPPERCASE,
            'expectedExponentSign' => NumberSign::NEGATIVE,
        ];

        yield 'hexadecimal to exponential keeps the letter casing' => [
            'format' => new NumberFormat(
                type: NumberType::HEXADECIMAL,
                sign: NumberSign::NONE,
                splitByUnderscore: false,
                letterCase: LetterCase::UPPERCASE,
                exponentSign: null,
            ),
            'type' => NumberType::EXPONENTIAL,
            'expectedSign' => NumberSign::NONE,
            'expectedSplitByUnderscore' => false,
            'expectedLetterCase' => LetterCase::UPPERCASE,
            'expectedExponentSign' => NumberSign::NONE,
        ];

        yield 'exponential to float' => [
            'format' => $exponential,
            'type' => NumberType::FLOAT,
            'expectedSign' => NumberSign::POSITIVE,
            'expectedSplitByUnderscore' => true,
            'expectedLetterCase' => null,
            'expectedExponentSign' => null,
        ];

        yield 'capitalized infinity to exponential lowers the letter casing' => [
            'format' => $capitalizedInfinity,
            'type' => NumberType::EXPONENTIAL,
            'expectedSign' => NumberSign::NEGATIVE,
            'expectedSplitByUnderscore' => false,
            'expectedLetterCase' => LetterCase::LOWERCASE,
            'expectedExponentSign' => NumberSign::NONE,
        ];

        yield 'capitalized infinity to hexadecimal lowers the letter casing' => [
            'format' => $capitalizedInfinity,
            'type' => NumberType::HEXADECIMAL,
            'expectedSign' => NumberSign::NONE,
            'expectedSplitByUnderscore' => false,
            'expectedLetterCase' => LetterCase::LOWERCASE,
            'expectedExponentSign' => null,
        ];

        yield 'capitalized infinity to not a number keeps the letter casing' => [
            'format' => $capitalizedInfinity,
            'type' => NumberType::NOT_A_NUMBER,
            'expectedSign' => NumberSign::NONE,
            'expectedSplitByUnderscore' => false,
            'expectedLetterCase' => LetterCase::CAPITALIZED,
            'expectedExponentSign' => null,
        ];
    }

    #[DataProvider('provideWithSignValidatesTheNewCombinationCases')]
    public function testWithSignValidatesTheNewCombination(NumberFormat $format, string $expectedMessage): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($expectedMessage);

        $format->withSign(NumberSign::NEGATIVE);
    }

    /**
     * @return iterable<string, array{format: NumberFormat, expectedMessage: string}>
     */
    public static function provideWithSignValidatesTheNewCombinationCases(): iterable
    {
        yield 'octal' => [
            'format' => new NumberFormat(
                type: NumberType::OCTAL,
                sign: NumberSign::NONE,
                splitByUnderscore: false,
                letterCase: null,
                exponentSign: null,
            ),
            'expectedMessage' => 'NumberFormat $sign must be NONE when $type is OCTAL.',
        ];

        yield 'hexadecimal' => [
            'format' => new NumberFormat(
                type: NumberType::HEXADECIMAL,
                sign: NumberSign::NONE,
                splitByUnderscore: false,
                letterCase: LetterCase::LOWERCASE,
                exponentSign: null,
            ),
            'expectedMessage' => 'NumberFormat $sign must be NONE when $type is HEXADECIMAL.',
        ];

        yield 'not a number' => [
            'format' => new NumberFormat(
                type: NumberType::NOT_A_NUMBER,
                sign: NumberSign::NONE,
                splitByUnderscore: false,
                letterCase: LetterCase::LOWERCASE,
                exponentSign: null,
            ),
            'expectedMessage' => 'NumberFormat $sign must be NONE when $type is NOT_A_NUMBER.',
        ];
    }

    #[DataProvider('provideWithSplitByUnderscoreValidatesTheNewCombinationCases')]
    public function testWithSplitByUnderscoreValidatesTheNewCombination(
        NumberFormat $format,
        string $expectedMessage,
    ): void {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($expectedMessage);

        $format->withSplitByUnderscore(true);
    }

    /**
     * @return iterable<string, array{format: NumberFormat, expectedMessage: string}>
     */
    public static function provideWithSplitByUnderscoreValidatesTheNewCombinationCases(): iterable
    {
        yield 'infinity' => [
            'format' => new NumberFormat(
                type: NumberType::INFINITY,
                sign: NumberSign::NEGATIVE,
                splitByUnderscore: false,
                letterCase: LetterCase::LOWERCASE,
                exponentSign: null,
            ),
            'expectedMessage' => 'NumberFormat $splitByUnderscore must be false when $type is INFINITY.',
        ];

        yield 'not a number' => [
            'format' => new NumberFormat(
                type: NumberType::NOT_A_NUMBER,
                sign: NumberSign::NONE,
                splitByUnderscore: false,
                letterCase: LetterCase::LOWERCASE,
                exponentSign: null,
            ),
            'expectedMessage' => 'NumberFormat $splitByUnderscore must be false when $type is NOT_A_NUMBER.',
        ];
    }

    #[DataProvider('provideWithLetterCaseValidatesTheNewCombinationCases')]
    public function testWithLetterCaseValidatesTheNewCombination(
        NumberFormat $format,
        ?LetterCase $letterCase,
        string $expectedMessage,
    ): void {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($expectedMessage);

        $format->withLetterCase($letterCase);
    }

    /**
     * @return iterable<string, array{format: NumberFormat, letterCase: null|LetterCase, expectedMessage: string}>
     */
    public static function provideWithLetterCaseValidatesTheNewCombinationCases(): iterable
    {
        yield 'a casing on an integer' => [
            'format' => new NumberFormat(
                type: NumberType::INTEGER,
                sign: NumberSign::NONE,
                splitByUnderscore: false,
                letterCase: null,
                exponentSign: null,
            ),
            'letterCase' => LetterCase::UPPERCASE,
            'expectedMessage' => 'NumberFormat $letterCase must be null when $type is INTEGER.',
        ];

        yield 'a casing on a float' => [
            'format' => new NumberFormat(
                type: NumberType::FLOAT,
                sign: NumberSign::NONE,
                splitByUnderscore: false,
                letterCase: null,
                exponentSign: null,
            ),
            'letterCase' => LetterCase::LOWERCASE,
            'expectedMessage' => 'NumberFormat $letterCase must be null when $type is FLOAT.',
        ];

        yield 'a casing on an octal' => [
            'format' => new NumberFormat(
                type: NumberType::OCTAL,
                sign: NumberSign::NONE,
                splitByUnderscore: false,
                letterCase: null,
                exponentSign: null,
            ),
            'letterCase' => LetterCase::UPPERCASE,
            'expectedMessage' => 'NumberFormat $letterCase must be null when $type is OCTAL.',
        ];

        yield 'no casing on a hexadecimal' => [
            'format' => new NumberFormat(
                type: NumberType::HEXADECIMAL,
                sign: NumberSign::NONE,
                splitByUnderscore: false,
                letterCase: LetterCase::UPPERCASE,
                exponentSign: null,
            ),
            'letterCase' => null,
            'expectedMessage' => 'NumberFormat $letterCase must not be null when $type is HEXADECIMAL.',
        ];

        yield 'a capitalized casing on a hexadecimal' => [
            'format' => new NumberFormat(
                type: NumberType::HEXADECIMAL,
                sign: NumberSign::NONE,
                splitByUnderscore: false,
                letterCase: LetterCase::UPPERCASE,
                exponentSign: null,
            ),
            'letterCase' => LetterCase::CAPITALIZED,
            'expectedMessage' => 'NumberFormat $letterCase must not be CAPITALIZED when $type is HEXADECIMAL.',
        ];
    }

    #[DataProvider('provideWithExponentSignValidatesTheNewCombinationCases')]
    public function testWithExponentSignValidatesTheNewCombination(
        NumberFormat $format,
        ?NumberSign $exponentSign,
        string $expectedMessage,
    ): void {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($expectedMessage);

        $format->withExponentSign($exponentSign);
    }

    /**
     * @return iterable<string, array{format: NumberFormat, exponentSign: null|NumberSign, expectedMessage: string}>
     */
    public static function provideWithExponentSignValidatesTheNewCombinationCases(): iterable
    {
        yield 'an exponent sign on a float' => [
            'format' => new NumberFormat(
                type: NumberType::FLOAT,
                sign: NumberSign::NEGATIVE,
                splitByUnderscore: false,
                letterCase: null,
                exponentSign: null,
            ),
            'exponentSign' => NumberSign::NEGATIVE,
            'expectedMessage' => 'NumberFormat $exponentSign must be null unless $type is EXPONENTIAL.',
        ];

        yield 'no exponent sign on an exponential' => [
            'format' => new NumberFormat(
                type: NumberType::EXPONENTIAL,
                sign: NumberSign::NONE,
                splitByUnderscore: false,
                letterCase: LetterCase::LOWERCASE,
                exponentSign: NumberSign::NEGATIVE,
            ),
            'exponentSign' => null,
            'expectedMessage' => 'NumberFormat $exponentSign must not be null when $type is EXPONENTIAL.',
        ];
    }

    public function testARejectedChangeLeavesTheOriginalFormatUntouched(): void
    {
        $format = new NumberFormat(
            type: NumberType::HEXADECIMAL,
            sign: NumberSign::NONE,
            splitByUnderscore: true,
            letterCase: LetterCase::UPPERCASE,
            exponentSign: null,
        );

        try {
            $format->withLetterCase(null);
        } catch (\InvalidArgumentException) {
            // The point of the test is what the original format looks like afterwards
        }

        $this->assertSame(NumberSign::NONE, $format->sign, 'A rejected change should not touch the sign.');
        $this->assertSame(NumberType::HEXADECIMAL, $format->type, 'A rejected change should not touch the type.');
        $this->assertTrue($format->splitByUnderscore, 'A rejected change should not touch the underscore flag.');
        $this->assertSame(
            LetterCase::UPPERCASE,
            $format->letterCase,
            'A rejected change should not touch the letter casing.',
        );
        $this->assertNull($format->exponentSign, 'A rejected change should not touch the exponent sign.');
    }

    public function testAFloatBecomesExponentialWithASingleCall(): void
    {
        $float = new NumberFormat(
            type: NumberType::FLOAT,
            sign: NumberSign::NEGATIVE,
            splitByUnderscore: false,
            letterCase: null,
            exponentSign: null,
        );

        $exponential = $float->withType(NumberType::EXPONENTIAL);

        $this->assertSame(NumberType::EXPONENTIAL, $exponential->type, 'withType() should change the type.');
        $this->assertSame(
            NumberSign::NONE,
            $exponential->exponentSign,
            'A float that becomes exponential should get the exponent sign it needs.',
        );
        $this->assertSame(
            LetterCase::LOWERCASE,
            $exponential->letterCase,
            'A float that becomes exponential should get the letter casing it needs.',
        );
        $this->assertSame(
            NumberType::FLOAT,
            $float->type,
            'The original format should be untouched by the change.',
        );
        $this->assertNull($float->exponentSign, 'The original format should be untouched by the change.');
    }
}
