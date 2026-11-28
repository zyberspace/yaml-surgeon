<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\NodeParser;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Format\FlowCollectionFormat;
use YamlSurgeon\Format\FlowMappingKeyValuePairFormat;
use YamlSurgeon\Node\Anchor;
use YamlSurgeon\Node\LineComment;
use YamlSurgeon\Node\Tag;
use YamlSurgeon\Node\TrailingComment;
use YamlSurgeon\Node\YamlFlowMapping;
use YamlSurgeon\Node\YamlFlowMappingKeyValuePair;
use YamlSurgeon\Node\YamlFlowMappingMergeKey;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlString;
use YamlSurgeon\NodeParser\DefaultPriority;
use YamlSurgeon\NodeParser\NodeParserCollection;
use YamlSurgeon\NodeParser\NodeParserInterface;
use YamlSurgeon\NodeParser\YamlFlowMappingParser;
use YamlSurgeon\NodeParser\YamlStringParser;
use YamlSurgeon\YamlDataHolder;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversClass(YamlFlowMappingParser::class)]
#[UsesClass(Anchor::class)]
#[UsesClass(LineComment::class)]
#[UsesClass(TrailingComment::class)]
#[UsesClass(Tag::class)]
#[UsesClass(FlowCollectionFormat::class)]
#[UsesClass(FlowMappingKeyValuePairFormat::class)]
#[UsesClass(ParserException::class)]
#[UsesClass(YamlDataHolder::class)]
#[UsesClass(YamlFlowMapping::class)]
#[UsesClass(YamlFlowMappingKeyValuePair::class)]
#[UsesClass(YamlReference::class)]
final class YamlFlowMappingParserTest extends TestCase
{
    use CreateYamlTrait;

    public function testImplementsNodeParserInterface(): void
    {
        $this->assertInstanceOf(NodeParserInterface::class, new YamlFlowMappingParser());
    }

    public function testGetPriority(): void
    {
        $this->assertSame(DefaultPriority::FLOW_MAPPING_PARSER, new YamlFlowMappingParser()->getPriority());
    }

    public function testWillReturn(): void
    {
        $this->assertSame(YamlFlowMapping::class, new YamlFlowMappingParser()->willReturn());
    }

    public function testParsesUnclaimedTags(): void
    {
        $this->assertTrue(
            new YamlFlowMappingParser()->parsesUnclaimedTags(),
            'A flow mapping behind an unclaimed tag should stay a flow mapping.',
        );
    }

    #[DataProvider('provideSupportsCases')]
    public function testSupports(string $yaml, bool $expectedSupport): void
    {
        $this->assertSame(
            $expectedSupport,
            new YamlFlowMappingParser()->supports($this->createYaml($yaml)),
            'A line opens a flow mapping when its first character is an opening brace, and never otherwise.',
        );
    }

