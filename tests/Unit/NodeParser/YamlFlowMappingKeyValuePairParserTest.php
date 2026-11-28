<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\NodeParser;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\Runtime\PropertyHook;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Enum\LineCommentPlacement;
use YamlSurgeon\Enum\StringType;
use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Format\FlowMappingKeyValuePairFormat;
use YamlSurgeon\Format\NumberFormat;
use YamlSurgeon\Format\StringFormat;
use YamlSurgeon\Node\Anchor;
use YamlSurgeon\Node\LineComment;
use YamlSurgeon\Node\Tag;
use YamlSurgeon\Node\TrailingComment;
use YamlSurgeon\Node\YamlAlias;
use YamlSurgeon\Node\YamlBoolean;
use YamlSurgeon\Node\YamlFlowMapping;
use YamlSurgeon\Node\YamlFlowMappingKeyValuePair;
use YamlSurgeon\Node\YamlMapping;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlNull;
use YamlSurgeon\Node\YamlNumber;
use YamlSurgeon\Node\YamlString;
use YamlSurgeon\NodeParser\AbstractFlowMappingKeyValuePairParser;
use YamlSurgeon\NodeParser\DefaultPriority;
use YamlSurgeon\NodeParser\NodeParserCollection;
use YamlSurgeon\NodeParser\NodeParserInterface;
use YamlSurgeon\NodeParser\YamlAliasParser;
use YamlSurgeon\NodeParser\YamlBooleanParser;
use YamlSurgeon\NodeParser\YamlFlowMappingKeyValuePairParser;
use YamlSurgeon\NodeParser\YamlMappingParser;
use YamlSurgeon\NodeParser\YamlNullParser;
use YamlSurgeon\NodeParser\YamlNumberParser;
use YamlSurgeon\NodeParser\YamlStringParser;
use YamlSurgeon\YamlDataHolder;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversClass(AbstractFlowMappingKeyValuePairParser::class)]
#[CoversClass(YamlFlowMappingKeyValuePairParser::class)]
#[UsesClass(Anchor::class)]
#[UsesClass(LineComment::class)]
#[UsesClass(TrailingComment::class)]
#[UsesClass(Tag::class)]
#[UsesClass(FlowMappingKeyValuePairFormat::class)]
#[UsesClass(ParserException::class)]
#[UsesClass(YamlDataHolder::class)]
#[UsesClass(YamlFlowMappingKeyValuePair::class)]
#[UsesClass(YamlNumber::class)]
#[UsesClass(YamlString::class)]
#[UsesClass(NumberFormat::class)]
#[UsesClass(StringFormat::class)]
#[UsesClass(YamlStringParser::class)]
#[UsesClass(YamlReference::class)]
final class YamlFlowMappingKeyValuePairParserTest extends TestCase
{
    use CreateYamlTrait;

    public function testImplementsNodeParserInterface(): void
    {
        $this->assertInstanceOf(NodeParserInterface::class, new YamlFlowMappingKeyValuePairParser());
    }

    public function testGetPriority(): void
    {
        $this->assertSame(
            DefaultPriority::FLOW_MAPPING_KEY_VALUE_PAIR_PARSER,
            new YamlFlowMappingKeyValuePairParser()->getPriority(),
        );
    }

    public function testSupportsIsAlwaysFalse(): void
    {
        // @phpstan-ignore method.impossibleType
        $this->assertFalse(
            new YamlFlowMappingKeyValuePairParser()->supports($this->createYaml('a: 1')),
            'The pair parser is only ever used by the flow mapping parser and detects nothing on its own.',
        );
    }

    public function testWillReturn(): void
    {
        $this->assertSame(
            YamlFlowMappingKeyValuePair::class,
            new YamlFlowMappingKeyValuePairParser()->willReturn(),
        );
    }

    public function testParsesUnclaimedTags(): void
    {
        $this->assertFalse(
            new YamlFlowMappingKeyValuePairParser()->parsesUnclaimedTags(),
            'The parser is reached through getParser() alone, so it should take no unclaimed tag.',
        );
    }

    public function testParseThrowsErrorWithoutAYamlLength(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs(
            'YamlFlowMappingKeyValuePairParser requires the length of yaml reference to be set.',
        );

        new YamlFlowMappingKeyValuePairParser()->parse(
            $this->createYaml('a: 1'),
            $this->createStub(YamlFlowMapping::class),
        );
    }

    public function testParseThrowsErrorOnAWrongParent(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs(
            'YamlFlowMappingKeyValuePairParser can only be parsed with a parent of type YamlFlowMapping.',
        );

        new YamlFlowMappingKeyValuePairParser()->parse(
            $this->createYaml('a: 1', setLength: true),
            $this->createStub(YamlNode::class),
        );
    }

    /**
     * @param array<string, mixed> $options
     */
    #[DataProvider('provideParseThrowsOnAnOptionOfTheWrongTypeCases')]
    public function testParseThrowsOnAnOptionOfTheWrongType(array $options, string $expectedMessage): void
    {
        $parser = new YamlFlowMappingKeyValuePairParser()->setNodeParsers($this->createNodeParserCollection());

        $this->expectException(ParserException::class);
        $this->expectExceptionMessageIs($expectedMessage);

        $parser->parse($this->createYaml('a: 1', setLength: true), $this->createStub(YamlFlowMapping::class), $options);
    }

    /**
     * @return iterable<string, array{options: array<string, mixed>, expectedMessage: string}>
     */
    public static function provideParseThrowsOnAnOptionOfTheWrongTypeCases(): iterable
    {
        yield 'column of the holder' => [
            'options' => [YamlStringParser::OPTION_PARENT_INDENT => '2'],
            'expectedMessage' => 'Option "parentIndent" of the YamlFlowMappingKeyValuePairParser has to be an integer, '
                .'string given.',
        ];

        yield 'indentation of the entries' => [
            'options' => [YamlFlowMappingKeyValuePairParser::OPTION_ENTRY_INDENTATION => '2'],
            'expectedMessage' => 'Option "entryIndentation" has to be an integer, string given.',
        ];
    }

    #[DataProvider('provideParseThrowsErrorWithoutTheNodeParserCollectionCases')]
    public function testParseThrowsErrorWithoutTheNodeParserCollection(string $yaml): void
    {
        $this->expectException(ParserException::class);
        $this->expectExceptionMessageIs(
            'YamlFlowMappingKeyValuePairParser requires the node parser collection to be set.',
        );

        new YamlFlowMappingKeyValuePairParser()->parse(
            $this->createYaml($yaml, setLength: true),
            $this->createStub(YamlFlowMapping::class),
        );
    }

    /**
     * @return iterable<string, array{yaml: string}>
     */
    public static function provideParseThrowsErrorWithoutTheNodeParserCollectionCases(): iterable
    {
        yield 'a plain key' => [
            'yaml' => 'a: 1',
        ];

        yield 'an alias as key, which asks for the alias parser first' => [
            'yaml' => '*k: 1',
        ];
    }

    public function testReadKeyThrowsErrorWithoutTheNodeParserCollection(): void
    {
        $this->expectException(ParserException::class);
        $this->expectExceptionMessageIs(
            'YamlFlowMappingKeyValuePairParser requires the node parser collection to be set.',
        );

        new \ReflectionMethod(AbstractFlowMappingKeyValuePairParser::class, 'readKey')->invoke(
            new YamlFlowMappingKeyValuePairParser(),
            $this->createStub(YamlReference::class),
            $this->createStub(YamlReference::class),
            null,
        );
    }

    #[DataProvider('provideParseCutsThePairApartCases')]
    public function testParseCutsThePairApart(
        string $before,
        string $yaml,
        int|string $expectedKey,
        string $expectedValue,
        FlowMappingKeyValuePairFormat $expectedFormat,
    ): void {
        $parser = new YamlFlowMappingKeyValuePairParser()->setNodeParsers($this->createNodeParserCollection());

        $pair = $parser->parse(
            new YamlReference(new YamlDataHolder($before.$yaml.', z: 0'), \strlen($before), \strlen($yaml)),
            $this->createStub(YamlFlowMapping::class),
        );

        $this->assertInstanceOf(YamlFlowMappingKeyValuePair::class, $pair);
        $this->assertSame($expectedKey, $pair->key, 'Everything in front of the colon is the key.');
        $this->assertSame($expectedValue, (string) $pair->value->yaml, 'Everything behind it is the value.');
        $this->assertSame(
            get_object_vars($expectedFormat),
            get_object_vars($pair->format),
            'The gaps in front of the pair, around the colon and in front of the comma should be counted.',
        );
        $this->assertFalse($pair->wasChanged, 'A freshly parsed pair is not changed.');
    }

