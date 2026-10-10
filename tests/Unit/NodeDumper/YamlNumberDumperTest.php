<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\NodeDumper;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Enum\LetterCase;
use YamlSurgeon\Enum\LineBreak;
use YamlSurgeon\Enum\NumberSign;
use YamlSurgeon\Enum\NumberType;
use YamlSurgeon\Exception\DumperException;
use YamlSurgeon\Format\NumberFormat;
use YamlSurgeon\Node\Comment;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlNumber;
use YamlSurgeon\NodeDumper\YamlNumberDumper;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversClass(YamlNumberDumper::class)]
#[UsesClass(NumberFormat::class)]
final class YamlNumberDumperTest extends TestCase
{
    public function testWillDump(): void
    {
        $this->assertSame(YamlNumber::class, new YamlNumberDumper()->willDump());
    }

    public function testDumpCopiesAnUnchangedNumberFromItsSource(): void
    {
        $yaml = $this->createMock(YamlReference::class);
        new \ReflectionProperty(YamlReference::class, 'start')->setValue($yaml, 0);
        $yaml->expects($this->once())->method('lines')->willReturn(["0x1A # c\n"]);

        $node = $this->createStub(YamlNumber::class);
        new \ReflectionProperty(YamlNode::class, 'yaml')->setValue($node, $yaml);
        new \ReflectionProperty(YamlNode::class, 'originalParent')->setValue($node, null);

        $this->assertSame(
            ["  0x1A # c\n"],
            iterator_to_array(new YamlNumberDumper()->dump($node, false, LineBreak::LF, 2), false),
            'An unchanged number should be copied from its source, moved to its indentation.',
        );
    }

    public function testDumpCopiesFromTheStartOfALineByDefault(): void
    {
        $yaml = $this->createMock(YamlReference::class);
        new \ReflectionProperty(YamlReference::class, 'start')->setValue($yaml, 0);
        $yaml->expects($this->once())->method('lines')->willReturn(["  0x1A # c\n"]);

        $node = $this->createStub(YamlNumber::class);
        new \ReflectionProperty(YamlNode::class, 'yaml')->setValue($node, $yaml);
        new \ReflectionProperty(YamlNode::class, 'originalParent')->setValue($node, null);

        $this->assertSame(
            ["  0x1A # c\n"],
            iterator_to_array(new YamlNumberDumper()->dump($node, false), false),
            'Without a position, an unchanged number should be copied as it sits at the start of a line.',
        );
    }

    #[DataProvider('provideDumpRegeneratesTheNumberCases')]
    public function testDumpRegeneratesTheNumber(NumberFormat $format, float|int $data, string $expectedYaml): void
    {
        $node = $this->createStub(YamlNumber::class);
        $reflection = new \ReflectionObject($node);
        $reflection->getProperty('yaml')->setValue($node, null);
        $reflection->getProperty('lineComment')->setRawValue($node, null);
        $reflection->getProperty('trailingComment')->setRawValue($node, null);
        $reflection->getProperty('data')->setRawValue($node, $data);
        $reflection->getProperty('format')->setRawValue($node, $format);

        $this->assertSame(
            [$expectedYaml],
            iterator_to_array(new YamlNumberDumper()->dump($node, false), false),
            'A number without a source should be written in the spelling of its format.',
        );
    }

