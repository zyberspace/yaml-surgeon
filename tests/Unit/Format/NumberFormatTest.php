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
    public function testDefaultValues(): void
    {
        $format = new NumberFormat();

        $this->assertSame(NumberType::INTEGER, $format->type, 'A new number should be an integer.');
        $this->assertSame(NumberSign::NONE, $format->sign, 'A new number should have no sign.');
        $this->assertFalse($format->splitByUnderscore, 'A new number should not be split by underscores.');
        $this->assertNull($format->letterCase, 'A new number should have no casing.');
        $this->assertNull($format->exponentSign, 'A new number should have no exponent sign.');
    }

    /**
     * @param 'asExponential'|'asFloat'|'asHexadecimal'|'asInfinity'|'asInteger'|'asNotANumber'|'asOctal' $method
     */
    #[DataProvider('provideValidCombinationCases')]
    public function testValidCombination(
        string $method,
        NumberSign $sign,
        bool $splitByUnderscore,
        ?LetterCase $letterCase,
        ?NumberSign $exponentSign,
    ): void {
        $format = new NumberFormat()
            ->{$method}()
            ->withSign($sign)
            ->withSplitByUnderscore($splitByUnderscore)
            ->withLetterCase($letterCase)
            ->withExponentSign($exponentSign)
        ;

        $this->assertSame(
            $sign,
            $format->sign,
            'The format should keep the sign it was given.',
        );
        $this->assertSame(
            $splitByUnderscore,
            $format->splitByUnderscore,
            'The format should keep the underscore flag it was given.',
        );
        $this->assertSame(
            $letterCase,
            $format->letterCase,
            'The format should keep the letter casing it was given.',
        );
        $this->assertSame(
            $exponentSign,
            $format->exponentSign,
            'The format should keep the exponent sign it was given.',
        );
    }

    /**
     * @return iterable<string, array{
     *     method: 'asExponential'|'asFloat'|'asHexadecimal'|'asInfinity'|'asInteger'|'asNotANumber'|'asOctal',
     *     sign: NumberSign,
     *     splitByUnderscore: bool,
     *     letterCase: null|LetterCase,
     *     exponentSign: null|NumberSign,
     * }>
     */
    public static function provideValidCombinationCases(): iterable
    {
        yield 'integer' => [
            'method' => 'asInteger',
            'sign' => NumberSign::NONE,
            'splitByUnderscore' => false,
            'letterCase' => null,
            'exponentSign' => null,
        ];

        yield 'signed integer split by an underscore' => [
            'method' => 'asInteger',
            'sign' => NumberSign::POSITIVE,
            'splitByUnderscore' => true,
            'letterCase' => null,
            'exponentSign' => null,
        ];

        yield 'float' => [
            'method' => 'asFloat',
            'sign' => NumberSign::NEGATIVE,
            'splitByUnderscore' => true,
            'letterCase' => null,
            'exponentSign' => null,
        ];

        yield 'exponential' => [
            'method' => 'asExponential',
            'sign' => NumberSign::NEGATIVE,
            'splitByUnderscore' => true,
            'letterCase' => LetterCase::LOWERCASE,
            'exponentSign' => NumberSign::NEGATIVE,
        ];

        yield 'octal' => [
            'method' => 'asOctal',
            'sign' => NumberSign::NONE,
            'splitByUnderscore' => true,
            'letterCase' => null,
            'exponentSign' => null,
        ];

        yield 'hexadecimal' => [
            'method' => 'asHexadecimal',
            'sign' => NumberSign::NONE,
            'splitByUnderscore' => true,
            'letterCase' => LetterCase::UPPERCASE,
            'exponentSign' => null,
        ];

        yield 'infinity' => [
            'method' => 'asInfinity',
            'sign' => NumberSign::NEGATIVE,
            'splitByUnderscore' => false,
            'letterCase' => LetterCase::UPPERCASE,
            'exponentSign' => null,
        ];

        yield 'capitalized infinity' => [
            'method' => 'asInfinity',
            'sign' => NumberSign::NONE,
            'splitByUnderscore' => false,
            'letterCase' => LetterCase::CAPITALIZED,
            'exponentSign' => null,
        ];

        yield 'not a number' => [
            'method' => 'asNotANumber',
            'sign' => NumberSign::NONE,
            'splitByUnderscore' => false,
            'letterCase' => LetterCase::LOWERCASE,
            'exponentSign' => null,
        ];

        yield 'capitalized not a number' => [
            'method' => 'asNotANumber',
            'sign' => NumberSign::NONE,
            'splitByUnderscore' => false,
            'letterCase' => LetterCase::CAPITALIZED,
            'exponentSign' => null,
        ];
    }

    /**
     * @param 'asExponential'|'asFloat'|'asHexadecimal'|'asInfinity'|'asInteger'|'asNotANumber'|'asOctal' $method
     */
    #[DataProvider('provideInvalidCombinationThrowsCases')]
    public function testInvalidCombinationThrows(
        string $method,
        NumberSign $sign,
        bool $splitByUnderscore,
        ?LetterCase $letterCase,
        ?NumberSign $exponentSign,
        string $expectedMessage,
    ): void {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs($expectedMessage);

        new NumberFormat()
            ->{$method}()
            ->withSign($sign)
            ->withSplitByUnderscore($splitByUnderscore)
            ->withLetterCase($letterCase)
            ->withExponentSign($exponentSign)
        ;
    }

    /**
     * @return iterable<string, array{
     *     method: 'asExponential'|'asFloat'|'asHexadecimal'|'asInfinity'|'asInteger'|'asNotANumber'|'asOctal',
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
            'method' => 'asInteger',
            'sign' => NumberSign::NONE,
            'splitByUnderscore' => false,
            'letterCase' => null,
            'exponentSign' => NumberSign::NONE,
            'expectedMessage' => 'NumberFormat $exponentSign must be null unless $type is EXPONENTIAL.',
        ];

        yield 'integer with a letter casing' => [
            'method' => 'asInteger',
            'sign' => NumberSign::NONE,
            'splitByUnderscore' => false,
            'letterCase' => LetterCase::LOWERCASE,
            'exponentSign' => null,
            'expectedMessage' => 'NumberFormat $letterCase must be null when $type is INTEGER.',
        ];

        yield 'float with an exponent sign' => [
            'method' => 'asFloat',
            'sign' => NumberSign::NONE,
            'splitByUnderscore' => false,
            'letterCase' => null,
            'exponentSign' => NumberSign::POSITIVE,
            'expectedMessage' => 'NumberFormat $exponentSign must be null unless $type is EXPONENTIAL.',
        ];

        yield 'float with a letter casing' => [
            'method' => 'asFloat',
            'sign' => NumberSign::NONE,
            'splitByUnderscore' => false,
            'letterCase' => LetterCase::UPPERCASE,
            'exponentSign' => null,
            'expectedMessage' => 'NumberFormat $letterCase must be null when $type is FLOAT.',
        ];

        yield 'exponential without an exponent sign' => [
            'method' => 'asExponential',
            'sign' => NumberSign::NONE,
            'splitByUnderscore' => false,
            'letterCase' => LetterCase::LOWERCASE,
            'exponentSign' => null,
            'expectedMessage' => 'NumberFormat $exponentSign must not be null when $type is EXPONENTIAL.',
        ];

        yield 'exponential without a letter casing' => [
            'method' => 'asExponential',
            'sign' => NumberSign::NONE,
            'splitByUnderscore' => false,
            'letterCase' => null,
            'exponentSign' => NumberSign::NONE,
            'expectedMessage' => 'NumberFormat $letterCase must not be null when $type is EXPONENTIAL.',
        ];

        yield 'capitalized exponential' => [
            'method' => 'asExponential',
            'sign' => NumberSign::NONE,
            'splitByUnderscore' => false,
            'letterCase' => LetterCase::CAPITALIZED,
            'exponentSign' => NumberSign::NONE,
            'expectedMessage' => 'NumberFormat $letterCase must not be CAPITALIZED when $type is EXPONENTIAL.',
        ];

        yield 'octal with a positive sign' => [
            'method' => 'asOctal',
            'sign' => NumberSign::POSITIVE,
            'splitByUnderscore' => false,
            'letterCase' => null,
            'exponentSign' => null,
            'expectedMessage' => 'NumberFormat $sign must be NONE when $type is OCTAL.',
        ];

        yield 'octal with a negative sign' => [
            'method' => 'asOctal',
            'sign' => NumberSign::NEGATIVE,
            'splitByUnderscore' => false,
            'letterCase' => null,
            'exponentSign' => null,
            'expectedMessage' => 'NumberFormat $sign must be NONE when $type is OCTAL.',
        ];

        yield 'octal with an exponent sign' => [
            'method' => 'asOctal',
            'sign' => NumberSign::NONE,
            'splitByUnderscore' => false,
            'letterCase' => null,
            'exponentSign' => NumberSign::NONE,
            'expectedMessage' => 'NumberFormat $exponentSign must be null unless $type is EXPONENTIAL.',
        ];

        yield 'octal with a letter casing' => [
            'method' => 'asOctal',
            'sign' => NumberSign::NONE,
            'splitByUnderscore' => false,
            'letterCase' => LetterCase::LOWERCASE,
            'exponentSign' => null,
            'expectedMessage' => 'NumberFormat $letterCase must be null when $type is OCTAL.',
        ];

        yield 'hexadecimal with a sign' => [
            'method' => 'asHexadecimal',
            'sign' => NumberSign::NEGATIVE,
            'splitByUnderscore' => false,
            'letterCase' => LetterCase::UPPERCASE,
            'exponentSign' => null,
            'expectedMessage' => 'NumberFormat $sign must be NONE when $type is HEXADECIMAL.',
        ];

        yield 'hexadecimal with an exponent sign' => [
            'method' => 'asHexadecimal',
            'sign' => NumberSign::NONE,
            'splitByUnderscore' => false,
            'letterCase' => LetterCase::UPPERCASE,
            'exponentSign' => NumberSign::NONE,
            'expectedMessage' => 'NumberFormat $exponentSign must be null unless $type is EXPONENTIAL.',
        ];

        yield 'hexadecimal without a letter casing' => [
            'method' => 'asHexadecimal',
            'sign' => NumberSign::NONE,
            'splitByUnderscore' => false,
            'letterCase' => null,
            'exponentSign' => null,
            'expectedMessage' => 'NumberFormat $letterCase must not be null when $type is HEXADECIMAL.',
        ];

        yield 'capitalized hexadecimal' => [
            'method' => 'asHexadecimal',
            'sign' => NumberSign::NONE,
            'splitByUnderscore' => false,
            'letterCase' => LetterCase::CAPITALIZED,
            'exponentSign' => null,
            'expectedMessage' => 'NumberFormat $letterCase must not be CAPITALIZED when $type is HEXADECIMAL.',
        ];

        yield 'infinity with an exponent sign' => [
            'method' => 'asInfinity',
            'sign' => NumberSign::NONE,
            'splitByUnderscore' => false,
            'letterCase' => LetterCase::LOWERCASE,
            'exponentSign' => NumberSign::NONE,
            'expectedMessage' => 'NumberFormat $exponentSign must be null unless $type is EXPONENTIAL.',
        ];

        yield 'infinity without a letter casing' => [
            'method' => 'asInfinity',
            'sign' => NumberSign::NONE,
            'splitByUnderscore' => false,
            'letterCase' => null,
            'exponentSign' => null,
            'expectedMessage' => 'NumberFormat $letterCase must not be null when $type is INFINITY.',
        ];

        yield 'infinity split by an underscore' => [
            'method' => 'asInfinity',
            'sign' => NumberSign::NONE,
            'splitByUnderscore' => true,
            'letterCase' => LetterCase::LOWERCASE,
            'exponentSign' => null,
            'expectedMessage' => 'NumberFormat $splitByUnderscore must be false when $type is INFINITY.',
        ];

        yield 'not a number with a sign' => [
            'method' => 'asNotANumber',
            'sign' => NumberSign::POSITIVE,
            'splitByUnderscore' => false,
            'letterCase' => LetterCase::LOWERCASE,
            'exponentSign' => null,
            'expectedMessage' => 'NumberFormat $sign must be NONE when $type is NOT_A_NUMBER.',
        ];

        yield 'not a number with an exponent sign' => [
            'method' => 'asNotANumber',
            'sign' => NumberSign::NONE,
            'splitByUnderscore' => false,
            'letterCase' => LetterCase::LOWERCASE,
            'exponentSign' => NumberSign::NEGATIVE,
            'expectedMessage' => 'NumberFormat $exponentSign must be null unless $type is EXPONENTIAL.',
        ];

        yield 'not a number without a letter casing' => [
            'method' => 'asNotANumber',
            'sign' => NumberSign::NONE,
            'splitByUnderscore' => false,
            'letterCase' => null,
            'exponentSign' => null,
            'expectedMessage' => 'NumberFormat $letterCase must not be null when $type is NOT_A_NUMBER.',
        ];

        yield 'not a number split by an underscore' => [
            'method' => 'asNotANumber',
            'sign' => NumberSign::NONE,
            'splitByUnderscore' => true,
            'letterCase' => LetterCase::LOWERCASE,
            'exponentSign' => null,
            'expectedMessage' => 'NumberFormat $splitByUnderscore must be false when $type is NOT_A_NUMBER.',
        ];
    }

    public function testWithSignReturnsANewFormatWithOnlyTheSignChanged(): void
    {
        $format = new NumberFormat()->withSplitByUnderscore(true);

        $changed = $format->withSign(NumberSign::NEGATIVE);

        $this->assertNotSame($format, $changed, 'withSign() should return a new format.');
        $this->assertSame(NumberSign::NEGATIVE, $changed->sign, 'withSign() should change the sign.');
        $this->assertSame(NumberType::INTEGER, $changed->type, 'withSign() should keep the type.');
        $this->assertTrue($changed->splitByUnderscore, 'withSign() should keep the underscore flag.');
        $this->assertNull($changed->letterCase, 'withSign() should keep the letter casing.');
        $this->assertNull($changed->exponentSign, 'withSign() should keep the exponent sign.');
        $this->assertSame(NumberSign::NONE, $format->sign, 'withSign() should leave the original format untouched.');
    }

    public function testAsFloatReturnsANewFormatWithOnlyTheTypeChanged(): void
    {
        $format = new NumberFormat()->withSign(NumberSign::NEGATIVE)->withSplitByUnderscore(true);

        $changed = $format->asFloat();

        $this->assertNotSame($format, $changed, 'asFloat() should return a new format.');
        $this->assertSame(NumberType::FLOAT, $changed->type, 'asFloat() should change the type.');
        $this->assertSame(NumberSign::NEGATIVE, $changed->sign, 'asFloat() should keep the sign.');
        $this->assertTrue($changed->splitByUnderscore, 'asFloat() should keep the underscore flag.');
        $this->assertNull($changed->letterCase, 'asFloat() should keep the letter casing.');
        $this->assertNull($changed->exponentSign, 'asFloat() should keep the exponent sign.');
        $this->assertSame(
            NumberType::INTEGER,
            $format->type,
            'asFloat() should leave the original format untouched.',
        );
    }

    public function testWithSplitByUnderscoreReturnsANewFormatWithOnlyTheUnderscoreFlagChanged(): void
    {
        $format = new NumberFormat()->asHexadecimal()->withLetterCase(LetterCase::UPPERCASE);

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
        $format = new NumberFormat()
            ->asHexadecimal()
            ->withSplitByUnderscore(true)
            ->withLetterCase(LetterCase::LOWERCASE)
        ;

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
        $format = new NumberFormat()
            ->asExponential()
            ->withSign(NumberSign::POSITIVE)
            ->withSplitByUnderscore(true)
            ->withLetterCase(LetterCase::UPPERCASE)
            ->withExponentSign(NumberSign::NONE)
        ;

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

    /**
     * @param 'asExponential'|'asFloat'|'asHexadecimal'|'asInfinity'|'asInteger'|'asNotANumber'|'asOctal' $method
     */
    #[DataProvider('provideAsCases')]
    public function testAs(
        NumberFormat $format,
        string $method,
        NumberType $expectedType,
        NumberSign $expectedSign,
        bool $expectedSplitByUnderscore,
        ?LetterCase $expectedLetterCase,
        ?NumberSign $expectedExponentSign,
    ): void {
        $changed = $format->{$method}();

        $this->assertSame($expectedType, $changed->type, 'The new format should carry the type of the method.');
        $this->assertSame(
            $expectedSign,
            $changed->sign,
            'The asX() methods should drop a sign the new type can not carry.',
        );
        $this->assertSame(
            $expectedSplitByUnderscore,
            $changed->splitByUnderscore,
            'The asX() methods should drop the underscore flag on a type without digits.',
        );
        $this->assertSame(
            $expectedLetterCase,
            $changed->letterCase,
            'The asX() methods should give the new type the letter casing it needs and drop the one it can not have.',
        );
        $this->assertSame(
            $expectedExponentSign,
            $changed->exponentSign,
            'The asX() methods should give the new type the exponent sign it needs and drop the one it can not have.',
        );
    }

    /**
     * @return iterable<string, array{
     *     format: NumberFormat,
     *     method: 'asExponential'|'asFloat'|'asHexadecimal'|'asInfinity'|'asInteger'|'asNotANumber'|'asOctal',
     *     expectedType: NumberType,
     *     expectedSign: NumberSign,
     *     expectedSplitByUnderscore: bool,
     *     expectedLetterCase: null|LetterCase,
     *     expectedExponentSign: null|NumberSign,
     * }>
     */
    public static function provideAsCases(): iterable
    {
        $integer = new NumberFormat()->withSign(NumberSign::NEGATIVE)->withSplitByUnderscore(true);

        $exponential = new NumberFormat()
            ->asExponential()
            ->withSign(NumberSign::POSITIVE)
            ->withSplitByUnderscore(true)
            ->withLetterCase(LetterCase::UPPERCASE)
            ->withExponentSign(NumberSign::NEGATIVE)
        ;

        $capitalizedInfinity = new NumberFormat()
            ->asInfinity()
            ->withSign(NumberSign::NEGATIVE)
            ->withLetterCase(LetterCase::CAPITALIZED)
        ;

        yield 'integer to float' => [
            'format' => $integer,
            'method' => 'asFloat',
            'expectedType' => NumberType::FLOAT,
            'expectedSign' => NumberSign::NEGATIVE,
            'expectedSplitByUnderscore' => true,
            'expectedLetterCase' => null,
            'expectedExponentSign' => null,
        ];

        yield 'integer to exponential' => [
            'format' => $integer,
            'method' => 'asExponential',
            'expectedType' => NumberType::EXPONENTIAL,
            'expectedSign' => NumberSign::NEGATIVE,
            'expectedSplitByUnderscore' => true,
            'expectedLetterCase' => LetterCase::LOWERCASE,
            'expectedExponentSign' => NumberSign::NONE,
        ];

        yield 'integer to octal' => [
            'format' => $integer,
            'method' => 'asOctal',
            'expectedType' => NumberType::OCTAL,
            'expectedSign' => NumberSign::NONE,
            'expectedSplitByUnderscore' => true,
            'expectedLetterCase' => null,
            'expectedExponentSign' => null,
        ];

        yield 'integer to hexadecimal' => [
            'format' => $integer,
            'method' => 'asHexadecimal',
            'expectedType' => NumberType::HEXADECIMAL,
            'expectedSign' => NumberSign::NONE,
            'expectedSplitByUnderscore' => true,
            'expectedLetterCase' => LetterCase::LOWERCASE,
            'expectedExponentSign' => null,
        ];

        yield 'integer to infinity' => [
            'format' => $integer,
            'method' => 'asInfinity',
            'expectedType' => NumberType::INFINITY,
            'expectedSign' => NumberSign::NEGATIVE,
            'expectedSplitByUnderscore' => false,
            'expectedLetterCase' => LetterCase::LOWERCASE,
            'expectedExponentSign' => null,
        ];

        yield 'integer to not a number' => [
            'format' => $integer,
            'method' => 'asNotANumber',
            'expectedType' => NumberType::NOT_A_NUMBER,
            'expectedSign' => NumberSign::NONE,
            'expectedSplitByUnderscore' => false,
            'expectedLetterCase' => LetterCase::LOWERCASE,
            'expectedExponentSign' => null,
        ];

        yield 'exponential to integer' => [
            'format' => $exponential,
            'method' => 'asInteger',
            'expectedType' => NumberType::INTEGER,
            'expectedSign' => NumberSign::POSITIVE,
            'expectedSplitByUnderscore' => true,
            'expectedLetterCase' => null,
            'expectedExponentSign' => null,
        ];

        yield 'exponential to hexadecimal keeps the letter casing' => [
            'format' => $exponential,
            'method' => 'asHexadecimal',
            'expectedType' => NumberType::HEXADECIMAL,
            'expectedSign' => NumberSign::NONE,
            'expectedSplitByUnderscore' => true,
            'expectedLetterCase' => LetterCase::UPPERCASE,
            'expectedExponentSign' => null,
        ];

        yield 'exponential to infinity keeps the letter casing' => [
            'format' => $exponential,
            'method' => 'asInfinity',
            'expectedType' => NumberType::INFINITY,
            'expectedSign' => NumberSign::POSITIVE,
            'expectedSplitByUnderscore' => false,
            'expectedLetterCase' => LetterCase::UPPERCASE,
            'expectedExponentSign' => null,
        ];

        yield 'exponential to not a number keeps the letter casing' => [
            'format' => $exponential,
            'method' => 'asNotANumber',
            'expectedType' => NumberType::NOT_A_NUMBER,
            'expectedSign' => NumberSign::NONE,
            'expectedSplitByUnderscore' => false,
            'expectedLetterCase' => LetterCase::UPPERCASE,
            'expectedExponentSign' => null,
        ];

        yield 'exponential to exponential keeps the exponent sign' => [
            'format' => $exponential,
            'method' => 'asExponential',
            'expectedType' => NumberType::EXPONENTIAL,
            'expectedSign' => NumberSign::POSITIVE,
            'expectedSplitByUnderscore' => true,
            'expectedLetterCase' => LetterCase::UPPERCASE,
            'expectedExponentSign' => NumberSign::NEGATIVE,
        ];

        yield 'hexadecimal to exponential keeps the letter casing' => [
            'format' => new NumberFormat()->asHexadecimal()->withLetterCase(LetterCase::UPPERCASE),
            'method' => 'asExponential',
            'expectedType' => NumberType::EXPONENTIAL,
            'expectedSign' => NumberSign::NONE,
            'expectedSplitByUnderscore' => false,
            'expectedLetterCase' => LetterCase::UPPERCASE,
            'expectedExponentSign' => NumberSign::NONE,
        ];

        yield 'exponential to float' => [
            'format' => $exponential,
            'method' => 'asFloat',
            'expectedType' => NumberType::FLOAT,
            'expectedSign' => NumberSign::POSITIVE,
            'expectedSplitByUnderscore' => true,
            'expectedLetterCase' => null,
            'expectedExponentSign' => null,
        ];

        yield 'capitalized infinity to exponential lowers the letter casing' => [
            'format' => $capitalizedInfinity,
            'method' => 'asExponential',
            'expectedType' => NumberType::EXPONENTIAL,
            'expectedSign' => NumberSign::NEGATIVE,
            'expectedSplitByUnderscore' => false,
            'expectedLetterCase' => LetterCase::LOWERCASE,
            'expectedExponentSign' => NumberSign::NONE,
        ];

        yield 'capitalized infinity to hexadecimal lowers the letter casing' => [
            'format' => $capitalizedInfinity,
            'method' => 'asHexadecimal',
            'expectedType' => NumberType::HEXADECIMAL,
            'expectedSign' => NumberSign::NONE,
            'expectedSplitByUnderscore' => false,
            'expectedLetterCase' => LetterCase::LOWERCASE,
            'expectedExponentSign' => null,
        ];

        yield 'capitalized infinity to not a number keeps the letter casing' => [
            'format' => $capitalizedInfinity,
            'method' => 'asNotANumber',
            'expectedType' => NumberType::NOT_A_NUMBER,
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
        $this->expectExceptionMessageIs($expectedMessage);

        $format->withSign(NumberSign::NEGATIVE);
    }

    /**
     * @return iterable<string, array{format: NumberFormat, expectedMessage: string}>
     */
    public static function provideWithSignValidatesTheNewCombinationCases(): iterable
    {
        yield 'octal' => [
            'format' => new NumberFormat()->asOctal(),
            'expectedMessage' => 'NumberFormat $sign must be NONE when $type is OCTAL.',
        ];

        yield 'hexadecimal' => [
            'format' => new NumberFormat()->asHexadecimal()->withLetterCase(LetterCase::LOWERCASE),
            'expectedMessage' => 'NumberFormat $sign must be NONE when $type is HEXADECIMAL.',
        ];

        yield 'not a number' => [
            'format' => new NumberFormat()->asNotANumber()->withLetterCase(LetterCase::LOWERCASE),
            'expectedMessage' => 'NumberFormat $sign must be NONE when $type is NOT_A_NUMBER.',
        ];
    }

    #[DataProvider('provideWithSplitByUnderscoreValidatesTheNewCombinationCases')]
    public function testWithSplitByUnderscoreValidatesTheNewCombination(
        NumberFormat $format,
        string $expectedMessage,
    ): void {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs($expectedMessage);

        $format->withSplitByUnderscore(true);
    }

    /**
     * @return iterable<string, array{format: NumberFormat, expectedMessage: string}>
     */
    public static function provideWithSplitByUnderscoreValidatesTheNewCombinationCases(): iterable
    {
        yield 'infinity' => [
            'format' => new NumberFormat()
                ->asInfinity()
                ->withSign(NumberSign::NEGATIVE)
                ->withLetterCase(LetterCase::LOWERCASE),
            'expectedMessage' => 'NumberFormat $splitByUnderscore must be false when $type is INFINITY.',
        ];

        yield 'not a number' => [
            'format' => new NumberFormat()->asNotANumber()->withLetterCase(LetterCase::LOWERCASE),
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
        $this->expectExceptionMessageIs($expectedMessage);

        $format->withLetterCase($letterCase);
    }

    /**
     * @return iterable<string, array{format: NumberFormat, letterCase: null|LetterCase, expectedMessage: string}>
     */
    public static function provideWithLetterCaseValidatesTheNewCombinationCases(): iterable
    {
        yield 'a casing on an integer' => [
            'format' => new NumberFormat(),
            'letterCase' => LetterCase::UPPERCASE,
            'expectedMessage' => 'NumberFormat $letterCase must be null when $type is INTEGER.',
        ];

        yield 'a casing on a float' => [
            'format' => new NumberFormat()->asFloat(),
            'letterCase' => LetterCase::LOWERCASE,
            'expectedMessage' => 'NumberFormat $letterCase must be null when $type is FLOAT.',
        ];

        yield 'a casing on an octal' => [
            'format' => new NumberFormat()->asOctal(),
            'letterCase' => LetterCase::UPPERCASE,
            'expectedMessage' => 'NumberFormat $letterCase must be null when $type is OCTAL.',
        ];

        yield 'no casing on a hexadecimal' => [
            'format' => new NumberFormat()->asHexadecimal()->withLetterCase(LetterCase::UPPERCASE),
            'letterCase' => null,
            'expectedMessage' => 'NumberFormat $letterCase must not be null when $type is HEXADECIMAL.',
        ];

        yield 'a capitalized casing on a hexadecimal' => [
            'format' => new NumberFormat()->asHexadecimal()->withLetterCase(LetterCase::UPPERCASE),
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
        $this->expectExceptionMessageIs($expectedMessage);

        $format->withExponentSign($exponentSign);
    }

    /**
     * @return iterable<string, array{format: NumberFormat, exponentSign: null|NumberSign, expectedMessage: string}>
     */
    public static function provideWithExponentSignValidatesTheNewCombinationCases(): iterable
    {
        yield 'an exponent sign on a float' => [
            'format' => new NumberFormat()->asFloat()->withSign(NumberSign::NEGATIVE),
            'exponentSign' => NumberSign::NEGATIVE,
            'expectedMessage' => 'NumberFormat $exponentSign must be null unless $type is EXPONENTIAL.',
        ];

        yield 'no exponent sign on an exponential' => [
            'format' => new NumberFormat()
                ->asExponential()
                ->withLetterCase(LetterCase::LOWERCASE)
                ->withExponentSign(NumberSign::NEGATIVE),
            'exponentSign' => null,
            'expectedMessage' => 'NumberFormat $exponentSign must not be null when $type is EXPONENTIAL.',
        ];
    }

    public function testARejectedChangeLeavesTheOriginalFormatUntouched(): void
    {
        $format = new NumberFormat()
            ->asHexadecimal()
            ->withSplitByUnderscore(true)
            ->withLetterCase(LetterCase::UPPERCASE)
        ;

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
        $float = new NumberFormat()->asFloat()->withSign(NumberSign::NEGATIVE);

        $exponential = $float->asExponential();

        $this->assertSame(NumberType::EXPONENTIAL, $exponential->type, 'asExponential() should change the type.');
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