    /**
     * @return iterable<string, array{
     *     before: string,
     *     yaml: string,
     *     expectedKey: int|string,
     *     expectedValue: string,
     *     expectedFormat: FlowMappingKeyValuePairFormat,
     * }>
     */
    public static function provideParseCutsThePairApartCases(): iterable
    {
        yield 'the plainest pair there is' => [
            'before' => '{',
            'yaml' => 'a: 1',
            'expectedKey' => 'a',
            'expectedValue' => '1',
            'expectedFormat' => new FlowMappingKeyValuePairFormat(),
        ];

        yield 'a space in front of the pair' => [
            'before' => '{',
            'yaml' => ' a: 1',
            'expectedKey' => 'a',
            'expectedValue' => '1',
            'expectedFormat' => new FlowMappingKeyValuePairFormat()->withSpacesBefore(1),
        ];

        yield 'a space behind a comma, which is the usual spacing there' => [
            'before' => '{z: 0,',
            'yaml' => ' a: 1',
            'expectedKey' => 'a',
            'expectedValue' => '1',
            'expectedFormat' => new FlowMappingKeyValuePairFormat(),
        ];

        yield 'no space behind a comma' => [
            'before' => '{z: 0,',
            'yaml' => 'a: 1',
            'expectedKey' => 'a',
            'expectedValue' => '1',
            'expectedFormat' => new FlowMappingKeyValuePairFormat()->withSpacesBefore(0),
        ];

        yield 'a space in front of the colon' => [
            'before' => '{',
            'yaml' => 'a : 1',
            'expectedKey' => 'a',
            'expectedValue' => '1',
            'expectedFormat' => new FlowMappingKeyValuePairFormat()->withSpacesBeforeColon(1),
        ];

        yield 'the glued colon of JSON' => [
            'before' => '{',
            'yaml' => '"a":1',
            'expectedKey' => 'a',
            'expectedValue' => '1',
            'expectedFormat' => new FlowMappingKeyValuePairFormat()
                ->withKeyType(StringType::DOUBLE_QUOTED)
                ->withSpacesBeforeValue(0),
        ];

        yield 'a key without a value' => [
            'before' => '{',
            'yaml' => 'a:',
            'expectedKey' => 'a',
            'expectedValue' => '',
            'expectedFormat' => new FlowMappingKeyValuePairFormat()->withSpacesBeforeValue(0),
        ];

        yield 'a pair of a mapping spanning lines' => [
            'before' => '{',
            'yaml' => "\n  a: 1",
            'expectedKey' => 'a',
            'expectedValue' => '1',
            'expectedFormat' => new FlowMappingKeyValuePairFormat()->withLineBreaksBefore(1),
        ];

        yield 'a value below its key' => [
            'before' => '{',
            'yaml' => <<<'YAML'

                  b:
                    1
                YAML,
            'expectedKey' => 'b',
            'expectedValue' => '1',
            'expectedFormat' => new FlowMappingKeyValuePairFormat()
                ->withLineBreaksBefore(1)
                ->withLineBreaksBeforeValue(1),
        ];

        yield 'a value below its key and a blank line' => [
            'before' => '{',
            'yaml' => <<<'YAML'

                  c:

                    2
                YAML,
            'expectedKey' => 'c',
            'expectedValue' => '2',
            'expectedFormat' => new FlowMappingKeyValuePairFormat()
                ->withLineBreaksBefore(1)
                ->withLineBreaksBeforeValue(2),
        ];

        yield 'a colon on a line of its own' => [
            'before' => '{',
            'yaml' => <<<'YAML'
                b
                  : 1
                YAML,
            'expectedKey' => 'b',
            'expectedValue' => '1',
            'expectedFormat' => new FlowMappingKeyValuePairFormat()->withLineBreaksBeforeColon(1),
        ];

        yield 'a space behind the value' => [
            'before' => '{',
            'yaml' => 'a: 1 ',
            'expectedKey' => 'a',
            'expectedValue' => '1',
            'expectedFormat' => new FlowMappingKeyValuePairFormat()->withSpacesBeforeComma(1),
        ];

        yield 'a comma on a new line at the column of the holder' => [
            'before' => '{',
            'yaml' => "a: 1\n",
            'expectedKey' => 'a',
            'expectedValue' => '1',
            'expectedFormat' => new FlowMappingKeyValuePairFormat()->withLineBreaksBeforeComma(1),
        ];

        yield 'a nested collection as the value' => [
            'before' => '{',
            'yaml' => 'a: [1, 2]',
            'expectedKey' => 'a',
            'expectedValue' => '[1, 2]',
            'expectedFormat' => new FlowMappingKeyValuePairFormat(),
        ];
    }

    #[DataProvider('provideParseReadsTheKeyTypeCases')]
    public function testParseReadsTheKeyType(string $yaml, StringType $expectedKeyType): void
    {
        $parser = new YamlFlowMappingKeyValuePairParser()->setNodeParsers($this->createNodeParserCollection());

        $pair = $parser->parse($this->createYaml($yaml, setLength: true), $this->createStub(YamlFlowMapping::class));

        $this->assertInstanceOf(YamlFlowMappingKeyValuePair::class, $pair);
        $this->assertSame(
            $expectedKeyType,
            $pair->format->keyType,
            'Only a quoted key may glue its colon on, so the quoting has to be recorded.',
        );
    }

    /**
     * @return iterable<string, array{yaml: string, expectedKeyType: StringType}>
     */
    public static function provideParseReadsTheKeyTypeCases(): iterable
    {
        yield 'a plain key' => [
            'yaml' => 'a: 1',
            'expectedKeyType' => StringType::PLAIN,
        ];

        yield 'a double quoted key' => [
            'yaml' => '"a": 1',
            'expectedKeyType' => StringType::DOUBLE_QUOTED,
        ];

        yield 'a single quoted key' => [
            'yaml' => "'a': 1",
            'expectedKeyType' => StringType::SINGLE_QUOTED,
        ];

        yield 'a key that only starts with a quote' => [
            'yaml' => '"a" b: 1',
            'expectedKeyType' => StringType::PLAIN,
        ];
    }

    public function testParseHandsACommentInFrontOfThePairToTheValue(): void
    {
        $parser = new YamlFlowMappingKeyValuePairParser()->setNodeParsers($this->createNodeParserCollection());

        $pair = $parser->parse(
            $this->createYaml("\n  # about the pair below\n  a: 1", setLength: true),
            $this->createStub(YamlFlowMapping::class),
        );

        $this->assertInstanceOf(YamlFlowMappingKeyValuePair::class, $pair);
        $this->assertSame(
            'about the pair below',
            $pair->value->lineComment?->text,
            'The comment lines in front of a pair should belong to its value.',
        );
        $this->assertNull($pair->lineComment, 'The pair should give the comment lines in front of it to its value.');
    }

    /**
     * @param array<string, mixed> $options
     */
    #[DataProvider('provideParseRecordsTheWhitespaceAroundTheCommentLinesInFrontOfThePairCases')]
    public function testParseRecordsTheWhitespaceAroundTheCommentLinesInFrontOfThePair(
        string $yaml,
        array $options,
        FlowMappingKeyValuePairFormat $expectedFormat,
    ): void {
        $parser = new YamlFlowMappingKeyValuePairParser()->setNodeParsers($this->createNodeParserCollection());

        $pair = $parser->parse(
            $this->createYaml($yaml, setLength: true),
            $this->createStub(YamlFlowMapping::class),
            $options,
        );

        $this->assertInstanceOf(YamlFlowMappingKeyValuePair::class, $pair);
        $this->assertSame(
            get_object_vars($expectedFormat),
            get_object_vars($pair->format),
            'The line breaks in front of the comment lines and the indentation of the pair should be recorded.',
        );
    }