    /**
     * @return iterable<string, array{format: NumberFormat, data: float|int, expectedYaml: string}>
     */
    public static function provideDumpRegeneratesTheNumberCases(): iterable
    {
        yield 'integer' => [
            'format' => new NumberFormat(NumberType::INTEGER, NumberSign::NONE, false, null, null),
            'data' => 123,
            'expectedYaml' => '123',
        ];

        yield 'negative integer' => [
            'format' => new NumberFormat(NumberType::INTEGER, NumberSign::NEGATIVE, false, null, null),
            'data' => -123,
            'expectedYaml' => '-123',
        ];

        yield 'positive integer' => [
            'format' => new NumberFormat(NumberType::INTEGER, NumberSign::POSITIVE, false, null, null),
            'data' => 123,
            'expectedYaml' => '+123',
        ];

        yield 'negative zero' => [
            'format' => new NumberFormat(NumberType::INTEGER, NumberSign::NEGATIVE, false, null, null),
            'data' => 0,
            'expectedYaml' => '-0',
        ];

        yield 'smallest integer' => [
            'format' => new NumberFormat(NumberType::INTEGER, NumberSign::NEGATIVE, false, null, null),
            'data' => PHP_INT_MIN,
            'expectedYaml' => '-9223372036854775808',
        ];

        yield 'integer past PHP\'s range' => [
            'format' => new NumberFormat(NumberType::INTEGER, NumberSign::NONE, false, null, null),
            'data' => 1.0E+20,
            'expectedYaml' => '100000000000000000000',
        ];

        yield 'integer past PHP\'s range below zero' => [
            'format' => new NumberFormat(NumberType::INTEGER, NumberSign::NEGATIVE, false, null, null),
            'data' => -1.0E+20,
            'expectedYaml' => '-100000000000000000000',
        ];

        yield 'integer split by underscores' => [
            'format' => new NumberFormat(NumberType::INTEGER, NumberSign::NONE, true, null, null),
            'data' => 1234567,
            'expectedYaml' => '1_234_567',
        ];

        yield 'integer of three digits split by underscores' => [
            'format' => new NumberFormat(NumberType::INTEGER, NumberSign::NONE, true, null, null),
            'data' => 123,
            'expectedYaml' => '123',
        ];

        yield 'octal' => [
            'format' => new NumberFormat(NumberType::OCTAL, NumberSign::NONE, false, null, null),
            'data' => 12,
            'expectedYaml' => '0o14',
        ];

        yield 'octal split by underscores' => [
            'format' => new NumberFormat(NumberType::OCTAL, NumberSign::NONE, true, null, null),
            'data' => 4095,
            'expectedYaml' => '0o7_777',
        ];

        yield 'octal past PHP\'s range' => [
            'format' => new NumberFormat(NumberType::OCTAL, NumberSign::NONE, false, null, null),
            'data' => 4.722366482869645E+21,
            'expectedYaml' => '0o1000000000000000000000000',
        ];

        yield 'lowercase hexadecimal' => [
            'format' => new NumberFormat(NumberType::HEXADECIMAL, NumberSign::NONE, false, LetterCase::LOWERCASE, null),
            'data' => 26,
            'expectedYaml' => '0x1a',
        ];

        yield 'uppercase hexadecimal' => [
            'format' => new NumberFormat(NumberType::HEXADECIMAL, NumberSign::NONE, false, LetterCase::UPPERCASE, null),
            'data' => 26,
            'expectedYaml' => '0x1A',
        ];

        yield 'hexadecimal split by underscores' => [
            'format' => new NumberFormat(NumberType::HEXADECIMAL, NumberSign::NONE, true, LetterCase::UPPERCASE, null),
            'data' => 1048575,
            'expectedYaml' => '0xF_FFFF',
        ];

        yield 'hexadecimal past PHP\'s range' => [
            'format' => new NumberFormat(NumberType::HEXADECIMAL, NumberSign::NONE, false, LetterCase::LOWERCASE, null),
            'data' => 1.8446744073709552E+19,
            'expectedYaml' => '0x10000000000000000',
        ];

        yield 'hexadecimal past PHP\'s range with a letter digit' => [
            'format' => new NumberFormat(NumberType::HEXADECIMAL, NumberSign::NONE, false, LetterCase::LOWERCASE, null),
            'data' => 18446744073709613056.0,
            'expectedYaml' => '0x1000000000000f000',
        ];

        yield 'float' => [
            'format' => new NumberFormat(NumberType::FLOAT, NumberSign::NONE, false, null, null),
            'data' => 12.3,
            'expectedYaml' => '12.3',
        ];

        yield 'negative float' => [
            'format' => new NumberFormat(NumberType::FLOAT, NumberSign::NEGATIVE, false, null, null),
            'data' => -12.3,
            'expectedYaml' => '-12.3',
        ];

        yield 'positive float' => [
            'format' => new NumberFormat(NumberType::FLOAT, NumberSign::POSITIVE, false, null, null),
            'data' => 12.3,
            'expectedYaml' => '+12.3',
        ];

        yield 'float without a fraction' => [
            'format' => new NumberFormat(NumberType::FLOAT, NumberSign::NONE, false, null, null),
            'data' => 3.0,
            'expectedYaml' => '3.0',
        ];

        yield 'float below one' => [
            'format' => new NumberFormat(NumberType::FLOAT, NumberSign::NONE, false, null, null),
            'data' => 0.5,
            'expectedYaml' => '0.5',
        ];

        yield 'float below a tenth' => [
            'format' => new NumberFormat(NumberType::FLOAT, NumberSign::NONE, false, null, null),
            'data' => 0.001,
            'expectedYaml' => '0.001',
        ];

        yield 'float below a tenth with several digits' => [
            'format' => new NumberFormat(NumberType::FLOAT, NumberSign::NONE, false, null, null),
            'data' => 0.0015,
            'expectedYaml' => '0.0015',
        ];

        yield 'float with the fewest digits that read back as it' => [
            'format' => new NumberFormat(NumberType::FLOAT, NumberSign::NONE, false, null, null),
            'data' => 0.1 + 0.2,
            'expectedYaml' => '0.30000000000000004',
        ];

        yield 'float var_export() writes with a positive exponent' => [
            'format' => new NumberFormat(NumberType::FLOAT, NumberSign::NONE, false, null, null),
            'data' => 1.0E+20,
            'expectedYaml' => '100000000000000000000.0',
        ];

        yield 'float var_export() writes with a negative exponent' => [
            'format' => new NumberFormat(NumberType::FLOAT, NumberSign::NONE, false, null, null),
            'data' => 1.5E-7,
            'expectedYaml' => '0.00000015',
        ];

        yield 'float zero' => [
            'format' => new NumberFormat(NumberType::FLOAT, NumberSign::NONE, false, null, null),
            'data' => 0.0,
            'expectedYaml' => '0.0',
        ];

        yield 'negative float zero' => [
            'format' => new NumberFormat(NumberType::FLOAT, NumberSign::NEGATIVE, false, null, null),
            'data' => -0.0,
            'expectedYaml' => '-0.0',
        ];

        yield 'float split by underscores' => [
            'format' => new NumberFormat(NumberType::FLOAT, NumberSign::NONE, true, null, null),
            'data' => 1234567.891234,
            'expectedYaml' => '1_234_567.891_234',
        ];

        yield 'exponential' => [
            'format' => new NumberFormat(
                NumberType::EXPONENTIAL,
                NumberSign::NONE,
                false,
                LetterCase::LOWERCASE,
                NumberSign::NONE,
            ),
            'data' => 1000.0,
            'expectedYaml' => '1e3',
        ];

        yield 'uppercase exponential' => [
            'format' => new NumberFormat(
                NumberType::EXPONENTIAL,
                NumberSign::NONE,
                false,
                LetterCase::UPPERCASE,
                NumberSign::NONE,
            ),
            'data' => 1000.0,
            'expectedYaml' => '1E3',
        ];

        yield 'exponential with a positive exponent sign' => [
            'format' => new NumberFormat(
                NumberType::EXPONENTIAL,
                NumberSign::NONE,
                false,
                LetterCase::LOWERCASE,
                NumberSign::POSITIVE,
            ),
            'data' => 1000.0,
            'expectedYaml' => '1e+3',
        ];

        yield 'exponential with a negative exponent' => [
            'format' => new NumberFormat(
                NumberType::EXPONENTIAL,
                NumberSign::NONE,
                false,
                LetterCase::LOWERCASE,
                NumberSign::NONE,
            ),
            'data' => 0.001,
            'expectedYaml' => '1e-3',
        ];

        yield 'exponential with a positive exponent sign and a negative exponent' => [
            'format' => new NumberFormat(
                NumberType::EXPONENTIAL,
                NumberSign::NONE,
                false,
                LetterCase::LOWERCASE,
                NumberSign::POSITIVE,
            ),
            'data' => 0.001,
            'expectedYaml' => '1e-3',
        ];

        yield 'exponential with a fraction' => [
            'format' => new NumberFormat(
                NumberType::EXPONENTIAL,
                NumberSign::NEGATIVE,
                false,
                LetterCase::LOWERCASE,
                NumberSign::NEGATIVE,
            ),
            'data' => -0.0015,
            'expectedYaml' => '-1.5e-3',
        ];

        yield 'exponential of a number from one to ten' => [
            'format' => new NumberFormat(
                NumberType::EXPONENTIAL,
                NumberSign::NONE,
                false,
                LetterCase::LOWERCASE,
                NumberSign::NEGATIVE,
            ),
            'data' => 1.5,
            'expectedYaml' => '1.5e0',
        ];

        yield 'exponential zero' => [
            'format' => new NumberFormat(
                NumberType::EXPONENTIAL,
                NumberSign::NONE,
                false,
                LetterCase::LOWERCASE,
                NumberSign::NONE,
            ),
            'data' => 0.0,
            'expectedYaml' => '0e0',
        ];

        yield 'exponential var_export() writes with an exponent' => [
            'format' => new NumberFormat(
                NumberType::EXPONENTIAL,
                NumberSign::NONE,
                false,
                LetterCase::LOWERCASE,
                NumberSign::NONE,
            ),
            'data' => 1.0E+25,
            'expectedYaml' => '1e25',
        ];

        yield 'exponential split by underscores' => [
            'format' => new NumberFormat(
                NumberType::EXPONENTIAL,
                NumberSign::NONE,
                true,
                LetterCase::LOWERCASE,
                NumberSign::NONE,
            ),
            'data' => 1234567.0,
            'expectedYaml' => '1.234_567e6',
        ];

        yield 'lowercase infinity' => [
            'format' => new NumberFormat(NumberType::INFINITY, NumberSign::NONE, false, LetterCase::LOWERCASE, null),
            'data' => INF,
            'expectedYaml' => '.inf',
        ];

        yield 'capitalized infinity' => [
            'format' => new NumberFormat(NumberType::INFINITY, NumberSign::NONE, false, LetterCase::CAPITALIZED, null),
            'data' => INF,
            'expectedYaml' => '.Inf',
        ];

        yield 'uppercase infinity' => [
            'format' => new NumberFormat(NumberType::INFINITY, NumberSign::NONE, false, LetterCase::UPPERCASE, null),
            'data' => INF,
            'expectedYaml' => '.INF',
        ];

        yield 'negative infinity' => [
            'format' => new NumberFormat(
                NumberType::INFINITY,
                NumberSign::NEGATIVE,
                false,
                LetterCase::LOWERCASE,
                null,
            ),
            'data' => -INF,
            'expectedYaml' => '-.inf',
        ];

        yield 'positive infinity' => [
            'format' => new NumberFormat(
                NumberType::INFINITY,
                NumberSign::POSITIVE,
                false,
                LetterCase::UPPERCASE,
                null,
            ),
            'data' => INF,
            'expectedYaml' => '+.INF',
        ];

        yield 'lowercase not a number' => [
            'format' => new NumberFormat(
                NumberType::NOT_A_NUMBER,
                NumberSign::NONE,
                false,
                LetterCase::LOWERCASE,
                null,
            ),
            'data' => NAN,
            'expectedYaml' => '.nan',
        ];

        yield 'capitalized not a number' => [
            'format' => new NumberFormat(
                NumberType::NOT_A_NUMBER,
                NumberSign::NONE,
                false,
                LetterCase::CAPITALIZED,
                null,
            ),
            'data' => NAN,
            'expectedYaml' => '.NaN',
        ];

        yield 'uppercase not a number' => [
            'format' => new NumberFormat(
                NumberType::NOT_A_NUMBER,
                NumberSign::NONE,
                false,
                LetterCase::UPPERCASE,
                null,
            ),
            'data' => NAN,
            'expectedYaml' => '.NAN',
        ];
    }

