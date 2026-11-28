<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\NodeParser;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\Runtime\PropertyHook;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Enum\LetterCase;
use YamlSurgeon\Enum\NumberSign;
use YamlSurgeon\Enum\NumberType;
use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Format\NumberFormat;
use YamlSurgeon\Format\StringFormat;
use YamlSurgeon\Node\LineComment;
use YamlSurgeon\Node\Tag;
use YamlSurgeon\Node\TrailingComment;
use YamlSurgeon\Node\YamlNumber;
use YamlSurgeon\Node\YamlString;
use YamlSurgeon\NodeParser\AbstractNodeParser;
use YamlSurgeon\NodeParser\DefaultPriority;
use YamlSurgeon\NodeParser\NodeParserCollection;
use YamlSurgeon\NodeParser\NodeParserInterface;
use YamlSurgeon\NodeParser\YamlNumberParser;
use YamlSurgeon\YamlDataHolder;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversClass(YamlNumberParser::class)]
#[UsesClass(LineComment::class)]
#[UsesClass(TrailingComment::class)]
#[UsesClass(YamlDataHolder::class)]
#[UsesClass(YamlReference::class)]
#[UsesClass(YamlNumber::class)]
#[UsesClass(NumberFormat::class)]
#[UsesClass(ParserException::class)]
#[UsesClass(Tag::class)]
#[UsesClass(StringFormat::class)]
final class YamlNumberParserTest extends TestCase
{
    use CreateYamlTrait;

    public function testImplementsNodeParserInterface(): void
    {
        $parser = new YamlNumberParser();

        $this->assertInstanceOf(NodeParserInterface::class, $parser);
    }

    public function testGetPriority(): void
    {
        $this->assertSame(DefaultPriority::NUMBER_PARSER, new YamlNumberParser()->getPriority());
    }

    public function testSupports(): void
    {
        $parser = new YamlNumberParser();

        $this->assertTrue(
            $parser->supports($this->createYaml('23')),
            'Integer value should be interpreted as number',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml('23   ')),
            'Integer value with trailing spaces should be interpreted as number'
        );