    /**
     * @return iterable<string, array{
     *     yaml: string,
     *     options: array<string, mixed>,
     *     expectedFormat: FlowMappingKeyValuePairFormat,
     * }>
     */
    public static function provideParseRecordsTheWhitespaceAroundTheCommentLinesInFrontOfThePairCases(): iterable
    {
        yield 'comment lines on a line of their own' => [
            'yaml' => "\n  # c\n  a: 1",
            'options' => [],
            'expectedFormat' => new FlowMappingKeyValuePairFormat()->withLineBreaksBefore(1),
        ];

        yield 'blank lines around the comment lines' => [
            'yaml' => "\n \n  # c\n  # d\n\n  a: 1",
            'options' => [],
            'expectedFormat' => new FlowMappingKeyValuePairFormat()->withLineBreaksBefore(2),
        ];

        yield 'comment lines behind the opener' => [
            'yaml' => " # c\n  a: 1",
            'options' => [],
            'expectedFormat' => new FlowMappingKeyValuePairFormat(),
        ];

        yield 'comment lines in a CRLF file' => [
            'yaml' => "\r\n  # c\r\n\r\n  a: 1",
            'options' => [],
            'expectedFormat' => new FlowMappingKeyValuePairFormat()->withLineBreaksBefore(1),
        ];

        yield 'blank lines without comment lines' => [
            'yaml' => "\n\n  a: 1",
            'options' => [],
            'expectedFormat' => new FlowMappingKeyValuePairFormat()->withLineBreaksBefore(2),
        ];

        yield 'comment lines below a holder that is indented' => [
            'yaml' => "\n    # c\n    a: 1",
            'options' => [YamlStringParser::OPTION_PARENT_INDENT => 2],
            'expectedFormat' => new FlowMappingKeyValuePairFormat()->withLineBreaksBefore(1),
        ];
    }

    /**
     * A flow collection spanning lines is written like JSON, with the comment for a pair behind its comma:
     *
     *   {
     *     http: 80, # HTTP
     *     https: 443,
     *   }
     *
     * The mapping parser cuts the comment behind the comma and gives it to the pair in front of the comma. The pair
     * gives it on to its value, the way it does with the comment lines in front of it.
     */
    public function testParseHandsTheCommentBehindTheCommaToTheValue(): void
    {
        $comment = new TrailingComment('HTTP');
        $parser = new YamlFlowMappingKeyValuePairParser()->setNodeParsers($this->createNodeParserCollection());

        $pair = $parser->parse(
            $this->createYaml("\n  http: 80", setLength: true),
            $this->createStub(YamlFlowMapping::class),
            [YamlFlowMappingKeyValuePairParser::OPTION_COMMENT_BEHIND_COMMA => $comment],
        );

        $this->assertInstanceOf(YamlFlowMappingKeyValuePair::class, $pair);
        $this->assertSame(
            $comment,
            $pair->value->trailingComment,
            'The comment behind the comma should describe the value in front of the comma.',
        );
        $this->assertNull($pair->trailingComment, 'The pair should give the comment behind the comma to its value.');
    }

    /**
     * The YAML string is the pair in this flow mapping.
     *
     *   { http: # HTTP
     *           # web
     *       80 }
     */
    public function testParseKeepsTheCommentBehindTheColonOnThePair(): void
    {
        $commentBehindComma = new TrailingComment('Port');
        $parser = new YamlFlowMappingKeyValuePairParser()->setNodeParsers($this->createNodeParserCollection());

        $pair = $parser->parse(
            $this->createYaml(" http: # HTTP\n        # web\n    80", setLength: true),
            $this->createStub(YamlFlowMapping::class),
            [
                YamlFlowMappingKeyValuePairParser::OPTION_FIRST_LINE_COLUMN => 1,
                YamlFlowMappingKeyValuePairParser::OPTION_COMMENT_BEHIND_COMMA => $commentBehindComma,
            ],
        );

        $this->assertInstanceOf(YamlFlowMappingKeyValuePair::class, $pair);
        $this->assertSame(
            "HTTP\nweb",
            $pair->trailingComment?->text,
            'The pair should keep the comment behind the colon, with the line below whose \'#\' sign is aligned.',
        );
        $this->assertSame(
            1,
            $pair->trailingComment->spacesBefore,
            'The spaces between the colon and the \'#\' sign should be counted.',
        );
        $this->assertSame(
            $commentBehindComma,
            $pair->value->trailingComment,
            'The value should get the comment behind the comma.',
        );
        $this->assertSame(
            get_object_vars(new FlowMappingKeyValuePairFormat()->withSpacesBefore(1)->withLineBreaksBeforeValue(1)),
            get_object_vars($pair->format),
            'The line break that ends the comment should count toward the gap in front of the value.',
        );
        $this->assertSame('80', (string) $pair->value->yaml, 'The value should start behind the comment.');
    }

    #[DataProvider('provideParseHandsACommentToAnEmptyValueCases')]
    public function testParseHandsACommentToAnEmptyValue(
        string $yaml,
        ?TrailingComment $commentBehindComma,
        string $expectedComment,
    ): void {
        $parser = new YamlFlowMappingKeyValuePairParser()->setNodeParsers($this->createNodeParserCollection());

        $pair = $parser->parse(
            $this->createYaml($yaml, setLength: true),
            $this->createStub(YamlFlowMapping::class),
            [YamlFlowMappingKeyValuePairParser::OPTION_COMMENT_BEHIND_COMMA => $commentBehindComma],
        );

        $this->assertInstanceOf(YamlFlowMappingKeyValuePair::class, $pair);
        $this->assertSame(
            $expectedComment,
            $pair->value->trailingComment?->text,
            'An empty value should take the comment.',
        );
        $this->assertNull($pair->trailingComment, 'The pair should give the comment to its empty value.');
    }

    /**
     * @return iterable<string, array{yaml: string, commentBehindComma: null|TrailingComment, expectedComment: string}>
     */
    public static function provideParseHandsACommentToAnEmptyValueCases(): iterable
    {
        yield 'the comment behind the colon' => [
            'yaml' => "\n  http: # HTTP\n",
            'commentBehindComma' => null,
            'expectedComment' => 'HTTP',
        ];

        yield 'the comment behind the comma' => [
            'yaml' => "\n  http:",
            'commentBehindComma' => new TrailingComment('HTTP'),
            'expectedComment' => 'HTTP',
        ];
    }

    public function testParseKeepsTheCommentBehindTheColonWhenTheEmptyValueHoldsTheOneBehindTheComma(): void
    {
        $commentBehindComma = new TrailingComment('Port');
        $parser = new YamlFlowMappingKeyValuePairParser()->setNodeParsers($this->createNodeParserCollection());

        $pair = $parser->parse(
            $this->createYaml("\n  http: # HTTP\n", setLength: true),
            $this->createStub(YamlFlowMapping::class),
            [YamlFlowMappingKeyValuePairParser::OPTION_COMMENT_BEHIND_COMMA => $commentBehindComma],
        );

        $this->assertInstanceOf(YamlFlowMappingKeyValuePair::class, $pair);
        $this->assertSame(
            $commentBehindComma,
            $pair->value->trailingComment,
            'The empty value should get the comment behind the comma.',
        );
        $this->assertSame(
            'HTTP',
            $pair->trailingComment?->text,
            'The pair should keep the comment behind the colon.',
        );
    }

    #[DataProvider('provideParseRecordsWhatStandsBetweenTheColonAndTheValueCases')]
    public function testParseRecordsWhatStandsBetweenTheColonAndTheValue(
        string $yaml,
        FlowMappingKeyValuePairFormat $expectedFormat,
    ): void {
        $parser = new YamlFlowMappingKeyValuePairParser()->setNodeParsers($this->createNodeParserCollection());

        $pair = $parser->parse($this->createYaml($yaml, setLength: true), $this->createStub(YamlFlowMapping::class));

        $this->assertInstanceOf(YamlFlowMappingKeyValuePair::class, $pair);
        $this->assertSame(
            get_object_vars($expectedFormat),
            get_object_vars($pair->format),
            'The comment lines and the whitespace between the colon and the value should be recorded.',
        );
    }