    /**
     * @return iterable<string, array{yaml: string, expectedSupport: bool}>
     */
    public static function provideSupportsCases(): iterable
    {
        yield 'a flow mapping' => [
            'yaml' => '{a: b}',
            'expectedSupport' => true,
        ];

        yield 'the empty one' => [
            'yaml' => '{}',
            'expectedSupport' => true,
        ];

        yield 'an unclosed one, which parse() rejects' => [
            'yaml' => '{a: b',
            'expectedSupport' => true,
        ];

        yield 'the lone opener of one spanning lines' => [
            'yaml' => '{',
            'expectedSupport' => true,
        ];

        yield 'indentation makes no difference' => [
            'yaml' => '  {a: b}',
            'expectedSupport' => true,
        ];

        yield 'a flow sequence' => [
            'yaml' => '[1, 2]',
            'expectedSupport' => false,
        ];

        yield 'a single pair without braces' => [
            'yaml' => 'a: b',
            'expectedSupport' => false,
        ];

        yield 'a brace that does not open the line' => [
            'yaml' => 'a{1}',
            'expectedSupport' => false,
        ];

        yield 'a mapping line holding one' => [
            'yaml' => 'x: {a: b}',
            'expectedSupport' => false,
        ];

        yield 'a quoted scalar that looks like one' => [
            'yaml' => "'{a: b}'",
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
        $this->expectExceptionMessageIs('YamlFlowMappingParser requires the length of yaml reference to be set.');

        new YamlFlowMappingParser()->parse($this->createYaml('{a: b}'));
    }

    public function testParseThrowsErrorWithoutTheNodeParserCollection(): void
    {
        $this->expectException(ParserException::class);
        $this->expectExceptionMessageIs('YamlFlowMappingParser requires the node parser collection to be set.');

        new YamlFlowMappingParser()->parse($this->createYaml('{a: b}', setLength: true));
    }

    /**
     * @param string[] $expectedEntries
     */
    #[DataProvider('provideParseCutsTheEntriesCases')]
    public function testParseCutsTheEntries(string $yaml, array $expectedEntries): void
    {
        $parser = new YamlFlowMappingParser()->setNodeParsers($this->createNodeParserCollection());

        $mapping = $parser->parse($this->createYaml($yaml, setLength: true));

        $this->assertInstanceOf(YamlFlowMapping::class, $mapping);
        // The pairs are lazy, and their reference is readable without initializing them
        $this->assertSame(
            $expectedEntries,
            array_map(
                static fn (YamlFlowMappingKeyValuePair|YamlFlowMappingMergeKey $pair): string => (string) $pair->yaml,
                $mapping->data,
            ),
            'Each entry should be handed over as its own region.',
        );
        $this->assertCount(\count($expectedEntries), $mapping->data, 'The mapping should hold one pair per entry.');
    }

    /**
     * @return iterable<string, array{yaml: string, expectedEntries: string[]}>
     */
    public static function provideParseCutsTheEntriesCases(): iterable
    {
        yield 'two pairs' => [
            'yaml' => '{a: 1, b: 2}',
            'expectedEntries' => ['a: 1', ' b: 2'],
        ];

        yield 'the empty collection' => [
            'yaml' => '{}',
            'expectedEntries' => [],
        ];

        yield 'an empty collection with padding' => [
            'yaml' => '{   }',
            'expectedEntries' => [],
        ];

        yield 'a trailing comma' => [
            'yaml' => '{a: 1, }',
            'expectedEntries' => ['a: 1'],
        ];

        yield 'a comma too many is no pair at all' => [
            'yaml' => '{a: 1,,b: 2}',
            'expectedEntries' => ['a: 1', 'b: 2'],
        ];

        yield 'a lone comma leaves nothing behind' => [
            'yaml' => '{,}',
            'expectedEntries' => [],
        ];

        yield 'a nested collection stays inside its pair' => [
            'yaml' => '{a: [1, 2], b: 3}',
            'expectedEntries' => ['a: [1, 2]', ' b: 3'],
        ];

        yield 'a mapping spanning lines' => [
            'yaml' => <<<'YAML'
                {
                  a: 1,
                  b: 2,
                }
                YAML,
            'expectedEntries' => ["\n  a: 1", "\n  b: 2"],
        ];
    }

    #[DataProvider('provideParseReadsTheFormatCases')]
    public function testParseReadsTheFormat(
        string $yaml,
        FlowCollectionFormat $expectedFormat,
        ?string $expectedClosingComment,
    ): void {
        $parser = new YamlFlowMappingParser()->setNodeParsers($this->createNodeParserCollection());

        $mapping = $parser->parse($this->createYaml($yaml, setLength: true));

        $this->assertInstanceOf(YamlFlowMapping::class, $mapping);
        $this->assertTrue($mapping->format->hasBraces, 'A detected flow mapping writes its own braces.');
        $this->assertSame(
            get_object_vars($expectedFormat),
            get_object_vars($mapping->format),
            'The format should record the trailing comma and count the gap in front of the closer.',
        );
        $this->assertSame(
            $expectedClosingComment,
            $mapping->closingComment?->text,
            'A comment behind the last pair should be kept on the mapping.',
        );
        $this->assertFalse($mapping->wasChanged, 'A freshly parsed mapping is not changed.');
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
            'yaml' => '{a: 1}',
            'expectedFormat' => new FlowCollectionFormat(),
            'expectedClosingComment' => null,
        ];

        yield 'a trailing comma with a space behind it' => [
            'yaml' => '{a: 1, }',
            'expectedFormat' => new FlowCollectionFormat()->withHasTrailingComma(true)->withSpacesBeforeCloser(1),
            'expectedClosingComment' => null,
        ];

        yield 'the whole inside of an empty collection' => [
            'yaml' => '{   }',
            'expectedFormat' => new FlowCollectionFormat()->withSpacesBeforeCloser(3),
            'expectedClosingComment' => null,
        ];

        yield 'a closing comment on a line of its own' => [
            'yaml' => "{\n  a: 1,\n  # done\n}",
            'expectedFormat' => new FlowCollectionFormat()
                ->withHasTrailingComma(true)
                ->withLineBreaksBeforeClosingComment(1)
                ->withLineBreaksBeforeCloser(1),
            'expectedClosingComment' => 'done',
        ];
    }

    #[DataProvider('provideParseGivesTheCommentLinesBehindTheLastPairToTheMappingCases')]
    public function testParseGivesTheCommentLinesBehindTheLastPairToTheMapping(
        string $yaml,
        string $expectedLastPair,
        FlowCollectionFormat $expectedFormat,
        ?string $expectedClosingComment,
    ): void {
        $parser = new YamlFlowMappingParser()->setNodeParsers($this->createNodeParserCollection());

        $mapping = $parser->parse($this->createYaml($yaml, setLength: true));

        $this->assertInstanceOf(YamlFlowMapping::class, $mapping);
        $this->assertSame(
            $expectedLastPair,
            (string) array_last($mapping->data)?->yaml,
            'The last pair should end where its value and the comment trailing it end.',
        );
        $this->assertSame(
            get_object_vars($expectedFormat),
            get_object_vars($mapping->format),
            'The format should count the line breaks in front of the closing comment and the closer.',
        );
        $this->assertSame(
            $expectedClosingComment,
            $mapping->closingComment?->text,
            'The comment lines behind the value of the last pair should be the closing comment.',
        );
    }