    public function testDumpRegeneratesAChangedNumber(): void
    {
        $yaml = $this->createMock(YamlReference::class);
        $yaml->expects($this->never())->method('lines');

        $node = $this->createStub(YamlNumber::class);
        $reflection = new \ReflectionObject($node);
        $reflection->getProperty('yaml')->setValue($node, $yaml);
        $reflection->getProperty('wasChanged')->setValue($node, true);
        $reflection->getProperty('lineComment')->setRawValue($node, null);
        $reflection->getProperty('trailingComment')->setRawValue($node, null);
        $reflection->getProperty('data')->setRawValue($node, 1);
        $reflection->getProperty('format')->setRawValue(
            $node,
            new NumberFormat(NumberType::INTEGER, NumberSign::NONE, false, null, null),
        );

        $this->assertSame(
            ['1'],
            iterator_to_array(new YamlNumberDumper()->dump($node, false), false),
            'A changed number should be regenerated instead of copied.',
        );
    }

    public function testDumpRegeneratesAnUnchangedNumberWhenForced(): void
    {
        $yaml = $this->createMock(YamlReference::class);
        $yaml->expects($this->never())->method('lines');

        $node = $this->createStub(YamlNumber::class);
        $reflection = new \ReflectionObject($node);
        $reflection->getProperty('yaml')->setValue($node, $yaml);
        $reflection->getProperty('lineComment')->setRawValue($node, null);
        $reflection->getProperty('trailingComment')->setRawValue($node, null);
        $reflection->getProperty('data')->setRawValue($node, 1);
        $reflection->getProperty('format')->setRawValue(
            $node,
            new NumberFormat(NumberType::INTEGER, NumberSign::NONE, false, null, null),
        );

        $this->assertSame(
            ['1'],
            iterator_to_array(new YamlNumberDumper()->dump($node, true), false),
            'A forced dump should regenerate an unchanged number.',
        );
    }

