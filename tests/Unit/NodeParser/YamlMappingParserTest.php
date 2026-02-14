<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\NodeParser;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\BlockParser\Block;
use YamlSurgeon\BlockParser\BlockCollection;
use YamlSurgeon\BlockParser\BlockParser;
use YamlSurgeon\BlockParser\BlockParserInterface;
use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Node\YamlMapping;
use YamlSurgeon\Node\YamlMappingKeyValuePair;
use YamlSurgeon\Node\YamlString;
use YamlSurgeon\NodeParser\DefaultPriority;
use YamlSurgeon\NodeParser\NodeParserCollection;
use YamlSurgeon\NodeParser\NodeParserInterface;
use YamlSurgeon\NodeParser\YamlDocumentParser;
use YamlSurgeon\NodeParser\YamlMappingKeyValuePairParser;
use YamlSurgeon\NodeParser\YamlMappingParser;
use YamlSurgeon\NodeParser\YamlNumberParser;
use YamlSurgeon\NodeParser\YamlStringParser;
use YamlSurgeon\YamlDataHolder;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversClass(YamlMappingParser::class)]
#[UsesClass(YamlDataHolder::class)]
#[UsesClass(YamlReference::class)]
#[UsesClass(YamlMapping::class)]
#[UsesClass(ParserException::class)]
// TODO: Remove as much use clauses as possible
#[UsesClass(YamlMappingKeyValuePair::class)]
#[UsesClass(YamlMappingKeyValuePairParser::class)]
#[UsesClass(Block::class)]
#[UsesClass(BlockCollection::class)]
#[UsesClass(BlockParser::class)]
#[UsesClass(NodeParserCollection::class)]
#[UsesClass(YamlDocumentParser::class)]
#[UsesClass(YamlNumberParser::class)]
#[UsesClass(YamlStringParser::class)]
#[UsesClass(YamlString::class)]
final class YamlMappingParserTest extends TestCase
{
    use CreateYamlTrait;

    public function testImplementsNodeParserInterface(): void
    {
        $parser = new YamlMappingParser($this->createStub(BlockParserInterface::class));

        $this->assertInstanceOf(NodeParserInterface::class, $parser);
    }

    public function testGetPriority(): void
    {
        $this->assertSame(
            DefaultPriority::MAPPING_PARSER,
            new YamlMappingParser($this->createStub(BlockParserInterface::class))->getPriority(),
        );
    }

    public function testSupports(): void
    {
        $parser = new YamlMappingParser($this->createStub(BlockParserInterface::class));

        $this->assertTrue(
            $parser->supports($this->createYaml('foo: bar')),
            'A simple YAML `key: value` pair should be interpreted as mapping.',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml('foo:    bar')),
            'YAML `key:   value` pairs can have more than one space in between them.',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml("'f\\'o\"o': bar")),
            'YAML mapping with key in single quotes should be interpreted as mapping.'
        );

        $this->assertTrue(
            $parser->supports($this->createYaml('"f\"o\'o": bar')),
            'YAML mapping with key in double quotes should be interpreted as mapping.'
        );

        $this->assertTrue(
            $parser->supports($this->createYaml('\'foo: test\': bar')),
            'YAML mapping with key in quotes containing a colon.'
        );

        $this->assertTrue(
            $parser->supports(
                $this->createYaml(<<<'EOF'
                    foo: bar
                    test1: test2
                    test4: test4
                    EOF),
            ),
            'Multiple YAML `key: value` separated by a newline should be interpreted as mapping.',
        );
    }

    public function testWillReturn(): void
    {
        $this->assertSame(
            YamlMapping::class,
            new YamlMappingParser($this->createStub(BlockParserInterface::class))->willReturn(),
        );
    }

    public function testParseThrowsErrorIfNodeParsersAreNotSet(): void
    {
        $parser = new YamlMappingParser($this->createStub(BlockParserInterface::class));

        $this->expectException(ParserException::class);
        $this->expectExceptionMessage('YamlMappingParser requires the node parser collection to be set.');

        $parser->parse($this->createStub(YamlReference::class));
    }

    /**
     * @param string[] $expectedKeys
     */
    #[DataProvider('provideParseCases')]
    public function testParse(string $yaml, array $expectedKeys): void
    {
        // TODO: Replace with mocks once everything works
        $blockParser = new BlockParser(); // $this->createMock(BlockParserInterface::class);
        // $nodeParsers = $this->createMock(NodeParserCollection::class);
        // $nodeParsers->expects($this->once())->method('getParser')->willReturn(new YamlMappingKeyValuePairParser())
        $nodeParsers = new NodeParserCollection()->addDefaultParsers($blockParser);
        $parser = new YamlMappingParser($blockParser)->setNodeParsers($nodeParsers);

        $yamlReference = $this->createYaml($yaml);
        $this->assertTrue($parser->supports($yamlReference), 'Mapping parser should support the given YAML.');

        $mappingNode = $parser->parse($yamlReference);

        $this->assertInstanceOf(YamlMapping::class, $mappingNode);
        $this->assertSame(
            $expectedKeys,
            iterator_to_array($mappingNode->keys),
            'Mapping parser should parse the correct keys.',
        );
    }

    /**
     * @return iterable<array{yaml: string, expectedKeys: string[]}>
     */
    public static function provideParseCases(): iterable
    {
        yield [
            'yaml' => '\'f:oo\': bar',
            'expectedKeys' => ['f:oo'],
        ];

        yield [
            'yaml' => '"fo:o":    bar',
            'expectedKeys' => ['fo:o'],
        ];

        yield [
            'yaml' => <<<'YAML'
                foo: bar
                test1:
                    test2: test3
                    test4: test5
                test6: test7
                YAML,
            'expectedKeys' => ['foo', 'test1', 'test6'],
        ];
    }
}
