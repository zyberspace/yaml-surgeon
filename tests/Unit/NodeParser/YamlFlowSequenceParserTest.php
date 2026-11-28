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
use YamlSurgeon\Node\Anchor;
use YamlSurgeon\Node\LineComment;
use YamlSurgeon\Node\Tag;
use YamlSurgeon\Node\TrailingComment;
use YamlSurgeon\Node\YamlFlowSequence;
use YamlSurgeon\Node\YamlFlowSequenceItem;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\NodeParser\DefaultPriority;
use YamlSurgeon\NodeParser\NodeParserCollection;
use YamlSurgeon\NodeParser\NodeParserInterface;
use YamlSurgeon\NodeParser\YamlFlowSequenceParser;
use YamlSurgeon\NodeParser\YamlStringParser;
use YamlSurgeon\YamlDataHolder;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversClass(YamlFlowSequenceParser::class)]
#[UsesClass(Anchor::class)]
#[UsesClass(LineComment::class)]
#[UsesClass(TrailingComment::class)]
#[UsesClass(Tag::class)]
#[UsesClass(FlowCollectionFormat::class)]
#[UsesClass(ParserException::class)]
#[UsesClass(YamlDataHolder::class)]
#[UsesClass(FlowSequenceItemFormat::class)]
#[UsesClass(YamlFlowSequence::class)]
#[UsesClass(YamlFlowSequenceItem::class)]
#[UsesClass(YamlReference::class)]
final class YamlFlowSequenceParserTest extends TestCase
{
    use CreateYamlTrait;

    public function testImplementsNodeParserInterface(): void
    {
        $this->assertInstanceOf(NodeParserInterface::class, new YamlFlowSequenceParser());
    }

    public function testGetPriority(): void
    {
        $this->assertSame(DefaultPriority::FLOW_SEQUENCE_PARSER, new YamlFlowSequenceParser()->getPriority());
    }

    public function testWillReturn(): void
    {
        $this->assertSame(YamlFlowSequence::class, new YamlFlowSequenceParser()->willReturn());
    }

    public function testParsesUnclaimedTags(): void
    {
        $this->assertTrue(
            new YamlFlowSequenceParser()->parsesUnclaimedTags(),
            'A flow sequence behind an unclaimed tag should stay a flow sequence.',
        );
    }

    #[DataProvider('provideSupportsCases')]
    public function testSupports(string $yaml, bool $expectedSupport): void
    {
        $this->assertSame(
            $expectedSupport,
            new YamlFlowSequenceParser()->supports($this->createYaml($yaml)),
            'A line opens a flow sequence when its first character is an opening bracket, and never otherwise.',
        );
    }

    /**
     * @return iterable<string, array{yaml: string, expectedSupport: bool}>
     */
    public static function provideSupportsCases(): iterable
    {
        yield 'a flow sequence' => [
            'yaml' => '[1, 2]',
            'expectedSupport' => true,
        ];

        yield 'the empty one' => [
            'yaml' => '[]',
            'expectedSupport' => true,
        ];

        yield 'a single pair inside one' => [
            'yaml' => '[a: b]',
            'expectedSupport' => true,
        ];

        yield 'an unclosed one, which parse() rejects' => [
            'yaml' => '[1, 2',
            'expectedSupport' => true,
        ];

        yield 'the lone opener of one spanning lines' => [
            'yaml' => '[',
            'expectedSupport' => true,
        ];

        yield 'indentation makes no difference' => [
            'yaml' => '  [1, 2]',
            'expectedSupport' => true,
        ];

        yield 'a flow mapping' => [
            'yaml' => '{a: b}',
            'expectedSupport' => false,
        ];

        yield 'a bracket that does not open the line' => [
            'yaml' => 'a[1]',
            'expectedSupport' => false,
        ];

        yield 'a block sequence entry holding one' => [
            'yaml' => '- [1, 2]',
            'expectedSupport' => false,
        ];

        yield 'a mapping line holding one' => [
            'yaml' => 'x: [1]',
            'expectedSupport' => false,
        ];

        yield 'a quoted scalar that looks like one' => [
            'yaml' => "'[1]'",
            'expectedSupport' => false,
        ];

        yield 'the empty region' => [
            'yaml' => '',
            'expectedSupport' => false,
        ];
    }

    public function testParseThrowsErrorWithoutAYamlLength(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs('YamlFlowSequenceParser requires the length of yaml reference to be set.');

        new YamlFlowSequenceParser()->parse($this->createYaml('[1, 2]'));
    }

