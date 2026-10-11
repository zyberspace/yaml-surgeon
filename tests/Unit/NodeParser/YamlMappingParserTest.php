<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\NodeParser;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\Runtime\PropertyHook;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\BlockParser\BlockCollectionInterface;
use YamlSurgeon\BlockParser\BlockInterface;
use YamlSurgeon\BlockParser\BlockParserInterface;
use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Format\BlockCollectionFormat;
use YamlSurgeon\Format\MappingKeyValuePairFormat;
use YamlSurgeon\Node\Comment;
use YamlSurgeon\Node\YamlMapping;
use YamlSurgeon\Node\YamlMappingKeyValuePair;
use YamlSurgeon\Node\YamlMappingMergeKey;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\NodeParser\DefaultPriority;
use YamlSurgeon\NodeParser\NodeParserCollection;
use YamlSurgeon\NodeParser\NodeParserInterface;
use YamlSurgeon\NodeParser\YamlMappingKeyValuePairParser;
use YamlSurgeon\NodeParser\YamlMappingParser;
use YamlSurgeon\NodeParser\YamlStringParser;
use YamlSurgeon\YamlDataHolder;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversClass(YamlMappingParser::class)]
#[UsesClass(YamlMapping::class)]
#[UsesClass(YamlMappingKeyValuePair::class)]
#[UsesClass(BlockCollectionFormat::class)]
#[UsesClass(Comment::class)]
#[UsesClass(ParserException::class)]
#[UsesClass(YamlDataHolder::class)]
#[UsesClass(YamlReference::class)]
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

        $this->assertFalse(
            $parser->supports($this->createYaml('- foo: bar')),
            'YAML mapping in sequence items (`- key: value`) should not be interpreted as mapping.',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml('  - foo: bar')),
            'YAML mapping in sequence items (`  - key: value`) with leading spaces should not be interpreted as'
                .' mapping.',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml("-\tfoo: bar")),
            'YAML mapping in sequence items separated by a tab should not be interpreted as mapping.',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml('{foo: bar}')),
            'A flow mapping should not be interpreted as a block mapping.',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml('[foo: bar]')),
            'A flow sequence should not be interpreted as a mapping.',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml('foo:bar')),
            'A colon without following whitespace does not open a mapping.',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml(': bar')),
            'A mapping needs a key in front of the colon.',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml('"foo: bar"')),
            'A double quoted scalar keeps its colon and opens no mapping.',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml('\'foo: bar\'')),
            'A single quoted scalar keeps its colon and opens no mapping.',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml('"foo: bar"  ')),
            'Trailing whitespace is trimmed away, so a quoted scalar behind it opens no mapping either.',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml('?')),
            'A lone question mark is a plain scalar and no explicit key indicator.',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml('?foo')),
            'A question mark without a following space is part of the scalar.',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml("?\tfoo")),
            'A tab does not stand in for the space after the explicit key indicator, same as symfony.',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml('? foo')),
            'An explicit key indicator opens a complex mapping, which is claimed here to be rejected in parse().',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml('  ? foo')),
            'An indented explicit key indicator is claimed as well.',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml("? \n")),
            'The indicator alone opens a complex mapping too, which is why the untrimmed line is read.',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml('a ? b')),
            'The explicit key indicator only counts at the start of the line.',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml('foo: bar')),
            'A simple YAML `key: value` pair should be interpreted as mapping.',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml('foo:')),
            'A YAML key without a value should be interpreted as mapping.',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml('foo.bar: baz')),
            'A dotted key should be interpreted as mapping.',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml('foo/bar: baz')),
            'A slashed key should be interpreted as mapping.',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml('foo@bar+baz: qux')),
            'A key is not restricted to a set of allowed characters.',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml('ä: baz')),
            'A non-ASCII key should be interpreted as mapping.',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml('http://example.com/path: baz')),
            'Only the colon followed by whitespace ends the key, so a URL can be one.',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml('foo:    bar')),
            'YAML `key:   value` pairs can have more than one space in between them.',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml('  foo: bar')),
            'YAML `  key: value` pairs can have spaces in front of them.',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml('key with spaces: bar')),
            'YAML `key: value` pairs can have spaces in the unquoted key.',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml('key with spaces  : bar')),
            'YAML `key: value` pairs can have trailing spaces in the unquoted key.',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml("key\twith\ttabs: bar")),
            'YAML `key: value` pairs can have tabs in the unquoted key.',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml("'f\\'o\"o': bar")),
            'YAML mapping with key in single quotes should be interpreted as mapping.',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml('"f\"o\'o": bar')),
            'YAML mapping with key in double quotes should be interpreted as mapping.',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml('\'foo: test\': bar')),
            'YAML mapping with key in quotes containing a colon.',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml('\'foo: test\'  : bar')),
            'YAML mapping with key in quotes can have trailing spaces.',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml('"foo: bar" baz')),
            'A line that merely starts and ends with a quote is no quoted scalar, so its colon still opens a mapping.',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml('"foo: bar')),
            'A quote that does not close on the line opens a scalar spanning lines, so its colon opens no mapping.',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml('"foo\": bar')),
            'An escaped double quote closes nothing, so the colon behind it stays inside the scalar.',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml("'foo'': bar")),
            'A doubled single quote closes nothing, so the colon behind it stays inside the scalar.',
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

        $this->assertTrue(
            $parser->supports(
                $this->createYaml(<<<'EOF'
                    foo:
                      test1: test2
                      test4: test4
                    EOF),
            ),
            'A nested YAML mapping should be interpreted as mapping.',
        );
    }

    public function testSupportsALongLine(): void
    {
        $parser = new YamlMappingParser($this->createStub(BlockParserInterface::class));

        $this->assertTrue(
            $parser->supports($this->createYaml(str_repeat('a', 1_000_000).': value')),
            'A mapping line with a long key should be interpreted as mapping.',
        );
        $this->assertSame(PREG_NO_ERROR, preg_last_error(), 'Detecting a long line should not run into a PCRE error.');
    }

    public function testExplicitKeyPatternMatchesALongLine(): void
    {
        $this->assertSame(
            1,
            preg_match(YamlMappingParser::EXPLICIT_KEY_PATTERN, '? '.str_repeat('a:b ', 25_000)),
            'A long explicit key should match the pattern.',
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

    public function testParse(): void
    {
        $blocks = [];
        foreach ([
            ['yaml' => 'foo: bar\n', 'start' => 0, 'length' => 9, 'indent' => 0],
            ['yaml' => 'fuz: baz\n', 'start' => 9, 'length' => 9, 'indent' => 0],
            ['yaml' => 'deep:\n  dup: 1\n', 'start' => 18, 'length' => 15, 'indent' => 0],
        ] as $blockConfig) {
            $blocks[] = new class(...$blockConfig) implements BlockInterface {
                /**
                 * @var string[]
                 */
                public array $possibleAnchors = [];

                public bool $locked = true;

                public function __construct(
                    public string $yaml,
                    public int $start,
                    public int $length,
                    public int $indent,
                ) {
                }

                public function read(?int $limit = null): string
                {
                    return $this->yaml;
                }

                public function lock(): never
                {
                    throw new \BadMethodCallException('Not implemented');
                }
            };
        }
        $blockCollection = $this->createMock(BlockCollectionInterface::class);
        $blockCollection->expects($this->exactly(4))->method('valid')->willReturnOnConsecutiveCalls(
            true,
            true,
            true,
            false,
        );
        $blockCollection->expects($this->exactly(3))->method('current')->willReturnOnConsecutiveCalls(
            $blocks[0],
            $blocks[1],
            $blocks[2],
        );
        $blockParser = $this->createMock(BlockParserInterface::class);
        $blockParser->expects($this->once())->method('parseBlocks')->willReturn($blockCollection);

        $yamlMappingKeyValueParser = $this->createStub(YamlMappingKeyValuePairParser::class);
        $yamlMappingKeyValueParser->method('willReturn')->willReturn(YamlMappingKeyValuePair::class);
        $nodeParsers = $this->createMock(NodeParserCollection::class);
        $nodeParsers->expects($this->exactly(3))->method('getParser')->willReturn(
            $yamlMappingKeyValueParser,
        );

        $parser = new YamlMappingParser($blockParser)->setNodeParsers($nodeParsers);

        $yamlReference = $this->createYaml(<<<'YAML'
            foo: bar
            fuz: baz
            deep:
              dup: 1

            YAML);
        $this->assertTrue($parser->supports($yamlReference), 'Mapping parser should support the given YAML.');

        $mapping = $parser->parse($yamlReference);

        $this->assertInstanceOf(YamlMapping::class, $mapping);
        $this->assertCount(3, $mapping->data);
        $this->assertSame(
            $mapping,
            $mapping->data[0]->parent,
            'Mapping should be the parent of the produced key value pair.',
        );
        $this->assertSame(
            $mapping,
            $mapping->data[1]->parent,
            'Mapping should be the parent of the produced key value pair.',
        );
        $this->assertSame(
            $mapping,
            $mapping->data[2]->parent,
            'Mapping should be the parent of the produced key value pair.',
        );
    }

    public function testParsePassesTheBlocksIndentOnToTheKeyValuePairParser(): void
    {
        $block = new class implements BlockInterface {
            /**
             * @var string[]
             */
            public array $possibleAnchors = [];

            public bool $locked = true;

            public int $indent = 2;

            public int $start = 0;

            public int $length = 9;

            public function read(?int $limit = null): never
            {
                throw new \BadMethodCallException('Not implemented');
            }

            public function lock(): never
            {
                throw new \BadMethodCallException('Not implemented');
            }
        };
        $blockCollection = $this->createMock(BlockCollectionInterface::class);
        $blockCollection->expects($this->exactly(2))->method('valid')->willReturnOnConsecutiveCalls(true, false);
        $blockCollection->expects($this->once())->method('current')->willReturn($block);
        $blockParser = $this->createMock(BlockParserInterface::class);
        $blockParser->expects($this->once())->method('parseBlocks')->willReturn($blockCollection);

        $keyValuePair = new YamlMappingKeyValuePair(
            $this->createStub(MappingKeyValuePairFormat::class),
            'foo',
            $this->createStub(YamlNode::class),
            null,
            $this->createStub(YamlReference::class),
        );
        $keyValuePairParser = $this->createMock(YamlMappingKeyValuePairParser::class);
        $keyValuePairParser->method('willReturn')->willReturn(YamlMappingKeyValuePair::class);
        $keyValuePairParser->expects($this->once())->method('parse')
            ->with(
                $this->anything(),
                $this->anything(),
                [
                    YamlMappingParser::OPTION_FIRST_LINE_COLUMN => 0,
                    YamlStringParser::OPTION_PARENT_INDENT => 2,
                    YamlMappingParser::OPTION_RESOLVED_POSSIBLE_ANCHORS => [],
                ],
            )
            ->willReturn($keyValuePair)
        ;
        $nodeParsers = $this->createMock(NodeParserCollection::class);
        $nodeParsers->expects($this->once())->method('getParser')->willReturn($keyValuePairParser);

        $parser = new YamlMappingParser($blockParser)->setNodeParsers($nodeParsers);
        $mapping = $parser->parse($this->createYaml("  foo: bar\n"));

        $this->assertInstanceOf(YamlMapping::class, $mapping);
        new \ReflectionClass($mapping->data[0])->initializeLazyObject($mapping->data[0]);
    }

    public function testParsePassesTheFirstLineIndentOptionOnToTheBlockParser(): void
    {
        $blockCollection = $this->createMock(BlockCollectionInterface::class);
        $blockCollection->expects($this->once())->method('valid')->willReturn(false);
        $blockCollection->expects($this->never())->method('current');

        $yamlReference = $this->createYaml("foo: bar\n");

        $blockParser = $this->createMock(BlockParserInterface::class);
        $blockParser->expects($this->once())->method('parseBlocks')
            ->with($yamlReference, 2)
            ->willReturn($blockCollection)
        ;

        $parser = new YamlMappingParser($blockParser)->setNodeParsers(
            $this->createStub(NodeParserCollection::class),
        );

        $parser->parse($yamlReference, null, [YamlMappingParser::OPTION_FIRST_LINE_INDENT => 2]);
    }

    public function testParseThrowsErrorOnAFirstLineIndentOptionOfTheWrongType(): void
    {
        $blockParser = $this->createMock(BlockParserInterface::class);
        $blockParser->expects($this->never())->method('parseBlocks');

        $parser = new YamlMappingParser($blockParser)->setNodeParsers(
            $this->createStub(NodeParserCollection::class),
        );

        $this->expectException(ParserException::class);
        $this->expectExceptionMessage(
            'Option "firstLineIndent" of the YamlMappingParser has to be an integer, string given.',
        );

        $parser->parse($this->createYaml("foo: bar\n"), null, [YamlMappingParser::OPTION_FIRST_LINE_INDENT => '2']);
    }

    public function testParseDefaultsToNoFirstLineIndent(): void
    {
        $blockCollection = $this->createMock(BlockCollectionInterface::class);
        $blockCollection->expects($this->once())->method('valid')->willReturn(false);
        $blockCollection->expects($this->never())->method('current');

        $yamlReference = $this->createYaml("foo: bar\n");

        $blockParser = $this->createMock(BlockParserInterface::class);
        $blockParser->expects($this->once())->method('parseBlocks')
            ->with($yamlReference, 0)
            ->willReturn($blockCollection)
        ;

        $parser = new YamlMappingParser($blockParser)->setNodeParsers(
            $this->createStub(NodeParserCollection::class),
        );

        $parser->parse($yamlReference);
    }

    public function testParseThrowsErrorOnAnExplicitKey(): void
    {
        $block = new class implements BlockInterface {
            /**
             * @var string[]
             */
            public array $possibleAnchors = [];

            public bool $locked = true;

            public int $start = 0;

            public int $length = 4;

            public int $indent = 0;

            public function read(?int $limit = null): never
            {
                throw new \BadMethodCallException('Not implemented');
            }

            public function lock(): never
            {
                throw new \BadMethodCallException('Not implemented');
            }
        };
        $blockCollection = $this->createMock(BlockCollectionInterface::class);
        $blockCollection->expects($this->once())->method('valid')->willReturn(true);
        $blockCollection->expects($this->once())->method('current')->willReturn($block);
        $blockParser = $this->createMock(BlockParserInterface::class);
        $blockParser->expects($this->once())->method('parseBlocks')->willReturn($blockCollection);

        $nodeParsers = $this->createMock(NodeParserCollection::class);
        $nodeParsers->expects($this->never())->method('getParser');

        $parser = new YamlMappingParser($blockParser)->setNodeParsers($nodeParsers);

        $this->expectException(ParserException::class);
        $this->expectExceptionMessage(<<<'MESSAGE'
            Complex mappings are not supported.
            """
            ? a
            """
            MESSAGE);

        $parser->parse($this->createYaml(<<<'YAML'
            ? a
            : b

            YAML));
    }

    public function testParseThrowsErrorOnAnExplicitKeyInALaterBlock(): void
    {
        $blocks = [];
        foreach ([
            ['start' => 0, 'length' => 5],
            ['start' => 5, 'length' => 4],
        ] as $blockConfig) {
            $blocks[] = new class(...$blockConfig) implements BlockInterface {
                /**
                 * @var string[]
                 */
                public array $possibleAnchors = [];

                public bool $locked = true;

                public int $indent = 0;

                public function __construct(
                    public int $start,
                    public int $length,
                ) {
                }

                public function read(?int $limit = null): never
                {
                    throw new \BadMethodCallException('Not implemented');
                }

                public function lock(): never
                {
                    throw new \BadMethodCallException('Not implemented');
                }
            };
        }
        $blockCollection = $this->createMock(BlockCollectionInterface::class);
        $blockCollection->expects($this->exactly(2))->method('valid')->willReturn(true);
        $blockCollection->expects($this->exactly(2))->method('current')->willReturnOnConsecutiveCalls(
            $blocks[0],
            $blocks[1],
        );
        $blockParser = $this->createMock(BlockParserInterface::class);
        $blockParser->expects($this->once())->method('parseBlocks')->willReturn($blockCollection);

        $yamlMappingKeyValueParser = $this->createStub(YamlMappingKeyValuePairParser::class);
        $yamlMappingKeyValueParser->method('willReturn')->willReturn(YamlMappingKeyValuePair::class);
        $nodeParsers = $this->createMock(NodeParserCollection::class);
        $nodeParsers->expects($this->once())->method('getParser')->willReturn($yamlMappingKeyValueParser);

        $parser = new YamlMappingParser($blockParser)->setNodeParsers($nodeParsers);

        $this->expectException(ParserException::class);
        $this->expectExceptionMessage(<<<'MESSAGE'
            Complex mappings are not supported.
            """
            ? b
            """
            MESSAGE);

        $parser->parse($this->createYaml(<<<'YAML'
            a: 1
            ? b
            : 2

            YAML));
    }

    public function testParseThrowsErrorOnAnExplicitKeyBehindACommentLine(): void
    {
        $block = new class implements BlockInterface {
            /**
             * @var string[]
             */
            public array $possibleAnchors = [];

            public bool $locked = true;

            public int $start = 0;

            public int $length = 16;

            public int $indent = 0;

            public function read(?int $limit = null): never
            {
                throw new \BadMethodCallException('Not implemented');
            }

            public function lock(): never
            {
                throw new \BadMethodCallException('Not implemented');
            }
        };
        $blockCollection = $this->createMock(BlockCollectionInterface::class);
        $blockCollection->expects($this->once())->method('valid')->willReturn(true);
        $blockCollection->expects($this->once())->method('current')->willReturn($block);
        $blockParser = $this->createMock(BlockParserInterface::class);
        $blockParser->expects($this->once())->method('parseBlocks')->willReturn($blockCollection);

        $nodeParsers = $this->createMock(NodeParserCollection::class);
        $nodeParsers->expects($this->never())->method('getParser');

        $parser = new YamlMappingParser($blockParser)->setNodeParsers($nodeParsers);

        $this->expectException(ParserException::class);
        $this->expectExceptionMessage(<<<'MESSAGE'
            Complex mappings are not supported.
            """
            # A comment
            ? a
            """
            MESSAGE);

        $parser->parse($this->createYaml(<<<'YAML'
            # A comment
            ? a
            : b

            YAML));
    }

    public function testParseTellsOnlyTheFirstPairWhereItsLineBegins(): void
    {
        $firstBlock = new class implements BlockInterface {
            /**
             * @var string[]
             */
            public array $possibleAnchors = [];

            public bool $locked = true;

            public int $indent = 2;

            public int $start = 0;

            public int $length = 5;

            public function read(?int $limit = null): never
            {
                throw new \BadMethodCallException('Not implemented');
            }

            public function lock(): never
            {
                throw new \BadMethodCallException('Not implemented');
            }
        };
        $secondBlock = clone $firstBlock;
        $secondBlock->start = 5;
        $secondBlock->length = 7;
        $blockCollection = $this->createMock(BlockCollectionInterface::class);
        $blockCollection->expects($this->exactly(3))->method('valid')->willReturnOnConsecutiveCalls(true, true, false);
        $blockCollection->expects($this->exactly(2))->method('current')
            ->willReturnOnConsecutiveCalls($firstBlock, $secondBlock)
        ;
        $blockParser = $this->createMock(BlockParserInterface::class);
        $blockParser->expects($this->once())->method('parseBlocks')->willReturn($blockCollection);

        $columns = [];
        $pairParser = $this->createMock(YamlMappingKeyValuePairParser::class);
        $pairParser->method('willReturn')->willReturn(YamlMappingKeyValuePair::class);
        $pairParser->expects($this->exactly(2))->method('parse')->willReturnCallback(
            function (YamlReference $yaml, ?YamlNode $parent, array $options) use (&$columns): YamlMappingKeyValuePair {
                $columns[] = $options[YamlMappingParser::OPTION_FIRST_LINE_COLUMN];

                return new YamlMappingKeyValuePair(
                    $this->createStub(MappingKeyValuePairFormat::class),
                    'foo',
                    $this->createStub(YamlNode::class),
                    null,
                    $this->createStub(YamlReference::class),
                );
            },
        );
        $nodeParsers = $this->createMock(NodeParserCollection::class);
        $nodeParsers->expects($this->exactly(2))->method('getParser')->willReturn($pairParser);

        $parser = new YamlMappingParser($blockParser)->setNodeParsers($nodeParsers);

        // The YAML string is the value of `- a: 1\n  b: 2`, so its first line begins at column 2
        $collection = $parser->parse($this->createYaml("a: 1\n  b: 2\n", setLength: true), options: [
            YamlMappingParser::OPTION_FIRST_LINE_INDENT => 2,
        ]);

        $this->assertInstanceOf(YamlMapping::class, $collection);
        foreach ($collection->data as $entry) {
            new \ReflectionClass($entry)->initializeLazyObject($entry);
        }
        $this->assertSame(
            [2, 0],
            $columns,
            'Only the pair on the first line should start at column 2, and every other pair at column 0.',
        );
    }

    public function testGetTags(): void
    {
        $parser = new YamlMappingParser($this->createStub(BlockParserInterface::class));

        $this->assertSame(['!!map'], $parser->getTags(), 'The block mapping parser answers to "!!map".');
    }

    public function testParseReadsAnEmptyYamlStringAsTheEmptyMapping(): void
    {
        $blockParser = $this->createStub(BlockParserInterface::class);
        $blockParser->method('parseBlocks')->willReturn($this->createStub(BlockCollectionInterface::class));

        $parser = new YamlMappingParser($blockParser)->setNodeParsers($this->createStub(NodeParserCollection::class));

        $node = $parser->parse($this->createYaml('', setLength: true));

        $this->assertInstanceOf(YamlMapping::class, $node);
        $this->assertCount(
            0,
            $node,
            'A "!!map" routes an empty YAML string here, and a collection tag over no content is the empty '
                .'collection.',
        );
    }

    /**
     * @param class-string<YamlMappingKeyValuePair|YamlMappingMergeKey> $expectedClass
     */
    #[DataProvider('provideParsePicksTheMergeKeyParserOnlyForAPlainMergeKeyCases')]
    public function testParsePicksTheMergeKeyParserOnlyForAPlainMergeKey(string $yaml, string $expectedClass): void
    {
        $block = new class(\strlen($yaml)) implements BlockInterface {
            /**
             * @var string[]
             */
            public array $possibleAnchors = [];

            public bool $locked = true;

            public int $indent = 0;

            public int $start = 0;

            public function __construct(
                public int $length,
            ) {
            }

            public function read(?int $limit = null): never
            {
                throw new \BadMethodCallException('Not implemented');
            }

            public function lock(): never
            {
                throw new \BadMethodCallException('Not implemented');
            }
        };
        $blockCollection = $this->createStub(BlockCollectionInterface::class);
        $blockCollection->method('valid')->willReturnOnConsecutiveCalls(true, false);
        $blockCollection->method('current')->willReturn($block);
        $blockParser = $this->createStub(BlockParserInterface::class);
        $blockParser->method('parseBlocks')->willReturn($blockCollection);

        $entryParser = $this->createStub(NodeParserInterface::class);
        $entryParser->method('willReturn')->willReturn($expectedClass);
        $nodeParsers = $this->createMock(NodeParserCollection::class);
        $nodeParsers->expects($this->once())->method('getParser')->with($expectedClass)->willReturn($entryParser);

        $mapping = new YamlMappingParser($blockParser)->setNodeParsers($nodeParsers)->parse($this->createYaml($yaml));

        $this->assertInstanceOf(YamlMapping::class, $mapping);
        $this->assertInstanceOf($expectedClass, $mapping->data[0]);
    }

    /**
     * @return iterable<string, array{
     *     yaml: string,
     *     expectedClass: class-string<YamlMappingKeyValuePair|YamlMappingMergeKey>,
     * }>
     */
    public static function provideParsePicksTheMergeKeyParserOnlyForAPlainMergeKeyCases(): iterable
    {
        yield 'a merge key' => ['yaml' => "<<: *a\n", 'expectedClass' => YamlMappingMergeKey::class];

        yield 'a merge key at the line end' => [
            'yaml' => <<<'YAML'
                <<:
                  a: 1

                YAML,
            'expectedClass' => YamlMappingMergeKey::class,
        ];

        yield 'a merge key at the end of the YAML string' => [
            'yaml' => '<<:',
            'expectedClass' => YamlMappingMergeKey::class,
        ];

        yield 'a space in front of the colon' => ['yaml' => "<< : *a\n", 'expectedClass' => YamlMappingMergeKey::class];

        yield 'an indented merge key' => ['yaml' => "  <<: *a\n", 'expectedClass' => YamlMappingMergeKey::class];

        yield 'a merge key behind a comment line' => [
            'yaml' => <<<'YAML'
                # Defaults
                <<: *a

                YAML,
            'expectedClass' => YamlMappingMergeKey::class,
        ];

        yield 'a third "<"' => ['yaml' => "<<<: a\n", 'expectedClass' => YamlMappingKeyValuePair::class];

        yield 'a character in front' => ['yaml' => "a<<: b\n", 'expectedClass' => YamlMappingKeyValuePair::class];

        yield 'a glued colon' => ['yaml' => "<<:x: y\n", 'expectedClass' => YamlMappingKeyValuePair::class];

        yield 'a single-quoted key' => ['yaml' => "'<<': *a\n", 'expectedClass' => YamlMappingKeyValuePair::class];

        yield 'a double-quoted key' => ['yaml' => "\"<<\": *a\n", 'expectedClass' => YamlMappingKeyValuePair::class];

        yield 'a tagged key' => ['yaml' => "!!str <<: *a\n", 'expectedClass' => YamlMappingKeyValuePair::class];
    }

    /**
     * @param array<string, mixed> $options
     */
    #[DataProvider('provideParseRecordsTheIndentationOfTheFirstEntryCases')]
    public function testParseRecordsTheIndentationOfTheFirstEntry(
        int $firstIndent,
        array $options,
        int $expectedIndentation,
    ): void {
        $firstBlock = $this->createStub(BlockInterface::class);
        $firstBlock->method(PropertyHook::get('indent'))->willReturn($firstIndent);
        $firstBlock->method(PropertyHook::get('start'))->willReturn(0);
        $firstBlock->method(PropertyHook::get('length'))->willReturn(5);
        $firstBlock->method(PropertyHook::get('possibleAnchors'))->willReturn([]);
        $secondBlock = $this->createStub(BlockInterface::class);
        $secondBlock->method(PropertyHook::get('indent'))->willReturn(9);
        $secondBlock->method(PropertyHook::get('start'))->willReturn(5);
        $secondBlock->method(PropertyHook::get('length'))->willReturn(5);
        $secondBlock->method(PropertyHook::get('possibleAnchors'))->willReturn([]);
        $blockCollection = $this->createMock(BlockCollectionInterface::class);
        $blockCollection->expects($this->exactly(3))->method('valid')->willReturnOnConsecutiveCalls(true, true, false);
        $blockCollection->expects($this->exactly(2))
            ->method('current')
            ->willReturnOnConsecutiveCalls($firstBlock, $secondBlock)
        ;
        $blockParser = $this->createStub(BlockParserInterface::class);
        $blockParser->method('parseBlocks')->willReturn($blockCollection);

        $entryParser = $this->createStub(YamlMappingKeyValuePairParser::class);
        $entryParser->method('willReturn')->willReturn(YamlMappingKeyValuePair::class);
        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getParser')->willReturn($entryParser);

        $parser = new YamlMappingParser($blockParser)->setNodeParsers($nodeParsers);
        $mapping = $parser->parse($this->createYaml("a: 1\nb: 2\n", setLength: true), null, $options);

        $this->assertInstanceOf(YamlMapping::class, $mapping);
        $this->assertSame(
            $expectedIndentation,
            $mapping->format->indentation,
            'The format should record how far the first entry sits to the right of the key or the "-".',
        );
    }

    /**
     * @return iterable<string, array{firstIndent: int, options: array<string, mixed>, expectedIndentation: int}>
     */
    public static function provideParseRecordsTheIndentationOfTheFirstEntryCases(): iterable
    {
        yield 'below a key' => [
            'firstIndent' => 4,
            'options' => [YamlStringParser::OPTION_PARENT_INDENT => 0],
            'expectedIndentation' => 4,
        ];

        yield 'below a key that is indented itself' => [
            'firstIndent' => 6,
            'options' => [YamlStringParser::OPTION_PARENT_INDENT => 2],
            'expectedIndentation' => 4,
        ];

        yield 'a root collection' => ['firstIndent' => 0, 'options' => [], 'expectedIndentation' => 2];
    }

    public function testParseGivesACollectionWithoutEntriesTheDefaultIndentation(): void
    {
        $blockParser = $this->createStub(BlockParserInterface::class);
        $blockParser->method('parseBlocks')->willReturn($this->createStub(BlockCollectionInterface::class));

        $parser = new YamlMappingParser($blockParser)->setNodeParsers($this->createStub(NodeParserCollection::class));

        $mapping = $parser->parse(
            $this->createYaml('', setLength: true),
            null,
            [YamlStringParser::OPTION_PARENT_INDENT => 4],
        );

        $this->assertInstanceOf(YamlMapping::class, $mapping);
        $this->assertSame(
            2,
            $mapping->format->indentation,
            'A collection without entries has nothing to count from, so it should keep the default.',
        );
    }

    public function testParseThrowsErrorOnAParentIndentOptionOfTheWrongType(): void
    {
        $blockParser = $this->createMock(BlockParserInterface::class);
        $blockParser->expects($this->never())->method('parseBlocks');

        $parser = new YamlMappingParser($blockParser)->setNodeParsers(
            $this->createStub(NodeParserCollection::class),
        );

        $this->expectException(ParserException::class);
        $this->expectExceptionMessage(
            'Option "parentIndent" of the YamlMappingParser has to be an integer, string given.',
        );

        $parser->parse($this->createYaml("foo: bar\n"), null, [YamlStringParser::OPTION_PARENT_INDENT => '2']);
    }

    #[DataProvider('provideParseReadsTheBlankAndCommentLinesBehindTheLastEntryCases')]
    public function testParseReadsTheBlankAndCommentLinesBehindTheLastEntry(
        string $yaml,
        ?int $length,
        string $expectedBlankLines,
        ?string $expectedComment,
    ): void {
        $block = new class implements BlockInterface {
            /**
             * @var string[]
             */
            public array $possibleAnchors = [];

            public bool $locked = true;

            public int $indent = 0;

            public int $start = 0;

            public int $length = 5;

            public function read(?int $limit = null): never
            {
                throw new \BadMethodCallException('Not implemented');
            }

            public function lock(): never
            {
                throw new \BadMethodCallException('Not implemented');
            }
        };
        $blockCollection = $this->createMock(BlockCollectionInterface::class);
        $blockCollection->expects($this->exactly(2))->method('valid')->willReturnOnConsecutiveCalls(true, false);
        $blockCollection->expects($this->once())->method('current')->willReturn($block);
        $blockParser = $this->createStub(BlockParserInterface::class);
        $blockParser->method('parseBlocks')->willReturn($blockCollection);

        $entryParser = $this->createStub(YamlMappingKeyValuePairParser::class);
        $entryParser->method('willReturn')->willReturn(YamlMappingKeyValuePair::class);
        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getParser')->willReturn($entryParser);

        $parser = new YamlMappingParser($blockParser)->setNodeParsers($nodeParsers);
        $mapping = $parser->parse(new YamlReference(new YamlDataHolder($yaml), length: $length));

        $this->assertInstanceOf(YamlMapping::class, $mapping);
        $this->assertSame(
            $expectedBlankLines,
            $mapping->format->blankLinesBehindLastEntry,
            'The blank lines in front of the closing comment should be read into the format.',
        );
        if ($expectedComment === null) {
            $this->assertNull($mapping->closingComment, 'Without comment lines behind the last entry there is none.');

            return;
        }

        $this->assertInstanceOf(
            Comment::class,
            $mapping->closingComment,
            'The comment lines behind the last entry should be read into the closing comment.',
        );
        $this->assertSame($expectedComment, $mapping->closingComment->comment, 'The comment content should be read.');
    }

    /**
     * @return iterable<string, array{
     *     yaml: string,
     *     length: null|int,
     *     expectedBlankLines: string,
     *     expectedComment: null|string,
     * }>
     */
    public static function provideParseReadsTheBlankAndCommentLinesBehindTheLastEntryCases(): iterable
    {
        yield 'nothing behind the last entry' => [
            'yaml' => "a: 1\n",
            'length' => 5,
            'expectedBlankLines' => '',
            'expectedComment' => null,
        ];

        yield 'blank line behind the last entry' => [
            'yaml' => "a: 1\n\n",
            'length' => 6,
            'expectedBlankLines' => "\n",
            'expectedComment' => null,
        ];

        yield 'comment lines behind the last entry' => [
            'yaml' => <<<'YAML'
                a: 1
                # last

                # more

                YAML,
            'length' => 20,
            'expectedBlankLines' => '',
            'expectedComment' => "last\nmore",
        ];

        yield 'comment line in front of the end of the YAML string' => [
            'yaml' => "a: 1\n# last\n# outside\n",
            'length' => 12,
            'expectedBlankLines' => '',
            'expectedComment' => 'last',
        ];

        yield 'comment line running to the end of the stream' => [
            'yaml' => "a: 1\n# last\n",
            'length' => null,
            'expectedBlankLines' => '',
            'expectedComment' => 'last',
        ];

        yield 'blank lines in front of the comment lines' => [
            'yaml' => "a: 1\n\n  \n# last\n",
            'length' => null,
            'expectedBlankLines' => "\n  \n",
            'expectedComment' => 'last',
        ];

        yield 'blank line beyond the end of the YAML string' => [
            'yaml' => "a: 1\n\n\n",
            'length' => 6,
            'expectedBlankLines' => "\n",
            'expectedComment' => null,
        ];
    }
}
