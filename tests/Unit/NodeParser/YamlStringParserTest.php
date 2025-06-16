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
            'Scalar values should be interpreted as strings',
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

        $this->assertFalse(
            $parser->supports($this->createYaml('foo: bar\n')),
            'YAML `key: value` pairs should not be interpreted as strings',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml('- value')),
            'YAML array `- value` pairs should not be interpreted as strings',
        );
    }

    public function testWillReturn(): void
    {
        $this->assertSame(YamlString::class, new YamlStringParser()->willReturn());
    }

    #[DataProvider('parseDataProvider')]
    public function testParse(string $yaml, string $expectedParsedData, bool $notImplementYet): void
    {
        $parser = new YamlStringParser();

        if ($notImplementYet) {
            $this->markTestIncomplete();
        }

        $stringNode = $parser->parse($this->createYaml($yaml));

        $this->assertInstanceOf(YamlString::class, $stringNode);
        $this->assertEquals($expectedParsedData, $stringNode->data, 'String parser should parse the yaml correctly.');
    }

    /**
     * @return iterable<array{yaml: string, expectedParsedData: string, notImplementYet: bool}>
     */
    public static function parseDataProvider(): iterable
    {
        yield [
            'yaml' => 'foo',
            'expectedParsedData' => 'foo',
            'notImplementYet' => false,
        ];

        yield [
            'yaml' => '"foo"',
            'expectedParsedData' => "foo\n",
            'notImplementYet' => true,
        ];

        yield [
            'yaml' => "'foo'",
            'expectedParsedData' => 'foo',
            'notImplementYet' => true,
        ];
    }

    private function createYaml(string $yaml): YamlReference
    {
        return new YamlReference(new YamlDataHolder($yaml));
    }
}