    /**
     * @return iterable<string, array{
     *     yaml: string,
     *     expectedLastPair: string,
     *     expectedFormat: FlowCollectionFormat,
     *     expectedClosingComment: null|string,
     * }>
     */
    public static function provideParseGivesTheCommentLinesBehindTheLastPairToTheMappingCases(): iterable
    {
        yield 'no pair' => [
            'yaml' => "{\n  # c\n}",
            'expectedLastPair' => '',
            'expectedFormat' => new FlowCollectionFormat()
                ->withLineBreaksBeforeClosingComment(1)
                ->withLineBreaksBeforeCloser(1),
            'expectedClosingComment' => 'c',
        ];

        yield 'no comment line' => [
            'yaml' => "{a: b\n}",
            'expectedLastPair' => 'a: b',
            'expectedFormat' => new FlowCollectionFormat()->withLineBreaksBeforeCloser(1),
            'expectedClosingComment' => null,
        ];

        yield 'a scalar' => [
            'yaml' => <<<'YAML'
                {a: b
                  # c
                }
                YAML,
            'expectedLastPair' => 'a: b',
            'expectedFormat' => new FlowCollectionFormat()
                ->withLineBreaksBeforeClosingComment(1)
                ->withLineBreaksBeforeCloser(1),
            'expectedClosingComment' => 'c',
        ];

        yield 'a comment line in column 0' => [
            'yaml' => <<<'YAML'
                {a: b
                # c
                }
                YAML,
            'expectedLastPair' => 'a: b',
            'expectedFormat' => new FlowCollectionFormat()
                ->withLineBreaksBeforeClosingComment(1)
                ->withLineBreaksBeforeCloser(1),
            'expectedClosingComment' => 'c',
        ];

        yield 'a closer indented below the comment line' => [
            'yaml' => <<<'YAML'
                {a: b
                  # c
                  }
                YAML,
            'expectedLastPair' => 'a: b',
            'expectedFormat' => new FlowCollectionFormat()
                ->withLineBreaksBeforeClosingComment(1)
                ->withLineBreaksBeforeCloser(1)
                ->withSpacesBeforeCloser(2),
            'expectedClosingComment' => 'c',
        ];

        yield 'spaces behind the value' => [
            'yaml' => "{a: b  \n  # c\n}",
            'expectedLastPair' => 'a: b',
            'expectedFormat' => new FlowCollectionFormat()
                ->withLineBreaksBeforeClosingComment(1)
                ->withLineBreaksBeforeCloser(1),
            'expectedClosingComment' => 'c',
        ];

        yield 'a flow collection' => [
            'yaml' => <<<'YAML'
                {a: [1]
                  # c
                }
                YAML,
            'expectedLastPair' => 'a: [1]',
            'expectedFormat' => new FlowCollectionFormat()
                ->withLineBreaksBeforeClosingComment(1)
                ->withLineBreaksBeforeCloser(1),
            'expectedClosingComment' => 'c',
        ];

        yield 'a value glued to the colon of a quoted key' => [
            'yaml' => <<<'YAML'
                {"a":b
                  # c
                }
                YAML,
            'expectedLastPair' => '"a":b',
            'expectedFormat' => new FlowCollectionFormat()
                ->withLineBreaksBeforeClosingComment(1)
                ->withLineBreaksBeforeCloser(1),
            'expectedClosingComment' => 'c',
        ];

        yield 'a value below a comment line' => [
            'yaml' => <<<'YAML'
                {a:
                  # c
                  b
                  # d
                }
                YAML,
            'expectedLastPair' => "a:\n  # c\n  b",
            'expectedFormat' => new FlowCollectionFormat()
                ->withLineBreaksBeforeClosingComment(1)
                ->withLineBreaksBeforeCloser(1),
            'expectedClosingComment' => 'd',
        ];

        yield 'a comment line continuing the trailing comment' => [
            'yaml' => <<<'YAML'
                {a: b # t
                      # u
                }
                YAML,
            'expectedLastPair' => "a: b # t\n      # u",
            'expectedFormat' => new FlowCollectionFormat()->withLineBreaksBeforeCloser(1),
            'expectedClosingComment' => null,
        ];

        yield 'a key without a colon' => [
            'yaml' => <<<'YAML'
                {a
                  # c
                }
                YAML,
            'expectedLastPair' => 'a',
            'expectedFormat' => new FlowCollectionFormat()
                ->withLineBreaksBeforeClosingComment(1)
                ->withLineBreaksBeforeCloser(1),
            'expectedClosingComment' => 'c',
        ];

        yield 'no value, which keeps the comment lines' => [
            'yaml' => <<<'YAML'
                {a:
                  # c
                }
                YAML,
            'expectedLastPair' => "a:\n  # c",
            'expectedFormat' => new FlowCollectionFormat()->withLineBreaksBeforeCloser(1),
            'expectedClosingComment' => null,
        ];

        yield 'only an anchor, which keeps the comment lines' => [
            'yaml' => <<<'YAML'
                {a: &y
                  # c
                }
                YAML,
            'expectedLastPair' => "a: &y\n  # c",
            'expectedFormat' => new FlowCollectionFormat()->withLineBreaksBeforeCloser(1),
            'expectedClosingComment' => null,
        ];

        yield 'only a tag, which keeps the comment lines' => [
            'yaml' => <<<'YAML'
                {a: !t
                  # c
                }
                YAML,
            'expectedLastPair' => "a: !t\n  # c",
            'expectedFormat' => new FlowCollectionFormat()->withLineBreaksBeforeCloser(1),
            'expectedClosingComment' => null,
        ];
    }