    public function testParseThrowsErrorWithoutTheNodeParserCollection(): void
    {
        $this->expectException(ParserException::class);
        $this->expectExceptionMessageIs('YamlFlowSequenceParser requires the node parser collection to be set.');

        new YamlFlowSequenceParser()->parse($this->createYaml('[1, 2]', setLength: true));
    }

    /**
     * @param string[] $expectedEntries
     */
    #[DataProvider('provideParseCutsTheEntriesCases')]
    public function testParseCutsTheEntries(string $yaml, array $expectedEntries): void
    {
        $parser = new YamlFlowSequenceParser()->setNodeParsers($this->createNodeParserCollection());

        $sequence = $parser->parse($this->createYaml($yaml, setLength: true));

        $this->assertInstanceOf(YamlFlowSequence::class, $sequence);
        // The items are lazy, and their reference is readable without initializing them
        $this->assertSame(
            $expectedEntries,
            array_map(static fn (YamlFlowSequenceItem $item): string => (string) $item->yaml, $sequence->data),
            'Each entry should be handed over as its own region.',
        );
        $this->assertCount(\count($expectedEntries), $sequence, 'The sequence should hold one item per entry.');
        $this->assertSame($sequence, $sequence->data[0]->parent ?? $sequence, 'The sequence should be their parent.');
    }

    /**
     * @return iterable<string, array{yaml: string, expectedEntries: string[]}>
     */
    public static function provideParseCutsTheEntriesCases(): iterable
    {
        yield 'two entries' => [
            'yaml' => '[1, 2]',
            'expectedEntries' => ['1', ' 2'],
        ];

        yield 'the empty collection' => [
            'yaml' => '[]',
            'expectedEntries' => [],
        ];

        yield 'an empty collection with padding' => [
            'yaml' => '[   ]',
            'expectedEntries' => [],
        ];

        yield 'a trailing comma' => [
            'yaml' => '[1, 2, ]',
            'expectedEntries' => ['1', ' 2'],
        ];

        yield 'a lone comma is one empty entry' => [
            'yaml' => '[,]',
            'expectedEntries' => [''],
        ];

        yield 'a nested collection is one entry' => [
            'yaml' => '[[1, 2], 3]',
            'expectedEntries' => ['[1, 2]', ' 3'],
        ];

        yield 'a collection spanning lines' => [
            'yaml' => <<<'YAML'
                [
                  1,
                  2,
                ]
                YAML,
            'expectedEntries' => ["\n  1", "\n  2"],
        ];
    }

    #[DataProvider('provideParseReadsTheFormatCases')]
    public function testParseReadsTheFormat(
        string $yaml,
        FlowCollectionFormat $expectedFormat,
        ?string $expectedClosingComment,
    ): void {
        $parser = new YamlFlowSequenceParser()->setNodeParsers($this->createNodeParserCollection());

        $sequence = $parser->parse($this->createYaml($yaml, setLength: true));

        $this->assertInstanceOf(YamlFlowSequence::class, $sequence);
        $this->assertTrue($sequence->format->hasBraces, 'A detected flow sequence writes its own brackets.');
        $this->assertSame(
            get_object_vars($expectedFormat),
            get_object_vars($sequence->format),
            'The format should record the trailing comma and count the gap in front of the closer.',
        );
        $this->assertSame(
            $expectedClosingComment,
            $sequence->closingComment?->text,
            'A comment behind the last entry should be kept on the sequence.',
        );
        $this->assertFalse($sequence->wasChanged, 'A freshly parsed sequence is not changed.');
    }

