<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\NodeParser;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Node\YamlNumber;
use YamlSurgeon\NodeParser\DefaultPriority;
use YamlSurgeon\NodeParser\NodeParserInterface;
use YamlSurgeon\NodeParser\YamlNumberParser;
use YamlSurgeon\YamlDataHolder;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversClass(YamlNumberParser::class)]
#[UsesClass(YamlDataHolder::class)]
#[UsesClass(YamlReference::class)]
#[UsesClass(YamlNumber::class)]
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
            $parser->supports($this->createYaml('1._5')),
            'Float value with an underscore right after the dot should be interpreted as number',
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
    }

    public function testWillReturn(): void
    {
        $this->assertSame(YamlNumber::class, new YamlNumberParser()->willReturn());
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
     * @return iterable<array{yaml: string, expectedData: float|int}>
     */
    public static function provideParseCases(): iterable
    {
        yield [
            'yaml' => '23',
            'expectedData' => 23,
        ];

        yield [
            'yaml' => '23 ',
            'expectedData' => 23,
        ];

        yield [
            'yaml' => '23   ',
            'expectedData' => 23,
        ];

        yield [
            'yaml' => '   23',
            'expectedData' => 23,
        ];

        yield [
            'yaml' => '12_3_4',
            'expectedData' => 1234,
        ];

        yield [
            'yaml' => '24.0',
            'expectedData' => 24.0,
        ];

        yield [
            'yaml' => '24.0 ',
            'expectedData' => 24.0,
        ];

        yield [
            'yaml' => '24.0   ',
            'expectedData' => 24.0,
        ];

        yield [
            'yaml' => '   24.0',
            'expectedData' => 24.0,
        ];

        yield [
            'yaml' => '24.021',
            'expectedData' => 24.021,
        ];

        yield [
            'yaml' => '24.021 ',
            'expectedData' => 24.021,
        ];

        yield [
            'yaml' => '24.021    ',
            'expectedData' => 24.021,
        ];

        yield [
            'yaml' => '   24.021',
            'expectedData' => 24.021,
        ];

        yield [
            'yaml' => '1_2.03_4_5',
            'expectedData' => 12.0345,
        ];

        yield [
            'yaml' => '1_',
            'expectedData' => 1,
        ];

        yield [
            'yaml' => '1__2',
            'expectedData' => 12,
        ];

        yield [
            'yaml' => '.5',
            'expectedData' => 0.5,
        ];

        yield [
            'yaml' => '1._5',
            'expectedData' => 1.5,
        ];

        yield [
            'yaml' => '0',
            'expectedData' => 0,
        ];

        yield [
            'yaml' => '-0',
            'expectedData' => 0,
        ];

        yield [
            'yaml' => '0.5',
            'expectedData' => 0.5,
        ];

        yield [
            'yaml' => '00.5',
            'expectedData' => 0.5,
        ];

        yield [
            'yaml' => '0755.5',
            'expectedData' => 755.5,
        ];
    }
}
