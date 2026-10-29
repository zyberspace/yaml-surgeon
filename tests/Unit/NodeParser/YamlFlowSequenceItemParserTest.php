<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\NodeParser;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Format\FlowCollectionFormat;
use YamlSurgeon\Format\FlowSequenceItemFormat;
use YamlSurgeon\Format\StringFormat;
use YamlSurgeon\Node\Anchor;
use YamlSurgeon\Node\LineComment;
use YamlSurgeon\Node\Tag;
use YamlSurgeon\Node\TrailingComment;
use YamlSurgeon\Node\YamlFlowMapping;
use YamlSurgeon\Node\YamlFlowSequence;
use YamlSurgeon\Node\YamlFlowSequenceItem;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlString;
use YamlSurgeon\NodeParser\DefaultPriority;
use YamlSurgeon\NodeParser\NodeParserCollection;
use YamlSurgeon\NodeParser\NodeParserInterface;
use YamlSurgeon\NodeParser\YamlFlowMappingParser;
use YamlSurgeon\NodeParser\YamlFlowSequenceItemParser;
use YamlSurgeon\NodeParser\YamlStringParser;
use YamlSurgeon\YamlDataHolder;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversClass(YamlFlowSequenceItemParser::class)]
#[UsesClass(Anchor::class)]
#[UsesClass(LineComment::class)]
#[UsesClass(TrailingComment::class)]
#[UsesClass(Tag::class)]
#[UsesClass(FlowCollectionFormat::class)]
#[UsesClass(FlowSequenceItemFormat::class)]
#[UsesClass(StringFormat::class)]
#[UsesClass(YamlFlowMapping::class)]
#[UsesClass(ParserException::class)]
#[UsesClass(YamlDataHolder::class)]
#[UsesClass(YamlFlowSequenceItem::class)]
#[UsesClass(YamlString::class)]
#[UsesClass(YamlReference::class)]
final class YamlFlowSequenceItemParserTest extends TestCase
{
    use CreateYamlTrait;

    public function testImplementsNodeParserInterface(): void
    {
        $this->assertInstanceOf(NodeParserInterface::class, new YamlFlowSequenceItemParser());
    }

    public function testGetPriority(): void
    {
        $this->assertSame(DefaultPriority::FLOW_SEQUENCE_ITEM_PARSER, new YamlFlowSequenceItemParser()->getPriority());
    }

    public function testSupportsIsAlwaysFalse(): void
    {
        // @phpstan-ignore method.impossibleType
        $this->assertFalse(
            new YamlFlowSequenceItemParser()->supports($this->createYaml('1')),
            'The item parser is only ever used by the flow sequence parser and detects nothing on its own.',
        );
    }

    public function testWillReturn(): void
    {
        $this->assertSame(YamlFlowSequenceItem::class, new YamlFlowSequenceItemParser()->willReturn());
    }

    public function testParseThrowsErrorWithoutAYamlLength(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('YamlFlowSequenceItemParser requires the length of yaml reference to be set.');

        new YamlFlowSequenceItemParser()->parse($this->createYaml('1'), $this->createStub(YamlFlowSequence::class));
    }

    public function testParseThrowsErrorOnAWrongParent(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'YamlFlowSequenceItemParser can only be parsed with a parent of type YamlFlowSequence.',
        );