    /**
     * @return iterable<string, array{yaml: string, expectedFormat: FlowMappingKeyValuePairFormat}>
     */
    public static function provideParseRecordsWhatStandsBetweenTheColonAndTheValueCases(): iterable
    {
        yield 'comment lines below the colon' => [
            'yaml' => <<<'YAML'

                  a:

                    # c
                    1
                YAML,
            'expectedFormat' => new FlowMappingKeyValuePairFormat()
                ->withLineBreaksBefore(1)
                ->withLineBreaksBeforeValue(1)
                ->withValueCommentPlacement(LineCommentPlacement::IN_FRONT_OF_PROPERTIES),
        ];

        yield 'comment lines below a comment behind the colon' => [
            'yaml' => <<<'YAML'

                  a: # t
                    # c
                    1
                YAML,
            'expectedFormat' => new FlowMappingKeyValuePairFormat()
                ->withLineBreaksBefore(1)
                ->withLineBreaksBeforeValue(1)
                ->withValueCommentPlacement(LineCommentPlacement::IN_FRONT_OF_PROPERTIES),
        ];

        yield 'spaces behind the colon in front of comment lines' => [
            'yaml' => "\n  a:   \n    # c\n    1",
            'expectedFormat' => new FlowMappingKeyValuePairFormat()
                ->withLineBreaksBefore(1)
                ->withLineBreaksBeforeValue(1)
                ->withValueCommentPlacement(LineCommentPlacement::IN_FRONT_OF_PROPERTIES),
        ];

        yield 'comment lines and blank lines in front of an anchor in another column' => [
            'yaml' => <<<'YAML'

                  a:

                   # c

                    &x 1
                YAML,
            'expectedFormat' => new FlowMappingKeyValuePairFormat()
                ->withLineBreaksBefore(1)
                ->withLineBreaksBeforeProperties(1)
                ->withValueCommentPlacement(LineCommentPlacement::IN_FRONT_OF_PROPERTIES),
        ];

        yield 'comment lines in front of the anchor' => [
            'yaml' => <<<'YAML'

                  a:
                    # c
                    &x 1
                YAML,
            'expectedFormat' => new FlowMappingKeyValuePairFormat()
                ->withLineBreaksBefore(1)
                ->withLineBreaksBeforeProperties(1)
                ->withValueCommentPlacement(LineCommentPlacement::IN_FRONT_OF_PROPERTIES),
        ];

        yield 'comment lines in front of the tag of a value below it' => [
            'yaml' => <<<'YAML'

                  a:
                    # c
                    !!str
                      1
                YAML,
            'expectedFormat' => new FlowMappingKeyValuePairFormat()
                ->withLineBreaksBefore(1)
                ->withLineBreaksBeforeProperties(1)
                ->withLineBreaksBeforeValue(1)
                ->withSpacesBeforeValue(4)
                ->withValueCommentPlacement(LineCommentPlacement::IN_FRONT_OF_PROPERTIES),
        ];

        yield 'comment lines behind the tag' => [
            'yaml' => <<<'YAML'

                  a: !!str
                    # c
                    1
                YAML,
            'expectedFormat' => new FlowMappingKeyValuePairFormat()
                ->withLineBreaksBefore(1)
                ->withLineBreaksBeforeValue(1)
                ->withValueCommentPlacement(LineCommentPlacement::BEHIND_PROPERTIES),
        ];

        yield 'value below its tag and a blank line' => [
            'yaml' => <<<'YAML'

                  a: !!str

                    1
                YAML,
            'expectedFormat' => new FlowMappingKeyValuePairFormat()
                ->withLineBreaksBefore(1)
                ->withLineBreaksBeforeValue(2),
        ];

        yield 'value on the line of its anchor below its tag' => [
            'yaml' => <<<'YAML'

                  a: !!str
                    &x 1
                YAML,
            'expectedFormat' => new FlowMappingKeyValuePairFormat()
                ->withLineBreaksBefore(1)
                ->withLineBreaksBetweenProperties(1),
        ];

        yield 'value below its anchor and its tag' => [
            'yaml' => <<<'YAML'
                a: &x !!str
                  1
                YAML,
            'expectedFormat' => new FlowMappingKeyValuePairFormat()->withLineBreaksBeforeValue(1),
        ];

        yield 'comment behind the anchor' => [
            'yaml' => <<<'YAML'
                a: &x # c
                  1
                YAML,
            'expectedFormat' => new FlowMappingKeyValuePairFormat()
                ->withValueCommentPlacement(LineCommentPlacement::BEHIND_PROPERTIES),
        ];

        yield 'key behind its tag' => [
            'yaml' => '!t a: 1',
            'expectedFormat' => new FlowMappingKeyValuePairFormat(),
        ];

        yield 'key below its tag at the usual indentation' => [
            'yaml' => <<<'YAML'
                !t
                  a: 1
                YAML,
            'expectedFormat' => new FlowMappingKeyValuePairFormat()->withLineBreaksBeforeKey(1),
        ];

        yield 'key behind its anchor' => [
            'yaml' => '&x a: 1',
            'expectedFormat' => new FlowMappingKeyValuePairFormat(),
        ];

        yield 'key two spaces behind its anchor' => [
            'yaml' => '&x  a: 1',
            'expectedFormat' => new FlowMappingKeyValuePairFormat()->withSpacesBeforeKey(2),
        ];

        yield 'tag behind the anchor of the key' => [
            'yaml' => '&x !t a: 1',
            'expectedFormat' => new FlowMappingKeyValuePairFormat(),
        ];

        yield 'tag two spaces behind the anchor of the key' => [
            'yaml' => '&x  !t a: 1',
            'expectedFormat' => new FlowMappingKeyValuePairFormat()->withSpacesBetweenKeyProperties(2),
        ];

        yield 'tag of the key below its anchor at the usual indentation' => [
            'yaml' => <<<'YAML'
                &x
                  !t a: 1
                YAML,
            'expectedFormat' => new FlowMappingKeyValuePairFormat()->withLineBreaksBetweenKeyProperties(1),
        ];
    }

    #[DataProvider('provideParseCutsTheAnchorAndTheTagOffTheKeyCases')]
    public function testParseCutsTheAnchorAndTheTagOffTheKey(
        string $yaml,
        ?string $expectedTag,
        bool $expectedTagInFrontOfAnchor,
    ): void {
        $parser = new YamlFlowMappingKeyValuePairParser()->setNodeParsers($this->createNodeParserCollection());

        $pair = $parser->parse($this->createYaml($yaml, setLength: true), $this->createStub(YamlFlowMapping::class));

        $this->assertInstanceOf(YamlFlowMappingKeyValuePair::class, $pair);
        $this->assertSame('a', $pair->key, 'The key should not hold its anchor or its tag.');
        $this->assertSame('x', $pair->keyAnchor?->name, 'The pair should hold the anchor that was cut off its key.');
        $this->assertSame($expectedTag, $pair->keyTag?->name, 'The pair should hold the tag that was cut off its key.');
        $this->assertSame(
            $expectedTagInFrontOfAnchor,
            $pair->keyTag->isInFrontOfAnchor ?? false,
            'The tag should know whether it was written in front of the anchor.',
        );
        $this->assertFalse($pair->wasChanged, 'A freshly parsed pair is not changed.');
    }

    /**
     * @return iterable<string, array{yaml: string, expectedTag: ?string, expectedTagInFrontOfAnchor: bool}>
     */
    public static function provideParseCutsTheAnchorAndTheTagOffTheKeyCases(): iterable
    {
        yield 'anchor' => [
            'yaml' => '&x a: 1',
            'expectedTag' => null,
            'expectedTagInFrontOfAnchor' => false,
        ];

        yield 'anchor in front of the tag' => [
            'yaml' => '&x !t a: 1',
            'expectedTag' => '!t',
            'expectedTagInFrontOfAnchor' => false,
        ];

        yield 'tag in front of the anchor' => [
            'yaml' => '!t &x a: 1',
            'expectedTag' => '!t',
            'expectedTagInFrontOfAnchor' => true,
        ];
    }