    /**
     * @return iterable<string, array{
     *     yaml: string,
     *     expectedFormat: FlowCollectionFormat,
     *     expectedClosingComment: null|string,
     * }>
     */
    public static function provideParseReadsTheFormatCases(): iterable
    {
        yield 'the plainest spelling there is' => [
            'yaml' => '[1, 2]',
            'expectedFormat' => new FlowCollectionFormat(),
            'expectedClosingComment' => null,
        ];

        yield 'a trailing comma with a space behind it' => [
            'yaml' => '[1, 2, ]',
            'expectedFormat' => new FlowCollectionFormat()->withHasTrailingComma(true)->withSpacesBeforeCloser(1),
            'expectedClosingComment' => null,
        ];

        yield 'a space inside either bracket' => [
            'yaml' => '[ 1 , 2 ]',
            'expectedFormat' => new FlowCollectionFormat()->withSpacesBeforeCloser(1),
            'expectedClosingComment' => null,
        ];

        yield 'entries and closer on lines of their own' => [
            'yaml' => <<<'YAML'
                [
                    1,

                    2
                  ]
                YAML,
            'expectedFormat' => new FlowCollectionFormat()
                ->withIndentation(4)
                ->withLineBreaksBeforeCloser(1)
                ->withSpacesBeforeCloser(2),
            'expectedClosingComment' => null,
        ];

        yield 'a closing comment behind a trailing comma and a blank line' => [
            'yaml' => <<<'YAML'
                [1,

                  # c
                ]
                YAML,
            'expectedFormat' => new FlowCollectionFormat()
                ->withHasTrailingComma(true)
                ->withLineBreaksBeforeClosingComment(2)
                ->withLineBreaksBeforeCloser(1),
            'expectedClosingComment' => 'c',
        ];

        yield 'the whole inside of an empty collection' => [
            'yaml' => '[   ]',
            'expectedFormat' => new FlowCollectionFormat()->withSpacesBeforeCloser(3),
            'expectedClosingComment' => null,
        ];

        yield 'a comment behind the trailing comma, which belongs to the last entry' => [
            'yaml' => "[1, # done\n]",
            'expectedFormat' => new FlowCollectionFormat()->withHasTrailingComma(true)->withLineBreaksBeforeCloser(1),
            'expectedClosingComment' => null,
        ];

        yield 'a closing comment on a line of its own' => [
            'yaml' => "[\n  1,\n  # done\n]",
            'expectedFormat' => new FlowCollectionFormat()
                ->withHasTrailingComma(true)
                ->withLineBreaksBeforeClosingComment(1)
                ->withLineBreaksBeforeCloser(1),
            'expectedClosingComment' => 'done',
        ];
    }

    #[DataProvider('provideParseGivesTheCommentLinesBehindTheLastEntryToTheSequenceCases')]
    public function testParseGivesTheCommentLinesBehindTheLastEntryToTheSequence(
        string $yaml,
        int $firstLineColumn,
        string $expectedLastEntry,
        ?string $expectedClosingComment,
        FlowCollectionFormat $expectedFormat,
    ): void {
        $parser = new YamlFlowSequenceParser()->setNodeParsers($this->createNodeParserCollection());

        $sequence = $parser->parse(
            $this->createYaml($yaml, setLength: true),
            null,
            [YamlFlowSequenceParser::OPTION_FIRST_LINE_COLUMN => $firstLineColumn],
        );

        $this->assertInstanceOf(YamlFlowSequence::class, $sequence);
        $this->assertSame(
            $expectedLastEntry,
            (string) array_last($sequence->data)?->yaml,
            'The last entry should end where its value and the comment trailing it end.',
        );
        $this->assertSame(
            get_object_vars($expectedFormat),
            get_object_vars($sequence->format),
            'The format should count the line breaks in front of the closing comment and the closer.',
        );
        $this->assertSame(
            $expectedClosingComment,
            $sequence->closingComment?->text,
            'The comment lines behind the value of the last entry should be the closing comment.',
        );
    }