    public function testParseKeepsTheCommentsAroundTheCollection(): void
    {
        $parser = new YamlFlowMappingParser()->setNodeParsers($this->createNodeParserCollection());

        $mapping = $parser->parse($this->createYaml("\n# in front\n{a: 1} # behind\n", setLength: true));

        $this->assertInstanceOf(YamlFlowMapping::class, $mapping);
        $this->assertSame(
            'in front',
            $mapping->lineComment?->text,
            'The comment lines in front of the collection should be kept on it.',
        );
        $this->assertSame([0 => 1], $mapping->lineComment->blankLines, 'The blank line in front should be kept.');
        $this->assertSame(
            'behind',
            $mapping->trailingComment?->text,
            'The comment behind the closer should be kept on it as well.',
        );
    }

    public function testParseReadsASinglePairWithoutBraces(): void
    {
        $parser = new YamlFlowMappingParser()->setNodeParsers($this->createNodeParserCollection());

        $mapping = $parser->parse($this->createYaml('a: 1', setLength: true), options: [
            YamlFlowMappingParser::OPTION_BRACELESS => true,
        ]);

        $this->assertInstanceOf(YamlFlowMapping::class, $mapping);
        $this->assertFalse($mapping->format->hasBraces, 'A single pair inside a sequence writes no braces of its own.');
        $this->assertFalse($mapping->format->hasTrailingComma, 'It carries no comma either.');
        $this->assertNull(
            $mapping->format->spacesBeforeCloser,
            'And no gap in front of a closer, because it has none.',
        );
        $this->assertCount(1, $mapping->data, 'The whole region is that one pair.');
        $this->assertSame(
            'a: 1',
            (string) $mapping->data[0]->yaml,
            'The pair should be handed the whole region, commas and brackets being none of its business.',
        );
    }

    public function testParseThrowsOnANonBooleanBracelessOption(): void
    {
        $parser = new YamlFlowMappingParser()->setNodeParsers($this->createNodeParserCollection());

        $this->expectException(ParserException::class);
        $this->expectExceptionMessageIs(
            'Option "braceless" of the YamlFlowMappingParser has to be a boolean, string given.',
        );

        $parser->parse($this->createYaml('a: 1', setLength: true), options: [
            YamlFlowMappingParser::OPTION_BRACELESS => 'yes',
        ]);
    }

    #[DataProvider('provideParseThrowsOnAnUnreadableCollectionCases')]
    public function testParseThrowsOnAnUnreadableCollection(string $yaml, string $expectedMessage): void
    {
        $parser = new YamlFlowMappingParser()->setNodeParsers($this->createNodeParserCollection());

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
            'yaml' => '{a: 1',
            'expectedMessage' => <<<'MESSAGE'
                Can not parse flow collection. "{a: 1" is never closed.
                """
                {a: 1"""
                MESSAGE,
        ];

