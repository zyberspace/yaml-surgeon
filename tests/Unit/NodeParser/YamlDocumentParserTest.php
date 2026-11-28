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
use YamlSurgeon\Enum\LineCommentPlacement;
use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Format\DocumentFormat;
use YamlSurgeon\Node\Anchor;
use YamlSurgeon\Node\Directive;
use YamlSurgeon\Node\LineComment;
use YamlSurgeon\Node\Tag;
use YamlSurgeon\Node\TrailingComment;
use YamlSurgeon\Node\YamlDocument;
use YamlSurgeon\Node\YamlDocumentCollection;
use YamlSurgeon\Node\YamlFlowSequence;
use YamlSurgeon\Node\YamlMapping;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlNull;
use YamlSurgeon\Node\YamlSequence;
use YamlSurgeon\Node\YamlString;
use YamlSurgeon\NodeParser\DefaultPriority;
use YamlSurgeon\NodeParser\NodeParserCollection;
use YamlSurgeon\NodeParser\NodeParserInterface;
use YamlSurgeon\NodeParser\YamlDocumentParser;
use YamlSurgeon\YamlDataHolder;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversClass(YamlDocumentParser::class)]
#[UsesClass(Anchor::class)]
#[UsesClass(LineComment::class)]
#[UsesClass(TrailingComment::class)]
#[UsesClass(Directive::class)]
#[UsesClass(Tag::class)]
#[UsesClass(DocumentFormat::class)]
#[UsesClass(YamlDocument::class)]
#[UsesClass(ParserException::class)]
#[UsesClass(YamlDataHolder::class)]
#[UsesClass(YamlReference::class)]
final class YamlDocumentParserTest extends TestCase
{
    use CreateYamlTrait;

    public function testImplementsNodeParserInterface(): void
    {
        $this->assertInstanceOf(
            NodeParserInterface::class,
            new YamlDocumentParser($this->createStub(BlockParserInterface::class)),
        );
    }

    public function testGetPriority(): void
    {
        $this->assertSame(
            DefaultPriority::DOCUMENT_PARSER,
            new YamlDocumentParser($this->createStub(BlockParserInterface::class))->getPriority(),
        );
    }

    public function testSupportsShouldAlwaysReturnFalse(): void
    {
        $parser = new YamlDocumentParser($this->createStub(BlockParserInterface::class));

        // @phpstan-ignore method.impossibleType
        $this->assertFalse($parser->supports($this->createStub(YamlReference::class)));
    }

    public function testWillReturn(): void
    {
        $this->assertSame(
            YamlDocument::class,
            new YamlDocumentParser($this->createStub(BlockParserInterface::class))->willReturn(),
        );
    }

    public function testParsesUnclaimedTags(): void
    {
        $this->assertFalse(
            new YamlDocumentParser($this->createStub(BlockParserInterface::class))->parsesUnclaimedTags(),
            'The parser is reached through getParser() alone, so it should take no unclaimed tag.',
        );
    }

    public function testParseThrowsErrorIfProvidedYamlReferenceHasNoLength(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'YamlDocumentParser requires the length of yaml reference to be set.',
        );

