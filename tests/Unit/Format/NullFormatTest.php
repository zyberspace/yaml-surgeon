<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\Format;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Enum\LetterCase;
use YamlSurgeon\Enum\NullType;
use YamlSurgeon\Format\NullFormat;

/**
 * @internal
 */
#[CoversClass(NullFormat::class)]
final class NullFormatTest extends TestCase
{
    public function testDefaultValues(): void
    {
        $format = new NullFormat();

        $this->assertSame(NullType::WORD, $format->type, 'A new null should be written as a word.');
        $this->assertSame(LetterCase::LOWERCASE, $format->letterCase, 'A new null should be written in lowercase.');
    }

    /**
     * @param 'asEmpty'|'asTilde'|'asWord' $method
     */
    #[DataProvider('provideValidCombinationCases')]
    public function testValidCombination(string $method, ?LetterCase $letterCase): void
    {
        $format = new NullFormat()->{$method}()->withLetterCase($letterCase);

        $this->assertSame(
            $letterCase,
            $format->letterCase,
            'The format should keep the letter casing it was given.',
        );
    }

    /**
     * @return iterable<string, array{method: 'asEmpty'|'asTilde'|'asWord', letterCase: null|LetterCase}>
     */
    public static function provideValidCombinationCases(): iterable
    {
        yield 'empty' => [
            'method' => 'asEmpty',
            'letterCase' => null,
        ];

        yield 'tilde' => [
            'method' => 'asTilde',
            'letterCase' => null,
        ];

        yield 'lowercase word' => [
            'method' => 'asWord',
            'letterCase' => LetterCase::LOWERCASE,
        ];

        yield 'capitalized word' => [
            'method' => 'asWord',
            'letterCase' => LetterCase::CAPITALIZED,
        ];

        yield 'uppercase word' => [
            'method' => 'asWord',
            'letterCase' => LetterCase::UPPERCASE,
        ];
    }

    /**
     * @param 'asEmpty'|'asTilde'|'asWord' $method
     */
    #[DataProvider('provideInvalidCombinationThrowsCases')]
    public function testInvalidCombinationThrows(
        string $method,
        ?LetterCase $letterCase,
        string $expectedMessage,
    ): void {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs($expectedMessage);

        new NullFormat()->{$method}()->withLetterCase($letterCase);
    }

    /**
     * @return iterable<string, array{
     *     method: 'asEmpty'|'asTilde'|'asWord',
     *     letterCase: null|LetterCase,
     *     expectedMessage: string,
     * }>
     */
    public static function provideInvalidCombinationThrowsCases(): iterable
    {
        yield 'empty with a letter casing' => [
            'method' => 'asEmpty',
            'letterCase' => LetterCase::LOWERCASE,
            'expectedMessage' => 'NullFormat $letterCase must be null when $type is EMPTY.',
        ];

        yield 'tilde with a letter casing' => [
            'method' => 'asTilde',
            'letterCase' => LetterCase::UPPERCASE,
            'expectedMessage' => 'NullFormat $letterCase must be null when $type is TILDE.',
        ];

        yield 'word without a letter casing' => [
            'method' => 'asWord',
            'letterCase' => null,
            'expectedMessage' => 'NullFormat $letterCase must not be null when $type is WORD.',
        ];
    }

    /**
     * @param 'asEmpty'|'asTilde'|'asWord' $method
     */
    #[DataProvider('provideAsCases')]
    public function testAs(
        NullFormat $format,
        string $method,
        NullType $expectedType,
        ?LetterCase $expectedLetterCase,
    ): void {
        $changed = $format->{$method}();

        $this->assertNotSame($format, $changed, 'The asX() methods should return a new format.');
        $this->assertSame($expectedType, $changed->type, 'The new format should carry the type of the method.');
        $this->assertSame(
            $expectedLetterCase,
            $changed->letterCase,
            'The asX() methods should give the new type the letter casing it needs and drop the one it can not have.',
        );
    }

    /**
     * @return iterable<string, array{
     *     format: NullFormat,
     *     method: 'asEmpty'|'asTilde'|'asWord',
     *     expectedType: NullType,
     *     expectedLetterCase: null|LetterCase,
     * }>
     */
    public static function provideAsCases(): iterable
    {
        yield 'word to empty' => [
            'format' => new NullFormat()->withLetterCase(LetterCase::UPPERCASE),
            'method' => 'asEmpty',
            'expectedType' => NullType::EMPTY,
            'expectedLetterCase' => null,
        ];

        yield 'word to tilde' => [
            'format' => new NullFormat()->withLetterCase(LetterCase::UPPERCASE),
            'method' => 'asTilde',
            'expectedType' => NullType::TILDE,
            'expectedLetterCase' => null,
        ];

        yield 'empty to word' => [
            'format' => new NullFormat()->asEmpty()->withLetterCase(null),
            'method' => 'asWord',
            'expectedType' => NullType::WORD,
            'expectedLetterCase' => LetterCase::LOWERCASE,
        ];

        yield 'word to word keeps the letter casing' => [
            'format' => new NullFormat()->withLetterCase(LetterCase::CAPITALIZED),
            'method' => 'asWord',
            'expectedType' => NullType::WORD,
            'expectedLetterCase' => LetterCase::CAPITALIZED,
        ];
    }

    public function testWithLetterCaseReturnsANewFormatWithOnlyTheLetterCaseChanged(): void
    {
        $format = new NullFormat();

        $changed = $format->withLetterCase(LetterCase::UPPERCASE);

        $this->assertNotSame($format, $changed, 'withLetterCase() should return a new format.');
        $this->assertSame(LetterCase::UPPERCASE, $changed->letterCase, 'withLetterCase() should change the casing.');
        $this->assertSame(NullType::WORD, $changed->type, 'withLetterCase() should keep the type.');
        $this->assertSame(
            LetterCase::LOWERCASE,
            $format->letterCase,
            'withLetterCase() should leave the original format untouched.',
        );
    }

    public function testWithLetterCaseValidatesTheNewCombination(): void
    {
        $format = new NullFormat()->asTilde()->withLetterCase(null);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs('NullFormat $letterCase must be null when $type is TILDE.');

        $format->withLetterCase(LetterCase::LOWERCASE);
    }
}