        new YamlFlowSequenceItemParser()->parse(
            $this->createYaml('1', setLength: true),
            $this->createStub(YamlNode::class),
        );
    }

    public function testParseThrowsErrorWithoutTheNodeParserCollection(): void
    {
        $this->expectException(ParserException::class);
        $this->expectExceptionMessage('YamlFlowSequenceItemParser requires the node parser collection to be set.');

        new YamlFlowSequenceItemParser()->parse(
            $this->createYaml('1', setLength: true),
            $this->createStub(YamlFlowSequence::class),
        );
    }

    #[DataProvider('provideParseCutsTheWhitespaceOffCases')]
    public function testParseCutsTheWhitespaceOff(
        string $yaml,
        string $expectedWhitespaceBefore,
        string $expectedValue,
        string $expectedWhitespaceAfter,
    ): void {
        $parser = new YamlFlowSequenceItemParser()->setNodeParsers($this->createNodeParserCollection());

        $item = $parser->parse($this->createYaml($yaml, setLength: true), $this->createStub(YamlFlowSequence::class));

        $this->assertInstanceOf(YamlFlowSequenceItem::class, $item);
        $this->assertSame(
            $expectedWhitespaceBefore,
            $item->format->whitespaceBefore,
            'The whitespace in front of the value should be recorded, not thrown away.',
        );
        $this->assertSame(
            $expectedWhitespaceAfter,
            $item->format->whitespaceAfter,
            'The whitespace behind the value should be recorded as well.',
        );
        $this->assertSame(
            $expectedValue,
            (string) $item->data->yaml,
            'What is left in between is the value.',
        );
        $this->assertFalse($item->wasChanged, 'A freshly parsed item is not changed.');
    }

    /**
     * @return iterable<string, array{
     *     yaml: string,
     *     expectedWhitespaceBefore: string,
     *     expectedValue: string,
     *     expectedWhitespaceAfter: string,
     * }>
     */
    public static function provideParseCutsTheWhitespaceOffCases(): iterable
    {
        yield 'no whitespace at all' => [
            'yaml' => '1',
            'expectedWhitespaceBefore' => '',
            'expectedValue' => '1',
            'expectedWhitespaceAfter' => '',
        ];

        yield 'a space in front' => [
            'yaml' => ' 1',
            'expectedWhitespaceBefore' => ' ',
            'expectedValue' => '1',
            'expectedWhitespaceAfter' => '',
        ];

        yield 'a space on either side' => [
            'yaml' => ' 1 ',
            'expectedWhitespaceBefore' => ' ',
            'expectedValue' => '1',
            'expectedWhitespaceAfter' => ' ',
        ];

        yield 'a line break in front' => [
            'yaml' => "\n  1",
            'expectedWhitespaceBefore' => "\n  ",
            'expectedValue' => '1',
            'expectedWhitespaceAfter' => '',
        ];

        yield 'the empty entry of `[,]`' => [
            'yaml' => '',
            'expectedWhitespaceBefore' => '',
            'expectedValue' => '',
            'expectedWhitespaceAfter' => '',
        ];

        yield 'an entry that is nothing but whitespace' => [
            'yaml' => ' ',
            'expectedWhitespaceBefore' => ' ',
            'expectedValue' => '',
            'expectedWhitespaceAfter' => '',
        ];

        yield 'a scalar holding spaces of its own' => [
            'yaml' => ' foo bar ',
            'expectedWhitespaceBefore' => ' ',
            'expectedValue' => 'foo bar',
            'expectedWhitespaceAfter' => ' ',
        ];
    }

    public function testParseHandsACommentInFrontOfTheEntryToTheValue(): void
    {
        $parser = new YamlFlowSequenceItemParser()->setNodeParsers($this->createNodeParserCollection());

        $item = $parser->parse(
            $this->createYaml("\n  # about the entry below\n  1", setLength: true),
            $this->createStub(YamlFlowSequence::class),
        );

        $this->assertInstanceOf(YamlFlowSequenceItem::class, $item);
        $this->assertSame(
            'about the entry below',
            $item->value->lineComment?->text,
            'A comment run in front of an entry should describe its value.',
        );
        $this->assertNull($item->lineComment, 'The item should give the comment run in front of it to its value.');
        $this->assertSame(
            '  ',
            $item->format->whitespaceBefore,
            'Only the whitespace behind the comment is the entry\'s own.',
        );
    }

    #[DataProvider('provideParseRecordsTheWhitespaceAroundTheCommentLinesInFrontOfTheItemCases')]
    public function testParseRecordsTheWhitespaceAroundTheCommentLinesInFrontOfTheItem(
        string $yaml,
        string $expectedWhitespaceBeforeLineComment,
        string $expectedWhitespaceBefore,
    ): void {
        $parser = new YamlFlowSequenceItemParser()->setNodeParsers($this->createNodeParserCollection());

        $item = $parser->parse($this->createYaml($yaml, setLength: true), $this->createStub(YamlFlowSequence::class));

        $this->assertInstanceOf(YamlFlowSequenceItem::class, $item);
        $this->assertSame(
            $expectedWhitespaceBeforeLineComment,
            $item->format->whitespaceBeforeLineComment,
            'The whitespace in front of the comment lines should be recorded, so a dump writes it back.',
        );
        $this->assertSame(
            $expectedWhitespaceBefore,
            $item->format->whitespaceBefore,
            'The indentation in front of the item should be recorded.',
        );
    }

    /**
     * @return iterable<string, array{
     *     yaml: string,
     *     expectedWhitespaceBeforeLineComment: string,
     *     expectedWhitespaceBefore: string,
     * }>
     */
    public static function provideParseRecordsTheWhitespaceAroundTheCommentLinesInFrontOfTheItemCases(): iterable
    {
        yield 'comment lines on a line of their own' => [
            'yaml' => "\n  # c\n  1",
            'expectedWhitespaceBeforeLineComment' => "\n",
            'expectedWhitespaceBefore' => '  ',
        ];

        yield 'blank lines around the comment lines' => [
            'yaml' => "\n \n  # c\n  # d\n\n  1",
            'expectedWhitespaceBeforeLineComment' => "\n \n",
            'expectedWhitespaceBefore' => '  ',
        ];

        yield 'comment lines behind the opener' => [
            'yaml' => " # c\n  1",
            'expectedWhitespaceBeforeLineComment' => '',
            'expectedWhitespaceBefore' => '  ',
        ];

        yield 'comment lines in a CRLF file' => [
            'yaml' => "\r\n  # c\r\n\r\n  1",
            'expectedWhitespaceBeforeLineComment' => "\r\n",
            'expectedWhitespaceBefore' => '  ',
        ];

        yield 'blank lines without comment lines' => [
            'yaml' => "\n\n  1",
            'expectedWhitespaceBeforeLineComment' => '',
            'expectedWhitespaceBefore' => "\n\n  ",
        ];
    }

    #[DataProvider('provideParseRecordsWhatStandsBetweenThePropertiesAndTheValueCases')]
    public function testParseRecordsWhatStandsBetweenThePropertiesAndTheValue(
        string $yaml,
        FlowSequenceItemFormat $expectedFormat,
    ): void {
        $parser = new YamlFlowSequenceItemParser()->setNodeParsers($this->createNodeParserCollection());

        $item = $parser->parse($this->createYaml($yaml, setLength: true), $this->createStub(YamlFlowSequence::class));

        $this->assertInstanceOf(YamlFlowSequenceItem::class, $item);
        $this->assertEquals(
            $expectedFormat,
            $item->format,
            'The comment lines and the whitespace between the properties and the value should be recorded.',
        );
    }

    /**
     * @return iterable<string, array{yaml: string, expectedFormat: FlowSequenceItemFormat}>
     */
    public static function provideParseRecordsWhatStandsBetweenThePropertiesAndTheValueCases(): iterable
    {
        yield 'comment lines behind the tag' => [
            'yaml' => <<<'YAML'

                  !!str

                  # c
                  1
                YAML,
            'expectedFormat' => new FlowSequenceItemFormat()
                ->withWhitespaceBefore("\n  ")
                ->withIsValueCommentBehindProperties(true)
                ->withWhitespaceBeforeValue('  '),
        ];

        yield 'value below its tag and a blank line' => [
            'yaml' => <<<'YAML'

                  !!str

                  1
                YAML,
            'expectedFormat' => new FlowSequenceItemFormat()
                ->withWhitespaceBefore("\n  ")
                ->withWhitespaceBeforeValue("\n  "),
        ];

        yield 'value on the line of its anchor below its tag' => [
            'yaml' => <<<'YAML'

                  !!str
                  &x 1
                YAML,
            'expectedFormat' => new FlowSequenceItemFormat()->withWhitespaceBefore("\n  "),
        ];

        yield 'comment lines in front of the entry' => [
            'yaml' => <<<'YAML'

                  # c
                  &x 1
                YAML,
            'expectedFormat' => new FlowSequenceItemFormat()
                ->withWhitespaceBeforeLineComment("\n")
                ->withWhitespaceBefore('  '),
        ];
    }

    #[DataProvider('provideParseKeepsACommentInFrontOfTheEntryWhenTheValueOpensWithItsOwnCases')]
    public function testParseKeepsACommentInFrontOfTheEntryWhenTheValueOpensWithItsOwn(string $yaml): void
    {
        $parser = new YamlFlowSequenceItemParser()->setNodeParsers($this->createNodeParserCollection());

        $item = $parser->parse($this->createYaml($yaml, setLength: true), $this->createStub(YamlFlowSequence::class));

        $this->assertInstanceOf(YamlFlowSequenceItem::class, $item);
        $this->assertSame(
            'in front of the entry',
            $item->lineComment?->text,
            'A value opening with comment lines behind its anchor or tag should leave the item the comment in front.',
        );
    }

    /**
     * @return iterable<string, array{yaml: string}>
     */
    public static function provideParseKeepsACommentInFrontOfTheEntryWhenTheValueOpensWithItsOwnCases(): iterable
    {
        yield 'behind a tag' => [
            'yaml' => <<<'YAML'

                  # in front of the entry
                  !!str
                  # behind the tag
                  1
                YAML,
        ];

        yield 'behind an anchor' => [
            'yaml' => <<<'YAML'

                  # in front of the entry
                  &x
                  # behind the anchor
                  1
                YAML,
        ];
    }

    /**
     * A flow collection spanning lines is written like JSON, with the comment for an entry behind its comma:
     *
     *   [
     *     80, # HTTP
     *     443,
     *   ]
     *
     * The sequence parser cuts the comment behind the comma and gives it to the entry in front of the comma. The entry
     * gives it on to its value, the way it does with the comment lines in front of it.
     */
    public function testParseHandsTheCommentBehindTheCommaToTheValue(): void
    {
        $comment = new TrailingComment('HTTP');
        $parser = new YamlFlowSequenceItemParser()->setNodeParsers($this->createNodeParserCollection());

        $item = $parser->parse(
            $this->createYaml("\n  80", setLength: true),
            $this->createStub(YamlFlowSequence::class),
            [YamlFlowSequenceItemParser::OPTION_COMMENT_BEHIND_COMMA => $comment],
        );

        $this->assertInstanceOf(YamlFlowSequenceItem::class, $item);
        $this->assertSame(
            $comment,
            $item->value->trailingComment,
            'The comment behind the comma should describe the value in front of the comma.',
        );
        $this->assertNull($item->trailingComment, 'The item should give the comment behind the comma to its value.');
    }

    #[DataProvider('provideParseRoutesTheValueCases')]
    public function testParseRoutesTheValue(string $yaml, ?string $expectedParserFor): void
    {
        $picked = null;
        $parser = new YamlFlowSequenceItemParser()->setNodeParsers(
            $this->createNodeParserCollection($picked),
        );

        $parser->parse($this->createYaml($yaml, setLength: true), $this->createStub(YamlFlowSequence::class));

        $this->assertSame(
            $expectedParserFor,
            $picked,
            'Only what detection can not decide on its own is routed by the item parser.',
        );
    }

    /**
     * @return iterable<string, array{yaml: string, expectedParserFor: null|string}>
     */
    public static function provideParseRoutesTheValueCases(): iterable
    {
        yield 'a single pair becomes a mapping without braces' => [
            'yaml' => 'a: 1',
            'expectedParserFor' => YamlFlowMapping::class,
        ];

        yield 'a single pair whose colon is glued to a collection does too' => [
            'yaml' => 'x:[1, 2]',
            'expectedParserFor' => YamlFlowMapping::class,
        ];

        yield 'a sequence indicator starts nothing in flow style' => [
            'yaml' => '- x',
            'expectedParserFor' => YamlString::class,
        ];

        yield 'neither does an explicit key indicator' => [
            'yaml' => '? x',
            'expectedParserFor' => YamlString::class,
        ];

        yield 'a sequence indicator behind an anchor starts nothing either' => [
            'yaml' => '&x - y',
            'expectedParserFor' => YamlString::class,
        ];

        yield 'a single pair behind an anchor still becomes a mapping without braces' => [
            'yaml' => '&x a: 1',
            'expectedParserFor' => YamlFlowMapping::class,
        ];

        yield 'a colon at the end of an anchor name belongs to the name' => [
            'yaml' => '&x: 1',
            'expectedParserFor' => null,
        ];

        yield 'an ordinary scalar is left to detection' => ['yaml' => '1', 'expectedParserFor' => null];

        yield 'a glued colon is part of the scalar' => ['yaml' => 'x:y', 'expectedParserFor' => null];

        yield 'a nested collection is left to detection too' => ['yaml' => '[1]', 'expectedParserFor' => null];

        yield 'the empty entry is left to detection' => ['yaml' => '', 'expectedParserFor' => null];
    }

    public function testParseTellsABracelessMappingThatItHasNoBraces(): void
    {
        $mappingParser = $this->createMock(NodeParserInterface::class);
        $mappingParser->method('willReturn')->willReturn(YamlFlowMapping::class);
        $mappingParser->expects($this->once())->method('parse')
            ->with(
                $this->anything(),
                $this->anything(),
                $this->callback(static fn (array $options): bool => ($options[YamlFlowMappingParser::OPTION_BRACELESS]
                    ?? false) === true),
            )
            ->willReturn(new YamlFlowMapping())
        ;

        $picked = null;
        $parser = new YamlFlowSequenceItemParser()->setNodeParsers(
            $this->createNodeParserCollection($picked, $mappingParser),
        );

        $item = $parser->parse(
            $this->createYaml('a: 1', setLength: true),
            $this->createStub(YamlFlowSequence::class),
        );

        $this->assertInstanceOf(YamlFlowSequenceItem::class, $item);
        new \ReflectionClass($item->data)->initializeLazyObject($item->data);
    }

    public function testParseRelaysThePossibleAnchorsToTheValue(): void
    {
        $valueParser = $this->createMock(NodeParserInterface::class);
        $valueParser->method('supports')->willReturn(true);
        $valueParser->method('willReturn')->willReturn(YamlString::class);
        $valueParser->expects($this->once())->method('parse')
            ->with(
                $this->anything(),
                $this->anything(),
                [
                    YamlFlowSequenceItemParser::OPTION_FIRST_LINE_COLUMN => 0,
                    YamlFlowSequenceItemParser::OPTION_RESOLVED_POSSIBLE_ANCHORS => ['base'],
                    YamlFlowSequenceItemParser::OPTION_CAN_CONTAIN_ANCHOR => true,
                    YamlFlowSequenceItemParser::OPTION_CAN_CONTAIN_TAG => true,
                    YamlStringParser::OPTION_PARENT_INDENT => 0,
                ],
            )
            ->willReturn(new YamlString('1'))
        ;

        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getIterator')->willReturnCallback(
            static fn (): \ArrayIterator => new \ArrayIterator([$valueParser]),
        );

        $parser = new YamlFlowSequenceItemParser()->setNodeParsers($nodeParsers);
        $item = $parser->parse(
            $this->createYaml('1', setLength: true),
            $this->createStub(YamlFlowSequence::class),
            [YamlFlowSequenceItemParser::OPTION_RESOLVED_POSSIBLE_ANCHORS => ['base']],
        );

        $this->assertInstanceOf(YamlFlowSequenceItem::class, $item);
        new \ReflectionClass($item->data)->initializeLazyObject($item->data);
    }

    public function testParseRelaysTheParentIndentToTheValue(): void
    {
        $valueParser = $this->createMock(NodeParserInterface::class);
        $valueParser->method('supports')->willReturn(true);
        $valueParser->method('willReturn')->willReturn(YamlString::class);
        $valueParser->expects($this->once())->method('parse')
            ->with(
                $this->anything(),
                $this->anything(),
                [
                    YamlFlowSequenceItemParser::OPTION_FIRST_LINE_COLUMN => 0,
                    YamlFlowSequenceItemParser::OPTION_RESOLVED_POSSIBLE_ANCHORS => [],
                    YamlFlowSequenceItemParser::OPTION_CAN_CONTAIN_ANCHOR => true,
                    YamlFlowSequenceItemParser::OPTION_CAN_CONTAIN_TAG => true,
                    YamlStringParser::OPTION_PARENT_INDENT => 4,
                ],
            )
            ->willReturn(new YamlString('1'))
        ;

        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getIterator')->willReturnCallback(
            static fn (): \ArrayIterator => new \ArrayIterator([$valueParser]),
        );

        $parser = new YamlFlowSequenceItemParser()->setNodeParsers($nodeParsers);
        $item = $parser->parse(
            $this->createYaml('1', setLength: true),
            $this->createStub(YamlFlowSequence::class),
            [YamlStringParser::OPTION_PARENT_INDENT => 4],
        );

        $this->assertInstanceOf(YamlFlowSequenceItem::class, $item);
        new \ReflectionClass($item->data)->initializeLazyObject($item->data);
    }

    #[DataProvider('provideParseTellsTheValueWhereItsLineBeginsCases')]
    public function testParseTellsTheValueWhereItsLineBegins(
        string $yaml,
        int $firstLineColumn,
        int $expectedColumn,
    ): void {
        $valueParser = $this->createMock(NodeParserInterface::class);
        $valueParser->method('supports')->willReturn(true);
        $valueParser->method('willReturn')->willReturn(YamlString::class);
        $valueParser->expects($this->once())->method('parse')
            ->with(
                $this->anything(),
                $this->anything(),
                [
                    YamlFlowSequenceItemParser::OPTION_FIRST_LINE_COLUMN => $expectedColumn,
                    YamlFlowSequenceItemParser::OPTION_RESOLVED_POSSIBLE_ANCHORS => [],
                    YamlFlowSequenceItemParser::OPTION_CAN_CONTAIN_ANCHOR => true,
                    YamlFlowSequenceItemParser::OPTION_CAN_CONTAIN_TAG => true,
                    YamlStringParser::OPTION_PARENT_INDENT => 0,
                ],
            )
            ->willReturn(new YamlString('1'))
        ;

        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getIterator')->willReturnCallback(
            static fn (): \ArrayIterator => new \ArrayIterator([$valueParser]),
        );

        $parser = new YamlFlowSequenceItemParser()->setNodeParsers($nodeParsers);
        $item = $parser->parse(
            $this->createYaml($yaml, setLength: true),
            $this->createStub(YamlFlowSequence::class),
            [YamlFlowSequenceItemParser::OPTION_FIRST_LINE_COLUMN => $firstLineColumn],
        );

        $this->assertInstanceOf(YamlFlowSequenceItem::class, $item);
        new \ReflectionClass($item->data)->initializeLazyObject($item->data);
    }

    /**
     * @return iterable<string, array{yaml: string, firstLineColumn: int, expectedColumn: int}>
     */
    public static function provideParseTellsTheValueWhereItsLineBeginsCases(): iterable
    {
        yield 'an entry that starts where its collection was told it begins' => [
            'yaml' => ' 1',
            'firstLineColumn' => 4,
            'expectedColumn' => 5,
        ];

        yield 'an entry behind a comment run starts a line of its own' => [
            'yaml' => "# c\n  1",
            'firstLineColumn' => 4,
            'expectedColumn' => 2,
        ];
    }

    #[DataProvider('provideParseThrowsOnABlockScalarCases')]
    public function testParseThrowsOnABlockScalar(string $yaml): void
    {
        $parser = new YamlFlowSequenceItemParser()->setNodeParsers($this->createNodeParserCollection());

        $this->expectException(ParserException::class);
        $this->expectExceptionMessage(
            'Can not parse flow collection. A block scalar can not be written in flow style.',
        );

        $parser->parse($this->createYaml($yaml, setLength: true), $this->createStub(YamlFlowSequence::class));
    }

    /**
     * @return iterable<string, array{yaml: string}>
     */
    public static function provideParseThrowsOnABlockScalarCases(): iterable
    {
        yield 'a literal one' => ['yaml' => '|'];

        yield 'a folded one' => ['yaml' => '>'];

        yield 'one with a header' => ['yaml' => '|2-'];

        yield 'one behind an anchor' => ['yaml' => '&x |'];
    }

    /**
     * @param null|string                               $picked        Filled with the node class the item parser
     *                                                                 picked a parser for, if any
     * @param null|NodeParserInterface<YamlNode<mixed>> $mappingParser
     */
    private function createNodeParserCollection(
        ?string &$picked = null,
        ?NodeParserInterface $mappingParser = null,
    ): NodeParserCollection {
        if ($mappingParser === null) {
            $mappingParser = $this->createStub(NodeParserInterface::class);
            $mappingParser->method('willReturn')->willReturn(YamlFlowMapping::class);
        }

        $stringParser = $this->createStub(NodeParserInterface::class);
        $stringParser->method('willReturn')->willReturn(YamlString::class);

        $detected = $this->createStub(NodeParserInterface::class);
        $detected->method('supports')->willReturn(true);
        $detected->method('willReturn')->willReturn(YamlString::class);

        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getIterator')->willReturnCallback(
            static fn (): \ArrayIterator => new \ArrayIterator([$detected]),
        );
        $nodeParsers->method('getParser')->willReturnCallback(
            static function (string $nodeClass) use (&$picked, $mappingParser, $stringParser): NodeParserInterface {
                $picked = $nodeClass;

                return $nodeClass === YamlFlowMapping::class ? $mappingParser : $stringParser;
            },
        );

        return $nodeParsers;
    }
}