        new YamlDocumentParser($this->createStub(BlockParserInterface::class))->parse(
            $this->createYaml('Not relevant', setLength: false),
            $this->createStub(YamlDocumentCollection::class),
        );
    }

    /**
     * @param null|YamlNode<mixed> $parent
     */
    #[DataProvider('provideParseThrowsErrorIfParentIsNotAYamlDocumentCollectionCases')]
    public function testParseThrowsErrorIfParentIsNotAYamlDocumentCollection(?YamlNode $parent): void
    {
        $this->expectException(ParserException::class);
        $this->expectExceptionMessage('YamlDocument can only be parsed with a parent of type YamlDocumentCollection.');

        new YamlDocumentParser($this->createStub(BlockParserInterface::class))->parse(
            $this->createYaml('Not relevant', setLength: true),
            $parent,
        );
    }

    /**
     * @return iterable<array{parent: null|YamlNode<mixed>}>
     */
    public static function provideParseThrowsErrorIfParentIsNotAYamlDocumentCollectionCases(): iterable
    {
        yield 'no parent' => [
            'parent' => null,
        ];

        yield 'wrong parent type' => [
            'parent' => self::createStub(YamlNode::class),
        ];
    }

    /**
     * @param array<string, mixed> $options
     */
    #[DataProvider('provideTheRootNodeIsReadBetweenTheMarkersCases')]
    public function testTheRootNodeIsReadBetweenTheMarkers(
        string $yaml,
        array $options,
        bool $expectedHasStartMarker,
        bool $expectedHasEndMarker,
        string $expectedBody,
    ): void {
        $bodyParser = $this->createStub(NodeParserInterface::class);
        $bodyParser->method('supports')->willReturn(true);
        $bodyParser->method('willReturn')->willReturn($this->createStub(YamlNode::class)::class);
        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getIterator')->willReturn(new \ArrayIterator([$bodyParser]));

        $parser = new YamlDocumentParser($this->createBlockParser())->setNodeParsers($nodeParsers);

        $yamlReference = $this->createYaml($yaml, setLength: true);
        $document = $parser->parse($yamlReference, $this->createStub(YamlDocumentCollection::class), $options);

        $this->assertInstanceOf(YamlDocument::class, $document);
        $this->assertSame(
            $expectedHasStartMarker,
            $document->hasStartMarker,
            'The document should have a "---" line when the header option holds one.',
        );
        $this->assertSame(
            $expectedHasEndMarker,
            $document->hasEndMarker,
            'The document should have a "..." line when the footer option holds one.',
        );
        $this->assertSame(
            $expectedBody,
            (string) $document->data->yaml,
            'Everything between header and footer becomes the data node\'s YAML.',
        );
        $this->assertSame(
            $yaml,
            (string) $document->yaml,
            'The document YAML itself still covers its whole source, header and footer included.',
        );
    }

    /**
     * @return iterable<string, array{
     *     yaml: string,
     *     options: array<string, mixed>,
     *     expectedHasStartMarker: bool,
     *     expectedHasEndMarker: bool,
     *     expectedBody: string,
     * }>
     */
    public static function provideTheRootNodeIsReadBetweenTheMarkersCases(): iterable
    {
        yield 'neither' => [
            'yaml' => "foo: bar\n",
            'options' => [],
            'expectedHasStartMarker' => false,
            'expectedHasEndMarker' => false,
            'expectedBody' => "foo: bar\n",
        ];

        yield 'start marker only' => [
            'yaml' => "---\nfoo: bar\n",
            'options' => [
                YamlDocumentParser::OPTION_DOCUMENT_HEADER => "---\n",
            ],
            'expectedHasStartMarker' => true,
            'expectedHasEndMarker' => false,
            'expectedBody' => "foo: bar\n",
        ];

        yield 'end marker only' => [
            'yaml' => "foo: bar\n...\n",
            'options' => [
                YamlDocumentParser::OPTION_DOCUMENT_FOOTER => "...\n",
            ],
            'expectedHasStartMarker' => false,
            'expectedHasEndMarker' => true,
            'expectedBody' => "foo: bar\n",
        ];

        yield 'both' => [
            'yaml' => "%YAML 1.2\n---\nfoo: bar\n...\n",
            'options' => [
                YamlDocumentParser::OPTION_DOCUMENT_HEADER => "%YAML 1.2\n---\n",
                YamlDocumentParser::OPTION_DOCUMENT_FOOTER => "...\n",
            ],
            'expectedHasStartMarker' => true,
            'expectedHasEndMarker' => true,
            'expectedBody' => "foo: bar\n",
        ];
    }

    public function testTheDataNodeIsParentedToTheDocumentAndStaysLazy(): void
    {
        $bodyParser = $this->createStub(NodeParserInterface::class);
        $bodyParser->method('supports')->willReturn(true);
        $bodyParser->method('willReturn')->willReturn($this->createStub(YamlNode::class)::class);
        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getIterator')->willReturn(new \ArrayIterator([$bodyParser]));

        $parser = new YamlDocumentParser($this->createStub(BlockParserInterface::class));
        $document = $parser->setNodeParsers($nodeParsers)->parse(
            $this->createYaml("---\nfoo: bar\n", setLength: true),
            $this->createStub(YamlDocumentCollection::class),
            [YamlDocumentParser::OPTION_DOCUMENT_HEADER => "---\n"],
        );

        $this->assertInstanceOf(YamlDocument::class, $document);
        $this->assertSame($document, $document->data->parent, 'The document is the parent of its data node.');
        $this->assertTrue(
            new \ReflectionClass($document->data)->isUninitializedLazyObject($document->data),
            'The data node is only parsed once it is touched.',
        );
    }

    public function testUnknownOptionsAreIgnored(): void
    {
        $bodyParser = $this->createStub(NodeParserInterface::class);
        $bodyParser->method('supports')->willReturn(true);
        $bodyParser->method('willReturn')->willReturn($this->createStub(YamlNode::class)::class);
        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getIterator')->willReturn(new \ArrayIterator([$bodyParser]));

        $parser = new YamlDocumentParser($this->createStub(BlockParserInterface::class));
        $document = $parser->setNodeParsers($nodeParsers)->parse(
            $this->createYaml("foo: bar\n", setLength: true),
            $this->createStub(YamlDocumentCollection::class),
            ['somethingElse' => 'ignored'],
        );

        $this->assertInstanceOf(YamlDocument::class, $document);
        $this->assertFalse($document->hasStartMarker, 'Without a header option, the document has no "---" line.');
        $this->assertFalse($document->hasEndMarker, 'Without a footer option, the document has no "..." line.');
    }

    #[DataProvider('provideParseThrowsErrorOnANonStringHeaderOptionCases')]
    public function testParseThrowsErrorOnANonStringHeaderOption(mixed $value, string $expectedErrorType): void
    {
        $this->expectException(ParserException::class);
        $this->expectExceptionMessage(\sprintf(
            'Option "documentHeader" of the YamlDocumentParser has to be a string, %s given.',
            $expectedErrorType,
        ));

        new YamlDocumentParser($this->createStub(BlockParserInterface::class))->parse(
            $this->createYaml("foo: bar\n", setLength: true),
            $this->createStub(YamlDocumentCollection::class),
            [YamlDocumentParser::OPTION_DOCUMENT_HEADER => $value],
        );
    }

    /**
     * @return iterable<string, array{value: mixed, expectedErrorType: string}>
     */
    public static function provideParseThrowsErrorOnANonStringHeaderOptionCases(): iterable
    {
        yield 'int' => [
            'value' => 1,
            'expectedErrorType' => 'int',
        ];

        yield 'float' => [
            'value' => 1.5,
            'expectedErrorType' => 'float',
        ];

        yield 'bool' => [
            'value' => true,
            'expectedErrorType' => 'bool',
        ];

        yield 'array' => [
            'value' => ["---\n"],
            'expectedErrorType' => 'array',
        ];

        yield 'object' => [
            'value' => new \stdClass(),
            'expectedErrorType' => 'stdClass',
        ];
    }

    #[DataProvider('provideParseThrowsErrorOnANonStringFooterOptionCases')]
    public function testParseThrowsErrorOnANonStringFooterOption(mixed $value, string $expectedErrorType): void
    {
        $this->expectException(ParserException::class);
        $this->expectExceptionMessage(\sprintf(
            'Option "documentFooter" of the YamlDocumentParser has to be a string, %s given.',
            $expectedErrorType,
        ));

        new YamlDocumentParser($this->createStub(BlockParserInterface::class))->parse(
            $this->createYaml("foo: bar\n", setLength: true),
            $this->createStub(YamlDocumentCollection::class),
            [YamlDocumentParser::OPTION_DOCUMENT_FOOTER => $value],
        );
    }

    /**
     * @return iterable<string, array{value: mixed, expectedErrorType: string}>
     */
    public static function provideParseThrowsErrorOnANonStringFooterOptionCases(): iterable
    {
        yield 'int' => [
            'value' => 1,
            'expectedErrorType' => 'int',
        ];

        yield 'float' => [
            'value' => 1.5,
            'expectedErrorType' => 'float',
        ];

        yield 'bool' => [
            'value' => true,
            'expectedErrorType' => 'bool',
        ];

        yield 'array' => [
            'value' => ["...\n"],
            'expectedErrorType' => 'array',
        ];

        yield 'object' => [
            'value' => new \stdClass(),
            'expectedErrorType' => 'stdClass',
        ];
    }

    public function testNullOptionsMeanNoMarkers(): void
    {
        $bodyParser = $this->createStub(NodeParserInterface::class);
        $bodyParser->method('supports')->willReturn(true);
        $bodyParser->method('willReturn')->willReturn($this->createStub(YamlNode::class)::class);
        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getIterator')->willReturn(new \ArrayIterator([$bodyParser]));

        $parser = new YamlDocumentParser($this->createStub(BlockParserInterface::class));
        $document = $parser->setNodeParsers($nodeParsers)->parse(
            $this->createYaml("foo: bar\n", setLength: true),
            $this->createStub(YamlDocumentCollection::class),
            [
                YamlDocumentParser::OPTION_DOCUMENT_HEADER => null,
                YamlDocumentParser::OPTION_DOCUMENT_FOOTER => null,
            ],
        );

        $this->assertInstanceOf(YamlDocument::class, $document);
        $this->assertFalse($document->hasStartMarker, 'A null header option is treated as no "---" line.');
        $this->assertFalse($document->hasEndMarker, 'A null footer option is treated as no "..." line.');
    }

    public function testTheDocumentBodyIsOfferedTheTagCut(): void
    {
        $bodyParser = $this->createStub(NodeParserInterface::class);
        $bodyParser->method('supports')->willReturn(true);
        $bodyParser->method('parsesUnclaimedTags')->willReturn(true);
        $bodyParser->method('willReturn')->willReturn($this->createStub(YamlNode::class)::class);
        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getIterator')->willReturnCallback(
            static fn (): \ArrayIterator => new \ArrayIterator([$bodyParser]),
        );

        $parser = new YamlDocumentParser($this->createBlockParser())->setNodeParsers($nodeParsers);

        $document = $parser->parse(
            $this->createYaml("!Foo bar\n", setLength: true),
            $this->createStub(YamlDocumentCollection::class),
        );

        $this->assertInstanceOf(YamlDocument::class, $document);
        $this->assertSame(
            '!Foo',
            $document->data->tag?->name,
            'A document root takes a tag, where it takes no anchor.',
        );
        $this->assertSame(
            "bar\n",
            (string) $document->data->yaml,
            'The tag belongs to the document, so the node behind it starts where the tag ends.',
        );
    }

    #[DataProvider('provideTheBodyIsToldTheColumnItStartsAtCases')]
    public function testTheBodyIsToldTheColumnItStartsAt(string $yaml, string $header, int $expectedColumn): void
    {
        $body = $this->createStub(YamlNode::class);
        $parsedOptions = null;
        $bodyParser = $this->createStub(NodeParserInterface::class);
        $bodyParser->method('supports')->willReturn(true);
        $bodyParser->method('willReturn')->willReturn($body::class);
        $bodyParser->method('parse')->willReturnCallback(
            static function (YamlReference $yaml, ?YamlNode $parent, array $options) use (&$parsedOptions, $body) {
                $parsedOptions = $options;

                return $body;
            },
        );
        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getIterator')->willReturn(new \ArrayIterator([$bodyParser]));

        $parser = new YamlDocumentParser($this->createStub(BlockParserInterface::class));
        $document = $parser->setNodeParsers($nodeParsers)->parse(
            $this->createYaml($yaml, setLength: true),
            $this->createStub(YamlDocumentCollection::class),
            [YamlDocumentParser::OPTION_DOCUMENT_HEADER => $header],
        );
        $this->assertInstanceOf(YamlDocument::class, $document);
        new \ReflectionClass($document->data)->initializeLazyObject($document->data);

        $this->assertIsArray($parsedOptions);
        $this->assertSame(
            $expectedColumn,
            $parsedOptions[YamlDocumentParser::OPTION_FIRST_LINE_COLUMN],
            'The body has to be told the column of the line it starts on.',
        );
    }

    /**
     * @return iterable<string, array{yaml: string, header: string, expectedColumn: int}>
     */
    public static function provideTheBodyIsToldTheColumnItStartsAtCases(): iterable
    {
        yield 'no header' => [
            'yaml' => "foo\n",
            'header' => '',
            'expectedColumn' => 0,
        ];

        yield 'a marker on a line of its own' => [
            'yaml' => "---\nfoo\n",
            'header' => "---\n",
            'expectedColumn' => 0,
        ];

        yield 'content behind the marker' => [
            'yaml' => "--- foo\n",
            'header' => '--- ',
            'expectedColumn' => 4,
        ];

        yield 'content behind the marker and its directives' => [
            'yaml' => "%YAML 1.2\n--- foo\n",
            'header' => "%YAML 1.2\n--- ",
            'expectedColumn' => 4,
        ];
    }

    #[DataProvider('provideParseCutsTheAnchorOfTheRootNodeOnAnyLineCases')]
    public function testParseCutsTheAnchorOfTheRootNodeOnAnyLine(string $yaml, string $header): void
    {
        $bodyParser = $this->createStub(NodeParserInterface::class);
        $bodyParser->method('supports')->willReturn(true);
        $bodyParser->method('willReturn')->willReturn($this->createStub(YamlNode::class)::class);
        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getIterator')->willReturn(new \ArrayIterator([$bodyParser]));

        $document = new YamlDocumentParser($this->createBlockParser())->setNodeParsers($nodeParsers)->parse(
            $this->createYaml($yaml, setLength: true),
            $this->createStub(YamlDocumentCollection::class),
            [YamlDocumentParser::OPTION_DOCUMENT_HEADER => $header],
        );

        $this->assertInstanceOf(YamlDocument::class, $document);
        $this->assertSame('a', $document->data->anchor?->name, 'The root node should take the anchor on any line.');
        $this->assertSame("x\n", (string) $document->data->yaml, 'The root node should start behind its anchor.');
    }

    /**
     * @return iterable<string, array{yaml: string, header: string}>
     */
    public static function provideParseCutsTheAnchorOfTheRootNodeOnAnyLineCases(): iterable
    {
        yield 'behind the marker' => [
            'yaml' => "--- &a x\n",
            'header' => '--- ',
        ];

        yield 'below the marker' => [
            'yaml' => "---\n&a x\n",
            'header' => "---\n",
        ];

        yield 'without a marker' => [
            'yaml' => "&a x\n",
            'header' => '',
        ];
    }

    /**
     * @param class-string<YamlNode<mixed>> $nodeClass
     */
    #[DataProvider('provideParseThrowsErrorOnABlockCollectionOnTheLineOfTheMarkerCases')]
    public function testParseThrowsErrorOnABlockCollectionOnTheLineOfTheMarker(string $yaml, string $nodeClass): void
    {
        $bodyParser = $this->createStub(NodeParserInterface::class);
        $bodyParser->method('supports')->willReturn(true);
        $bodyParser->method('willReturn')->willReturn($this->createStub($nodeClass)::class);
        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getIterator')->willReturn(new \ArrayIterator([$bodyParser]));

        $this->expectException(ParserException::class);
        $this->expectExceptionMessage('A block collection can not start on the line of a document marker.');

        new YamlDocumentParser($this->createStub(BlockParserInterface::class))->setNodeParsers($nodeParsers)->parse(
            $this->createYaml($yaml, setLength: true),
            $this->createStub(YamlDocumentCollection::class),
            [YamlDocumentParser::OPTION_DOCUMENT_HEADER => '--- '],
        );
    }

    /**
     * @return iterable<string, array{yaml: string, nodeClass: class-string<YamlNode<mixed>>}>
     */
    public static function provideParseThrowsErrorOnABlockCollectionOnTheLineOfTheMarkerCases(): iterable
    {
        yield 'a mapping' => [
            'yaml' => "--- a: 1\n",
            'nodeClass' => YamlMapping::class,
        ];

        yield 'a sequence' => [
            'yaml' => "--- - a\n",
            'nodeClass' => YamlSequence::class,
        ];

        yield 'a mapping behind an anchor' => [
            'yaml' => "--- &a a: 1\n",
            'nodeClass' => YamlMapping::class,
        ];
    }

    /**
     * @param class-string<YamlNode<mixed>> $nodeClass
     */
    #[DataProvider('provideABlockCollectionBelowTheLineOfTheMarkerIsAllowedCases')]
    public function testABlockCollectionBelowTheLineOfTheMarkerIsAllowed(
        string $yaml,
        string $header,
        string $nodeClass,
    ): void {
        $bodyParser = $this->createStub(NodeParserInterface::class);
        $bodyParser->method('supports')->willReturn(true);
        $bodyParser->method('willReturn')->willReturn($this->createStub($nodeClass)::class);
        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getIterator')->willReturn(new \ArrayIterator([$bodyParser]));

        $parser = new YamlDocumentParser($this->createStub(BlockParserInterface::class));
        $document = $parser->setNodeParsers($nodeParsers)->parse(
            $this->createYaml($yaml, setLength: true),
            $this->createStub(YamlDocumentCollection::class),
            [YamlDocumentParser::OPTION_DOCUMENT_HEADER => $header],
        );

        $this->assertInstanceOf(YamlDocument::class, $document);
        $this->assertInstanceOf($nodeClass, $document->data, 'The body has to be the collection below the marker.');
    }

    /**
     * @return iterable<string, array{yaml: string, header: string, nodeClass: class-string<YamlNode<mixed>>}>
     */
    public static function provideABlockCollectionBelowTheLineOfTheMarkerIsAllowedCases(): iterable
    {
        yield 'a mapping below the marker' => [
            'yaml' => "---\na: 1\n",
            'header' => "---\n",
            'nodeClass' => YamlMapping::class,
        ];

        yield 'a mapping below an anchor behind the marker' => [
            'yaml' => "--- &a\na: 1\n",
            'header' => '--- ',
            'nodeClass' => YamlMapping::class,
        ];

        yield 'a sequence below an anchor and a comment behind the marker' => [
            'yaml' => "--- &a # c\n- a\n",
            'header' => '--- ',
            'nodeClass' => YamlSequence::class,
        ];

        yield 'a scalar behind the marker' => [
            'yaml' => "--- foo\n",
            'header' => '--- ',
            'nodeClass' => YamlNode::class,
        ];
    }

    #[DataProvider('provideTheLinesBehindARootNodeBelongToTheDocumentCases')]
    public function testTheLinesBehindARootNodeBelongToTheDocument(
        string $yaml,
        string $header,
        string $footer,
        string $expectedRootNode,
        int $expectedBlankLines,
        ?string $expectedComment,
    ): void {
        $bodyParser = $this->createStub(NodeParserInterface::class);
        $bodyParser->method('supports')->willReturn(true);
        $bodyParser->method('willReturn')->willReturn($this->createStub(YamlNode::class)::class);
        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getIterator')->willReturn(new \ArrayIterator([$bodyParser]));

        $block = $this->createStub(BlockInterface::class);
        $block->method(PropertyHook::get('start'))->willReturn(\strlen($header));
        $block->method(PropertyHook::get('length'))->willReturn(\strlen($expectedRootNode));
        $blocks = $this->createStub(BlockCollectionInterface::class);
        $blocks->method('count')->willReturn(1);
        $blocks->method(PropertyHook::get('last'))->willReturn($block);
        $blockParser = $this->createMock(BlockParserInterface::class);
        $blockParser->expects($this->once())->method('parseBlocks')->willReturn($blocks);

        $document = new YamlDocumentParser($blockParser)->setNodeParsers($nodeParsers)->parse(
            $this->createYaml($yaml, setLength: true),
            $this->createStub(YamlDocumentCollection::class),
            [
                YamlDocumentParser::OPTION_DOCUMENT_HEADER => $header,
                YamlDocumentParser::OPTION_DOCUMENT_FOOTER => $footer,
            ],
        );

        $this->assertInstanceOf(YamlDocument::class, $document);
        $this->assertSame(
            $expectedRootNode,
            (string) $document->data->yaml,
            'The root node should end where its last block ends.',
        );
        $this->assertSame(
            $expectedBlankLines,
            $document->format->blankLinesBehindRootNode,
            'The document should hold the blank lines behind the root node.',
        );
        $this->assertSame(
            $expectedComment,
            $document->closingComment?->text,
            'The document should hold the comment lines behind the root node.',
        );
    }

    /**
     * @return iterable<string, array{
     *     yaml: string,
     *     header: string,
     *     footer: string,
     *     expectedRootNode: string,
     *     expectedBlankLines: int,
     *     expectedComment: null|string,
     * }>
     */
    public static function provideTheLinesBehindARootNodeBelongToTheDocumentCases(): iterable
    {
        yield 'nothing behind the root node' => [
            'yaml' => "foo\n",
            'header' => '',
            'footer' => '',
            'expectedRootNode' => "foo\n",
            'expectedBlankLines' => 0,
            'expectedComment' => null,
        ];

        yield 'blank lines' => [
            'yaml' => "[1, 2]\n\n\n",
            'header' => '',
            'footer' => '',
            'expectedRootNode' => "[1, 2]\n",
            'expectedBlankLines' => 2,
            'expectedComment' => null,
        ];

        yield 'a comment line' => [
            'yaml' => <<<'YAML'
                foo
                # c

                YAML,
            'header' => '',
            'footer' => '',
            'expectedRootNode' => "foo\n",
            'expectedBlankLines' => 0,
            'expectedComment' => 'c',
        ];

        yield 'blank lines around a comment line in front of the footer' => [
            'yaml' => <<<'YAML'
                --- foo

                # c

                ...

                YAML,
            'header' => '--- ',
            'footer' => "...\n",
            'expectedRootNode' => "foo\n",
            'expectedBlankLines' => 1,
            'expectedComment' => 'c',
        ];
    }

    public function testTheLinesBehindTheRootNodeEndWithTheDocument(): void
    {
        $bodyParser = $this->createStub(NodeParserInterface::class);
        $bodyParser->method('supports')->willReturn(true);
        $bodyParser->method('willReturn')->willReturn($this->createStub(YamlNode::class)::class);
        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getIterator')->willReturn(new \ArrayIterator([$bodyParser]));

        $block = $this->createStub(BlockInterface::class);
        $block->method(PropertyHook::get('start'))->willReturn(0);
        $block->method(PropertyHook::get('length'))->willReturn(4);
        $blocks = $this->createStub(BlockCollectionInterface::class);
        $blocks->method('count')->willReturn(1);
        $blocks->method(PropertyHook::get('last'))->willReturn($block);
        $blockParser = $this->createMock(BlockParserInterface::class);
        $blockParser->expects($this->once())->method('parseBlocks')->willReturn($blocks);

        $document = new YamlDocumentParser($blockParser)->setNodeParsers($nodeParsers)->parse(
            new YamlReference(new YamlDataHolder("foo\n# c\n\n# next document\n"), length: 8),
            $this->createStub(YamlDocumentCollection::class),
        );

        $this->assertInstanceOf(YamlDocument::class, $document);
        $this->assertSame(
            'c',
            $document->closingComment?->text,
            'The comment lines behind the root node should end where the document ends.',
        );
    }

    public function testTheRootNodeGetsThePossibleAnchorsOfEveryBlockInTheBody(): void
    {
        $bodyParser = $this->createStub(NodeParserInterface::class);
        $bodyParser->method('supports')->willReturn(true);
        $bodyParser->method('willReturn')->willReturn(YamlFlowSequence::class);
        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getIterator')->willReturn(new \ArrayIterator([$bodyParser]));

        $firstBlock = $this->createStub(BlockInterface::class);
        $firstBlock->method(PropertyHook::get('possibleAnchors'))->willReturn(['a']);
        $lastBlock = $this->createStub(BlockInterface::class);
        $lastBlock->method(PropertyHook::get('start'))->willReturn(0);
        $lastBlock->method(PropertyHook::get('length'))->willReturn(23);
        $lastBlock->method(PropertyHook::get('possibleAnchors'))->willReturn(['b', 'c']);
        $blocks = $this->createStub(BlockCollectionInterface::class);
        $blocks->method('count')->willReturn(2);
        $blocks->method('valid')->willReturn(true, true, false);
        $blocks->method('current')->willReturn($firstBlock, $lastBlock);
        $blocks->method(PropertyHook::get('last'))->willReturn($lastBlock);
        $blockParser = $this->createMock(BlockParserInterface::class);
        $blockParser->expects($this->once())->method('parseBlocks')->willReturn($blocks);

        $document = new YamlDocumentParser($blockParser)->setNodeParsers($nodeParsers)->parse(
            $this->createYaml("[[&a 1],\n[&b 2, &c 3]]\n", setLength: true),
            $this->createStub(YamlDocumentCollection::class),
        );

        $this->assertInstanceOf(YamlDocument::class, $document);
        $this->assertInstanceOf(YamlFlowSequence::class, $document->data);
        $this->assertSame(
            ['a', 'b', 'c'],
            $document->data->possibleAnchors,
            'A root flow collection hands its possible anchors on to its entries, so it needs every name in the body.',
        );
    }

    public function testABodyWithoutContentBelongsToTheDocument(): void
    {
        $bodyParser = $this->createStub(NodeParserInterface::class);
        $bodyParser->method('supports')->willReturn(true);
        $bodyParser->method('willReturn')->willReturn($this->createStub(YamlNode::class)::class);
        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getIterator')->willReturn(new \ArrayIterator([$bodyParser]));

        $blocks = $this->createStub(BlockCollectionInterface::class);
        $blocks->method('count')->willReturn(0);
        $blockParser = $this->createMock(BlockParserInterface::class);
        $blockParser->expects($this->once())->method('parseBlocks')->willReturn($blocks);

        $document = new YamlDocumentParser($blockParser)->setNodeParsers($nodeParsers)->parse(
            $this->createYaml("---\n\n# c\n", setLength: true),
            $this->createStub(YamlDocumentCollection::class),
            [YamlDocumentParser::OPTION_DOCUMENT_HEADER => "---\n"],
        );

        $this->assertInstanceOf(YamlDocument::class, $document);
        $this->assertSame('', (string) $document->data->yaml, 'A body without content leaves the root node empty.');
        $this->assertSame(
            1,
            $document->format->blankLinesBehindRootNode,
            'The document should hold the blank lines of a body without content.',
        );
        $this->assertSame(
            'c',
            $document->closingComment?->text,
            'The document should hold the comment lines of a body without content.',
        );
    }

    #[DataProvider('provideTheBlockParserReadsTheRootNodeFromItsColumnCases')]
    public function testTheBlockParserReadsTheRootNodeFromItsColumn(
        string $yaml,
        string $header,
        string $expectedYaml,
        int $expectedFirstLineIndent,
    ): void {
        $bodyParser = $this->createStub(NodeParserInterface::class);
        $bodyParser->method('supports')->willReturn(true);
        $bodyParser->method('willReturn')->willReturn($this->createStub(YamlNode::class)::class);
        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getIterator')->willReturn(new \ArrayIterator([$bodyParser]));

        $blockParser = $this->createMock(BlockParserInterface::class);
        $blockParser->expects($this->once())
            ->method('parseBlocks')
            ->with(
                $this->callback(static fn (YamlReference $yaml): bool => (string) $yaml === $expectedYaml),
                $expectedFirstLineIndent,
            )
            ->willReturn($this->createStub(BlockCollectionInterface::class))
        ;

        new YamlDocumentParser($blockParser)->setNodeParsers($nodeParsers)->parse(
            $this->createYaml($yaml, setLength: true),
            $this->createStub(YamlDocumentCollection::class),
            [YamlDocumentParser::OPTION_DOCUMENT_HEADER => $header],
        );
    }

    /**
     * @return iterable<string, array{
     *     yaml: string,
     *     header: string,
     *     expectedYaml: string,
     *     expectedFirstLineIndent: int,
     * }>
     */
    public static function provideTheBlockParserReadsTheRootNodeFromItsColumnCases(): iterable
    {
        yield 'scalar' => [
            'yaml' => <<<'YAML'
                foo
                # c

                YAML,
            'header' => '',
            'expectedYaml' => "foo\n# c\n",
            'expectedFirstLineIndent' => 0,
        ];

        yield 'scalar behind the marker and an anchor' => [
            'yaml' => "--- &a foo\n",
            'header' => '--- ',
            'expectedYaml' => "&a foo\n",
            'expectedFirstLineIndent' => 4,
        ];

        yield 'literal block scalar behind the marker' => [
            'yaml' => <<<'YAML'
                --- |-
                  a
                # c

                YAML,
            'header' => '--- ',
            'expectedYaml' => "|-\n  a\n# c\n",
            'expectedFirstLineIndent' => -1,
        ];

        yield 'folded block scalar behind an anchor' => [
            'yaml' => <<<'YAML'
                --- &a >
                  a

                YAML,
            'header' => '--- ',
            'expectedYaml' => ">\n  a\n",
            'expectedFirstLineIndent' => -1,
        ];

        yield 'indented block scalar below a comment line' => [
            'yaml' => <<<'YAML'
                # c
                  |
                   a

                YAML,
            'header' => '',
            'expectedYaml' => "  |\n   a\n",
            'expectedFirstLineIndent' => -1,
        ];
    }

    /**
     * @param class-string<YamlNode<mixed>> $nodeClass
     */
    #[DataProvider('provideARootBlockCollectionGivesTheLinesBehindItToTheDocumentCases')]
    public function testARootBlockCollectionGivesTheLinesBehindItToTheDocument(string $nodeClass): void
    {
        $bodyParser = $this->createStub(NodeParserInterface::class);
        $bodyParser->method('supports')->willReturn(true);
        $bodyParser->method('willReturn')->willReturn($this->createStub($nodeClass)::class);
        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getIterator')->willReturn(new \ArrayIterator([$bodyParser]));

        $block = $this->createStub(BlockInterface::class);
        $block->method(PropertyHook::get('start'))->willReturn(0);
        $block->method(PropertyHook::get('length'))->willReturn(5);
        $blocks = $this->createStub(BlockCollectionInterface::class);
        $blocks->method('count')->willReturn(1);
        $blocks->method(PropertyHook::get('last'))->willReturn($block);
        $blockParser = $this->createMock(BlockParserInterface::class);
        $blockParser->expects($this->once())->method('parseBlocks')->willReturn($blocks);

        $document = new YamlDocumentParser($blockParser)->setNodeParsers($nodeParsers)->parse(
            $this->createYaml("a: 1\n\n# c\n", setLength: true),
            $this->createStub(YamlDocumentCollection::class),
        );

        $this->assertInstanceOf(YamlDocument::class, $document);
        $this->assertSame(
            "a: 1\n",
            (string) $document->data->yaml,
            'A root block collection should end where its last entry ends.',
        );
        $this->assertSame(
            1,
            $document->format->blankLinesBehindRootNode,
            'The document should hold the blank lines behind a root block collection.',
        );
        $this->assertSame(
            'c',
            $document->closingComment?->text,
            'The document should hold the comment lines behind a root block collection.',
        );
    }

    /**
     * @return iterable<string, array{nodeClass: class-string<YamlNode<mixed>>}>
     */
    public static function provideARootBlockCollectionGivesTheLinesBehindItToTheDocumentCases(): iterable
    {
        yield 'a mapping' => [
            'nodeClass' => YamlMapping::class,
        ];

        yield 'a sequence' => [
            'nodeClass' => YamlSequence::class,
        ];
    }

    /**
     * @param class-string<YamlNode<mixed>> $nodeClass
     */
    #[DataProvider('provideACommentBehindABareMarkerGoesToTheDocumentCases')]
    public function testACommentBehindABareMarkerGoesToTheDocument(
        string $yaml,
        string $header,
        string $nodeClass,
        ?string $expectedComment,
        string $expectedRootNode,
        DocumentFormat $expectedFormat,
    ): void {
        $bodyParser = $this->createStub(NodeParserInterface::class);
        $bodyParser->method('supports')->willReturn(true);
        $bodyParser->method('parsesUnclaimedTags')->willReturn(true);
        $bodyParser->method('willReturn')->willReturn($nodeClass);
        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getIterator')->willReturn(new \ArrayIterator([$bodyParser]));

        $document = new YamlDocumentParser($this->createBlockParser())->setNodeParsers($nodeParsers)->parse(
            $this->createYaml($yaml, setLength: true),
            $this->createStub(YamlDocumentCollection::class),
            [YamlDocumentParser::OPTION_DOCUMENT_HEADER => $header],
        );

        $this->assertInstanceOf(YamlDocument::class, $document);
        $this->assertSame(
            $expectedComment,
            $document->startMarkerTrailingComment?->text,
            'The document should hold the comment behind the marker, whatever its root node is.',
        );
        $this->assertSame(
            $expectedRootNode,
            (string) $document->data->yaml,
            'The root node should start on the line below the comment.',
        );
        $this->assertSame(
            get_object_vars($expectedFormat),
            get_object_vars($document->format),
            'The document should count the line below the comment and hold its indentation.',
        );
    }

    /**
     * @return iterable<string, array{
     *     yaml: string,
     *     header: string,
     *     nodeClass: class-string<YamlNode<mixed>>,
     *     expectedComment: null|string,
     *     expectedRootNode: string,
     *     expectedFormat: DocumentFormat,
     * }>
     */
    public static function provideACommentBehindABareMarkerGoesToTheDocumentCases(): iterable
    {
        yield 'a mapping' => [
            'yaml' => <<<'YAML'
                --- # c
                a: 1

                YAML,
            'header' => "--- # c\n",
            'nodeClass' => YamlMapping::class,
            'expectedComment' => 'c',
            'expectedRootNode' => "a: 1\n",
            'expectedFormat' => new DocumentFormat(),
        ];

        yield 'a sequence below a directive' => [
            'yaml' => <<<'YAML'
                %YAML 1.2
                --- # c
                - a

                YAML,
            'header' => "%YAML 1.2\n--- # c\n",
            'nodeClass' => YamlSequence::class,
            'expectedComment' => 'c',
            'expectedRootNode' => "- a\n",
            'expectedFormat' => new DocumentFormat(),
        ];

        yield 'an indented mapping below a comment spanning lines' => [
            'yaml' => <<<'YAML'
                ---   # c
                      # d
                  a: 1

                YAML,
            'header' => "---   # c\n",
            'nodeClass' => YamlMapping::class,
            'expectedComment' => "c\nd",
            'expectedRootNode' => "  a: 1\n",
            'expectedFormat' => new DocumentFormat()->withSpacesBeforeRootNode(2),
        ];

        yield 'a scalar, which can have a trailing comment of its own' => [
            'yaml' => <<<'YAML'
                --- # c
                foo

                YAML,
            'header' => "--- # c\n",
            'nodeClass' => YamlString::class,
            'expectedComment' => 'c',
            'expectedRootNode' => "foo\n",
            'expectedFormat' => new DocumentFormat(),
        ];

        yield 'a mapping below its tag' => [
            'yaml' => <<<'YAML'
                --- # c
                !t
                a: 1

                YAML,
            'header' => "--- # c\n",
            'nodeClass' => YamlMapping::class,
            'expectedComment' => 'c',
            'expectedRootNode' => "a: 1\n",
            'expectedFormat' => new DocumentFormat()->withLineBreaksBeforeProperties(1),
        ];

        yield 'a comment behind the tag below the marker' => [
            'yaml' => <<<'YAML'
                ---
                !t # c
                a: 1

                YAML,
            'header' => "---\n",
            'nodeClass' => YamlMapping::class,
            'expectedComment' => null,
            'expectedRootNode' => "a: 1\n",
            'expectedFormat' => new DocumentFormat()->withLineBreaksBeforeProperties(1),
        ];

        yield 'an empty root node' => [
            'yaml' => "--- # c\n",
            'header' => "--- # c\n",
            'nodeClass' => YamlNull::class,
            'expectedComment' => 'c',
            'expectedRootNode' => '',
            'expectedFormat' => new DocumentFormat(),
        ];

        yield 'an empty root node at the end of the file' => [
            'yaml' => '--- # c',
            'header' => '--- # c',
            'nodeClass' => YamlNull::class,
            'expectedComment' => 'c',
            'expectedRootNode' => '',
            'expectedFormat' => new DocumentFormat(),
        ];
    }

    public function testACommentBehindTheMarkerEndsInFrontOfTheFooter(): void
    {
        $bodyParser = $this->createStub(NodeParserInterface::class);
        $bodyParser->method('supports')->willReturn(true);
        $bodyParser->method('willReturn')->willReturn(YamlNull::class);
        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getIterator')->willReturn(new \ArrayIterator([$bodyParser]));

        $document = new YamlDocumentParser($this->createBlockParser())->setNodeParsers($nodeParsers)->parse(
            $this->createYaml("--- # c\n... # d\n", setLength: true),
            $this->createStub(YamlDocumentCollection::class),
            [
                YamlDocumentParser::OPTION_DOCUMENT_HEADER => "--- # c\n",
                YamlDocumentParser::OPTION_DOCUMENT_FOOTER => "... # d\n",
            ],
        );

        $this->assertInstanceOf(YamlDocument::class, $document);
        $this->assertSame('c', $document->startMarkerTrailingComment?->text, 'The "---" line keeps its comment.');
        $this->assertSame('d', $document->endMarkerTrailingComment?->text, 'The "..." line keeps its comment.');
    }

    /**
     * @param list<array{
     *     text: string,
     *     blankLinesBefore: int,
     *     lineComment: ?string,
     *     trailingComment: ?string,
     * }> $expectedDirectives
     */
    #[DataProvider('provideTheDirectivesAndTheLinesAboveTheMarkerAreReadCases')]
    public function testTheDirectivesAndTheLinesAboveTheMarkerAreRead(
        string $yaml,
        string $header,
        array $expectedDirectives,
        int $expectedBlankLines,
        ?string $expectedLineComment,
    ): void {
        $bodyParser = $this->createStub(NodeParserInterface::class);
        $bodyParser->method('supports')->willReturn(true);
        $bodyParser->method('willReturn')->willReturn(YamlString::class);
        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getIterator')->willReturn(new \ArrayIterator([$bodyParser]));

        $document = new YamlDocumentParser($this->createBlockParser())->setNodeParsers($nodeParsers)->parse(
            $this->createYaml($yaml, setLength: true),
            $this->createStub(YamlDocumentCollection::class),
            [YamlDocumentParser::OPTION_DOCUMENT_HEADER => $header],
        );

        $this->assertInstanceOf(YamlDocument::class, $document);
        $this->assertSame(
            $expectedDirectives,
            array_map(static fn (Directive $directive): array => [
                'text' => $directive->text,
                'blankLinesBefore' => $directive->blankLinesBefore,
                'lineComment' => $directive->lineComment?->text,
                'trailingComment' => $directive->trailingComment?->text,
            ], $document->directives),
            'Each directive should hold its text and the comments and blank lines around it.',
        );
        $this->assertSame(
            $expectedBlankLines,
            $document->format->blankLinesBeforeStartMarker,
            'The format should hold the blank lines above the "---" line.',
        );
        $this->assertSame(
            $expectedLineComment,
            $document->startMarkerLineComment?->text,
            'The document should hold the comment lines above the "---" line.',
        );
        $this->assertSame("foo\n", (string) $document->data->yaml, 'The root node should start below the marker.');
    }

    /**
     * @return iterable<string, array{
     *     yaml: string,
     *     header: string,
     *     expectedDirectives: list<array{
     *         text: string,
     *         blankLinesBefore: int,
     *         lineComment: ?string,
     *         trailingComment: ?string,
     *     }>,
     *     expectedBlankLines: int,
     *     expectedLineComment: ?string,
     * }>
     */
    public static function provideTheDirectivesAndTheLinesAboveTheMarkerAreReadCases(): iterable
    {
        yield 'a bare marker' => [
            'yaml' => "---\nfoo\n",
            'header' => "---\n",
            'expectedDirectives' => [],
            'expectedBlankLines' => 0,
            'expectedLineComment' => null,
        ];

        yield 'a comment line above the marker' => [
            'yaml' => <<<'YAML'
                # c
                ---
                foo

                YAML,
            'header' => "# c\n---\n",
            'expectedDirectives' => [],
            'expectedBlankLines' => 0,
            'expectedLineComment' => 'c',
        ];

        yield 'a comment line that holds a marker' => [
            'yaml' => <<<'YAML'
                # --- # c
                ---
                foo

                YAML,
            'header' => "# --- # c\n---\n",
            'expectedDirectives' => [],
            'expectedBlankLines' => 0,
            'expectedLineComment' => '--- # c',
        ];

        yield 'blank lines around a comment line above the marker' => [
            'yaml' => "\n# c\n\n---\nfoo\n",
            'header' => "\n# c\n\n---\n",
            'expectedDirectives' => [],
            'expectedBlankLines' => 1,
            'expectedLineComment' => 'c',
        ];

        yield 'a directive' => [
            'yaml' => <<<'YAML'
                %YAML 1.2
                ---
                foo

                YAML,
            'header' => "%YAML 1.2\n---\n",
            'expectedDirectives' => [
                ['text' => '%YAML 1.2', 'blankLinesBefore' => 0, 'lineComment' => null, 'trailingComment' => null],
            ],
            'expectedBlankLines' => 0,
            'expectedLineComment' => null,
        ];

        yield 'every line a header can hold' => [
            'yaml' => <<<'YAML'

                # License
                %YAML 1.2 # needs 1.2
                          # at least
                # Tags
                %TAG !a! tag:a.com,2026:#x

                # Production
                ---
                foo

                YAML,
            'header' => "\n# License\n%YAML 1.2 # needs 1.2\n          # at least\n# Tags\n"
                ."%TAG !a! tag:a.com,2026:#x\n\n# Production\n---\n",
            'expectedDirectives' => [
                [
                    'text' => '%YAML 1.2',
                    'blankLinesBefore' => 1,
                    'lineComment' => 'License',
                    'trailingComment' => "needs 1.2\nat least",
                ],
                [
                    'text' => '%TAG !a! tag:a.com,2026:#x',
                    'blankLinesBefore' => 0,
                    'lineComment' => 'Tags',
                    'trailingComment' => null,
                ],
            ],
            'expectedBlankLines' => 1,
            'expectedLineComment' => 'Production',
        ];

        yield 'spaces behind a directive with carriage returns' => [
            'yaml' => "%FOO  bar \r\n---\r\nfoo\n",
            'header' => "%FOO  bar \r\n---\r\n",
            'expectedDirectives' => [
                ['text' => '%FOO  bar', 'blankLinesBefore' => 0, 'lineComment' => null, 'trailingComment' => null],
            ],
            'expectedBlankLines' => 0,
            'expectedLineComment' => null,
        ];
    }

    #[DataProvider('provideTheSpacesBehindTheMarkerAreRecordedCases')]
    public function testTheSpacesBehindTheMarkerAreRecorded(
        string $yaml,
        string $header,
        DocumentFormat $expectedFormat,
    ): void {
        $bodyParser = $this->createStub(NodeParserInterface::class);
        $bodyParser->method('supports')->willReturn(true);
        $bodyParser->method('willReturn')->willReturn(YamlString::class);
        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getIterator')->willReturn(new \ArrayIterator([$bodyParser]));

        $document = new YamlDocumentParser($this->createBlockParser())->setNodeParsers($nodeParsers)->parse(
            $this->createYaml($yaml, setLength: true),
            $this->createStub(YamlDocumentCollection::class),
            [YamlDocumentParser::OPTION_DOCUMENT_HEADER => $header],
        );

        $this->assertInstanceOf(YamlDocument::class, $document);
        $this->assertSame(
            get_object_vars($expectedFormat),
            get_object_vars($document->format),
            'The format should hold the spaces between "---" and a root node on the same line.',
        );
    }

    /**
     * @return iterable<string, array{yaml: string, header: string, expectedFormat: DocumentFormat}>
     */
    public static function provideTheSpacesBehindTheMarkerAreRecordedCases(): iterable
    {
        yield 'one space' => [
            'yaml' => "--- foo\n",
            'header' => '--- ',
            'expectedFormat' => new DocumentFormat()->withLineBreaksBeforeRootNode(0),
        ];

        yield 'several spaces' => [
            'yaml' => "---   foo\n",
            'header' => '---   ',
            'expectedFormat' => new DocumentFormat()->withLineBreaksBeforeRootNode(0)->withSpacesBeforeRootNode(3),
        ];

        yield 'below a directive' => [
            'yaml' => "%YAML 1.2\n--- foo\n",
            'header' => "%YAML 1.2\n--- ",
            'expectedFormat' => new DocumentFormat()->withLineBreaksBeforeRootNode(0),
        ];

        yield 'spaces at the end of the file' => [
            'yaml' => '--- ',
            'header' => '--- ',
            'expectedFormat' => new DocumentFormat(),
        ];

        yield 'spaces at the end of the line' => [
            'yaml' => "--- \nfoo\n",
            'header' => "--- \n",
            'expectedFormat' => new DocumentFormat(),
        ];
    }

    /**
     * @param array{blankLines: int, trailingComment: ?string, closingComment: ?string} $expected
     */
    #[DataProvider('provideTheLinesOfTheEndMarkerAreReadCases')]
    public function testTheLinesOfTheEndMarkerAreRead(string $yaml, string $footer, array $expected): void
    {
        $bodyParser = $this->createStub(NodeParserInterface::class);
        $bodyParser->method('supports')->willReturn(true);
        $bodyParser->method('willReturn')->willReturn(YamlString::class);
        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getIterator')->willReturn(new \ArrayIterator([$bodyParser]));

        $document = new YamlDocumentParser($this->createBlockParser())->setNodeParsers($nodeParsers)->parse(
            $this->createYaml($yaml, setLength: true),
            $this->createStub(YamlDocumentCollection::class),
            [YamlDocumentParser::OPTION_DOCUMENT_FOOTER => $footer],
        );

        $this->assertInstanceOf(YamlDocument::class, $document);
        $this->assertSame(
            $expected,
            [
                'blankLines' => $document->format->blankLinesBehindEndMarker,
                'trailingComment' => $document->endMarkerTrailingComment?->text,
                'closingComment' => $document->endMarkerClosingComment?->text,
            ],
            'The document should hold the comments and the blank lines of its "..." line.',
        );
        $this->assertSame("foo\n", (string) $document->data->yaml, 'The root node should end above the marker.');
    }

    /**
     * @return iterable<string, array{
     *     yaml: string,
     *     footer: string,
     *     expected: array{blankLines: int, trailingComment: ?string, closingComment: ?string},
     * }>
     */
    public static function provideTheLinesOfTheEndMarkerAreReadCases(): iterable
    {
        yield 'a bare marker' => [
            'yaml' => "foo\n...\n",
            'footer' => "...\n",
            'expected' => ['blankLines' => 0, 'trailingComment' => null, 'closingComment' => null],
        ];

        yield 'a marker at the end of the file' => [
            'yaml' => "foo\n...",
            'footer' => '...',
            'expected' => ['blankLines' => 0, 'trailingComment' => null, 'closingComment' => null],
        ];

        yield 'spaces behind the marker' => [
            'yaml' => "foo\n...  \n\n",
            'footer' => "...  \n\n",
            'expected' => ['blankLines' => 1, 'trailingComment' => null, 'closingComment' => null],
        ];

        yield 'every line a footer can hold' => [
            'yaml' => <<<'YAML'
                foo
                ... # end
                    # really
                # Generated

                YAML,
            'footer' => "... # end\n    # really\n# Generated\n",
            'expected' => ['blankLines' => 0, 'trailingComment' => "end\nreally", 'closingComment' => 'Generated'],
        ];

        yield 'blank lines around the closing comment' => [
            'yaml' => "foo\n...\n\n# Generated\n\n",
            'footer' => "...\n\n# Generated\n\n",
            'expected' => ['blankLines' => 1, 'trailingComment' => null, 'closingComment' => 'Generated'],
        ];
    }

    /**
     * @param array{
     *     startMarkerLineComment: ?string,
     *     startMarkerTrailingComment: ?string,
     *     lineBreaksBeforeRootNode: int,
     *     endMarkerTrailingComment: ?string,
     *     endMarkerClosingComment: ?string,
     *     rootNode: string,
     * } $expected
     */
    #[DataProvider('provideTheDocumentReadsNothingOutsideItsYamlStringCases')]
    public function testTheDocumentReadsNothingOutsideItsYamlString(
        string $before,
        string $yaml,
        string $after,
        string $header,
        string $footer,
        array $expected,
    ): void {
        $bodyParser = $this->createStub(NodeParserInterface::class);
        $bodyParser->method('supports')->willReturn(true);
        $bodyParser->method('willReturn')->willReturn(YamlString::class);
        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getIterator')->willReturn(new \ArrayIterator([$bodyParser]));

        $document = new YamlDocumentParser($this->createBlockParser())->setNodeParsers($nodeParsers)->parse(
            new YamlReference(new YamlDataHolder($before.$yaml.$after), \strlen($before), \strlen($yaml)),
            $this->createStub(YamlDocumentCollection::class),
            [
                YamlDocumentParser::OPTION_DOCUMENT_HEADER => $header,
                YamlDocumentParser::OPTION_DOCUMENT_FOOTER => $footer,
            ],
        );

        $this->assertInstanceOf(YamlDocument::class, $document);
        $this->assertSame(
            $expected,
            [
                'startMarkerLineComment' => $document->startMarkerLineComment?->text,
                'startMarkerTrailingComment' => $document->startMarkerTrailingComment?->text,
                'lineBreaksBeforeRootNode' => $document->format->lineBreaksBeforeRootNode,
                'endMarkerTrailingComment' => $document->endMarkerTrailingComment?->text,
                'endMarkerClosingComment' => $document->endMarkerClosingComment?->text,
                'rootNode' => (string) $document->data->yaml,
            ],
            'A document in the middle of the YAML should read its markers and its root node from its own bytes only.',
        );
    }

    /**
     * @return iterable<string, array{
     *     before: string,
     *     yaml: string,
     *     after: string,
     *     header: string,
     *     footer: string,
     *     expected: array{
     *         startMarkerLineComment: ?string,
     *         startMarkerTrailingComment: ?string,
     *         lineBreaksBeforeRootNode: int,
     *         endMarkerTrailingComment: ?string,
     *         endMarkerClosingComment: ?string,
     *         rootNode: string,
     *     },
     * }>
     */
    public static function provideTheDocumentReadsNothingOutsideItsYamlStringCases(): iterable
    {
        yield 'comment lines without a header' => [
            'before' => "foo\n",
            'yaml' => "\n# c\nbar\n",
            'after' => '',
            'header' => '',
            'footer' => '',
            'expected' => [
                'startMarkerLineComment' => null,
                'startMarkerTrailingComment' => null,
                'lineBreaksBeforeRootNode' => 1,
                'endMarkerTrailingComment' => null,
                'endMarkerClosingComment' => null,
                'rootNode' => "\n# c\nbar\n",
            ],
        ];

        yield 'a root node behind the marker' => [
            'before' => "foo\n",
            'yaml' => "--- bar\n",
            'after' => '',
            'header' => '--- ',
            'footer' => '',
            'expected' => [
                'startMarkerLineComment' => null,
                'startMarkerTrailingComment' => null,
                'lineBreaksBeforeRootNode' => 0,
                'endMarkerTrailingComment' => null,
                'endMarkerClosingComment' => null,
                'rootNode' => "bar\n",
            ],
        ];

        yield 'a comment behind the marker in front of a comment line in its column' => [
            'before' => "foo\n",
            'yaml' => "--- # a\n",
            'after' => "    # b\n",
            'header' => "--- # a\n",
            'footer' => '',
            'expected' => [
                'startMarkerLineComment' => null,
                'startMarkerTrailingComment' => 'a',
                'lineBreaksBeforeRootNode' => 1,
                'endMarkerTrailingComment' => null,
                'endMarkerClosingComment' => null,
                'rootNode' => '',
            ],
        ];

        yield 'a comment behind the end marker in front of a comment line in its column' => [
            'before' => "foo\n",
            'yaml' => "bar\n... # e\n",
            'after' => "    # f\n",
            'header' => '',
            'footer' => "... # e\n",
            'expected' => [
                'startMarkerLineComment' => null,
                'startMarkerTrailingComment' => null,
                'lineBreaksBeforeRootNode' => 1,
                'endMarkerTrailingComment' => 'e',
                'endMarkerClosingComment' => null,
                'rootNode' => "bar\n",
            ],
        ];
    }

    #[DataProvider('provideDirectivesThatCanNotShareADocumentThrowCases')]
    public function testDirectivesThatCanNotShareADocumentThrow(string $header, string $expectedMessage): void
    {
        $bodyParser = $this->createStub(NodeParserInterface::class);
        $bodyParser->method('supports')->willReturn(true);
        $bodyParser->method('willReturn')->willReturn(YamlString::class);
        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getIterator')->willReturn(new \ArrayIterator([$bodyParser]));

        $parser = new YamlDocumentParser($this->createBlockParser())->setNodeParsers($nodeParsers);

        try {
            $parser->parse(
                $this->createYaml($header."foo\n", setLength: true),
                $this->createStub(YamlDocumentCollection::class),
                [YamlDocumentParser::OPTION_DOCUMENT_HEADER => $header],
            );
            $this->fail('The parser should have thrown.');
        } catch (ParserException $exception) {
            $this->assertSame(
                $expectedMessage.PHP_EOL.'"""'.PHP_EOL.$header.'"""',
                $exception->getMessage(),
                'The parser should name the conflict and show the lines above the root node.',
            );
            $this->assertInstanceOf(
                \InvalidArgumentException::class,
                $exception->getPrevious(),
                'The parser should keep the error of the document.',
            );
        }
    }

    /**
     * @return iterable<string, array{header: string, expectedMessage: string}>
     */
    public static function provideDirectivesThatCanNotShareADocumentThrowCases(): iterable
    {
        yield 'two versions' => [
            'header' => "%YAML 1.2\n%YAML 1.2\n---\n",
            'expectedMessage' => 'A YamlDocument can not have more than one %YAML directive.',
        ];

        yield 'version 2' => [
            'header' => "%YAML 2.0\n---\n",
            'expectedMessage' => 'A YamlDocument can not have the directive "%YAML 2.0", because YAML Surgeon reads '
                .'YAML 1 only.',
        ];
    }

    #[DataProvider('provideTheWhitespaceInFrontOfTheRootNodeIsRecordedCases')]
    public function testTheWhitespaceInFrontOfTheRootNodeIsRecorded(
        string $yaml,
        string $header,
        string $nodeClass,
        DocumentFormat $expectedFormat,
    ): void {
        $bodyParser = $this->createStub(NodeParserInterface::class);
        $bodyParser->method('supports')->willReturn(true);
        $bodyParser->method('parsesUnclaimedTags')->willReturn(true);
        $bodyParser->method('willReturn')->willReturn($nodeClass);
        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getIterator')->willReturn(new \ArrayIterator([$bodyParser]));

        $document = new YamlDocumentParser($this->createBlockParser())->setNodeParsers($nodeParsers)->parse(
            $this->createYaml($yaml, setLength: true),
            $this->createStub(YamlDocumentCollection::class),
            [YamlDocumentParser::OPTION_DOCUMENT_HEADER => $header],
        );

        $this->assertInstanceOf(YamlDocument::class, $document);
        $this->assertSame(
            get_object_vars($expectedFormat),
            get_object_vars($document->format),
            'The document should count the gaps in front of the root node and its properties.',
        );
    }

    /**
     * @return iterable<string, array{
     *     yaml: string,
     *     header: string,
     *     nodeClass: class-string<YamlNode<mixed>>,
     *     expectedFormat: DocumentFormat,
     * }>
     */
    public static function provideTheWhitespaceInFrontOfTheRootNodeIsRecordedCases(): iterable
    {
        yield 'a scalar behind the marker' => [
            'yaml' => "--- foo\n",
            'header' => '--- ',
            'nodeClass' => YamlString::class,
            'expectedFormat' => new DocumentFormat()->withLineBreaksBeforeRootNode(0),
        ];

        yield 'an indented scalar below the marker' => [
            'yaml' => <<<'YAML'
                ---
                  foo

                YAML,
            'header' => "---\n",
            'nodeClass' => YamlString::class,
            'expectedFormat' => new DocumentFormat()->withSpacesBeforeRootNode(2),
        ];

        yield 'a scalar below a blank line without a header' => [
            'yaml' => "\nfoo\n",
            'header' => '',
            'nodeClass' => YamlString::class,
            'expectedFormat' => new DocumentFormat()->withLineBreaksBeforeRootNode(2),
        ];

        yield 'an indented scalar below its comment lines' => [
            'yaml' => <<<'YAML'
                ---

                # c
                  foo

                YAML,
            'header' => "---\n",
            'nodeClass' => YamlString::class,
            'expectedFormat' => new DocumentFormat()
                ->withSpacesBeforeRootNode(2)
                ->withRootNodeCommentPlacement(LineCommentPlacement::IN_FRONT_OF_PROPERTIES),
        ];

        yield 'an indented scalar below its tag' => [
            'yaml' => <<<'YAML'
                --- !t
                  foo

                YAML,
            'header' => '--- ',
            'nodeClass' => YamlString::class,
            'expectedFormat' => new DocumentFormat()->withSpacesBeforeRootNode(2),
        ];

        yield 'an indented scalar below its tag and a blank line' => [
            'yaml' => "--- !t\n\n  foo\n",
            'header' => '--- ',
            'nodeClass' => YamlString::class,
            'expectedFormat' => new DocumentFormat()->withLineBreaksBeforeRootNode(2)->withSpacesBeforeRootNode(2),
        ];

        yield 'an indented scalar below its anchor and its tag' => [
            'yaml' => <<<'YAML'
                --- &a !t
                  foo

                YAML,
            'header' => '--- ',
            'nodeClass' => YamlString::class,
            'expectedFormat' => new DocumentFormat()->withSpacesBeforeRootNode(2),
        ];

        yield 'a scalar below a comment behind its tag' => [
            'yaml' => <<<'YAML'
                --- !t # c
                foo

                YAML,
            'header' => '--- ',
            'nodeClass' => YamlString::class,
            'expectedFormat' => new DocumentFormat()
                ->withLineBreaksBeforeProperties(0)
                ->withLineBreaksBeforeRootNode(0),
        ];

        yield 'a tag below the anchor on the marker line' => [
            'yaml' => <<<'YAML'
                --- &a
                !t foo

                YAML,
            'header' => '--- ',
            'nodeClass' => YamlString::class,
            'expectedFormat' => new DocumentFormat()
                ->withLineBreaksBeforeProperties(0)
                ->withLineBreaksBetweenProperties(1)
                ->withLineBreaksBeforeRootNode(0),
        ];

        yield 'a scalar below two blank lines without a header' => [
            'yaml' => "\n\nfoo\n",
            'header' => '',
            'nodeClass' => YamlString::class,
            'expectedFormat' => new DocumentFormat()->withLineBreaksBeforeRootNode(3),
        ];

        yield 'a scalar behind its tag' => [
            'yaml' => "--- !t foo\n",
            'header' => '--- ',
            'nodeClass' => YamlString::class,
            'expectedFormat' => new DocumentFormat()->withLineBreaksBeforeRootNode(0),
        ];

        yield 'an indented tag below the marker' => [
            'yaml' => <<<'YAML'
                ---

                  !t foo

                YAML,
            'header' => "---\n",
            'nodeClass' => YamlString::class,
            'expectedFormat' => new DocumentFormat()
                ->withLineBreaksBeforeProperties(2)
                ->withSpacesBeforeProperties(2)
                ->withLineBreaksBeforeRootNode(0),
        ];

        yield 'an indented mapping below the marker' => [
            'yaml' => <<<'YAML'
                ---

                # c
                  a: 1

                YAML,
            'header' => "---\n",
            'nodeClass' => YamlMapping::class,
            'expectedFormat' => new DocumentFormat()->withSpacesBeforeRootNode(2),
        ];

        yield 'an indented mapping below its tag below a blank line' => [
            'yaml' => <<<'YAML'
                ---

                  !t
                  a: 1

                YAML,
            'header' => "---\n",
            'nodeClass' => YamlMapping::class,
            'expectedFormat' => new DocumentFormat()
                ->withLineBreaksBeforeProperties(2)
                ->withSpacesBeforeProperties(2)
                ->withSpacesBeforeRootNode(2),
        ];

        yield 'an indented mapping below its tag and a blank line' => [
            'yaml' => <<<'YAML'
                --- !t

                  a: 1

                YAML,
            'header' => '--- ',
            'nodeClass' => YamlMapping::class,
            'expectedFormat' => new DocumentFormat()->withSpacesBeforeRootNode(2),
        ];

        yield 'an indented mapping below a comment behind its anchor' => [
            'yaml' => <<<'YAML'
                --- &a # c
                  a: 1

                YAML,
            'header' => '--- ',
            'nodeClass' => YamlMapping::class,
            'expectedFormat' => new DocumentFormat()->withSpacesBeforeRootNode(2),
        ];

        yield 'a mapping below its tag below a comment behind the marker' => [
            'yaml' => <<<'YAML'
                --- # c
                !t
                a: 1

                YAML,
            'header' => "--- # c\n",
            'nodeClass' => YamlMapping::class,
            'expectedFormat' => new DocumentFormat()->withLineBreaksBeforeProperties(1),
        ];

        yield 'an empty root node' => [
            'yaml' => "---\n\n",
            'header' => "---\n",
            'nodeClass' => YamlNull::class,
            'expectedFormat' => new DocumentFormat(),
        ];

        yield 'an indented tag of an empty root node below the marker' => [
            'yaml' => <<<'YAML'
                ---

                  !t

                YAML,
            'header' => "---\n",
            'nodeClass' => YamlNull::class,
            'expectedFormat' => new DocumentFormat()->withLineBreaksBeforeProperties(2)->withSpacesBeforeProperties(2),
        ];

        yield 'a scalar indented below a blank line below the marker' => [
            'yaml' => <<<'YAML'
                ---

                  foo

                YAML,
            'header' => "---\n",
            'nodeClass' => YamlString::class,
            'expectedFormat' => new DocumentFormat()->withLineBreaksBeforeRootNode(2)->withSpacesBeforeRootNode(2),
        ];

        yield 'a tag and a scalar each indented on a line of their own' => [
            'yaml' => <<<'YAML'
                ---
                  !t

                    foo

                YAML,
            'header' => "---\n",
            'nodeClass' => YamlString::class,
            'expectedFormat' => new DocumentFormat()
                ->withLineBreaksBeforeProperties(1)
                ->withSpacesBeforeProperties(2)
                ->withLineBreaksBeforeRootNode(2)
                ->withSpacesBeforeRootNode(4),
        ];

        yield 'a scalar indented below its comment lines and a blank line' => [
            'yaml' => <<<'YAML'
                ---
                # c

                  foo

                YAML,
            'header' => "---\n",
            'nodeClass' => YamlString::class,
            'expectedFormat' => new DocumentFormat()
                ->withSpacesBeforeRootNode(2)
                ->withRootNodeCommentPlacement(LineCommentPlacement::IN_FRONT_OF_PROPERTIES),
        ];

        yield 'a mapping indented below its tag on the marker line' => [
            'yaml' => <<<'YAML'
                --- !t
                  a: 1

                YAML,
            'header' => '--- ',
            'nodeClass' => YamlMapping::class,
            'expectedFormat' => new DocumentFormat()->withSpacesBeforeRootNode(2),
        ];
    }

    #[DataProvider('provideACommentAboveTheRootTagIsRecordedCases')]
    public function testACommentAboveTheRootTagIsRecorded(
        string $yaml,
        string $header,
        string $nodeClass,
        DocumentFormat $expectedFormat,
    ): void {
        $bodyParser = $this->createStub(NodeParserInterface::class);
        $bodyParser->method('supports')->willReturn(true);
        $bodyParser->method('parsesUnclaimedTags')->willReturn(true);
        $bodyParser->method('willReturn')->willReturn($nodeClass);
        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getIterator')->willReturn(new \ArrayIterator([$bodyParser]));

        $document = new YamlDocumentParser($this->createBlockParser())->setNodeParsers($nodeParsers)->parse(
            $this->createYaml($yaml, setLength: true),
            $this->createStub(YamlDocumentCollection::class),
            [YamlDocumentParser::OPTION_DOCUMENT_HEADER => $header],
        );

        $this->assertInstanceOf(YamlDocument::class, $document);
        $this->assertSame(
            get_object_vars($expectedFormat),
            get_object_vars($document->format),
            'The document should record the comment lines in front of the properties and the gaps around them.',
        );
        $this->assertSame('c', $document->data->lineComment?->text, 'The root node should hold the comment.');
    }

    /**
     * @return iterable<string, array{
     *     yaml: string,
     *     header: string,
     *     nodeClass: class-string<YamlNode<mixed>>,
     *     expectedFormat: DocumentFormat,
     * }>
     */
    public static function provideACommentAboveTheRootTagIsRecordedCases(): iterable
    {
        yield 'an indented scalar below the marker' => [
            'yaml' => <<<'YAML'
                ---

                # c

                  !t
                  foo

                YAML,
            'header' => "---\n",
            'nodeClass' => YamlString::class,
            'expectedFormat' => new DocumentFormat()
                ->withLineBreaksBeforeProperties(1)
                ->withSpacesBeforeProperties(2)
                ->withSpacesBeforeRootNode(2)
                ->withRootNodeCommentPlacement(LineCommentPlacement::IN_FRONT_OF_PROPERTIES),
        ];

        yield 'a mapping without a header' => [
            'yaml' => <<<'YAML'
                # c
                !t
                a: 1

                YAML,
            'header' => '',
            'nodeClass' => YamlMapping::class,
            'expectedFormat' => new DocumentFormat()
                ->withLineBreaksBeforeProperties(1)
                ->withRootNodeCommentPlacement(LineCommentPlacement::IN_FRONT_OF_PROPERTIES),
        ];
    }

    public function testACommentAboveTheAnchorOfTheRootNodeStandsInFrontOfItsProperties(): void
    {
        $bodyParser = $this->createStub(NodeParserInterface::class);
        $bodyParser->method('supports')->willReturn(true);
        $bodyParser->method('willReturn')->willReturn(YamlString::class);
        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getIterator')->willReturn(new \ArrayIterator([$bodyParser]));

        $document = new YamlDocumentParser($this->createBlockParser())->setNodeParsers($nodeParsers)->parse(
            $this->createYaml("---\n# c\n&a foo\n", setLength: true),
            $this->createStub(YamlDocumentCollection::class),
            [YamlDocumentParser::OPTION_DOCUMENT_HEADER => "---\n"],
        );

        $this->assertInstanceOf(YamlDocument::class, $document);
        $this->assertSame(
            'a',
            $document->data->anchor?->name,
            'The anchor below the comment belongs to the root node.',
        );
        $this->assertSame(
            LineCommentPlacement::IN_FRONT_OF_PROPERTIES,
            $document->format->rootNodeCommentPlacement,
            'The comment lines above the anchor should stand in front of the properties.',
        );
    }

    public function testTheRootNodeBelowACommentBehindTheMarkerEndsInFrontOfTheFooter(): void
    {
        $bodyParser = $this->createStub(NodeParserInterface::class);
        $bodyParser->method('supports')->willReturn(true);
        $bodyParser->method('willReturn')->willReturn(YamlMapping::class);
        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getIterator')->willReturn(new \ArrayIterator([$bodyParser]));

        $document = new YamlDocumentParser($this->createBlockParser())->setNodeParsers($nodeParsers)->parse(
            $this->createYaml("--- # c\na: 1\n...\n", setLength: true),
            $this->createStub(YamlDocumentCollection::class),
            [
                YamlDocumentParser::OPTION_DOCUMENT_HEADER => "--- # c\n",
                YamlDocumentParser::OPTION_DOCUMENT_FOOTER => "...\n",
            ],
        );

        $this->assertInstanceOf(YamlDocument::class, $document);
        $this->assertSame("a: 1\n", (string) $document->data->yaml, 'The root node should end in front of the footer.');
    }

    /**
     * Returns a block parser that reads the whole YAML string it gets as one block, so no lines follow the root node.
     */
    private function createBlockParser(): BlockParserInterface
    {
        $blockParser = $this->createStub(BlockParserInterface::class);
        $blockParser->method('parseBlocks')->willReturnCallback(
            function (YamlReference $yaml): BlockCollectionInterface {
                $block = $this->createStub(BlockInterface::class);
                $block->method(PropertyHook::get('start'))->willReturn($yaml->start);
                $block->method(PropertyHook::get('length'))->willReturn($yaml->length);
                $blocks = $this->createStub(BlockCollectionInterface::class);
                $blocks->method('count')->willReturn(1);
                $blocks->method(PropertyHook::get('last'))->willReturn($block);

                return $blocks;
            },
        );

        return $blockParser;
    }
}
