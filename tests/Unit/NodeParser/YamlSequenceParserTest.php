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
use YamlSurgeon\Format\SequenceItemFormat;
use YamlSurgeon\Node\Comment;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlSequence;
use YamlSurgeon\Node\YamlSequenceItem;
use YamlSurgeon\NodeParser\DefaultPriority;
use YamlSurgeon\NodeParser\NodeParserCollection;
use YamlSurgeon\NodeParser\NodeParserInterface;
use YamlSurgeon\NodeParser\YamlSequenceItemParser;
use YamlSurgeon\NodeParser\YamlSequenceParser;
use YamlSurgeon\NodeParser\YamlStringParser;
use YamlSurgeon\YamlDataHolder;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversClass(YamlSequenceParser::class)]
#[UsesClass(YamlSequence::class)]
#[UsesClass(YamlSequenceItem::class)]
#[UsesClass(BlockCollectionFormat::class)]
#[UsesClass(Comment::class)]
#[UsesClass(ParserException::class)]
#[UsesClass(YamlDataHolder::class)]
#[UsesClass(YamlReference::class)]
final class YamlSequenceParserTest extends TestCase
{
    use CreateYamlTrait;

    public function testImplementsNodeParserInterface(): void
    {
        $parser = new YamlSequenceParser($this->createStub(BlockParserInterface::class));

        $this->assertInstanceOf(NodeParserInterface::class, $parser);
    }

    public function testGetPriority(): void
    {
        $this->assertSame(
            DefaultPriority::SEQUENCE_PARSER,
            new YamlSequenceParser($this->createStub(BlockParserInterface::class))->getPriority(),
        );
    }