    /**
     * @return iterable<string, array{
     *     yaml: string,
     *     firstLineColumn: int,
     *     expectedLastEntry: string,
     *     expectedClosingComment: null|string,
     *     expectedFormat: FlowCollectionFormat,
     * }>
     */
    public static function provideParseGivesTheCommentLinesBehindTheLastEntryToTheSequenceCases(): iterable
    {
        yield 'no comment line' => [
            'yaml' => "[1\n]",
            'firstLineColumn' => 0,
            'expectedLastEntry' => '1',
            'expectedFormat' => new FlowCollectionFormat()->withLineBreaksBeforeCloser(1),
            'expectedClosingComment' => null,
        ];

        yield 'no entry' => [
            'yaml' => "[\n  # c\n]",
            'firstLineColumn' => 0,
            'expectedLastEntry' => '',
            'expectedFormat' => new FlowCollectionFormat()
                ->withLineBreaksBeforeClosingComment(1)
                ->withLineBreaksBeforeCloser(1),
            'expectedClosingComment' => 'c',
        ];

        yield 'one comment line' => [
            'yaml' => <<<'YAML'
                [
                  1
                  # c
                ]
                YAML,
            'firstLineColumn' => 0,
            'expectedLastEntry' => "\n  1",
            'expectedFormat' => new FlowCollectionFormat()
                ->withLineBreaksBeforeClosingComment(1)
                ->withLineBreaksBeforeCloser(1),
            'expectedClosingComment' => 'c',
        ];

        yield 'spaces behind the value' => [
            'yaml' => "[1  \n  # c\n]",
            'firstLineColumn' => 0,
            'expectedLastEntry' => '1',
            'expectedFormat' => new FlowCollectionFormat()
                ->withLineBreaksBeforeClosingComment(1)
                ->withLineBreaksBeforeCloser(1),
            'expectedClosingComment' => 'c',
        ];

        yield 'two comment lines behind a blank line' => [
            'yaml' => <<<'YAML'
                [1, 2

                  # c

                  # d
                  ]
                YAML,
            'firstLineColumn' => 0,
            'expectedLastEntry' => ' 2',
            'expectedFormat' => new FlowCollectionFormat()
                ->withLineBreaksBeforeClosingComment(2)
                ->withLineBreaksBeforeCloser(1)
                ->withSpacesBeforeCloser(2),
            'expectedClosingComment' => "c\nd",
        ];

        yield 'a comment line continuing the trailing comment' => [
            'yaml' => <<<'YAML'
                [1, 2 # t
                      # u
                ]
                YAML,
            'firstLineColumn' => 0,
            'expectedLastEntry' => " 2 # t\n      # u",
            'expectedFormat' => new FlowCollectionFormat()->withLineBreaksBeforeCloser(1),
            'expectedClosingComment' => null,
        ];

        yield 'a comment line one column left of the trailing comment' => [
            'yaml' => <<<'YAML'
                [1, 2 # t
                     # u
                ]
                YAML,
            'firstLineColumn' => 0,
            'expectedLastEntry' => ' 2 # t',
            'expectedFormat' => new FlowCollectionFormat()
                ->withLineBreaksBeforeClosingComment(1)
                ->withLineBreaksBeforeCloser(1),
            'expectedClosingComment' => 'u',
        ];

        yield 'a comment line one column right of the trailing comment' => [
            'yaml' => <<<'YAML'
                [1, 2 # t
                       # u
                ]
                YAML,
            'firstLineColumn' => 0,
            'expectedLastEntry' => ' 2 # t',
            'expectedFormat' => new FlowCollectionFormat()
                ->withLineBreaksBeforeClosingComment(1)
                ->withLineBreaksBeforeCloser(1),
            'expectedClosingComment' => 'u',
        ];

        yield 'a trailing comment continued in the column it has behind a key' => [
            'yaml' => <<<'YAML'
                [1 # t
                       # u
                ]
                YAML,
            'firstLineColumn' => 4,
            'expectedLastEntry' => "1 # t\n       # u",
            'expectedFormat' => new FlowCollectionFormat()->withLineBreaksBeforeCloser(1),
            'expectedClosingComment' => null,
        ];

        yield 'a quoted scalar holding a comment line' => [
            'yaml' => <<<'YAML'
                ['a
                  # b'
                  # c
                ]
                YAML,
            'firstLineColumn' => 0,
            'expectedLastEntry' => "'a\n  # b'",
            'expectedFormat' => new FlowCollectionFormat()
                ->withLineBreaksBeforeClosingComment(1)
                ->withLineBreaksBeforeCloser(1),
            'expectedClosingComment' => 'c',
        ];

        yield 'a plain scalar spanning lines' => [
            'yaml' => <<<'YAML'
                [foo
                  bar
                  # c
                ]
                YAML,
            'firstLineColumn' => 0,
            'expectedLastEntry' => "foo\n  bar",
            'expectedFormat' => new FlowCollectionFormat()
                ->withLineBreaksBeforeClosingComment(1)
                ->withLineBreaksBeforeCloser(1),
            'expectedClosingComment' => 'c',
        ];

        yield 'a nested collection' => [
            'yaml' => <<<'YAML'
                [[1]
                  # c
                ]
                YAML,
            'firstLineColumn' => 0,
            'expectedLastEntry' => '[1]',
            'expectedFormat' => new FlowCollectionFormat()
                ->withLineBreaksBeforeClosingComment(1)
                ->withLineBreaksBeforeCloser(1),
            'expectedClosingComment' => 'c',
        ];

        yield 'an anchored value' => [
            'yaml' => <<<'YAML'
                [&y 1
                  # c
                ]
                YAML,
            'firstLineColumn' => 0,
            'expectedLastEntry' => '&y 1',
            'expectedFormat' => new FlowCollectionFormat()
                ->withLineBreaksBeforeClosingComment(1)
                ->withLineBreaksBeforeCloser(1),
            'expectedClosingComment' => 'c',
        ];

        yield 'only an anchor, which keeps the comment lines' => [
            'yaml' => <<<'YAML'
                [&y
                  # c
                ]
                YAML,
            'firstLineColumn' => 0,
            'expectedLastEntry' => "&y\n  # c",
            'expectedFormat' => new FlowCollectionFormat()->withLineBreaksBeforeCloser(1),
            'expectedClosingComment' => null,
        ];

        yield 'only a tag, which keeps the comment lines' => [
            'yaml' => <<<'YAML'
                [!t
                  # c
                ]
                YAML,
            'firstLineColumn' => 0,
            'expectedLastEntry' => "!t\n  # c",
            'expectedFormat' => new FlowCollectionFormat()->withLineBreaksBeforeCloser(1),
            'expectedClosingComment' => null,
        ];
    }

