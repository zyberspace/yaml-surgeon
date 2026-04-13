<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\NodeParser;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Node\YamlString;
use YamlSurgeon\NodeParser\DefaultPriority;
use YamlSurgeon\NodeParser\NodeParserInterface;
use YamlSurgeon\NodeParser\YamlStringParser;
use YamlSurgeon\YamlDataHolder;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversClass(YamlStringParser::class)]
#[UsesClass(YamlDataHolder::class)]
#[UsesClass(YamlReference::class)]
#[UsesClass(YamlString::class)]
final class YamlStringParserTest extends TestCase
{
    use CreateYamlTrait;

    public function testImplementsNodeParserInterface(): void
    {
        $parser = new YamlStringParser();

        $this->assertInstanceOf(NodeParserInterface::class, $parser);
    }

    public function testGetPriority(): void
    {
        $this->assertSame(DefaultPriority::STRING_PARSER, new YamlStringParser()->getPriority());
    }

    public function testSupports(): void
    {
        $parser = new YamlStringParser();

        $this->assertTrue(
            $parser->supports($this->createYaml('foo')),
            'Scalar value should be interpreted as string',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml("foo\n")),
            'Scalar value with an ending newline should be interpreted as string',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml('This is a string')),
            'String with spaces should be interpreted as a string',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml("This is a string\n")),
            'String with spaces and an ending newline should be interpreted as a string',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml('  This is a string')),
            'String with leading spaces should be interpreted as a string',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml('foo: bar\n')),
            'YAML `key: value` pairs should not be interpreted as strings',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml('- value')),
            'YAML sequence `- value` items should not be interpreted as strings',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml('  - value')),
            'YAML sequence `- value` items with leading space should not be interpreted as strings',
        );
    }

    public function testWillReturn(): void
    {
        $this->assertSame(YamlString::class, new YamlStringParser()->willReturn());
    }

    #[DataProvider('provideParseCases')]
    public function testParse(string $yaml, string $expectedData, bool $notImplementedYet = false): void
    {
        $parser = new YamlStringParser();

        if ($notImplementedYet) {
            $this->markTestIncomplete();
        }

        $yamlReference = $this->createYaml($yaml);
        $this->assertTrue($parser->supports($yamlReference), 'String parser should support the given YAML.');

        $stringNode = $parser->parse($yamlReference);

        $this->assertInstanceOf(YamlString::class, $stringNode);
        $this->assertSame($expectedData, $stringNode->data, 'String parser should parse the yaml correctly.');
    }

    /**
     * @return iterable<array{yaml: string, expectedData: string, notImplementedYet?: bool}>
     */
    public static function provideParseCases(): iterable
    {
        yield [
            'yaml' => 'foo',
            'expectedData' => 'foo',
        ];

        yield [
            'yaml' => "This is a multiline string\nwith a newline\n",
            'expectedData' => "This is a multiline string\nwith a newline",
        ];

        yield [
            'yaml' => '\'String with non-matching quotes."',
            'expectedData' => '\'String with non-matching quotes."',
        ];

        yield [
            'yaml' => '"String with non-matching quotes.\'',
            'expectedData' => '"String with non-matching quotes.\'',
        ];

        yield [
            'yaml' => '"foo"',
            'expectedData' => 'foo',
        ];

        yield [
            'yaml' => "\"foo\"\n",
            'expectedData' => 'foo',
        ];

        yield [
            'yaml' => '"This is a multiline string\nwith a newline"',
            'expectedData' => "This is a multiline string\nwith a newline",
        ];

        yield [
            'yaml' => "'foo'",
            'expectedData' => 'foo',
        ];

        yield [
            'yaml' => "'foo'\n",
            'expectedData' => 'foo',
        ];

        yield [
            'yaml' => "'foo\\\\'bar'",
            'expectedData' => 'foo\\\\\'bar',
        ];

        yield [
            'yaml' => "'foo\\'bar'",
            'expectedData' => 'foo\'bar',
        ];

        yield [
            'yaml' => "'This is a multiline string\\nwith a newline'",
            'expectedData' => 'This is a multiline string\nwith a newline',
        ];

        yield [
            'yaml' => ">\nThis is a multiline string\nwith a newline",
            'expectedData' => "This is a multiline string with a newline\n",
            'notImplementedYet' => true,
        ];

        yield [
            'yaml' => ">-\nThis is a multiline string\nwith a newline",
            'expectedData' => 'This is a multiline string with a newline',
            'notImplementedYet' => true,
        ];

        yield [
            'yaml' => "|\nThis is a multiline string\nwith a newline",
            'expectedData' => "This is a multiline string\nwith a newline\n",
            'notImplementedYet' => true,
        ];

        yield [
            'yaml' => "|-\nThis is a multiline string\nwith a newline\n",
            'expectedData' => "This is a multiline\nstring with a newline",
            'notImplementedYet' => true,
        ];
    }
}