    #[DataProvider('provideParseReadsAKeyThatStartsWithTheAliasIndicatorAsAnAliasCases')]
    public function testParseReadsAKeyThatStartsWithTheAliasIndicatorAsAnAlias(
        string $yaml,
        ?int $expectedSpacesBeforeColon,
    ): void {
        $aliasParser = $this->createMock(YamlAliasParser::class);
        $aliasParser->method('willReturn')->willReturn(YamlAlias::class);
        $aliasParser->expects($this->never())->method('parse');
        $parser = new YamlFlowMappingKeyValuePairParser()->setNodeParsers(
            $this->createNodeParserCollection(aliasParser: $aliasParser),
        );

        $pair = $parser->parse($this->createYaml($yaml, setLength: true), $this->createStub(YamlFlowMapping::class));

        $this->assertInstanceOf(YamlFlowMappingKeyValuePair::class, $pair);
        $this->assertNotNull($pair->keyAlias, 'A key that starts with the alias indicator should be an alias.');
        $this->assertSame('*k', (string) $pair->keyAlias->yaml, 'The alias should get the key without its whitespace.');
        $this->assertSame($pair, $pair->keyAlias->parent, 'The pair should be the parent of its alias.');
        $this->assertSame(
            $expectedSpacesBeforeColon,
            $pair->format->spacesBeforeColon,
            'The spaces between the alias and the colon should be recorded.',
        );
    }

    /**
     * @return iterable<string, array{yaml: string, expectedSpacesBeforeColon: ?int}>
     */
    public static function provideParseReadsAKeyThatStartsWithTheAliasIndicatorAsAnAliasCases(): iterable
    {
        yield 'colon glued to the alias' => [
            'yaml' => '*k: 1',
            'expectedSpacesBeforeColon' => null,
        ];

        yield 'space in front of the colon' => [
            'yaml' => '*k : 1',
            'expectedSpacesBeforeColon' => 1,
        ];

        yield 'alias below a comment line' => [
            'yaml' => "# c\n*k : 1",
            'expectedSpacesBeforeColon' => 1,
        ];
    }

    public function testParseReadsAKeyBehindATagThatStartsWithTheAliasIndicatorAsAString(): void
    {
        $parser = new YamlFlowMappingKeyValuePairParser()->setNodeParsers($this->createNodeParserCollection());

        $pair = $parser->parse(
            $this->createYaml('!!str *k: 1', setLength: true),
            $this->createStub(YamlFlowMapping::class),
        );

        $this->assertInstanceOf(YamlFlowMappingKeyValuePair::class, $pair);
        $this->assertNull($pair->keyAlias, 'An alias can not carry a tag, so the tag makes the key a string.');
        $this->assertSame('*k', $pair->key, 'The key should be the text behind the tag.');
    }

    #[DataProvider('provideParseThrowsOnAnAliasKeyThatCarriesAnAnchorCases')]
    public function testParseThrowsOnAnAliasKeyThatCarriesAnAnchor(string $yaml, string $expectedMessage): void
    {
        $parser = new YamlFlowMappingKeyValuePairParser()->setNodeParsers($this->createNodeParserCollection());

        $this->expectException(ParserException::class);
        $this->expectExceptionMessageIs($expectedMessage);

        $parser->parse($this->createYaml($yaml, setLength: true), $this->createStub(YamlFlowMapping::class));
    }

    /**
     * @return iterable<string, array{yaml: string, expectedMessage: string}>
     */
    public static function provideParseThrowsOnAnAliasKeyThatCarriesAnAnchorCases(): iterable
    {
        yield 'alias behind its anchor' => [
            'yaml' => '&a *k : v',
            'expectedMessage' => <<<'MESSAGE'
                Can not parse flow mapping entry "&a *k : v". An alias can not carry an anchor.
                """
                &a *k : v"""
                MESSAGE,
        ];

        yield 'alias below its anchor' => [
            'yaml' => <<<'YAML'
                &a
                  *k : v
                YAML,
            'expectedMessage' => <<<'MESSAGE'
                Can not parse flow mapping entry "&a
                  *k : v". An alias can not carry an anchor.
                """
                &a
                  *k : v"""
                MESSAGE,
        ];
    }

    public function testParseKeepsTheCommentInFrontOfThePairWhenCommentLinesStandInFrontOfTheAnchor(): void
    {
        $parser = new YamlFlowMappingKeyValuePairParser()->setNodeParsers($this->createNodeParserCollection());

        $pair = $parser->parse(
            $this->createYaml(
                <<<'YAML'

                      # in front of the pair
                      a:
                        # in front of the anchor
                        &x 1
                    YAML,
                setLength: true,
            ),
            $this->createStub(YamlFlowMapping::class),
        );

        $this->assertInstanceOf(YamlFlowMappingKeyValuePair::class, $pair);
        $this->assertSame(
            'in front of the pair',
            $pair->lineComment?->text,
            'The pair should keep the comment lines in front of it.',
        );
        $this->assertSame(
            'in front of the anchor',
            $pair->value->lineComment?->text,
            'The value should hold the comment lines in front of its anchor.',
        );
    }

    #[DataProvider('provideParseKeepsACommentInFrontOfThePairWhenTheValueOpensWithItsOwnCases')]
    public function testParseKeepsACommentInFrontOfThePairWhenTheValueOpensWithItsOwn(string $yaml): void
    {
        $parser = new YamlFlowMappingKeyValuePairParser()->setNodeParsers($this->createNodeParserCollection());

        $pair = $parser->parse($this->createYaml($yaml, setLength: true), $this->createStub(YamlFlowMapping::class));

        $this->assertInstanceOf(YamlFlowMappingKeyValuePair::class, $pair);
        $this->assertSame(
            'in front of the pair',
            $pair->lineComment?->text,
            'A value with its own comment lines behind its anchor or tag should leave the pair the comment in front.',
        );
    }

    /**
     * @return iterable<string, array{yaml: string}>
     */
    public static function provideParseKeepsACommentInFrontOfThePairWhenTheValueOpensWithItsOwnCases(): iterable
    {
        yield 'behind a tag' => [
            'yaml' => <<<'YAML'

                  # in front of the pair
                  a: !!str
                  # behind the tag
                  1
                YAML,
        ];

        yield 'behind an anchor' => [
            'yaml' => <<<'YAML'

                  # in front of the pair
                  a: &x
                  # behind the anchor
                  1
                YAML,
        ];
    }

    #[DataProvider('provideParseThrowsOnAnUnreadablePairCases')]
    public function testParseThrowsOnAnUnreadablePair(string $yaml, string $expectedMessage): void
    {
        $parser = new YamlFlowMappingKeyValuePairParser()->setNodeParsers($this->createNodeParserCollection());

        $this->expectException(ParserException::class);
        $this->expectExceptionMessageIs($expectedMessage);

        $parser->parse($this->createYaml($yaml, setLength: true), $this->createStub(YamlFlowMapping::class));
    }

