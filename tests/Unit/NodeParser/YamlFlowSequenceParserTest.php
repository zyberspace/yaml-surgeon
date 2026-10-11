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
use YamlSurgeon\Node\Comment;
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
#[UsesClass(Comment::class)]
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
        yield 'a flow sequence' => ['yaml' => '[1, 2]', 'expectedSupport' => true];

        yield 'the empty one' => ['yaml' => '[]', 'expectedSupport' => true];

        yield 'a single pair inside one' => ['yaml' => '[a: b]', 'expectedSupport' => true];

        yield 'an unclosed one, which parse() rejects' => ['yaml' => '[1, 2', 'expectedSupport' => true];

        yield 'the lone opener of one spanning lines' => ['yaml' => '[', 'expectedSupport' => true];

        yield 'indentation makes no difference' => ['yaml' => '  [1, 2]', 'expectedSupport' => true];

        yield 'a flow mapping' => ['yaml' => '{a: b}', 'expectedSupport' => false];

        yield 'a bracket that does not open the line' => ['yaml' => 'a[1]', 'expectedSupport' => false];

        yield 'a block sequence entry holding one' => ['yaml' => '- [1, 2]', 'expectedSupport' => false];

        yield 'a mapping line holding one' => ['yaml' => 'x: [1]', 'expectedSupport' => false];

        yield 'a quoted scalar that looks like one' => ['yaml' => "'[1]'", 'expectedSupport' => false];

        yield 'the empty region' => ['yaml' => '', 'expectedSupport' => false];
    }

    public function testParseThrowsErrorWithoutAYamlLength(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('YamlFlowSequenceParser requires the length of yaml reference to be set.');

        new YamlFlowSequenceParser()->parse($this->createYaml('[1, 2]'));
    }

    public function testParseThrowsErrorWithoutTheNodeParserCollection(): void
    {
        $this->expectException(ParserException::class);
        $this->expectExceptionMessage('YamlFlowSequenceParser requires the node parser collection to be set.');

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
        yield 'two entries' => ['yaml' => '[1, 2]', 'expectedEntries' => ['1', ' 2']];

        yield 'the empty collection' => ['yaml' => '[]', 'expectedEntries' => []];

        yield 'an empty collection with padding' => ['yaml' => '[   ]', 'expectedEntries' => []];

        yield 'a trailing comma' => ['yaml' => '[1, 2, ]', 'expectedEntries' => ['1', ' 2']];

        yield 'a lone comma is one empty entry' => ['yaml' => '[,]', 'expectedEntries' => ['']];

        yield 'a nested collection is one entry' => ['yaml' => '[[1, 2], 3]', 'expectedEntries' => ['[1, 2]', ' 3']];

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
        bool $expectedTrailingComma,
        string $expectedPaddingBeforeClosingComment,
        string $expectedPaddingBeforeCloser,
        ?string $expectedClosingComment,
    ): void {
        $parser = new YamlFlowSequenceParser()->setNodeParsers($this->createNodeParserCollection());

        $sequence = $parser->parse($this->createYaml($yaml, setLength: true));

        $this->assertInstanceOf(YamlFlowSequence::class, $sequence);
        $this->assertTrue($sequence->format->hasBraces, 'A detected flow sequence writes its own brackets.');
        $this->assertSame(
            $expectedTrailingComma,
            $sequence->format->hasTrailingComma,
            'The format should record whether a comma follows the last entry.',
        );
        $this->assertSame(
            $expectedPaddingBeforeClosingComment,
            $sequence->format->paddingBeforeClosingComment,
            'The format should record the whitespace in front of the closing comment.',
        );
        $this->assertSame(
            $expectedPaddingBeforeCloser,
            $sequence->format->paddingBeforeCloser,
            'The format should record the whitespace in front of the closer.',
        );
        $this->assertSame(
            $expectedClosingComment,
            $sequence->closingComment?->comment,
            'A comment behind the last entry should be kept on the sequence.',
        );
        $this->assertFalse($sequence->wasChanged, 'A freshly parsed sequence is not changed.');
    }

    /**
     * @return iterable<string, array{
     *     yaml: string,
     *     expectedTrailingComma: bool,
     *     expectedPaddingBeforeClosingComment: string,
     *     expectedPaddingBeforeCloser: string,
     *     expectedClosingComment: null|string,
     * }>
     */
    public static function provideParseReadsTheFormatCases(): iterable
    {
        yield 'the plainest spelling there is' => [
            'yaml' => '[1, 2]',
            'expectedTrailingComma' => false,
            'expectedPaddingBeforeClosingComment' => '',
            'expectedPaddingBeforeCloser' => '',
            'expectedClosingComment' => null,
        ];

        yield 'a trailing comma with a space behind it' => [
            'yaml' => '[1, 2, ]',
            'expectedTrailingComma' => true,
            'expectedPaddingBeforeClosingComment' => '',
            'expectedPaddingBeforeCloser' => ' ',
            'expectedClosingComment' => null,
        ];

        yield 'the whole inside of an empty collection' => [
            'yaml' => '[   ]',
            'expectedTrailingComma' => false,
            'expectedPaddingBeforeClosingComment' => '',
            'expectedPaddingBeforeCloser' => '   ',
            'expectedClosingComment' => null,
        ];

        yield 'a comment behind the trailing comma, which belongs to the last entry' => [
            'yaml' => "[1, # done\n]",
            'expectedTrailingComma' => true,
            'expectedPaddingBeforeClosingComment' => '',
            'expectedPaddingBeforeCloser' => "\n",
            'expectedClosingComment' => null,
        ];

        yield 'a closing comment on a line of its own' => [
            'yaml' => "[\n  1,\n  # done\n]",
            'expectedTrailingComma' => true,
            'expectedPaddingBeforeClosingComment' => "\n",
            'expectedPaddingBeforeCloser' => '',
            'expectedClosingComment' => 'done',
        ];
    }

    public function testParseKeepsTheCommentsAroundTheCollection(): void
    {
        $parser = new YamlFlowSequenceParser()->setNodeParsers($this->createNodeParserCollection());

        $sequence = $parser->parse($this->createYaml("\n# in front\n[1] # behind\n", setLength: true));

        $this->assertInstanceOf(YamlFlowSequence::class, $sequence);
        $this->assertSame(
            'in front',
            $sequence->lineComment?->comment,
            'The comment lines in front of the collection should be kept on it.',
        );
        $this->assertSame([0 => "\n"], $sequence->lineComment->blankLines, 'The blank line in front should be kept.');
        $this->assertSame(
            'behind',
            $sequence->trailingComment?->comment,
            'The comment behind the closer should be kept on it as well.',
        );
    }

    #[DataProvider('provideParseThrowsOnAnUnreadableCollectionCases')]
    public function testParseThrowsOnAnUnreadableCollection(string $yaml, string $expectedMessage): void
    {
        $parser = new YamlFlowSequenceParser()->setNodeParsers($this->createNodeParserCollection());

        $this->expectException(ParserException::class);
        $this->expectExceptionMessage($expectedMessage);

        $parser->parse($this->createYaml($yaml, setLength: true));
    }

    /**
     * @return iterable<string, array{yaml: string, expectedMessage: string}>
     */
    public static function provideParseThrowsOnAnUnreadableCollectionCases(): iterable
    {
        yield 'never closed' => [
            'yaml' => '[1, 2',
            'expectedMessage' => 'Can not parse flow collection. "[1, 2" is never closed.',
        ];

        yield 'junk behind the closer' => [
            'yaml' => '[1, 2] junk',
            'expectedMessage' => 'Can not parse flow collection. "junk" follows its closing bracket.',
        ];

        yield 'a mapping colon behind the closer' => [
            'yaml' => '[1, 2]: v',
            'expectedMessage' => 'Can not parse flow collection. ": v" follows its closing bracket.',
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
            $sequence->trailingComment?->comment,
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
            $sequence->trailingComment?->comment,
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
                    YamlStringParser::OPTION_PARENT_INDENT => 0,
                ],
            )
            ->willReturn(new YamlFlowSequenceItem(
                new FlowSequenceItemFormat('', '', ''),
                new YamlFlowSequence(new FlowCollectionFormat(), [], null),
                null,
            ))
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
                    YamlStringParser::OPTION_PARENT_INDENT => 0,
                ],
            )
            ->willReturn(new YamlFlowSequenceItem(
                new FlowSequenceItemFormat('', '', ''),
                new YamlFlowSequence(new FlowCollectionFormat(), [], null),
                null,
            ))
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
                    YamlStringParser::OPTION_PARENT_INDENT => 4,
                ],
            )
            ->willReturn(new YamlFlowSequenceItem(
                new FlowSequenceItemFormat('', '', ''),
                new YamlFlowSequence(new FlowCollectionFormat(), [], null),
                null,
            ))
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
        $this->expectExceptionMessage(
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
                    YamlStringParser::OPTION_PARENT_INDENT => 0,
                ],
            )
            ->willReturn(new YamlFlowSequenceItem(
                new FlowSequenceItemFormat('', '', ''),
                new YamlFlowSequence(new FlowCollectionFormat(), [], null),
                null,
            ))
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
                    $commentBehindComma instanceof Comment ? $commentBehindComma->comment : null,
                ];

                return new YamlFlowSequenceItem(
                    new FlowSequenceItemFormat('', '', ''),
                    new YamlFlowSequence(new FlowCollectionFormat(), [], null),
                    null,
                );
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

                return new YamlFlowSequenceItem(
                    new FlowSequenceItemFormat('', '', ''),
                    new YamlFlowSequence(new FlowCollectionFormat(), [], null),
                    null,
                );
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
            $sequence->closingComment?->comment,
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
