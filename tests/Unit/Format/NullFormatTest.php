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

    #[DataProvider('provideValidCombinationCases')]
    public function testValidCombination(NullType $type, ?LetterCase $letterCase): void
    {
        $format = new NullFormat()->withType($type)->withLetterCase($letterCase);

        $this->assertSame($type, $format->type, 'The format should keep the type it was given.');
        $this->assertSame(
            $letterCase,
            $format->letterCase,
            'The format should keep the letter casing it was given.',
        );
    }

    /**
     * @return iterable<string, array{type: NullType, letterCase: null|LetterCase}>
     */
    public static function provideValidCombinationCases(): iterable
    {
        yield 'empty' => ['type' => NullType::EMPTY, 'letterCase' => null];

        yield 'tilde' => ['type' => NullType::TILDE, 'letterCase' => null];

        yield 'lowercase word' => ['type' => NullType::WORD, 'letterCase' => LetterCase::LOWERCASE];

        yield 'capitalized word' => ['type' => NullType::WORD, 'letterCase' => LetterCase::CAPITALIZED];

        yield 'uppercase word' => ['type' => NullType::WORD, 'letterCase' => LetterCase::UPPERCASE];
    }

    #[DataProvider('provideInvalidCombinationThrowsCases')]
    public function testInvalidCombinationThrows(
        NullType $type,
        ?LetterCase $letterCase,
        string $expectedMessage,
    ): void {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($expectedMessage);

        new NullFormat()->withType($type)->withLetterCase($letterCase);
    }

    /**
     * @return iterable<string, array{type: NullType, letterCase: null|LetterCase, expectedMessage: string}>
     */
    public static function provideInvalidCombinationThrowsCases(): iterable
    {
        yield 'empty with a letter casing' => [
            'type' => NullType::EMPTY,
            'letterCase' => LetterCase::LOWERCASE,
            'expectedMessage' => 'NullFormat $letterCase must be null when $type is EMPTY.',
        ];

        yield 'tilde with a letter casing' => [
            'type' => NullType::TILDE,
            'letterCase' => LetterCase::UPPERCASE,
            'expectedMessage' => 'NullFormat $letterCase must be null when $type is TILDE.',
        ];

        yield 'word without a letter casing' => [
            'type' => NullType::WORD,
            'letterCase' => null,
            'expectedMessage' => 'NullFormat $letterCase must not be null when $type is WORD.',
        ];
    }

    #[DataProvider('provideWithTypeNormalizesTheLetterCaseCases')]
    public function testWithTypeNormalizesTheLetterCase(
        NullFormat $format,
        NullType $type,
        ?LetterCase $expectedLetterCase,
    ): void {
        $changed = $format->withType($type);

        $this->assertNotSame($format, $changed, 'withType() should return a new format.');
        $this->assertSame($type, $changed->type, 'withType() should change the type.');
        $this->assertSame(
            $expectedLetterCase,
            $changed->letterCase,
            'withType() should give the new type the letter casing it needs and drop the one it can not have.',
        );
    }

    /**
     * @return iterable<string, array{format: NullFormat, type: NullType, expectedLetterCase: null|LetterCase}>
     */
    public static function provideWithTypeNormalizesTheLetterCaseCases(): iterable
    {
        yield 'word to empty' => [
            'format' => new NullFormat()->withLetterCase(LetterCase::UPPERCASE),
            'type' => NullType::EMPTY,
            'expectedLetterCase' => null,
        ];

        yield 'word to tilde' => [
            'format' => new NullFormat()->withLetterCase(LetterCase::UPPERCASE),
            'type' => NullType::TILDE,
            'expectedLetterCase' => null,
        ];

        yield 'empty to word' => [
            'format' => new NullFormat()->withType(NullType::EMPTY)->withLetterCase(null),
            'type' => NullType::WORD,
            'expectedLetterCase' => LetterCase::LOWERCASE,
        ];

        yield 'word to word keeps the letter casing' => [
            'format' => new NullFormat()->withLetterCase(LetterCase::CAPITALIZED),
            'type' => NullType::WORD,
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
        $format = new NullFormat()->withType(NullType::TILDE)->withLetterCase(null);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('NullFormat $letterCase must be null when $type is TILDE.');

        $format->withLetterCase(LetterCase::LOWERCASE);
    }
}