    /**
     * @return iterable<string, array{yaml: string, expectedMessage: string}>
     */
    public static function provideParseThrowsOnAnUnreadablePairCases(): iterable
    {
        $noColon = 'A colon only separates a key from its value when whitespace, a comma or a bracket follows '
            .'it, or when the key is quoted.';

        yield 'no colon at all' => [
            'yaml' => 'a',
            'expectedMessage' => <<<MESSAGE
                Can not parse flow mapping entry "a". {$noColon}
                """
                a"""
                MESSAGE,
        ];

        yield 'a colon glued to a plain key' => [
            'yaml' => 'a:1',
            'expectedMessage' => <<<MESSAGE
                Can not parse flow mapping entry "a:1". {$noColon}
                """
                a:1"""
                MESSAGE,
        ];

        yield 'a null key' => [
            'yaml' => 'null: 1',
            'expectedMessage' => <<<'MESSAGE'
                Can not parse mapping key "null". A key has to be a string or an integer. Quote the key instead.
                """
                null: 1"""
                MESSAGE,
        ];

        yield 'a boolean key' => [
            'yaml' => 'true: 1',
            'expectedMessage' => <<<'MESSAGE'
                Can not parse mapping key "true". A key has to be a string or an integer. Quote the key instead.
                """
                true: 1"""
                MESSAGE,
        ];

        yield 'a flow sequence as the key' => [
            'yaml' => '[a]: 1',
            'expectedMessage' => <<<'MESSAGE'
                Can not parse mapping key "[a]". A key has to be a string or an integer. Quote the key instead.
                """
                [a]: 1"""
                MESSAGE,
        ];

        yield 'a flow mapping as the key' => [
            'yaml' => '{a: b}: 1',
            'expectedMessage' => <<<'MESSAGE'
                Can not parse mapping key "{a: b}". A key has to be a string or an integer. Quote the key instead.
                """
                {a: b}: 1"""
                MESSAGE,
        ];

        yield 'a tagged flow sequence as the key' => [
            'yaml' => '!!str [a]: 1',
            'expectedMessage' => <<<'MESSAGE'
                Can not parse mapping key "[a]". A key has to be a string or an integer. Quote the key instead.
                """
                !!str [a]: 1"""
                MESSAGE,
        ];

        yield 'an empty key' => [
            'yaml' => ': v',
            'expectedMessage' => <<<'MESSAGE'
                Can not parse flow mapping entry ": v". A mapping key can not be empty.
                """
                : v"""
                MESSAGE,
        ];

        yield 'a colon behind a double quoted value' => [
            'yaml' => 'a: "b": c',
            'expectedMessage' => <<<'MESSAGE'
                Can not parse flow mapping value "\"b\": c". Only a plain value may carry a colon.
                """
                "b": c"""
                MESSAGE,
        ];

        yield 'a colon behind a single quoted value' => [
            'yaml' => "a: 'b': c",
            'expectedMessage' => <<<'MESSAGE'
                Can not parse flow mapping value "\'b\': c". Only a plain value may carry a colon.
                """
                'b': c"""
                MESSAGE,
        ];

        yield 'a colon behind a nested sequence' => [
            'yaml' => 'a: [1]: c',
            'expectedMessage' => <<<'MESSAGE'
                Can not parse flow mapping value "[1]: c". Only a plain value may carry a colon.
                """
                [1]: c"""
                MESSAGE,
        ];

        yield 'a colon behind a nested mapping' => [
            'yaml' => 'a: {b: c}: d',
            'expectedMessage' => <<<'MESSAGE'
                Can not parse flow mapping value "{b: c}: d". Only a plain value may carry a colon.
                """
                {b: c}: d"""
                MESSAGE,
        ];

        yield 'a block scalar as the value' => [
            'yaml' => 'a: |',
            'expectedMessage' => <<<'MESSAGE'
                Can not parse flow collection. A block scalar can not be written in flow style.
                """
                |"""
                MESSAGE,
        ];

        yield 'a block scalar behind an anchor' => [
            'yaml' => 'a: &x |',
            'expectedMessage' => <<<'MESSAGE'
                Can not parse flow collection. A block scalar can not be written in flow style.
                """
                |"""
                MESSAGE,
        ];
    }

    public function testParseMakesThePairTheParentOfItsValue(): void
    {
        $parser = new YamlFlowMappingKeyValuePairParser()->setNodeParsers($this->createNodeParserCollection());

        $pair = $parser->parse($this->createYaml('a: 1', setLength: true), $this->createStub(YamlFlowMapping::class));

        $this->assertInstanceOf(YamlFlowMappingKeyValuePair::class, $pair);
        $this->assertSame($pair, $pair->value->parent, 'The pair should be the parent of its value.');
    }

    public function testParseReadsAKeyThatCanNotBeABlockScalar(): void
    {
        $stringParser = $this->createMock(YamlStringParser::class);
        $stringParser->method('supports')->willReturn(true);
        $stringParser->method('willReturn')->willReturn(YamlString::class);
        $stringParser->expects($this->once())->method('parse')
            ->with(
                $this->anything(),
                $this->anything(),
                [YamlStringParser::OPTION_NO_BLOCK_SCALAR => true],
            )
            ->willReturn(new YamlString('|'))
        ;

        $parser = new YamlFlowMappingKeyValuePairParser()->setNodeParsers(
            $this->createNodeParserCollection(stringParser: $stringParser),
        );

        $pair = $parser->parse($this->createYaml('|: 1', setLength: true), $this->createStub(YamlFlowMapping::class));

        $this->assertInstanceOf(YamlFlowMappingKeyValuePair::class, $pair);
        $this->assertSame('|', $pair->key, 'A block scalar can never be a key, so the indicator stays in the key.');
    }

    public function testParseThrowsOnAKeyNoParserClaims(): void
    {
        $stringParser = $this->createStub(YamlStringParser::class);
        $stringParser->method('supports')->willReturn(false);
        $stringParser->method('willReturn')->willReturn(YamlString::class);

        $parser = new YamlFlowMappingKeyValuePairParser()->setNodeParsers(
            $this->createNodeParserCollection(stringParser: $stringParser),
        );

        $this->expectException(ParserException::class);
        $this->expectExceptionMessageIs('Can not parse mapping key "a".');

        $parser->parse($this->createYaml('a: 1', setLength: true), $this->createStub(YamlFlowMapping::class));
    }

    public function testParseThrowsOnAKeyThatIsNeitherStringNorInteger(): void
    {
        $numberParser = $this->createStub(YamlNumberParser::class);
        $numberParser->method('supports')->willReturn(true);
        $numberParser->method('parse')->willReturn(
            new YamlNumber(1.5),
        );

        $parser = new YamlFlowMappingKeyValuePairParser()->setNodeParsers(
            $this->createNodeParserCollection(numberParser: $numberParser),
        );

        $this->expectException(ParserException::class);
        $this->expectExceptionMessageIs(<<<'MESSAGE'
            Can not parse mapping key "1.5". A key has to be a string or an integer. Quote the key instead.
            """
            1.5: 1"""
            MESSAGE);

        $parser->parse($this->createYaml('1.5: 1', setLength: true), $this->createStub(YamlFlowMapping::class));
    }