    public function testParseKeepsTheCommentsAroundTheCollection(): void
    {
        $parser = new YamlFlowSequenceParser()->setNodeParsers($this->createNodeParserCollection());

        $sequence = $parser->parse($this->createYaml("\n# in front\n[1] # behind\n", setLength: true));

        $this->assertInstanceOf(YamlFlowSequence::class, $sequence);
        $this->assertSame(
            'in front',
            $sequence->lineComment?->text,
            'The comment lines in front of the collection should be kept on it.',
        );
        $this->assertSame([0 => 1], $sequence->lineComment->blankLines, 'The blank line in front should be kept.');
        $this->assertSame(
            'behind',
            $sequence->trailingComment?->text,
            'The comment behind the closer should be kept on it as well.',
        );
    }

    #[DataProvider('provideParseThrowsOnAnUnreadableCollectionCases')]
    public function testParseThrowsOnAnUnreadableCollection(string $yaml, string $expectedMessage): void
    {
        $parser = new YamlFlowSequenceParser()->setNodeParsers($this->createNodeParserCollection());

        $this->expectException(ParserException::class);
        $this->expectExceptionMessageIs($expectedMessage);

        $parser->parse($this->createYaml($yaml, setLength: true));
    }

    /**
     * @return iterable<string, array{yaml: string, expectedMessage: string}>
     */
    public static function provideParseThrowsOnAnUnreadableCollectionCases(): iterable
    {
        yield 'never closed' => [
            'yaml' => '[1, 2',
            'expectedMessage' => <<<'MESSAGE'
                Can not parse flow collection. "[1, 2" is never closed.
                """
                [1, 2"""
                MESSAGE,
        ];

        yield 'junk behind the closer' => [
            'yaml' => '[1, 2] junk',
            'expectedMessage' => <<<'MESSAGE'
                Can not parse flow collection. "junk" follows its closing bracket.
                """
                [1, 2] junk"""
                MESSAGE,
        ];

        yield 'a mapping colon behind the closer' => [
            'yaml' => '[1, 2]: v',
            'expectedMessage' => <<<'MESSAGE'
                Can not parse flow collection. ": v" follows its closing bracket.
                """
                [1, 2]: v"""
                MESSAGE,
        ];
    }

    public function testParseReadsACollectionOutOfALongerDocument(): void
    {
        $document = "k: [1, 2] # behind\nnext: 2\n";
        $parser = new YamlFlowSequenceParser()->setNodeParsers($this->createNodeParserCollection());

        $sequence = $parser->parse(
            new YamlReference(new YamlDataHolder($document), 3, 16),
            options: [YamlFlowSequenceParser::OPTION_FIRST_LINE_COLUMN => 3],
        );

        $this->assertInstanceOf(YamlFlowSequence::class, $sequence);
        $this->assertSame(
            ['1', ' 2'],
            array_map(static fn (YamlFlowSequenceItem $item): string => (string) $item->yaml, $sequence->data),
            'The entries should be cut out of the window, not out of the document around it.',
        );
        $this->assertSame(
            'behind',
            $sequence->trailingComment?->text,
            'What follows the closer inside the window is the trailing comment, and the next line is not in it.',
        );
    }