    public function testSupports(): void
    {
        $parser = new YamlSequenceParser($this->createStub(BlockParserInterface::class));

        $this->assertTrue(
            $parser->supports($this->createYaml('- foo')),
            'An indicator followed by a space opens a block sequence.',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml("-\tfoo")),
            'A tab separates the indicator from its value as well, same as symfony.',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml('  - foo')),
            'An indented sequence entry is a sequence as well.',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml('- foo: bar')),
            'An entry can hold a mapping.',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml('-')),
            'A lone indicator is an entry with an empty value.',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml("-\n")),
            'A lone indicator followed by a line break is an entry with an empty value.',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml('- ')),
            'A lone indicator followed by a space is an entry with an empty value.',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml('-foo')),
            'An indicator needs whitespace or the line end behind it, so "-foo" is a plain scalar.',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml('-1')),
            'A negative number is no sequence entry.',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml('-.5')),
            'A negative float is no sequence entry.',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml('--- foo')),
            'A document marker is no sequence entry.',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml('foo: bar')),
            'A mapping is no sequence.',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml('[1, 2]')),
            'A flow sequence is no block sequence.',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml('')),
            'An empty region is no sequence.',
        );

        $this->assertTrue(
            $parser->supports(
                $this->createYaml(<<<'YAML'
                    - first value
                    - second value
                    YAML),
            ),
            'A sequence of multiple entries is detected by its first line.',
        );
    }

    public function testWillReturn(): void
    {
        $this->assertSame(
            YamlSequence::class,
            new YamlSequenceParser($this->createStub(BlockParserInterface::class))->willReturn(),
        );
    }

    public function testParseThrowsErrorIfNodeParsersAreNotSet(): void
    {
        $parser = new YamlSequenceParser($this->createStub(BlockParserInterface::class));

        $this->expectException(ParserException::class);
        $this->expectExceptionMessage('YamlSequenceParser requires the node parser collection to be set.');

        $parser->parse($this->createStub(YamlReference::class));
    }

    public function testParse(): void
    {
        $blocks = [];
        foreach ([
            ['start' => 0, 'length' => 14],
            ['start' => 14, 'length' => 15],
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
        $blockCollection->expects($this->exactly(3))->method('valid')->willReturnOnConsecutiveCalls(
            true,
            true,
            false,
        );
        $blockCollection->expects($this->exactly(2))->method('current')->willReturnOnConsecutiveCalls(
            $blocks[0],
            $blocks[1],
        );
        $blockParser = $this->createMock(BlockParserInterface::class);
        $blockParser->expects($this->once())->method('parseBlocks')->willReturn($blockCollection);

        $itemParser = $this->createStub(YamlSequenceItemParser::class);
        $itemParser->method('willReturn')->willReturn(YamlSequenceItem::class);
        $nodeParsers = $this->createMock(NodeParserCollection::class);
        $nodeParsers->expects($this->exactly(2))->method('getParser')->willReturn($itemParser);

        $parser = new YamlSequenceParser($blockParser)->setNodeParsers($nodeParsers);

        $yamlReference = $this->createYaml(<<<'YAML'
            - first value
            - second value

            YAML);
        $this->assertTrue($parser->supports($yamlReference), 'The sequence parser should support the given YAML.');

        $sequence = $parser->parse($yamlReference);

        $this->assertInstanceOf(YamlSequence::class, $sequence);
        $this->assertCount(2, $sequence->data, 'Every block should have become one item of the sequence.');
        $this->assertSame(
            $sequence,
            $sequence->data[0]->parent,
            'The sequence should be the parent of the produced item.',
        );
        $this->assertSame(
            $sequence,
            $sequence->data[1]->parent,
            'The sequence should be the parent of the produced item.',
        );
    }

    public function testParsePassesTheBlocksIndentOnToTheItemParser(): void
    {
        $block = new class implements BlockInterface {
            /**
             * @var string[]
             */
            public array $possibleAnchors = [];

            public bool $locked = true;

            public int $indent = 4;

            public int $start = 0;

            public int $length = 6;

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

        $item = new YamlSequenceItem(
            $this->createStub(SequenceItemFormat::class),
            $this->createStub(YamlNode::class),
            null,
        );
        $itemParser = $this->createMock(YamlSequenceItemParser::class);
        $itemParser->method('willReturn')->willReturn(YamlSequenceItem::class);
        $itemParser->expects($this->once())->method('parse')
            ->with(
                $this->anything(),
                $this->anything(),
                [
                    YamlSequenceParser::OPTION_FIRST_LINE_COLUMN => 0,
                    YamlStringParser::OPTION_PARENT_INDENT => 4,
                    YamlSequenceParser::OPTION_RESOLVED_POSSIBLE_ANCHORS => [],
                ],
            )
            ->willReturn($item)
        ;
        $nodeParsers = $this->createMock(NodeParserCollection::class);
        $nodeParsers->expects($this->once())->method('getParser')->willReturn($itemParser);

        $parser = new YamlSequenceParser($blockParser)->setNodeParsers($nodeParsers);
        $sequence = $parser->parse($this->createYaml("  - foo\n"));

        $this->assertInstanceOf(YamlSequence::class, $sequence);
        new \ReflectionClass($sequence->data[0])->initializeLazyObject($sequence->data[0]);
    }

    public function testParsePassesTheFirstLineIndentOptionOnToTheBlockParser(): void
    {
        $blockCollection = $this->createMock(BlockCollectionInterface::class);
        $blockCollection->expects($this->once())->method('valid')->willReturn(false);
        $blockCollection->expects($this->never())->method('current');

        $yamlReference = $this->createYaml("- first value\n");

        $blockParser = $this->createMock(BlockParserInterface::class);
        $blockParser->expects($this->once())->method('parseBlocks')
            ->with($yamlReference, 4)
            ->willReturn($blockCollection)
        ;

        $parser = new YamlSequenceParser($blockParser)->setNodeParsers(
            $this->createStub(NodeParserCollection::class),
        );

        $parser->parse($yamlReference, null, [YamlSequenceParser::OPTION_FIRST_LINE_INDENT => 4]);
    }

    public function testParseThrowsErrorOnAFirstLineIndentOptionOfTheWrongType(): void
    {
        $blockParser = $this->createMock(BlockParserInterface::class);
        $blockParser->expects($this->never())->method('parseBlocks');

        $parser = new YamlSequenceParser($blockParser)->setNodeParsers(
            $this->createStub(NodeParserCollection::class),
        );

        $this->expectException(ParserException::class);
        $this->expectExceptionMessage(
            'Option "firstLineIndent" of the YamlSequenceParser has to be an integer, string given.',
        );

        $parser->parse($this->createYaml("- first value\n"), null, [
            YamlSequenceParser::OPTION_FIRST_LINE_INDENT => '4',
        ]);
    }

    public function testParseDefaultsToNoFirstLineIndent(): void
    {
        $blockCollection = $this->createMock(BlockCollectionInterface::class);
        $blockCollection->expects($this->once())->method('valid')->willReturn(false);
        $blockCollection->expects($this->never())->method('current');

        $yamlReference = $this->createYaml("- first value\n");

        $blockParser = $this->createMock(BlockParserInterface::class);
        $blockParser->expects($this->once())->method('parseBlocks')
            ->with($yamlReference, 0)
            ->willReturn($blockCollection)
        ;

        $parser = new YamlSequenceParser($blockParser)->setNodeParsers(
            $this->createStub(NodeParserCollection::class),
        );

        $parser->parse($yamlReference);
    }

    public function testParseTellsOnlyTheFirstItemWhereItsLineBegins(): void
    {
        $firstBlock = new class implements BlockInterface {
            /**
             * @var string[]
             */
            public array $possibleAnchors = [];

            public bool $locked = true;

            public int $indent = 2;

            public int $start = 0;

            public int $length = 4;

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
        $secondBlock->start = 4;
        $secondBlock->length = 6;
        $blockCollection = $this->createMock(BlockCollectionInterface::class);
        $blockCollection->expects($this->exactly(3))->method('valid')->willReturnOnConsecutiveCalls(true, true, false);
        $blockCollection->expects($this->exactly(2))->method('current')
            ->willReturnOnConsecutiveCalls($firstBlock, $secondBlock)
        ;
        $blockParser = $this->createMock(BlockParserInterface::class);
        $blockParser->expects($this->once())->method('parseBlocks')->willReturn($blockCollection);

        $columns = [];
        $itemParser = $this->createMock(YamlSequenceItemParser::class);
        $itemParser->method('willReturn')->willReturn(YamlSequenceItem::class);
        $itemParser->expects($this->exactly(2))->method('parse')->willReturnCallback(
            function (YamlReference $yaml, ?YamlNode $parent, array $options) use (&$columns): YamlSequenceItem {
                $columns[] = $options[YamlSequenceParser::OPTION_FIRST_LINE_COLUMN];

                return new YamlSequenceItem(
                    $this->createStub(SequenceItemFormat::class),
                    $this->createStub(YamlNode::class),
                    null,
                );
            },
        );
        $nodeParsers = $this->createMock(NodeParserCollection::class);
        $nodeParsers->expects($this->exactly(2))->method('getParser')->willReturn($itemParser);

        $parser = new YamlSequenceParser($blockParser)->setNodeParsers($nodeParsers);

        // The YAML string is the value of `- - a\n  - b`, so its first line begins at column 2
        $collection = $parser->parse($this->createYaml("- a\n  - b\n", setLength: true), options: [
            YamlSequenceParser::OPTION_FIRST_LINE_INDENT => 2,
        ]);

        $this->assertInstanceOf(YamlSequence::class, $collection);
        foreach ($collection->data as $entry) {
            new \ReflectionClass($entry)->initializeLazyObject($entry);
        }
        $this->assertSame(
            [2, 0],
            $columns,
            'Only the item on the first line should start at column 2, and every other item at column 0.',
        );
    }

    public function testGetTags(): void
    {
        $parser = new YamlSequenceParser($this->createStub(BlockParserInterface::class));

        $this->assertSame(['!!seq'], $parser->getTags(), 'The block sequence parser answers to "!!seq".');
    }

    public function testParseReadsAnEmptyYamlStringAsTheEmptySequence(): void
    {
        $blockParser = $this->createStub(BlockParserInterface::class);
        $blockParser->method('parseBlocks')->willReturn($this->createStub(BlockCollectionInterface::class));

        $parser = new YamlSequenceParser($blockParser)->setNodeParsers($this->createStub(NodeParserCollection::class));

        $node = $parser->parse($this->createYaml('', setLength: true));

        $this->assertInstanceOf(YamlSequence::class, $node);
        $this->assertCount(
            0,
            $node,
            'A "!!seq" routes an empty YAML string here, and a collection tag over no content is the empty '
                .'collection.',
        );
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
        $firstBlock->method(PropertyHook::get('length'))->willReturn(4);
        $firstBlock->method(PropertyHook::get('possibleAnchors'))->willReturn([]);
        $secondBlock = $this->createStub(BlockInterface::class);
        $secondBlock->method(PropertyHook::get('indent'))->willReturn(9);
        $secondBlock->method(PropertyHook::get('start'))->willReturn(4);
        $secondBlock->method(PropertyHook::get('length'))->willReturn(4);
        $secondBlock->method(PropertyHook::get('possibleAnchors'))->willReturn([]);
        $blockCollection = $this->createMock(BlockCollectionInterface::class);
        $blockCollection->expects($this->exactly(3))->method('valid')->willReturnOnConsecutiveCalls(true, true, false);
        $blockCollection->expects($this->exactly(2))
            ->method('current')
            ->willReturnOnConsecutiveCalls($firstBlock, $secondBlock)
        ;
        $blockParser = $this->createStub(BlockParserInterface::class);
        $blockParser->method('parseBlocks')->willReturn($blockCollection);

        $entryParser = $this->createStub(YamlSequenceItemParser::class);
        $entryParser->method('willReturn')->willReturn(YamlSequenceItem::class);
        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getParser')->willReturn($entryParser);

        $parser = new YamlSequenceParser($blockParser)->setNodeParsers($nodeParsers);
        $sequence = $parser->parse($this->createYaml("- 1\n- 2\n", setLength: true), null, $options);

        $this->assertInstanceOf(YamlSequence::class, $sequence);
        $this->assertSame(
            $expectedIndentation,
            $sequence->format->indentation,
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

        yield 'a sequence in the column of its key' => [
            'firstIndent' => 2,
            'options' => [YamlStringParser::OPTION_PARENT_INDENT => 2],
            'expectedIndentation' => 0,
        ];

        yield 'a root collection' => ['firstIndent' => 0, 'options' => [], 'expectedIndentation' => 2];
    }

    public function testParseGivesACollectionWithoutEntriesTheDefaultIndentation(): void
    {
        $blockParser = $this->createStub(BlockParserInterface::class);
        $blockParser->method('parseBlocks')->willReturn($this->createStub(BlockCollectionInterface::class));

        $parser = new YamlSequenceParser($blockParser)->setNodeParsers($this->createStub(NodeParserCollection::class));

        $sequence = $parser->parse(
            $this->createYaml('', setLength: true),
            null,
            [YamlStringParser::OPTION_PARENT_INDENT => 4],
        );

        $this->assertInstanceOf(YamlSequence::class, $sequence);
        $this->assertSame(
            2,
            $sequence->format->indentation,
            'A collection without entries has nothing to count from, so it should keep the default.',
        );
    }

    public function testParseThrowsErrorOnAParentIndentOptionOfTheWrongType(): void
    {
        $blockParser = $this->createMock(BlockParserInterface::class);
        $blockParser->expects($this->never())->method('parseBlocks');

        $parser = new YamlSequenceParser($blockParser)->setNodeParsers(
            $this->createStub(NodeParserCollection::class),
        );

        $this->expectException(ParserException::class);
        $this->expectExceptionMessage(
            'Option "parentIndent" of the YamlSequenceParser has to be an integer, string given.',
        );

        $parser->parse($this->createYaml("- foo\n"), null, [YamlStringParser::OPTION_PARENT_INDENT => '2']);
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

        $entryParser = $this->createStub(YamlSequenceItemParser::class);
        $entryParser->method('willReturn')->willReturn(YamlSequenceItem::class);
        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getParser')->willReturn($entryParser);

        $parser = new YamlSequenceParser($blockParser)->setNodeParsers($nodeParsers);
        $sequence = $parser->parse(new YamlReference(new YamlDataHolder($yaml), length: $length));

        $this->assertInstanceOf(YamlSequence::class, $sequence);
        $this->assertSame(
            $expectedBlankLines,
            $sequence->format->blankLinesBehindLastEntry,
            'The blank lines in front of the closing comment should be read into the format.',
        );
        if ($expectedComment === null) {
            $this->assertNull($sequence->closingComment, 'Without comment lines behind the last entry there is none.');

            return;
        }

        $this->assertInstanceOf(
            Comment::class,
            $sequence->closingComment,
            'The comment lines behind the last entry should be read into the closing comment.',
        );
        $this->assertSame($expectedComment, $sequence->closingComment->comment, 'The comment content should be read.');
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
            'yaml' => "- ab\n",
            'length' => 5,
            'expectedBlankLines' => '',
            'expectedComment' => null,
        ];

        yield 'blank line behind the last entry' => [
            'yaml' => "- ab\n\n",
            'length' => 6,
            'expectedBlankLines' => "\n",
            'expectedComment' => null,
        ];

        yield 'comment lines behind the last entry' => [
            'yaml' => <<<'YAML'
                - ab
                # last

                # more

                YAML,
            'length' => 20,
            'expectedBlankLines' => '',
            'expectedComment' => "last\nmore",
        ];

        yield 'comment line in front of the end of the YAML string' => [
            'yaml' => "- ab\n# last\n# outside\n",
            'length' => 12,
            'expectedBlankLines' => '',
            'expectedComment' => 'last',
        ];

        yield 'comment line running to the end of the stream' => [
            'yaml' => "- ab\n# last\n",
            'length' => null,
            'expectedBlankLines' => '',
            'expectedComment' => 'last',
        ];

        yield 'blank lines in front of the comment lines' => [
            'yaml' => "- ab\n\n  \n# last\n",
            'length' => null,
            'expectedBlankLines' => "\n  \n",
            'expectedComment' => 'last',
        ];

        yield 'blank line beyond the end of the YAML string' => [
            'yaml' => "- ab\n\n\n",
            'length' => 6,
            'expectedBlankLines' => "\n",
            'expectedComment' => null,
        ];
    }
}