    public function testParseReadsANumberAsAKey(): void
    {
        $parser = new YamlFlowMappingKeyValuePairParser()->setNodeParsers($this->createNodeParserCollection());

        $pair = $parser->parse($this->createYaml('23: 1', setLength: true), $this->createStub(YamlFlowMapping::class));

        $this->assertInstanceOf(YamlFlowMappingKeyValuePair::class, $pair);
        $this->assertSame(23, $pair->key, 'A numeric key is an integer, the way a PHP array key is.');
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
                    YamlFlowMappingKeyValuePairParser::OPTION_FIRST_LINE_COLUMN => 3,
                    YamlFlowMappingKeyValuePairParser::OPTION_RESOLVED_POSSIBLE_ANCHORS => ['base'],
                    YamlFlowMappingKeyValuePairParser::OPTION_CAN_CONTAIN_ANCHOR => true,
                    YamlFlowMappingKeyValuePairParser::OPTION_CAN_CONTAIN_TAG => true,
                    YamlStringParser::OPTION_PARENT_INDENT => 0,
                ],
            )
            ->willReturn(new YamlString('1'))
        ;

        $parser = new YamlFlowMappingKeyValuePairParser()->setNodeParsers(
            $this->createNodeParserCollection(detectedParser: $valueParser),
        );
        $pair = $parser->parse(
            $this->createYaml('a: 1', setLength: true),
            $this->createStub(YamlFlowMapping::class),
            [YamlFlowMappingKeyValuePairParser::OPTION_RESOLVED_POSSIBLE_ANCHORS => ['base']],
        );

        $this->assertInstanceOf(YamlFlowMappingKeyValuePair::class, $pair);
        new \ReflectionClass($pair->value)->initializeLazyObject($pair->value);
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
                    YamlFlowMappingKeyValuePairParser::OPTION_FIRST_LINE_COLUMN => 3,
                    YamlFlowMappingKeyValuePairParser::OPTION_RESOLVED_POSSIBLE_ANCHORS => [],
                    YamlFlowMappingKeyValuePairParser::OPTION_CAN_CONTAIN_ANCHOR => true,
                    YamlFlowMappingKeyValuePairParser::OPTION_CAN_CONTAIN_TAG => true,
                    YamlStringParser::OPTION_PARENT_INDENT => 4,
                ],
            )
            ->willReturn(new YamlString('1'))
        ;

        $parser = new YamlFlowMappingKeyValuePairParser()->setNodeParsers(
            $this->createNodeParserCollection(detectedParser: $valueParser),
        );
        $pair = $parser->parse(
            $this->createYaml('a: 1', setLength: true),
            $this->createStub(YamlFlowMapping::class),
            [YamlStringParser::OPTION_PARENT_INDENT => 4],
        );

        $this->assertInstanceOf(YamlFlowMappingKeyValuePair::class, $pair);
        new \ReflectionClass($pair->value)->initializeLazyObject($pair->value);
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
                    YamlFlowMappingKeyValuePairParser::OPTION_FIRST_LINE_COLUMN => $expectedColumn,
                    YamlFlowMappingKeyValuePairParser::OPTION_RESOLVED_POSSIBLE_ANCHORS => [],
                    YamlFlowMappingKeyValuePairParser::OPTION_CAN_CONTAIN_ANCHOR => true,
                    YamlFlowMappingKeyValuePairParser::OPTION_CAN_CONTAIN_TAG => true,
                    YamlStringParser::OPTION_PARENT_INDENT => 0,
                ],
            )
            ->willReturn(new YamlString('1'))
        ;

        $parser = new YamlFlowMappingKeyValuePairParser()->setNodeParsers(
            $this->createNodeParserCollection(detectedParser: $valueParser),
        );
        $pair = $parser->parse(
            $this->createYaml($yaml, setLength: true),
            $this->createStub(YamlFlowMapping::class),
            [YamlFlowMappingKeyValuePairParser::OPTION_FIRST_LINE_COLUMN => $firstLineColumn],
        );

        $this->assertInstanceOf(YamlFlowMappingKeyValuePair::class, $pair);
        new \ReflectionClass($pair->value)->initializeLazyObject($pair->value);
    }

    /**
     * @return iterable<string, array{yaml: string, firstLineColumn: int, expectedColumn: int}>
     */
    public static function provideParseTellsTheValueWhereItsLineBeginsCases(): iterable
    {
        yield 'a pair that starts where its mapping was told it begins' => [
            'yaml' => 'a: 1',
            'firstLineColumn' => 4,
            'expectedColumn' => 7,
        ];

        yield 'a pair behind a comment run starts a line of its own' => [
            'yaml' => "# c\n  a: 1",
            'firstLineColumn' => 4,
            'expectedColumn' => 5,
        ];
    }

    #[DataProvider('provideParseRoutesTheValueCases')]
    public function testParseRoutesTheValue(string $yaml, bool $expectedStringParser): void
    {
        $picked = [];
        $parser = new YamlFlowMappingKeyValuePairParser()->setNodeParsers(
            $this->createNodeParserCollection($picked),
        );

        $parser->parse($this->createYaml($yaml, setLength: true), $this->createStub(YamlFlowMapping::class));

        $this->assertSame(
            $expectedStringParser,
            \in_array('value', $picked, true),
            'Only the indicators that start nothing in flow style are routed to the string parser.',
        );
    }

    /**
     * @return iterable<string, array{yaml: string, expectedStringParser: bool}>
     */
    public static function provideParseRoutesTheValueCases(): iterable
    {
        yield 'a sequence indicator starts nothing in flow style' => [
            'yaml' => 'a: - x',
            'expectedStringParser' => true,
        ];

        yield 'neither does an explicit key indicator' => [
            'yaml' => 'a: ? x',
            'expectedStringParser' => true,
        ];

        // Detection would read the colon as a mapping, but in flow style a plain scalar runs to the closer
        yield 'a plain value carrying a colon' => [
            'yaml' => 'a: b: c',
            'expectedStringParser' => true,
        ];

        yield 'a sequence indicator behind an anchor starts nothing either' => [
            'yaml' => 'a: &x - y',
            'expectedStringParser' => true,
        ];

        yield 'a colon at the end of an anchor name belongs to the name' => [
            'yaml' => 'a: &x: c',
            'expectedStringParser' => false,
        ];

        yield 'an ordinary scalar is left to detection' => [
            'yaml' => 'a: 1',
            'expectedStringParser' => false,
        ];

        yield 'so is a missing value' => [
            'yaml' => 'a:',
            'expectedStringParser' => false,
        ];
    }

    public function testParseCutsATagOffTheKeyAndLetsItPickTheKeyParser(): void
    {
        $numberParser = $this->createStub(YamlNumberParser::class);
        $numberParser->method('supports')->willReturnCallback(
            static fn (YamlReference $yaml): bool => ctype_digit(trim((string) $yaml)),
        );
        $numberParser->method('parse')->willReturnCallback(
            static fn (YamlReference $yaml): YamlNumber => new YamlNumber((int) trim((string) $yaml)),
        );
        $stringParser = new YamlStringParser();
        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getParser')->willReturnMap([
            [YamlNull::class, $this->createStub(YamlNullParser::class)],
            [YamlBoolean::class, $this->createStub(YamlBooleanParser::class)],
            [YamlNumber::class, $numberParser],
            [YamlString::class, $stringParser],
            [YamlMapping::class, $this->createStub(YamlMappingParser::class)],
        ]);
        $nodeParsers->method('getParsersForTag')->willReturn([$stringParser]);
        $nodeParsers->method('getIterator')->willReturnCallback(
            static fn (): \ArrayIterator => new \ArrayIterator([$stringParser]),
        );

        $parser = new YamlFlowMappingKeyValuePairParser()->setNodeParsers($nodeParsers);
        $pair = $parser->parse(
            $this->createYaml('!!str 1: v', setLength: true),
            $this->createStub(YamlFlowMapping::class),
        );

        $this->assertInstanceOf(YamlFlowMappingKeyValuePair::class, $pair);
        $this->assertSame('1', $pair->key, 'A "!!str" on the key makes it the string it asks for, not the number.');
        $this->assertSame('!!str', $pair->keyTag?->name, 'The pair should hold the tag that was cut off its key.');
        $this->assertSame(
            StringType::PLAIN,
            $pair->format->keyType,
            'The quoting is read off the key behind its tag, not off the tag.',
        );
        $this->assertFalse($pair->wasChanged, 'A freshly parsed pair is not changed.');
    }

    public function testParseHandsAClaimedKeyTagToItsClaimant(): void
    {
        $numberParser = $this->createStub(YamlNumberParser::class);
        $numberParser->method('supports')->willReturnCallback(
            static fn (YamlReference $yaml): bool => ctype_digit(trim((string) $yaml)),
        );
        $numberParser->method('parse')->willReturnCallback(
            static fn (YamlReference $yaml): YamlNumber => new YamlNumber((int) trim((string) $yaml)),
        );
        $stringParser = new YamlStringParser();
        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getParser')->willReturnMap([
            [YamlNull::class, $this->createStub(YamlNullParser::class)],
            [YamlBoolean::class, $this->createStub(YamlBooleanParser::class)],
            [YamlNumber::class, $numberParser],
            [YamlString::class, $stringParser],
            [YamlMapping::class, $this->createStub(YamlMappingParser::class)],
        ]);
        $nodeParsers->method('getParsersForTag')->willReturn([$numberParser]);
        $nodeParsers->method('getIterator')->willReturnCallback(
            static fn (): \ArrayIterator => new \ArrayIterator([$stringParser]),
        );

        $parser = new YamlFlowMappingKeyValuePairParser()->setNodeParsers($nodeParsers);
        $pair = $parser->parse(
            $this->createYaml('!!int 1: v', setLength: true),
            $this->createStub(YamlFlowMapping::class),
        );

        $this->assertInstanceOf(YamlFlowMappingKeyValuePair::class, $pair);
        $this->assertSame(1, $pair->key, 'A claimed tag on a key should hand the key to the parser that claims it.');
    }

    public function testParseReadsAKeyBehindAnUnclaimedTagAsAString(): void
    {
        $numberParser = $this->createStub(YamlNumberParser::class);
        $numberParser->method('supports')->willReturnCallback(
            static fn (YamlReference $yaml): bool => ctype_digit(trim((string) $yaml)),
        );
        $numberParser->method('parse')->willReturnCallback(
            static fn (YamlReference $yaml): YamlNumber => new YamlNumber((int) trim((string) $yaml)),
        );
        $stringParser = new YamlStringParser();
        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getParser')->willReturnMap([
            [YamlNull::class, $this->createStub(YamlNullParser::class)],
            [YamlBoolean::class, $this->createStub(YamlBooleanParser::class)],
            [YamlNumber::class, $numberParser],
            [YamlString::class, $stringParser],
            [YamlMapping::class, $this->createStub(YamlMappingParser::class)],
        ]);
        $nodeParsers->method('getParsersForTag')->willReturn([]);
        $nodeParsers->method('getIterator')->willReturnCallback(
            static fn (): \ArrayIterator => new \ArrayIterator([$stringParser]),
        );

        $parser = new YamlFlowMappingKeyValuePairParser()->setNodeParsers($nodeParsers);
        $pair = $parser->parse(
            $this->createYaml('!Foo 1: v', setLength: true),
            $this->createStub(YamlFlowMapping::class),
        );

        $this->assertInstanceOf(YamlFlowMappingKeyValuePair::class, $pair);
        $this->assertSame('1', $pair->key, 'An unclaimed tag on a key should make the key a string.');
        $this->assertSame('!Foo', $pair->keyTag?->name, 'The pair should hold the tag that was cut off its key.');
    }

    public function testParseRulesOutABlockScalarForAKeyBehindATagAsWell(): void
    {
        $stringParser = new YamlStringParser();
        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getParser')->willReturnMap([
            [YamlNull::class, $this->createStub(YamlNullParser::class)],
            [YamlBoolean::class, $this->createStub(YamlBooleanParser::class)],
            [YamlNumber::class, $this->createStub(YamlNumberParser::class)],
            [YamlString::class, $stringParser],
            [YamlMapping::class, $this->createStub(YamlMappingParser::class)],
        ]);
        $nodeParsers->method('getParsersForTag')->willReturn([$stringParser]);
        $nodeParsers->method('getIterator')->willReturnCallback(
            static fn (): \ArrayIterator => new \ArrayIterator([$stringParser]),
        );

        $parser = new YamlFlowMappingKeyValuePairParser()->setNodeParsers($nodeParsers);
        $pair = $parser->parse(
            $this->createYaml('!!str |: v', setLength: true),
            $this->createStub(YamlFlowMapping::class),
        );

        $this->assertInstanceOf(YamlFlowMappingKeyValuePair::class, $pair);
        $this->assertSame(
            '|',
            $pair->key,
            'A block scalar can never be a mapping key, whether a tag is written in front of it or not.',
        );
    }

    public function testParseThrowsOnAKeyThatIsNothingButATag(): void
    {
        $parser = new YamlFlowMappingKeyValuePairParser()
            ->setNodeParsers($this->createStub(NodeParserCollection::class))
        ;

        $this->expectException(ParserException::class);
        $this->expectExceptionMessageIs(
            <<<'MESSAGE'
                Can not parse flow mapping entry "!Foo: v". A mapping key can not be empty.
                """
                !Foo: v"""
                MESSAGE,
        );

        $parser->parse($this->createYaml('!Foo: v', setLength: true), $this->createStub(YamlFlowMapping::class));
    }

    #[DataProvider('provideParseReadsAnEmptyKeyBehindATagCases')]
    public function testParseReadsAnEmptyKeyBehindATag(string $yaml, ?int $expectedSpacesBeforeKey): void
    {
        $parser = new YamlFlowMappingKeyValuePairParser()->setNodeParsers($this->createNodeParserCollection());

        $pair = $parser->parse($this->createYaml($yaml, setLength: true), $this->createStub(YamlFlowMapping::class));

        $this->assertInstanceOf(YamlFlowMappingKeyValuePair::class, $pair);
        $this->assertSame('', $pair->key, 'A tag on nothing in front of the colon should make the key empty.');
        $this->assertSame(
            $expectedSpacesBeforeKey,
            $pair->format->spacesBeforeKey,
            'The spaces between the tag and the colon should be the gap behind the tag.',
        );
        $this->assertNull($pair->format->spacesBeforeColon, 'The spaces should not count in front of the colon too.');
    }

    /**
     * @return iterable<string, array{yaml: string, expectedSpacesBeforeKey: ?int}>
     */
    public static function provideParseReadsAnEmptyKeyBehindATagCases(): iterable
    {
        yield 'the usual space' => [
            'yaml' => '!!str : v',
            'expectedSpacesBeforeKey' => null,
        ];

        yield 'several spaces' => [
            'yaml' => '!!str   : v',
            'expectedSpacesBeforeKey' => 3,
        ];
    }

    /**
     * @param string[]                                  $picked         Filled with "value" whenever the string
     *                                                                  parser was picked for a value
     * @param null|NodeParserInterface<YamlNode<mixed>> $detectedParser
     */
    private function createNodeParserCollection(
        array &$picked = [],
        ?YamlNumberParser $numberParser = null,
        ?YamlStringParser $stringParser = null,
        ?NodeParserInterface $detectedParser = null,
        ?YamlAliasParser $aliasParser = null,
    ): NodeParserCollection {
        $nullNode = $this->createStub(YamlNull::class);
        $nullNode->method(PropertyHook::get('data'))->willReturn(null);
        $nullParser = $this->createStub(YamlNullParser::class);
        $nullParser->method('supports')->willReturnCallback(
            static fn (YamlReference $yaml): bool => \in_array(trim((string) $yaml), ['', 'null', '~'], true),
        );
        $nullParser->method('parse')->willReturn($nullNode);

        $booleanNode = $this->createStub(YamlBoolean::class);
        $booleanNode->method(PropertyHook::get('data'))->willReturn(true);
        $booleanParser = $this->createStub(YamlBooleanParser::class);
        $booleanParser->method('supports')->willReturnCallback(
            static fn (YamlReference $yaml): bool => \in_array(trim((string) $yaml), ['true', 'false'], true),
        );
        $booleanParser->method('parse')->willReturn($booleanNode);

        if ($numberParser === null) {
            $numberParser = $this->createStub(YamlNumberParser::class);
            $numberParser->method('supports')->willReturnCallback(
                static fn (YamlReference $yaml): bool => ctype_digit(trim((string) $yaml)),
            );
            $numberParser->method('parse')->willReturnCallback(
                static fn (YamlReference $yaml): YamlNumber => new YamlNumber((int) trim((string) $yaml)),
            );
        }

        if ($stringParser === null) {
            $stringParser = $this->createStub(YamlStringParser::class);
            $stringParser->method('supports')->willReturn(true);
            $stringParser->method('willReturn')->willReturn(YamlString::class);
            $stringParser->method('parse')->willReturnCallback(
                static fn (YamlReference $yaml): YamlString => new YamlString(trim((string) $yaml, " \"'")),
            );
        }

        // A tag in front of the key asks whether a mapping key follows it, which in a key never happens
        $mappingParser = $this->createStub(YamlMappingParser::class);
        $mappingParser->method('supports')->willReturn(false);

        $parsers = [
            YamlNull::class => $nullParser,
            YamlBoolean::class => $booleanParser,
            YamlNumber::class => $numberParser,
            YamlString::class => $stringParser,
            YamlMapping::class => $mappingParser,
            YamlAlias::class => $aliasParser ?? $this->createStub(YamlAliasParser::class),
        ];

        // Detection is a separate lookup, so the value still gets a parser when no key parser claims the key
        if ($detectedParser === null) {
            $detectedParser = $this->createStub(NodeParserInterface::class);
            $detectedParser->method('supports')->willReturn(true);
            $detectedParser->method('parsesUnclaimedTags')->willReturn(true);
            $detectedParser->method('willReturn')->willReturn(YamlString::class);
        }

        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getIterator')->willReturnCallback(
            static fn (): \ArrayIterator => new \ArrayIterator([$detectedParser]),
        );
        $nodeParsers->method('getParser')->willReturnCallback(
            static function (string $nodeClass) use ($parsers, &$picked): NodeParserInterface {
                // The key asks the string parser first, so only a second lookup can be the value's
                $picked[] = $nodeClass === YamlString::class && \in_array(YamlString::class, $picked, true)
                    ? 'value'
                    : $nodeClass;

                return $parsers[$nodeClass];
            },
        );

        return $nodeParsers;
    }
}