        yield 'junk behind the closer' => [
            'yaml' => '{a: 1} junk',
            'expectedMessage' => <<<'MESSAGE'
                Can not parse flow collection. "junk" follows its closing bracket.
                """
                {a: 1} junk"""
                MESSAGE,
        ];
    }

    public function testParseReadsACollectionOutOfALongerDocument(): void
    {
        $document = "k: {a: 1} # behind\nnext: 2\n";
        $parser = new YamlFlowMappingParser()->setNodeParsers($this->createNodeParserCollection());

        $mapping = $parser->parse(
            new YamlReference(new YamlDataHolder($document), 3, 16),
            options: [YamlFlowMappingParser::OPTION_FIRST_LINE_COLUMN => 3],
        );

        $this->assertInstanceOf(YamlFlowMapping::class, $mapping);
        $this->assertSame(
            ['a: 1'],
            array_map(
                static fn (YamlFlowMappingKeyValuePair|YamlFlowMappingMergeKey $item): string => (string) $item->yaml,
                $mapping->data,
            ),
            'The entries should be cut out of the window, not out of the document around it.',
        );
        $this->assertSame(
            'behind',
            $mapping->trailingComment?->text,
            'What follows the closer inside the window is the trailing comment, and the next line is not in it.',
        );
    }

    public function testParseKeepsATrailingCommentThatSpansLines(): void
    {
        $parser = new YamlFlowMappingParser()->setNodeParsers($this->createNodeParserCollection());

        $mapping = $parser->parse($this->createYaml('[1] # first
    # second
', setLength: true));

        $this->assertInstanceOf(YamlFlowMapping::class, $mapping);
        $this->assertSame(
            "first\nsecond",
            $mapping->trailingComment?->text,
            'A comment line below the closer continues the trailing comment when its number sign lines up.',
        );
    }

    public function testParseTellsAPairBehindACommentThatItsLineBeginsAtTheStart(): void
    {
        $pairParser = $this->createMock(NodeParserInterface::class);
        $pairParser->method('willReturn')->willReturn(YamlFlowMappingKeyValuePair::class);
        $pairParser->expects($this->once())->method('parse')
            ->with(
                $this->anything(),
                $this->anything(),
                [
                    YamlFlowMappingParser::OPTION_FIRST_LINE_COLUMN => 1,
                    YamlFlowMappingParser::OPTION_RESOLVED_POSSIBLE_ANCHORS => [],
                    YamlFlowMappingParser::OPTION_COMMENT_BEHIND_COMMA => null,
                    YamlFlowMappingParser::OPTION_ENTRY_INDENTATION => 2,
                    YamlStringParser::OPTION_PARENT_INDENT => 0,
                ],
            )
            ->willReturn(new YamlFlowMappingKeyValuePair(
                'a',
                new YamlFlowMapping(),
                yaml: $this->createStub(YamlReference::class),
            ))
        ;

        $parser = new YamlFlowMappingParser()->setNodeParsers($this->createNodeParserCollection($pairParser));

        // The collection sits behind a comment run, so it starts a line of its own whatever the option says
        $mapping = $parser->parse($this->createYaml("# c\n{a: 1}", setLength: true), options: [
            YamlFlowMappingParser::OPTION_FIRST_LINE_COLUMN => 4,
        ]);

        $this->assertInstanceOf(YamlFlowMapping::class, $mapping);
        new \ReflectionClass($mapping->data[0])->initializeLazyObject($mapping->data[0]);
    }

    public function testParseRelaysThePossibleAnchorsToEveryPair(): void
    {
        $pairParser = $this->createMock(NodeParserInterface::class);
        $pairParser->method('willReturn')->willReturn(YamlFlowMappingKeyValuePair::class);
        $pairParser->expects($this->once())->method('parse')
            ->with(
                $this->anything(),
                $this->anything(),
                [
                    YamlFlowMappingParser::OPTION_FIRST_LINE_COLUMN => 1,
                    YamlFlowMappingParser::OPTION_RESOLVED_POSSIBLE_ANCHORS => ['base'],
                    YamlFlowMappingParser::OPTION_COMMENT_BEHIND_COMMA => null,
                    YamlFlowMappingParser::OPTION_ENTRY_INDENTATION => 2,
                    YamlStringParser::OPTION_PARENT_INDENT => 0,
                ],
            )
            ->willReturn(new YamlFlowMappingKeyValuePair(
                'a',
                new YamlFlowMapping(),
                yaml: $this->createStub(YamlReference::class),
            ))
        ;

        $parser = new YamlFlowMappingParser()->setNodeParsers($this->createNodeParserCollection($pairParser));

        $mapping = $parser->parse($this->createYaml('{a: 1}', setLength: true), options: [
            YamlFlowMappingParser::OPTION_RESOLVED_POSSIBLE_ANCHORS => ['base'],
        ]);

        $this->assertInstanceOf(YamlFlowMapping::class, $mapping);
        new \ReflectionClass($mapping->data[0])->initializeLazyObject($mapping->data[0]);
    }

    public function testParseRelaysTheParentIndentToEveryPair(): void
    {
        $pairParser = $this->createMock(NodeParserInterface::class);
        $pairParser->method('willReturn')->willReturn(YamlFlowMappingKeyValuePair::class);
        $pairParser->expects($this->once())->method('parse')
            ->with(
                $this->anything(),
                $this->anything(),
                [
                    YamlFlowMappingParser::OPTION_FIRST_LINE_COLUMN => 1,
                    YamlFlowMappingParser::OPTION_RESOLVED_POSSIBLE_ANCHORS => [],
                    YamlFlowMappingParser::OPTION_COMMENT_BEHIND_COMMA => null,
                    YamlFlowMappingParser::OPTION_ENTRY_INDENTATION => 2,
                    YamlStringParser::OPTION_PARENT_INDENT => 4,
                ],
            )
            ->willReturn(new YamlFlowMappingKeyValuePair(
                'a',
                new YamlFlowMapping(),
                yaml: $this->createStub(YamlReference::class),
            ))
        ;

        $parser = new YamlFlowMappingParser()->setNodeParsers($this->createNodeParserCollection($pairParser));

        $mapping = $parser->parse($this->createYaml('{a: 1}', setLength: true), options: [
            YamlStringParser::OPTION_PARENT_INDENT => 4,
        ]);

        $this->assertInstanceOf(YamlFlowMapping::class, $mapping);
        new \ReflectionClass($mapping->data[0])->initializeLazyObject($mapping->data[0]);
    }

    /**
     * @param array<string, mixed> $options
     */
    #[DataProvider('provideParseRecordsTheIndentationOfTheFirstPairOnALineOfItsOwnCases')]
    public function testParseRecordsTheIndentationOfTheFirstPairOnALineOfItsOwn(
        string $yaml,
        array $options,
        int $expectedIndentation,
    ): void {
        $parser = new YamlFlowMappingParser()->setNodeParsers($this->createNodeParserCollection());

        $mapping = $parser->parse($this->createYaml($yaml, setLength: true), options: $options);

        $this->assertInstanceOf(YamlFlowMapping::class, $mapping);
        $this->assertSame(
            $expectedIndentation,
            $mapping->format->indentation,
            'The format should record how far the first entry on a line of its own sits to the right of the key.',
        );
    }

    /**
     * @return iterable<string, array{yaml: string, options: array<string, mixed>, expectedIndentation: int}>
     */
    public static function provideParseRecordsTheIndentationOfTheFirstPairOnALineOfItsOwnCases(): iterable
    {
        yield 'a collection on one line' => [
            'yaml' => '{a: 1, b: 2}',
            'options' => [YamlStringParser::OPTION_PARENT_INDENT => 0],
            'expectedIndentation' => 2,
        ];

        yield 'entries on lines of their own' => [
            'yaml' => <<<'YAML'
                {
                    a: 1,
                    b: 2,
                }
                YAML,
            'options' => [YamlStringParser::OPTION_PARENT_INDENT => 0],
            'expectedIndentation' => 4,
        ];

        yield 'entries below an indented key' => [
            'yaml' => <<<'YAML'
                {
                      a: 1,
                }
                YAML,
            'options' => [YamlStringParser::OPTION_PARENT_INDENT => 2],
            'expectedIndentation' => 4,
        ];

        yield 'a root collection' => [
            'yaml' => <<<'YAML'
                {
                   a: 1,
                }
                YAML,
            'options' => [],
            'expectedIndentation' => 3,
        ];

        yield 'the first entry on the line of the bracket' => [
            'yaml' => <<<'YAML'
                {a: 1,
                   b: 2}
                YAML,
            'options' => [YamlStringParser::OPTION_PARENT_INDENT => 0],
            'expectedIndentation' => 3,
        ];

        yield 'a first entry on the line of the bracket that spans lines' => [
            'yaml' => <<<'YAML'
                {a: x
                    y}
                YAML,
            'options' => [YamlStringParser::OPTION_PARENT_INDENT => 0],
            'expectedIndentation' => 2,
        ];

        yield 'entries in different columns' => [
            'yaml' => <<<'YAML'
                {
                    a: 1,
                  b: 2,
                }
                YAML,
            'options' => [YamlStringParser::OPTION_PARENT_INDENT => 0],
            'expectedIndentation' => 4,
        ];

        yield 'an entry behind a comment line' => [
            'yaml' => <<<'YAML'
                {
                   # c
                   a: 1,
                }
                YAML,
            'options' => [YamlStringParser::OPTION_PARENT_INDENT => 0],
            'expectedIndentation' => 3,
        ];

        yield 'entries left of the key' => [
            'yaml' => <<<'YAML'
                {
                  a: 1,
                }
                YAML,
            'options' => [YamlStringParser::OPTION_PARENT_INDENT => 4],
            'expectedIndentation' => 0,
        ];
    }

    public function testParseThrowsOnAParentIndentOptionOfTheWrongType(): void
    {
        $parser = new YamlFlowMappingParser()->setNodeParsers($this->createNodeParserCollection());

        $this->expectException(ParserException::class);
        $this->expectExceptionMessageIs(
            'Option "parentIndent" of the YamlFlowMappingParser has to be an integer, string given.',
        );

        $parser->parse($this->createYaml('{a: 1}', setLength: true), options: [
            YamlStringParser::OPTION_PARENT_INDENT => '2',
        ]);
    }

    public function testParseTellsEveryPairWhereItsLineBegins(): void
    {
        $pairParser = $this->createMock(NodeParserInterface::class);
        $pairParser->method('willReturn')->willReturn(YamlFlowMappingKeyValuePair::class);
        $pairParser->expects($this->once())->method('parse')
            ->with(
                $this->anything(),
                $this->anything(),
                [
                    YamlFlowMappingParser::OPTION_FIRST_LINE_COLUMN => 5,
                    YamlFlowMappingParser::OPTION_RESOLVED_POSSIBLE_ANCHORS => [],
                    YamlFlowMappingParser::OPTION_COMMENT_BEHIND_COMMA => null,
                    YamlFlowMappingParser::OPTION_ENTRY_INDENTATION => 2,
                    YamlStringParser::OPTION_PARENT_INDENT => 0,
                ],
            )
            ->willReturn(new YamlFlowMappingKeyValuePair(
                'a',
                $this->createStub(YamlString::class),
                yaml: $this->createStub(YamlReference::class),
            ))
        ;

        $parser = new YamlFlowMappingParser()->setNodeParsers($this->createNodeParserCollection($pairParser));

        $mapping = $parser->parse($this->createYaml('{a: 1}', setLength: true), options: [
            YamlFlowMappingParser::OPTION_FIRST_LINE_COLUMN => 4,
        ]);

        $this->assertInstanceOf(YamlFlowMapping::class, $mapping);
        new \ReflectionClass($mapping->data[0])->initializeLazyObject($mapping->data[0]);
    }

    /**
     * A flow collection spanning lines is written like JSON, with the comment for a pair behind its comma:
     *
     *   {
     *     http: 80, # HTTP
     *     https: 443,
     *   }
     *
     * The comment on the line of a comma belongs to the pair in front of the comma, not to the pair on the next line.
     * A comma too many makes no pair, so the comment behind it goes to the last pair in front of it. The comment behind
     * the opener has no comma in front of it, so it stays with the first pair.
     */
    public function testParseGivesTheCommentBehindACommaToThePairInFrontOfIt(): void
    {
        $pairCalls = [];
        $pairParser = $this->createMock(NodeParserInterface::class);
        $pairParser->method('willReturn')->willReturn(YamlFlowMappingKeyValuePair::class);
        $pairParser->expects($this->exactly(3))->method('parse')->willReturnCallback(
            function (YamlReference $yaml, ?YamlNode $parent, array $options) use (&$pairCalls): YamlNode {
                $commentBehindComma = $options[YamlFlowMappingParser::OPTION_COMMENT_BEHIND_COMMA];
                $pairCalls[] = [
                    (string) $yaml,
                    $commentBehindComma instanceof TrailingComment ? $commentBehindComma->text : null,
                ];

                return new YamlFlowMappingKeyValuePair(
                    'a',
                    $this->createStub(YamlString::class),
                    yaml: $this->createStub(YamlReference::class),
                );
            },
        );

        $parser = new YamlFlowMappingParser()->setNodeParsers($this->createNodeParserCollection($pairParser));

        $mapping = $parser->parse(
            $this->createYaml(<<<'YAML'
                { # Settings
                  a: 1, # A
                        # more
                  # About b
                  b: 2,, # B
                  c: 3, # C
                }
                YAML, setLength: true),
        );

        $this->assertInstanceOf(YamlFlowMapping::class, $mapping);
        foreach ($mapping->data as $pair) {
            new \ReflectionClass($pair)->initializeLazyObject($pair);
        }
        $this->assertSame(
            [
                [" # Settings\n  a: 1", "A\nmore"],
                ["\n  # About b\n  b: 2", 'B'],
                ["\n  c: 3", 'C'],
            ],
            $pairCalls,
            'Each pair should get the comment behind its comma, and the next pair should start behind that comment.',
        );
        $this->assertNull($mapping->closingComment, 'A comment behind the trailing comma is no closing comment.');
    }

    /**
     * @param list<array{0: string, 1: null|string}> $expectedPairCalls
     */
    #[DataProvider('provideParseLeavesTheCommentBehindACommaWhenThePairInFrontHoldsOneCases')]
    public function testParseLeavesTheCommentBehindACommaWhenThePairInFrontHoldsOne(
        string $yaml,
        array $expectedPairCalls,
        string $expectedClosingComment,
    ): void {
        $pairCalls = [];
        $pairParser = $this->createMock(NodeParserInterface::class);
        $pairParser->method('willReturn')->willReturn(YamlFlowMappingKeyValuePair::class);
        $pairParser->expects($this->exactly(\count($expectedPairCalls)))->method('parse')->willReturnCallback(
            function (YamlReference $yaml, ?YamlNode $parent, array $options) use (&$pairCalls): YamlNode {
                $commentBehindComma = $options[YamlFlowMappingParser::OPTION_COMMENT_BEHIND_COMMA];
                $pairCalls[] = [
                    (string) $yaml,
                    $commentBehindComma instanceof TrailingComment ? $commentBehindComma->text : null,
                ];

                return new YamlFlowMappingKeyValuePair(
                    'a',
                    $this->createStub(YamlString::class),
                    yaml: $this->createStub(YamlReference::class),
                );
            },
        );

        $parser = new YamlFlowMappingParser()->setNodeParsers($this->createNodeParserCollection($pairParser));

        $mapping = $parser->parse($this->createYaml($yaml, setLength: true));

        $this->assertInstanceOf(YamlFlowMapping::class, $mapping);
        foreach ($mapping->data as $pair) {
            new \ReflectionClass($pair)->initializeLazyObject($pair);
        }
        $this->assertSame($expectedPairCalls, $pairCalls, 'Each pair should get at most one comment behind a comma.');
        $this->assertSame(
            $expectedClosingComment,
            $mapping->closingComment?->text,
            'The comment behind the trailing comma should stay with the mapping.',
        );
    }

    /**
     * @return iterable<string, array{
     *     yaml: string,
     *     expectedPairCalls: list<array{0: string, 1: null|string}>,
     *     expectedClosingComment: string,
     * }>
     */
    public static function provideParseLeavesTheCommentBehindACommaWhenThePairInFrontHoldsOneCases(): iterable
    {
        yield 'a pair that ends in a comment of its own' => [
            'yaml' => <<<'YAML'
                {
                  a: 1 # own
                  , # B
                  b: 2 # own
                  , # done
                }
                YAML,
            'expectedPairCalls' => [
                ["\n  a: 1 # own\n  ", null],
                [" # B\n  b: 2 # own\n  ", null],
            ],
            'expectedClosingComment' => 'done',
        ];

        yield 'a pair that already holds the comment behind a comma' => [
            'yaml' => <<<'YAML'
                {
                  a: 1, # A
                  , # B
                  b: 2, # C
                  , # done
                }
                YAML,
            'expectedPairCalls' => [
                ["\n  a: 1", 'A'],
                [" # B\n  b: 2", 'C'],
            ],
            'expectedClosingComment' => 'done',
        ];
    }

    public function testGetTags(): void
    {
        $parser = new YamlFlowMappingParser();

        $this->assertSame(['!!map'], $parser->getTags(), 'The flow mapping parser answers to "!!map" as well.');
    }

    /**
     * @param class-string<YamlFlowMappingKeyValuePair|YamlFlowMappingMergeKey> $expectedClass
     */
    #[DataProvider('provideParsePicksTheMergeKeyParserOnlyForAPlainMergeKeyCases')]
    public function testParsePicksTheMergeKeyParserOnlyForAPlainMergeKey(string $yaml, string $expectedClass): void
    {
        $entryParser = $this->createStub(NodeParserInterface::class);
        $entryParser->method('willReturn')->willReturn($expectedClass);
        $nodeParsers = $this->createMock(NodeParserCollection::class);
        $nodeParsers->expects($this->once())->method('getParser')->with($expectedClass)->willReturn($entryParser);

        $mapping = new YamlFlowMappingParser()->setNodeParsers($nodeParsers)->parse(
            $this->createYaml($yaml, setLength: true),
        );

        $this->assertInstanceOf(YamlFlowMapping::class, $mapping);
        $this->assertInstanceOf($expectedClass, $mapping->data[0]);
    }

    /**
     * @return iterable<string, array{
     *     yaml: string,
     *     expectedClass: class-string<YamlFlowMappingKeyValuePair|YamlFlowMappingMergeKey>,
     * }>
     */
    public static function provideParsePicksTheMergeKeyParserOnlyForAPlainMergeKeyCases(): iterable
    {
        yield 'a merge key' => [
            'yaml' => '{<<: *a}',
            'expectedClass' => YamlFlowMappingMergeKey::class,
        ];

        yield 'a merge key without a value' => [
            'yaml' => '{<<:}',
            'expectedClass' => YamlFlowMappingMergeKey::class,
        ];

        yield 'a space in front of the colon' => [
            'yaml' => '{ << : *a}',
            'expectedClass' => YamlFlowMappingMergeKey::class,
        ];

        yield 'a merge key behind a comment line' => [
            'yaml' => <<<'YAML'
                {
                  # Defaults
                  <<: *a
                }
                YAML,
            'expectedClass' => YamlFlowMappingMergeKey::class,
        ];

        yield 'a third "<"' => [
            'yaml' => '{<<<: a}',
            'expectedClass' => YamlFlowMappingKeyValuePair::class,
        ];

        yield 'a character in front' => [
            'yaml' => '{a<<: b}',
            'expectedClass' => YamlFlowMappingKeyValuePair::class,
        ];

        yield 'a single-quoted key' => [
            'yaml' => "{'<<': *a}",
            'expectedClass' => YamlFlowMappingKeyValuePair::class,
        ];

        yield 'a double-quoted key with a glued colon' => [
            'yaml' => '{"<<":*a}',
            'expectedClass' => YamlFlowMappingKeyValuePair::class,
        ];

        yield 'a tagged key' => [
            'yaml' => '{!!str <<: *a}',
            'expectedClass' => YamlFlowMappingKeyValuePair::class,
        ];
    }

    /**
     * @param null|NodeParserInterface<YamlNode<mixed>> $pairParser
     */
    private function createNodeParserCollection(?NodeParserInterface $pairParser = null): NodeParserCollection
    {
        if ($pairParser === null) {
            $pairParser = $this->createStub(NodeParserInterface::class);
            $pairParser->method('willReturn')->willReturn(YamlFlowMappingKeyValuePair::class);
        }

        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getParser')->willReturn($pairParser);

        return $nodeParsers;
    }
}