    public function testParseKeepsATrailingCommentThatSpansLines(): void
    {
        $parser = new YamlFlowSequenceParser()->setNodeParsers($this->createNodeParserCollection());

        $sequence = $parser->parse($this->createYaml('[1] # first
    # second
', setLength: true));

        $this->assertInstanceOf(YamlFlowSequence::class, $sequence);
        $this->assertSame(
            "first\nsecond",
            $sequence->trailingComment?->text,
            'A comment line below the closer continues the trailing comment when its number sign lines up.',
        );
    }

    public function testParseTellsAnItemBehindACommentThatItsLineBeginsAtTheStart(): void
    {
        $itemParser = $this->createMock(NodeParserInterface::class);
        $itemParser->method('willReturn')->willReturn(YamlFlowSequenceItem::class);
        $itemParser->expects($this->once())->method('parse')
            ->with(
                $this->anything(),
                $this->anything(),
                [
                    YamlFlowSequenceParser::OPTION_FIRST_LINE_COLUMN => 1,
                    YamlFlowSequenceParser::OPTION_RESOLVED_POSSIBLE_ANCHORS => [],
                    YamlFlowSequenceParser::OPTION_COMMENT_BEHIND_COMMA => null,
                    YamlFlowSequenceParser::OPTION_ENTRY_INDENTATION => 2,
                    YamlStringParser::OPTION_PARENT_INDENT => 0,
                ],
            )
            ->willReturn(new YamlFlowSequenceItem(new YamlFlowSequence()))
        ;

        $parser = new YamlFlowSequenceParser()->setNodeParsers($this->createNodeParserCollection($itemParser));

        // The collection sits behind a comment run, so it starts a line of its own whatever the option says
        $sequence = $parser->parse($this->createYaml("# c\n[1]", setLength: true), options: [
            YamlFlowSequenceParser::OPTION_FIRST_LINE_COLUMN => 4,
        ]);

        $this->assertInstanceOf(YamlFlowSequence::class, $sequence);
        new \ReflectionClass($sequence->data[0])->initializeLazyObject($sequence->data[0]);
    }

    public function testParseRelaysThePossibleAnchorsToEveryItem(): void
    {
        $itemParser = $this->createMock(NodeParserInterface::class);
        $itemParser->method('willReturn')->willReturn(YamlFlowSequenceItem::class);
        $itemParser->expects($this->once())->method('parse')
            ->with(
                $this->anything(),
                $this->anything(),
                [
                    YamlFlowSequenceParser::OPTION_FIRST_LINE_COLUMN => 1,
                    YamlFlowSequenceParser::OPTION_RESOLVED_POSSIBLE_ANCHORS => ['base'],
                    YamlFlowSequenceParser::OPTION_COMMENT_BEHIND_COMMA => null,
                    YamlFlowSequenceParser::OPTION_ENTRY_INDENTATION => 2,
                    YamlStringParser::OPTION_PARENT_INDENT => 0,
                ],
            )
            ->willReturn(new YamlFlowSequenceItem(new YamlFlowSequence()))
        ;

        $parser = new YamlFlowSequenceParser()->setNodeParsers($this->createNodeParserCollection($itemParser));

        $sequence = $parser->parse($this->createYaml('[1]', setLength: true), options: [
            YamlFlowSequenceParser::OPTION_RESOLVED_POSSIBLE_ANCHORS => ['base'],
        ]);

        $this->assertInstanceOf(YamlFlowSequence::class, $sequence);
        new \ReflectionClass($sequence->data[0])->initializeLazyObject($sequence->data[0]);
    }

    public function testParseRelaysTheParentIndentToEveryItem(): void
    {
        $itemParser = $this->createMock(NodeParserInterface::class);
        $itemParser->method('willReturn')->willReturn(YamlFlowSequenceItem::class);
        $itemParser->expects($this->once())->method('parse')
            ->with(
                $this->anything(),
                $this->anything(),
                [
                    YamlFlowSequenceParser::OPTION_FIRST_LINE_COLUMN => 1,
                    YamlFlowSequenceParser::OPTION_RESOLVED_POSSIBLE_ANCHORS => [],
                    YamlFlowSequenceParser::OPTION_COMMENT_BEHIND_COMMA => null,
                    YamlFlowSequenceParser::OPTION_ENTRY_INDENTATION => 2,
                    YamlStringParser::OPTION_PARENT_INDENT => 4,
                ],
            )
            ->willReturn(new YamlFlowSequenceItem(new YamlFlowSequence()))
        ;

        $parser = new YamlFlowSequenceParser()->setNodeParsers($this->createNodeParserCollection($itemParser));

        $sequence = $parser->parse($this->createYaml('[1]', setLength: true), options: [
            YamlStringParser::OPTION_PARENT_INDENT => 4,
        ]);

        $this->assertInstanceOf(YamlFlowSequence::class, $sequence);
        new \ReflectionClass($sequence->data[0])->initializeLazyObject($sequence->data[0]);
    }

    /**
     * @param array<string, mixed> $options
     */
    #[DataProvider('provideParseRecordsTheIndentationOfTheFirstItemOnALineOfItsOwnCases')]
    public function testParseRecordsTheIndentationOfTheFirstItemOnALineOfItsOwn(
        string $yaml,
        array $options,
        int $expectedIndentation,
    ): void {
        $parser = new YamlFlowSequenceParser()->setNodeParsers($this->createNodeParserCollection());

        $sequence = $parser->parse($this->createYaml($yaml, setLength: true), options: $options);

        $this->assertInstanceOf(YamlFlowSequence::class, $sequence);
        $this->assertSame(
            $expectedIndentation,
            $sequence->format->indentation,
            'The format should record how far the first entry on a line of its own sits to the right of the key.',
        );
    }

    /**
     * @return iterable<string, array{yaml: string, options: array<string, mixed>, expectedIndentation: int}>
     */
    public static function provideParseRecordsTheIndentationOfTheFirstItemOnALineOfItsOwnCases(): iterable
    {
        yield 'a collection on one line' => [
            'yaml' => '[1, 2]',
            'options' => [YamlStringParser::OPTION_PARENT_INDENT => 0],
            'expectedIndentation' => 2,
        ];

        yield 'entries on lines of their own' => [
            'yaml' => <<<'YAML'
                [
                    1,
                    2,
                ]
                YAML,
            'options' => [YamlStringParser::OPTION_PARENT_INDENT => 0],
            'expectedIndentation' => 4,
        ];

        yield 'entries below an indented key' => [
            'yaml' => <<<'YAML'
                [
                      1,
                ]
                YAML,
            'options' => [YamlStringParser::OPTION_PARENT_INDENT => 2],
            'expectedIndentation' => 4,
        ];

        yield 'a root collection' => [
            'yaml' => <<<'YAML'
                [
                   1,
                ]
                YAML,
            'options' => [],
            'expectedIndentation' => 3,
        ];

        yield 'the first entry on the line of the bracket' => [
            'yaml' => <<<'YAML'
                [1,
                   2]
                YAML,
            'options' => [YamlStringParser::OPTION_PARENT_INDENT => 0],
            'expectedIndentation' => 3,
        ];

        yield 'a first entry on the line of the bracket that spans lines' => [
            'yaml' => <<<'YAML'
                [x
                    y]
                YAML,
            'options' => [YamlStringParser::OPTION_PARENT_INDENT => 0],
            'expectedIndentation' => 2,
        ];

        yield 'entries in different columns' => [
            'yaml' => <<<'YAML'
                [
                    1,
                  2,
                ]
                YAML,
            'options' => [YamlStringParser::OPTION_PARENT_INDENT => 0],
            'expectedIndentation' => 4,
        ];

        yield 'an entry behind a comment line' => [
            'yaml' => <<<'YAML'
                [
                   # c
                   1,
                ]
                YAML,
            'options' => [YamlStringParser::OPTION_PARENT_INDENT => 0],
            'expectedIndentation' => 3,
        ];

        yield 'entries left of the key' => [
            'yaml' => <<<'YAML'
                [
                  1,
                ]
                YAML,
            'options' => [YamlStringParser::OPTION_PARENT_INDENT => 4],
            'expectedIndentation' => 0,
        ];
    }

    public function testParseThrowsOnAParentIndentOptionOfTheWrongType(): void
    {
        $parser = new YamlFlowSequenceParser()->setNodeParsers($this->createNodeParserCollection());

        $this->expectException(ParserException::class);
        $this->expectExceptionMessageIs(
            'Option "parentIndent" of the YamlFlowSequenceParser has to be an integer, string given.',
        );

        $parser->parse($this->createYaml('[1]', setLength: true), options: [
            YamlStringParser::OPTION_PARENT_INDENT => '2',
        ]);
    }

    public function testParseTellsEveryItemWhereItsLineBegins(): void
    {
        $itemParser = $this->createMock(NodeParserInterface::class);
        $itemParser->method('willReturn')->willReturn(YamlFlowSequenceItem::class);
        $itemParser->expects($this->once())->method('parse')
            ->with(
                $this->anything(),
                $this->anything(),
                [
                    YamlFlowSequenceParser::OPTION_FIRST_LINE_COLUMN => 5,
                    YamlFlowSequenceParser::OPTION_RESOLVED_POSSIBLE_ANCHORS => [],
                    YamlFlowSequenceParser::OPTION_COMMENT_BEHIND_COMMA => null,
                    YamlFlowSequenceParser::OPTION_ENTRY_INDENTATION => 2,
                    YamlStringParser::OPTION_PARENT_INDENT => 0,
                ],
            )
            ->willReturn(new YamlFlowSequenceItem(new YamlFlowSequence()))
        ;

        $parser = new YamlFlowSequenceParser()->setNodeParsers($this->createNodeParserCollection($itemParser));

        $sequence = $parser->parse($this->createYaml('[1]', setLength: true), options: [
            YamlFlowSequenceParser::OPTION_FIRST_LINE_COLUMN => 4,
        ]);

        $this->assertInstanceOf(YamlFlowSequence::class, $sequence);
        new \ReflectionClass($sequence->data[0])->initializeLazyObject($sequence->data[0]);
    }

    /**
     * A flow collection spanning lines is written like JSON, with the comment for an entry behind its comma:
     *
     *   [
     *     80, # HTTP
     *     443,
     *   ]
     *
     * The comment on the line of a comma belongs to the entry in front of the comma, not to the entry on the next line.
     * The comment behind the opener has no comma in front of it, so it stays with the first entry.
     */
    public function testParseGivesTheCommentBehindACommaToTheEntryInFrontOfIt(): void
    {
        $itemCalls = [];
        $itemParser = $this->createMock(NodeParserInterface::class);
        $itemParser->method('willReturn')->willReturn(YamlFlowSequenceItem::class);
        $itemParser->expects($this->exactly(3))->method('parse')->willReturnCallback(
            static function (YamlReference $yaml, ?YamlNode $parent, array $options) use (&$itemCalls): YamlNode {
                $commentBehindComma = $options[YamlFlowSequenceParser::OPTION_COMMENT_BEHIND_COMMA];
                $itemCalls[] = [
                    (string) $yaml,
                    $commentBehindComma instanceof TrailingComment ? $commentBehindComma->text : null,
                ];

                return new YamlFlowSequenceItem(new YamlFlowSequence());
            },
        );

        $parser = new YamlFlowSequenceParser()->setNodeParsers($this->createNodeParserCollection($itemParser));

        $sequence = $parser->parse(
            $this->createYaml(<<<'YAML'
                [ # Ports
                  80, # HTTP
                      # web
                  # About 443
                  443,
                  8080, # Proxy
                ]
                YAML, setLength: true),
        );

        $this->assertInstanceOf(YamlFlowSequence::class, $sequence);
        foreach ($sequence->data as $item) {
            new \ReflectionClass($item)->initializeLazyObject($item);
        }
        $this->assertSame(
            [
                [" # Ports\n  80", "HTTP\nweb"],
                ["\n  # About 443\n  443", null],
                ["\n  8080", 'Proxy'],
            ],
            $itemCalls,
            'Each item should get the comment behind its comma, and the next item should start behind that comment.',
        );
        $this->assertNull($sequence->closingComment, 'A comment behind the trailing comma is no closing comment.');
    }

    public function testParseLeavesTheCommentBehindACommaWhenTheEntryInFrontEndsInAComment(): void
    {
        $itemCalls = [];
        $itemParser = $this->createMock(NodeParserInterface::class);
        $itemParser->method('willReturn')->willReturn(YamlFlowSequenceItem::class);
        $itemParser->expects($this->exactly(3))->method('parse')->willReturnCallback(
            static function (YamlReference $yaml, ?YamlNode $parent, array $options) use (&$itemCalls): YamlNode {
                $itemCalls[] = [(string) $yaml, $options[YamlFlowSequenceParser::OPTION_COMMENT_BEHIND_COMMA]];

                return new YamlFlowSequenceItem(new YamlFlowSequence());
            },
        );

        $parser = new YamlFlowSequenceParser()->setNodeParsers($this->createNodeParserCollection($itemParser));

        $sequence = $parser->parse(
            $this->createYaml(<<<'YAML'
                [
                  80 # own
                  , # HTTPS
                  443,
                  8080 # own
                  , # done
                ]
                YAML, setLength: true),
        );

        $this->assertInstanceOf(YamlFlowSequence::class, $sequence);
        foreach ($sequence->data as $item) {
            new \ReflectionClass($item)->initializeLazyObject($item);
        }
        $this->assertSame(
            [
                ["\n  80 # own\n  ", null],
                [" # HTTPS\n  443", null],
                ["\n  8080 # own\n  ", null],
            ],
            $itemCalls,
            'An item that ends in a comment of its own should not get the comment behind the next comma.',
        );
        $this->assertSame(
            'done',
            $sequence->closingComment?->text,
            'The comment behind the trailing comma should stay with the sequence.',
        );
    }

    public function testGetTags(): void
    {
        $parser = new YamlFlowSequenceParser();

        $this->assertSame(['!!seq'], $parser->getTags(), 'The flow sequence parser answers to "!!seq" as well.');
    }

    /**
     * @param null|NodeParserInterface<YamlNode<mixed>> $itemParser
     */
    private function createNodeParserCollection(?NodeParserInterface $itemParser = null): NodeParserCollection
    {
        if ($itemParser === null) {
            $itemParser = $this->createStub(NodeParserInterface::class);
            $itemParser->method('willReturn')->willReturn(YamlFlowSequenceItem::class);
        }

        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getParser')->willReturn($itemParser);

        return $nodeParsers;
    }
}