        $yamlTest = $this->createYaml('   23');
        $this->assertTrue(
            $parser->supports($yamlTest),
            'Integer value with leading spaces should be interpreted as number',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml('12_3_4')),
            'Integer value with underscores should be interpreted as number',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml('24.0')),
            'Float value should be interpreted as number',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml('24.021')),
            'Float value with more than one decimal point should be interpreted as number',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml('24.0   ')),
            'Float value with trailing spaces should be interpreted as number'
        );

        $this->assertTrue(
            $parser->supports($this->createYaml('24.921   ')),
            'Float value with mor than one decimal pont and  trailing spaces should be interpreted as number'
        );

        $this->assertTrue(
            $parser->supports($this->createYaml('   24.0')),
            'Float value with leading spaces should be interpreted as number',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml('1_2.03_4_5')),
            'Float value with underscores should be interpreted as number',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml('1_')),
            'Integer value with a trailing underscore should be interpreted as number',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml('1__2')),
            'Integer value with repeated underscores should be interpreted as number',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml('.5')),
            'Float value without a leading digit should be interpreted as number',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml('.5_')),
            'Float value without a leading digit and a trailing underscore should be interpreted as number',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml('1._5')),
            'Float value with an underscore right after the dot should be interpreted as number',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml('1.')),
            'Float value with a trailing dot should be interpreted as number',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml('0')),
            'A lone zero should be interpreted as number',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml('-0')),
            'A signed lone zero should be interpreted as number',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml('0.5')),
            'Float value with a single leading zero should be interpreted as number',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml('00.5')),
            'Float value with repeated leading zeros should be interpreted as number',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml('0755.5')),
            'Float value with a leading zero and further digits should be interpreted as number',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml('0755')),
            'Integer value with a leading zero should not be interpreted as number, it is an ambiguous octal',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml('-0755')),
            'Negative integer value with a leading zero should not be interpreted as number',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml('+0755')),
            'Positive signed integer value with a leading zero should not be interpreted as number',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml('01')),
            'Integer value with a leading zero and a single digit should not be interpreted as number',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml('09')),
            'Integer value with a leading zero and a non-octal digit should not be interpreted as number',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml('00')),
            'Integer value of repeated zeros should not be interpreted as number',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml('0_1')),
            'Integer value with a leading zero followed by an underscore should not be interpreted as number',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml('0_')),
            'A zero with a trailing underscore should be interpreted as number',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml('_')),
            'A lone underscore should not be interpreted as number',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml('__')),
            'Underscores without any digit should not be interpreted as number',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml('_1')),
            'Integer value with a leading underscore should not be interpreted as number',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml('+_1')),
            'Signed integer value with a leading underscore should not be interpreted as number',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml('_1.5')),
            'Float value with a leading underscore should not be interpreted as number',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml('._5')),
            'Float value without a leading digit and an underscore after the dot should not be interpreted as number',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml('1e3')),
            'Exponential value should be interpreted as number',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml('1E+3')),
            'Exponential value with an uppercase marker and a signed exponent should be interpreted as number',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml('-1.5e-3')),
            'Signed exponential value with a fraction should be interpreted as number',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml('1_0e1_0')),
            'Exponential value with underscores in mantissa and exponent should be interpreted as number',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml('1e_10')),
            'Exponential value with an underscore right after the marker should not be interpreted as number',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml('1e')),
            'Exponential value without an exponent should not be interpreted as number',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml('0x1A')),
            'Hexadecimal value should be interpreted as number',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml('0x_1A')),
            'Hexadecimal value with an underscore right after the prefix should be interpreted as number',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml('0X1A')),
            'Hexadecimal value with an uppercase prefix should not be interpreted as number',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml('-0x1A')),
            'Signed hexadecimal value should not be interpreted as number',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml('0x1G')),
            'Hexadecimal value with a non-hexadecimal digit should not be interpreted as number',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml('0b101')),
            'Binary value is not part of the core schema and should not be interpreted as number',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml('0o14')),
            'Octal value should be interpreted as number',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml('0o_14')),
            'Octal value with an underscore right after the prefix should be interpreted as number',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml('0O14')),
            'Octal value with an uppercase prefix should not be interpreted as number',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml('+0o14')),
            'Signed octal value should not be interpreted as number',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml('0o18')),
            'Octal value with a non-octal digit should not be interpreted as number',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml('.inf')),
            'Infinity should be interpreted as number',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml('-.INF')),
            'Signed uppercase infinity should be interpreted as number',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml('.iNf')),
            'Infinity in a casing outside of the three the schema lists should not be interpreted as number',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml('.infinity')),
            'A value that only starts with infinity should not be interpreted as number',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml('an.inf')),
            'A value that only ends with infinity should not be interpreted as number',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml('.nan')),
            'Not a number should be interpreted as number',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml('.NaN')),
            'Not a number in mixed casing should be interpreted as number',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml('-.nan')),
            'Signed not a number should not be interpreted as number',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml('.nano')),
            'A value that only starts with not a number should not be interpreted as number',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml('a.nan')),
            'A value that only ends with not a number should not be interpreted as number',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml('This is a string')),
            'Non-number value should be interpreted as number',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml('String123')),
            'Number with leading non-number value should be interpreted as number',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml('String 123')),
            'Number with leading space and non-number value should be interpreted as number',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml('123String')),
            'Number with trailing non-number value should be interpreted as number',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml('123 String')),
            'Number with trailing space and non-number value should be interpreted as number',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml('foo: 23\n')),
            'YAML `key: value` pairs should not be interpreted as numbers',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml('- 23')),
            'YAML array `- value` pairs should not be interpreted as numbers',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml('a0o14')),
            'A value that only ends with an octal should not be interpreted as number',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml('')),
            'An empty value should not be interpreted as number',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml('-')),
            'A lone sign should not be interpreted as number',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml("1\n  2\n")),
            'A scalar carrying content below its first line is a plain scalar and should not be a number',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml("1\n# c\n")),
            'A comment line below the value is no content, so the value should stay a number',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml("1\n\n  2\n")),
            'A blank line does not end the search for content below the first line',
        );
    }

    public function testWillReturn(): void
    {
        $this->assertSame(YamlNumber::class, new YamlNumberParser()->willReturn());
    }

    public function testParsesUnclaimedTags(): void
    {
        $this->assertFalse(
            new YamlNumberParser()->parsesUnclaimedTags(),
            'A number behind an unclaimed tag should be read as a string instead.',
        );
    }

    #[DataProvider('provideParseCases')]
    public function testParse(string $yaml, float|int $expectedData): void
    {
        $parser = new YamlNumberParser();

        $yamlReference = $this->createYaml($yaml);
        $this->assertTrue($parser->supports($yamlReference), 'Number parser should support the given YAML.');

        $numberNode = $parser->parse($yamlReference);

        $this->assertInstanceOf(YamlNumber::class, $numberNode);
        $this->assertSame($expectedData, $numberNode->data, 'Number parser should parse the yaml correctly.');
    }

    /**
     * @return iterable<string, array{yaml: string, expectedData: float|int}>
     */
    public static function provideParseCases(): iterable
    {
        yield 'integer' => [
            'yaml' => '23',
            'expectedData' => 23,
        ];

        yield 'integer with a trailing space' => [
            'yaml' => '23 ',
            'expectedData' => 23,
        ];

        yield 'integer with trailing spaces' => [
            'yaml' => '23   ',
            'expectedData' => 23,
        ];

        yield 'integer with leading spaces' => [
            'yaml' => '   23',
            'expectedData' => 23,
        ];

        yield 'integer with underscores' => [
            'yaml' => '12_3_4',
            'expectedData' => 1234,
        ];

        yield 'positive integer' => [
            'yaml' => '+1',
            'expectedData' => 1,
        ];

        yield 'float' => [
            'yaml' => '24.0',
            'expectedData' => 24.0,
        ];

        yield 'float with a trailing space' => [
            'yaml' => '24.0 ',
            'expectedData' => 24.0,
        ];

        yield 'float with trailing spaces' => [
            'yaml' => '24.0   ',
            'expectedData' => 24.0,
        ];

        yield 'float with leading spaces' => [
            'yaml' => '   24.0',
            'expectedData' => 24.0,
        ];

        yield 'float with several fraction digits' => [
            'yaml' => '24.021',
            'expectedData' => 24.021,
        ];

        yield 'float with several fraction digits and a trailing space' => [
            'yaml' => '24.021 ',
            'expectedData' => 24.021,
        ];

        yield 'float with several fraction digits and trailing spaces' => [
            'yaml' => '24.021    ',
            'expectedData' => 24.021,
        ];

        yield 'float with several fraction digits and leading spaces' => [
            'yaml' => '   24.021',
            'expectedData' => 24.021,
        ];

        yield 'float with underscores' => [
            'yaml' => '1_2.03_4_5',
            'expectedData' => 12.0345,
        ];

        yield 'integer with a trailing underscore' => [
            'yaml' => '1_',
            'expectedData' => 1,
        ];

        yield 'integer with repeated underscores' => [
            'yaml' => '1__2',
            'expectedData' => 12,
        ];

        yield 'float without an integer part' => [
            'yaml' => '.5',
            'expectedData' => 0.5,
        ];

        yield 'float without an integer part and a trailing underscore' => [
            'yaml' => '.5_',
            'expectedData' => 0.5,
        ];

        yield 'float with an underscore after the dot' => [
            'yaml' => '1._5',
            'expectedData' => 1.5,
        ];

        yield 'float with a trailing dot' => [
            'yaml' => '1.',
            'expectedData' => 1.0,
        ];

        yield 'negative float with a trailing dot' => [
            'yaml' => '-1.',
            'expectedData' => -1.0,
        ];

        yield 'zero' => [
            'yaml' => '0',
            'expectedData' => 0,
        ];

        yield 'negative zero' => [
            'yaml' => '-0',
            'expectedData' => 0,
        ];

        yield 'zero with a trailing underscore' => [
            'yaml' => '0_',
            'expectedData' => 0,
        ];

        yield 'float with a leading zero' => [
            'yaml' => '0.5',
            'expectedData' => 0.5,
        ];

        yield 'float with repeated leading zeros' => [
            'yaml' => '00.5',
            'expectedData' => 0.5,
        ];

        yield 'float with a leading zero and further digits' => [
            'yaml' => '0755.5',
            'expectedData' => 755.5,
        ];

        yield 'exponential' => [
            'yaml' => '1e3',
            'expectedData' => 1000.0,
        ];

        yield 'exponential with an uppercase marker' => [
            'yaml' => '1E3',
            'expectedData' => 1000.0,
        ];

        yield 'positive exponential' => [
            'yaml' => '+1e3',
            'expectedData' => 1000.0,
        ];

        yield 'negative exponential' => [
            'yaml' => '-1e3',
            'expectedData' => -1000.0,
        ];

        yield 'exponential with a negative exponent' => [
            'yaml' => '1e-3',
            'expectedData' => 0.001,
        ];

        yield 'exponential with a fraction' => [
            'yaml' => '1.5e3',
            'expectedData' => 1500.0,
        ];

        yield 'exponential with an underscore in the exponent' => [
            'yaml' => '1e1_0',
            'expectedData' => 1.0E+10,
        ];

        yield 'exponential with an underscore in the mantissa' => [
            'yaml' => '1_0e3',
            'expectedData' => 10000.0,
        ];

        yield 'hexadecimal' => [
            'yaml' => '0x1A',
            'expectedData' => 26,
        ];

        yield 'hexadecimal with an underscore' => [
            'yaml' => '0x1_A',
            'expectedData' => 26,
        ];

        yield 'hexadecimal with an underscore after the prefix' => [
            'yaml' => '0x_1A',
            'expectedData' => 26,
        ];

        yield 'hexadecimal without a letter digit' => [
            'yaml' => '0x123',
            'expectedData' => 291,
        ];

        yield 'octal' => [
            'yaml' => '0o14',
            'expectedData' => 12,
        ];

        yield 'octal with an underscore' => [
            'yaml' => '0o1_4',
            'expectedData' => 12,
        ];

        yield 'octal with an underscore after the prefix' => [
            'yaml' => '0o_14',
            'expectedData' => 12,
        ];

        yield 'infinity' => [
            'yaml' => '.inf',
            'expectedData' => INF,
        ];

        yield 'capitalized infinity' => [
            'yaml' => '.Inf',
            'expectedData' => INF,
        ];

        yield 'uppercase infinity' => [
            'yaml' => '.INF',
            'expectedData' => INF,
        ];

        yield 'negative infinity' => [
            'yaml' => '-.inf',
            'expectedData' => -INF,
        ];

        yield 'positive infinity' => [
            'yaml' => '+.inf',
            'expectedData' => INF,
        ];

        yield 'largest integer' => [
            'yaml' => '9223372036854775807',
            'expectedData' => PHP_INT_MAX,
        ];

        yield 'integer above the integer range' => [
            'yaml' => '9223372036854775808',
            'expectedData' => 9223372036854775808.0,
        ];

        yield 'integer far above the integer range' => [
            'yaml' => '99999999999999999999',
            'expectedData' => 1.0E+20,
        ];

        yield 'integer below the integer range' => [
            'yaml' => '-9223372036854775809',
            'expectedData' => -9223372036854775809.0,
        ];
    }

    #[DataProvider('provideParseNotANumberCases')]
    public function testParseNotANumber(string $yaml): void
    {
        $parser = new YamlNumberParser();

        $numberNode = $parser->parse($this->createYaml($yaml));

        $this->assertInstanceOf(YamlNumber::class, $numberNode);
        $this->assertNan($numberNode->data, 'Not a number should be parsed to NAN.');
    }

    /**
     * @return iterable<string, array{yaml: string}>
     */
    public static function provideParseNotANumberCases(): iterable
    {
        yield 'lowercase' => [
            'yaml' => '.nan',
        ];

        yield 'mixed case' => [
            'yaml' => '.NaN',
        ];

        yield 'uppercase' => [
            'yaml' => '.NAN',
        ];
    }

    #[DataProvider('provideParseFillsTheFormatCases')]
    public function testParseFillsTheFormat(
        string $yaml,
        NumberType $expectedType,
        NumberSign $expectedSign,
        bool $expectedSplitByUnderscore,
        ?LetterCase $expectedLetterCase,
        ?NumberSign $expectedExponentSign,
    ): void {
        $parser = new YamlNumberParser();

        $numberNode = $parser->parse($this->createYaml($yaml));

        $this->assertInstanceOf(YamlNumber::class, $numberNode);
        $format = $numberNode->format;

        $this->assertSame(
            $expectedSign,
            $format->sign,
            'The format should record the sign of the source.',
        );
        $this->assertSame(
            $expectedType,
            $format->type,
            'The format should record the type of the source.',
        );
        $this->assertSame(
            $expectedSplitByUnderscore,
            $format->splitByUnderscore,
            'The format should record whether the source is split by underscores.',
        );
        $this->assertSame(
            $expectedLetterCase,
            $format->letterCase,
            'The format should record the letter casing of the source.',
        );
        $this->assertSame(
            $expectedExponentSign,
            $format->exponentSign,
            'The format should record the sign of the exponent.',
        );
    }

    /**
     * @return iterable<string, array{
     *     yaml: string,
     *     expectedType: NumberType,
     *     expectedSign: NumberSign,
     *     expectedSplitByUnderscore: bool,
     *     expectedLetterCase: null|LetterCase,
     *     expectedExponentSign: null|NumberSign,
     * }>
     */
    public static function provideParseFillsTheFormatCases(): iterable
    {
        yield 'integer' => [
            'yaml' => '1',
            'expectedType' => NumberType::INTEGER,
            'expectedSign' => NumberSign::NONE,
            'expectedSplitByUnderscore' => false,
            'expectedLetterCase' => null,
            'expectedExponentSign' => null,
        ];

        yield 'positive integer' => [
            'yaml' => '+1',
            'expectedType' => NumberType::INTEGER,
            'expectedSign' => NumberSign::POSITIVE,
            'expectedSplitByUnderscore' => false,
            'expectedLetterCase' => null,
            'expectedExponentSign' => null,
        ];

        yield 'negative integer' => [
            'yaml' => '-1',
            'expectedType' => NumberType::INTEGER,
            'expectedSign' => NumberSign::NEGATIVE,
            'expectedSplitByUnderscore' => false,
            'expectedLetterCase' => null,
            'expectedExponentSign' => null,
        ];

        // The sign of a zero is not recoverable from the parsed data, which is why both spellings are pinned here
        yield 'positive zero' => [
            'yaml' => '+0',
            'expectedType' => NumberType::INTEGER,
            'expectedSign' => NumberSign::POSITIVE,
            'expectedSplitByUnderscore' => false,
            'expectedLetterCase' => null,
            'expectedExponentSign' => null,
        ];

        yield 'negative zero' => [
            'yaml' => '-0',
            'expectedType' => NumberType::INTEGER,
            'expectedSign' => NumberSign::NEGATIVE,
            'expectedSplitByUnderscore' => false,
            'expectedLetterCase' => null,
            'expectedExponentSign' => null,
        ];

        yield 'integer split by an underscore' => [
            'yaml' => '1_000',
            'expectedType' => NumberType::INTEGER,
            'expectedSign' => NumberSign::NONE,
            'expectedSplitByUnderscore' => true,
            'expectedLetterCase' => null,
            'expectedExponentSign' => null,
        ];

        yield 'integer with a trailing underscore' => [
            'yaml' => '1_',
            'expectedType' => NumberType::INTEGER,
            'expectedSign' => NumberSign::NONE,
            'expectedSplitByUnderscore' => true,
            'expectedLetterCase' => null,
            'expectedExponentSign' => null,
        ];

        yield 'integer with repeated underscores' => [
            'yaml' => '1__2',
            'expectedType' => NumberType::INTEGER,
            'expectedSign' => NumberSign::NONE,
            'expectedSplitByUnderscore' => true,
            'expectedLetterCase' => null,
            'expectedExponentSign' => null,
        ];

        yield 'float' => [
            'yaml' => '1.5',
            'expectedType' => NumberType::FLOAT,
            'expectedSign' => NumberSign::NONE,
            'expectedSplitByUnderscore' => false,
            'expectedLetterCase' => null,
            'expectedExponentSign' => null,
        ];

        yield 'positive float' => [
            'yaml' => '+1.5',
            'expectedType' => NumberType::FLOAT,
            'expectedSign' => NumberSign::POSITIVE,
            'expectedSplitByUnderscore' => false,
            'expectedLetterCase' => null,
            'expectedExponentSign' => null,
        ];

        yield 'negative float' => [
            'yaml' => '-1.5',
            'expectedType' => NumberType::FLOAT,
            'expectedSign' => NumberSign::NEGATIVE,
            'expectedSplitByUnderscore' => false,
            'expectedLetterCase' => null,
            'expectedExponentSign' => null,
        ];

        yield 'float split by an underscore in the fraction' => [
            'yaml' => '1.5_5',
            'expectedType' => NumberType::FLOAT,
            'expectedSign' => NumberSign::NONE,
            'expectedSplitByUnderscore' => true,
            'expectedLetterCase' => null,
            'expectedExponentSign' => null,
        ];

        yield 'float split by an underscore in the integer part' => [
            'yaml' => '1_0.5',
            'expectedType' => NumberType::FLOAT,
            'expectedSign' => NumberSign::NONE,
            'expectedSplitByUnderscore' => true,
            'expectedLetterCase' => null,
            'expectedExponentSign' => null,
        ];

        yield 'exponential' => [
            'yaml' => '1e3',
            'expectedType' => NumberType::EXPONENTIAL,
            'expectedSign' => NumberSign::NONE,
            'expectedSplitByUnderscore' => false,
            'expectedLetterCase' => LetterCase::LOWERCASE,
            'expectedExponentSign' => NumberSign::NONE,
        ];

        yield 'exponential with an uppercase marker and a positive exponent' => [
            'yaml' => '1E+3',
            'expectedType' => NumberType::EXPONENTIAL,
            'expectedSign' => NumberSign::NONE,
            'expectedSplitByUnderscore' => false,
            'expectedLetterCase' => LetterCase::UPPERCASE,
            'expectedExponentSign' => NumberSign::POSITIVE,
        ];

        yield 'negative exponential with a negative exponent' => [
            'yaml' => '-1.5e-3',
            'expectedType' => NumberType::EXPONENTIAL,
            'expectedSign' => NumberSign::NEGATIVE,
            'expectedSplitByUnderscore' => false,
            'expectedLetterCase' => LetterCase::LOWERCASE,
            'expectedExponentSign' => NumberSign::NEGATIVE,
        ];

        yield 'positive exponential' => [
            'yaml' => '+1e3',
            'expectedType' => NumberType::EXPONENTIAL,
            'expectedSign' => NumberSign::POSITIVE,
            'expectedSplitByUnderscore' => false,
            'expectedLetterCase' => LetterCase::LOWERCASE,
            'expectedExponentSign' => NumberSign::NONE,
        ];

        yield 'exponential split by an underscore in the exponent' => [
            'yaml' => '1e1_0',
            'expectedType' => NumberType::EXPONENTIAL,
            'expectedSign' => NumberSign::NONE,
            'expectedSplitByUnderscore' => true,
            'expectedLetterCase' => LetterCase::LOWERCASE,
            'expectedExponentSign' => NumberSign::NONE,
        ];

        yield 'hexadecimal' => [
            'yaml' => '0x1A',
            'expectedType' => NumberType::HEXADECIMAL,
            'expectedSign' => NumberSign::NONE,
            'expectedSplitByUnderscore' => false,
            'expectedLetterCase' => LetterCase::UPPERCASE,
            'expectedExponentSign' => null,
        ];

        yield 'lowercase hexadecimal' => [
            'yaml' => '0x1a2',
            'expectedType' => NumberType::HEXADECIMAL,
            'expectedSign' => NumberSign::NONE,
            'expectedSplitByUnderscore' => false,
            'expectedLetterCase' => LetterCase::LOWERCASE,
            'expectedExponentSign' => null,
        ];

        yield 'hexadecimal whose first digit is an uppercase letter' => [
            'yaml' => '0xAb',
            'expectedType' => NumberType::HEXADECIMAL,
            'expectedSign' => NumberSign::NONE,
            'expectedSplitByUnderscore' => false,
            'expectedLetterCase' => LetterCase::UPPERCASE,
            'expectedExponentSign' => null,
        ];

        // The first letter decides the casing, so a mixed-case source keeps only that letter's casing
        yield 'mixed case hexadecimal' => [
            'yaml' => '0x1a2B',
            'expectedType' => NumberType::HEXADECIMAL,
            'expectedSign' => NumberSign::NONE,
            'expectedSplitByUnderscore' => false,
            'expectedLetterCase' => LetterCase::LOWERCASE,
            'expectedExponentSign' => null,
        ];

        yield 'hexadecimal without a letter digit' => [
            'yaml' => '0x123',
            'expectedType' => NumberType::HEXADECIMAL,
            'expectedSign' => NumberSign::NONE,
            'expectedSplitByUnderscore' => false,
            'expectedLetterCase' => LetterCase::LOWERCASE,
            'expectedExponentSign' => null,
        ];

        yield 'hexadecimal split by an underscore' => [
            'yaml' => '0x1_A',
            'expectedType' => NumberType::HEXADECIMAL,
            'expectedSign' => NumberSign::NONE,
            'expectedSplitByUnderscore' => true,
            'expectedLetterCase' => LetterCase::UPPERCASE,
            'expectedExponentSign' => null,
        ];

        yield 'octal' => [
            'yaml' => '0o14',
            'expectedType' => NumberType::OCTAL,
            'expectedSign' => NumberSign::NONE,
            'expectedSplitByUnderscore' => false,
            'expectedLetterCase' => null,
            'expectedExponentSign' => null,
        ];

        yield 'octal split by an underscore' => [
            'yaml' => '0o1_4',
            'expectedType' => NumberType::OCTAL,
            'expectedSign' => NumberSign::NONE,
            'expectedSplitByUnderscore' => true,
            'expectedLetterCase' => null,
            'expectedExponentSign' => null,
        ];

        yield 'infinity' => [
            'yaml' => '.inf',
            'expectedType' => NumberType::INFINITY,
            'expectedSign' => NumberSign::NONE,
            'expectedSplitByUnderscore' => false,
            'expectedLetterCase' => LetterCase::LOWERCASE,
            'expectedExponentSign' => null,
        ];

        yield 'capitalized infinity' => [
            'yaml' => '.Inf',
            'expectedType' => NumberType::INFINITY,
            'expectedSign' => NumberSign::NONE,
            'expectedSplitByUnderscore' => false,
            'expectedLetterCase' => LetterCase::CAPITALIZED,
            'expectedExponentSign' => null,
        ];

        yield 'uppercase infinity' => [
            'yaml' => '.INF',
            'expectedType' => NumberType::INFINITY,
            'expectedSign' => NumberSign::NONE,
            'expectedSplitByUnderscore' => false,
            'expectedLetterCase' => LetterCase::UPPERCASE,
            'expectedExponentSign' => null,
        ];

        yield 'negative infinity' => [
            'yaml' => '-.inf',
            'expectedType' => NumberType::INFINITY,
            'expectedSign' => NumberSign::NEGATIVE,
            'expectedSplitByUnderscore' => false,
            'expectedLetterCase' => LetterCase::LOWERCASE,
            'expectedExponentSign' => null,
        ];

        yield 'positive infinity' => [
            'yaml' => '+.INF',
            'expectedType' => NumberType::INFINITY,
            'expectedSign' => NumberSign::POSITIVE,
            'expectedSplitByUnderscore' => false,
            'expectedLetterCase' => LetterCase::UPPERCASE,
            'expectedExponentSign' => null,
        ];

        yield 'not a number' => [
            'yaml' => '.nan',
            'expectedType' => NumberType::NOT_A_NUMBER,
            'expectedSign' => NumberSign::NONE,
            'expectedSplitByUnderscore' => false,
            'expectedLetterCase' => LetterCase::LOWERCASE,
            'expectedExponentSign' => null,
        ];

        yield 'capitalized not a number' => [
            'yaml' => '.NaN',
            'expectedType' => NumberType::NOT_A_NUMBER,
            'expectedSign' => NumberSign::NONE,
            'expectedSplitByUnderscore' => false,
            'expectedLetterCase' => LetterCase::CAPITALIZED,
            'expectedExponentSign' => null,
        ];

        yield 'uppercase not a number' => [
            'yaml' => '.NAN',
            'expectedType' => NumberType::NOT_A_NUMBER,
            'expectedSign' => NumberSign::NONE,
            'expectedSplitByUnderscore' => false,
            'expectedLetterCase' => LetterCase::UPPERCASE,
            'expectedExponentSign' => null,
        ];
    }

    public function testParseThrowsOnAValueThatIsNotANumber(): void
    {
        $parser = new YamlNumberParser();

        $this->expectException(ParserException::class);
        $this->expectExceptionMessageIs(<<<'MESSAGE'
            Can not parse "This is a string" as a number.
            """
            This is a string"""
            MESSAGE);

        $parser->parse($this->createYaml('This is a string'));
    }

    public function testParseReadsTheComments(): void
    {
        $numberNode = new YamlNumberParser()->parse($this->createYaml(<<<'YAML'

            # Above
            1_000  # Behind

            YAML, setLength: true));

        $this->assertInstanceOf(YamlNumber::class, $numberNode);
        $this->assertSame(1000, $numberNode->data, 'The comments should not end up in the number.');
        $this->assertTrue($numberNode->format->splitByUnderscore, 'The format should be read from the number alone.');
        $this->assertSame('Above', $numberNode->lineComment?->text, 'The comment line above should be read.');
        $this->assertSame([0 => 1], $numberNode->lineComment->blankLines, 'The blank line in front should be kept.');
        $this->assertSame(2, $numberNode->trailingComment?->spacesBefore, 'The spaces in front of the "#" are kept.');
        $this->assertSame('Behind', $numberNode->trailingComment->text, 'The comment behind should be read.');
    }

    public function testGetTags(): void
    {
        $parser = new YamlNumberParser();

        $this->assertSame(['!!int', '!!float'], $parser->getTags(), 'The number parser answers to both numeric tags.');
    }

    #[DataProvider('provideParseReadsTheFloatTagCases')]
    public function testParseReadsTheFloatTag(
        string $yaml,
        string $tagName,
        NumberType $expectedType,
        float|int $expectedData,
    ): void {
        $parser = new YamlNumberParser();

        $node = $parser->parse($this->createYaml($yaml, setLength: true), options: [
            AbstractNodeParser::OPTION_TAG => new Tag($tagName),
        ]);

        $this->assertSame($expectedType, $node->format->type, 'The tag decides the type the format records.');
        $this->assertSame($expectedData, $node->data, 'The tag decides whether the data is an int or a float.');
    }

    /**
     * @return iterable<string, array{
     *     yaml: string,
     *     tagName: string,
     *     expectedType: NumberType,
     *     expectedData: float|int
     * }>
     */
    public static function provideParseReadsTheFloatTagCases(): iterable
    {
        yield 'an integer behind "!!float" is the float it asks for, written without a decimal point' => [
            'yaml' => '3',
            'tagName' => '!!float',
            'expectedType' => NumberType::INTEGER,
            'expectedData' => 3.0,
        ];

        yield 'an integer behind the verbatim spelling of "!!float" is that float as well' => [
            'yaml' => '3',
            'tagName' => '!<tag:yaml.org,2002:float>',
            'expectedType' => NumberType::INTEGER,
            'expectedData' => 3.0,
        ];

        yield 'an integer behind "!!int" stays what it is' => [
            'yaml' => '3',
            'tagName' => '!!int',
            'expectedType' => NumberType::INTEGER,
            'expectedData' => 3,
        ];

        yield 'an integer behind any other tag stays what it is' => [
            'yaml' => '3',
            'tagName' => '!Foo',
            'expectedType' => NumberType::INTEGER,
            'expectedData' => 3,
        ];

        // Routing never narrows. A float written as one keeps its spelling, and "!!float" has nothing to change.
        yield 'a float behind "!!float" keeps the spelling it was written with' => [
            'yaml' => '3.5',
            'tagName' => '!!float',
            'expectedType' => NumberType::FLOAT,
            'expectedData' => 3.5,
        ];

        yield 'a hexadecimal behind "!!float" keeps a format a float could not hold' => [
            'yaml' => '0x1A',
            'tagName' => '!!float',
            'expectedType' => NumberType::HEXADECIMAL,
            'expectedData' => 26,
        ];

        yield 'a float written as one behind "!!int" is not narrowed to an integer' => [
            'yaml' => '3.5',
            'tagName' => '!!int',
            'expectedType' => NumberType::FLOAT,
            'expectedData' => 3.5,
        ];
    }

    public function testParseReadsABlockScalarThroughTheStringParser(): void
    {
        $format = new StringFormat()->asLiteral();
        $blockScalar = $this->createStub(YamlString::class);
        $blockScalar->method(PropertyHook::get('data'))->willReturn("1.5\n");
        $blockScalar->method(PropertyHook::get('lineComment'))->willReturn(null);
        $blockScalar->method(PropertyHook::get('trailingComment'))->willReturn(null);
        $blockScalar->method(PropertyHook::get('format'))->willReturn($format);

        $stringParser = $this->createStub(NodeParserInterface::class);
        $stringParser->method('parse')->willReturn($blockScalar);
        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getParser')->willReturn($stringParser);

        $number = new YamlNumberParser()->setNodeParsers($nodeParsers)->parse($this->createYaml("|\n  1.5\n", true));

        $this->assertInstanceOf(YamlNumber::class, $number);
        $this->assertSame(1.5, $number->data, 'The body of the block scalar should be read as the number.');
        $this->assertSame(
            $format,
            $number->format->blockScalar,
            'The number should record the block scalar it was written as.',
        );
    }
}