    #[DataProvider('provideDumpThrowsForANumberWithACommentCases')]
    public function testDumpThrowsForANumberWithAComment(bool $hasLineComment, bool $hasTrailingComment): void
    {
        $node = $this->createStub(YamlNumber::class);
        $reflection = new \ReflectionObject($node);
        $reflection->getProperty('yaml')->setValue($node, null);
        $reflection->getProperty('lineComment')->setRawValue(
            $node,
            $hasLineComment ? $this->createStub(Comment::class) : null,
        );
        $reflection->getProperty('trailingComment')->setRawValue(
            $node,
            $hasTrailingComment ? $this->createStub(Comment::class) : null,
        );
        $reflection->getProperty('data')->setRawValue($node, 1);
        $reflection->getProperty('format')->setRawValue(
            $node,
            new NumberFormat(NumberType::INTEGER, NumberSign::NONE, false, null, null),
        );

        $this->expectException(DumperException::class);
        $this->expectExceptionMessage('Not implemented.');

        iterator_to_array(new YamlNumberDumper()->dump($node, false), false);
    }

    /**
     * @return iterable<string, array{hasLineComment: bool, hasTrailingComment: bool}>
     */
    public static function provideDumpThrowsForANumberWithACommentCases(): iterable
    {
        yield 'line comment' => ['hasLineComment' => true, 'hasTrailingComment' => false];

        yield 'trailing comment' => ['hasLineComment' => false, 'hasTrailingComment' => true];
    }
}
