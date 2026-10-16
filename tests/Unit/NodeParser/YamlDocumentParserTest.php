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
use YamlSurgeon\Format\DocumentFormat;
use YamlSurgeon\Node\Anchor;
use YamlSurgeon\Node\Comment;
use YamlSurgeon\Node\Tag;
use YamlSurgeon\Node\YamlDocument;
use YamlSurgeon\Node\YamlDocumentCollection;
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
#[UsesClass(Comment::class)]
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
    #[DataProvider('provideDocumentChildNodeYamlIsReturnedWithoutHeaderAndFooterCases')]
    public function testDocumentChildNodeYamlIsReturnedWithoutHeaderAndFooter(
        string $yaml,
        array $options,
        string $expectedHeader,
        string $expectedFooter,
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
            $expectedHeader,
            $document->documentHeader,
            'Document header should be what was passed via the parser options.',
        );
        $this->assertSame(
            $expectedFooter,
            $document->documentFooter,
            'Document footer should be what was passed via the parser options.',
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
     *     expectedHeader: string,
     *     expectedFooter: string,
     *     expectedBody: string,
     * }>
     */
    public static function provideDocumentChildNodeYamlIsReturnedWithoutHeaderAndFooterCases(): iterable
    {
        yield 'neither' => [
            'yaml' => "foo: bar\n",
            'options' => [],
            'expectedHeader' => '',
            'expectedFooter' => '',
            'expectedBody' => "foo: bar\n",
        ];

        yield 'header only' => [
            'yaml' => "---\nfoo: bar\n",
            'options' => [
                YamlDocumentParser::OPTION_DOCUMENT_HEADER => "---\n",
            ],
            'expectedHeader' => "---\n",
            'expectedFooter' => '',
            'expectedBody' => "foo: bar\n",
        ];

        yield 'footer only' => [
            'yaml' => "foo: bar\n...\n",
            'options' => [
                YamlDocumentParser::OPTION_DOCUMENT_FOOTER => "...\n",
            ],
            'expectedHeader' => '',
            'expectedFooter' => "...\n",
            'expectedBody' => "foo: bar\n",
        ];

        yield 'both' => [
            'yaml' => "%YAML 1.2\n---\nfoo: bar\n...\n",
            'options' => [
                YamlDocumentParser::OPTION_DOCUMENT_HEADER => "%YAML 1.2\n---\n",
                YamlDocumentParser::OPTION_DOCUMENT_FOOTER => "...\n",
            ],
            'expectedHeader' => "%YAML 1.2\n---\n",
            'expectedFooter' => "...\n",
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
        $this->assertSame('', $document->documentHeader);
        $this->assertSame('', $document->documentFooter);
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

    public function testNullOptionsFallBackToAnEmptyString(): void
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
        $this->assertSame('', $document->documentHeader, 'A null header option is treated as no header.');
        $this->assertSame('', $document->documentFooter, 'A null footer option is treated as no footer.');
    }

    public function testTheDocumentBodyIsOfferedTheTagCut(): void
    {
        $bodyParser = $this->createStub(NodeParserInterface::class);
        $bodyParser->method('supports')->willReturn(true);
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

    #[DataProvider('provideAnAnchorIsOnlyCutOnTheLineOfTheMarkerCases')]
    public function testAnAnchorIsOnlyCutOnTheLineOfTheMarker(
        string $yaml,
        string $header,
        ?string $expectedAnchor,
        string $expectedBody,
    ): void {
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
        $this->assertSame($expectedAnchor, $document->data->anchor?->name, 'The body has the expected anchor.');
        $this->assertSame($expectedBody, (string) $document->data->yaml, 'The body has to start behind its anchor.');
    }

    /**
     * @return iterable<string, array{yaml: string, header: string, expectedAnchor: null|string, expectedBody: string}>
     */
    public static function provideAnAnchorIsOnlyCutOnTheLineOfTheMarkerCases(): iterable
    {
        yield 'behind the marker' => [
            'yaml' => "--- &a x\n",
            'header' => '--- ',
            'expectedAnchor' => 'a',
            'expectedBody' => "x\n",
        ];

        yield 'below the marker' => [
            'yaml' => "---\n&a x\n",
            'header' => "---\n",
            'expectedAnchor' => null,
            'expectedBody' => "&a x\n",
        ];

        yield 'without a marker' => [
            'yaml' => "&a x\n",
            'header' => '',
            'expectedAnchor' => null,
            'expectedBody' => "&a x\n",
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
        string $expectedBlankLines,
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
            $document->closingComment?->comment,
            'The document should hold the comment lines behind the root node.',
        );
    }

    /**
     * @return iterable<string, array{
     *     yaml: string,
     *     header: string,
     *     footer: string,
     *     expectedRootNode: string,
     *     expectedBlankLines: string,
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
            'expectedBlankLines' => '',
            'expectedComment' => null,
        ];

        yield 'blank lines' => [
            'yaml' => "[1, 2]\n\n\n",
            'header' => '',
            'footer' => '',
            'expectedRootNode' => "[1, 2]\n",
            'expectedBlankLines' => "\n\n",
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
            'expectedBlankLines' => '',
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
            'expectedBlankLines' => "\n",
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
            $document->closingComment?->comment,
            'The comment lines behind the root node should end where the document ends.',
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
            "\n",
            $document->format->blankLinesBehindRootNode,
            'The document should hold the blank lines of a body without content.',
        );
        $this->assertSame(
            'c',
            $document->closingComment?->comment,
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
            "\n",
            $document->format->blankLinesBehindRootNode,
            'The document should hold the blank lines behind a root block collection.',
        );
        $this->assertSame(
            'c',
            $document->closingComment?->comment,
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
    #[DataProvider('provideACommentBehindABareMarkerGoesToARootBlockCollectionOrAnEmptyRootNodeCases')]
    public function testACommentBehindABareMarkerGoesToARootBlockCollectionOrAnEmptyRootNode(
        string $yaml,
        string $header,
        string $nodeClass,
        string $expectedHeader,
        string $expectedComment,
        string $expectedRootNode,
        string $expectedWhitespaceAfterHeader,
    ): void {
        $bodyParser = $this->createStub(NodeParserInterface::class);
        $bodyParser->method('supports')->willReturn(true);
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
            $expectedHeader,
            $document->documentHeader,
            'The header should end where the comment starts.',
        );
        $this->assertSame(
            $expectedComment,
            $document->data->trailingComment?->comment,
            'The root node should hold the comment behind the marker as its trailing comment.',
        );
        $this->assertSame(
            $expectedRootNode,
            (string) $document->data->yaml,
            'The root node should start on the line below the comment.',
        );
        $this->assertSame(
            $expectedWhitespaceAfterHeader,
            $document->format->whitespaceAfterHeader,
            'The document should hold the line break behind the comment and the indentation of the line below it.',
        );
    }

    /**
     * @return iterable<string, array{
     *     yaml: string,
     *     header: string,
     *     nodeClass: class-string<YamlNode<mixed>>,
     *     expectedHeader: string,
     *     expectedComment: string,
     *     expectedRootNode: string,
     *     expectedWhitespaceAfterHeader: string,
     * }>
     */
    public static function provideACommentBehindABareMarkerGoesToARootBlockCollectionOrAnEmptyRootNodeCases(): iterable
    {
        yield 'a mapping' => [
            'yaml' => <<<'YAML'
                --- # c
                a: 1

                YAML,
            'header' => "--- # c\n",
            'nodeClass' => YamlMapping::class,
            'expectedHeader' => '---',
            'expectedComment' => 'c',
            'expectedRootNode' => "a: 1\n",
            'expectedWhitespaceAfterHeader' => "\n",
        ];

        yield 'a sequence below a directive' => [
            'yaml' => <<<'YAML'
                %YAML 1.2
                --- # c
                - a

                YAML,
            'header' => "%YAML 1.2\n--- # c\n",
            'nodeClass' => YamlSequence::class,
            'expectedHeader' => "%YAML 1.2\n---",
            'expectedComment' => 'c',
            'expectedRootNode' => "- a\n",
            'expectedWhitespaceAfterHeader' => "\n",
        ];

        yield 'an indented mapping below a comment spanning lines' => [
            'yaml' => <<<'YAML'
                ---   # c
                      # d
                  a: 1

                YAML,
            'header' => "---   # c\n",
            'nodeClass' => YamlMapping::class,
            'expectedHeader' => '---',
            'expectedComment' => "c\nd",
            'expectedRootNode' => "  a: 1\n",
            'expectedWhitespaceAfterHeader' => "\n  ",
        ];

        yield 'an empty root node' => [
            'yaml' => "--- # c\n",
            'header' => "--- # c\n",
            'nodeClass' => YamlNull::class,
            'expectedHeader' => '---',
            'expectedComment' => 'c',
            'expectedRootNode' => '',
            'expectedWhitespaceAfterHeader' => '',
        ];

        yield 'an empty root node at the end of the file' => [
            'yaml' => '--- # c',
            'header' => '--- # c',
            'nodeClass' => YamlNull::class,
            'expectedHeader' => '---',
            'expectedComment' => 'c',
            'expectedRootNode' => '',
            'expectedWhitespaceAfterHeader' => '',
        ];
    }

    /**
     * @param class-string<YamlNode<mixed>> $nodeClass
     */
    #[DataProvider('provideTheHeaderKeepsACommentBehindTheMarkerCases')]
    public function testTheHeaderKeepsACommentBehindTheMarker(
        string $yaml,
        string $header,
        string $nodeClass,
        string $expectedHeader,
        string $expectedRootNode,
    ): void {
        $bodyParser = $this->createStub(NodeParserInterface::class);
        $bodyParser->method('supports')->willReturn(true);
        $bodyParser->method('willReturn')->willReturn($nodeClass);
        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getIterator')->willReturn(new \ArrayIterator([$bodyParser]));

        $document = new YamlDocumentParser($this->createBlockParser())->setNodeParsers($nodeParsers)->parse(
            $this->createYaml($yaml, setLength: true),
            $this->createStub(YamlDocumentCollection::class),
            [YamlDocumentParser::OPTION_DOCUMENT_HEADER => $header],
        );

        $this->assertInstanceOf(YamlDocument::class, $document);
        $this->assertSame($expectedHeader, $document->documentHeader, 'The header should keep the comment.');
        $this->assertSame(
            $expectedRootNode,
            (string) $document->data->yaml,
            'The root node should start below the header.',
        );
    }

    /**
     * @return iterable<string, array{
     *     yaml: string,
     *     header: string,
     *     nodeClass: class-string<YamlNode<mixed>>,
     *     expectedHeader: string,
     *     expectedRootNode: string,
     * }>
     */
    public static function provideTheHeaderKeepsACommentBehindTheMarkerCases(): iterable
    {
        yield 'a mapping below a comment line holding a marker' => [
            'yaml' => <<<'YAML'
                # --- # c
                a: 1

                YAML,
            'header' => "# --- # c\n",
            'nodeClass' => YamlMapping::class,
            'expectedHeader' => "# --- # c\n",
            'expectedRootNode' => "a: 1\n",
        ];

        yield 'a scalar, which can have a trailing comment of its own' => [
            'yaml' => <<<'YAML'
                --- # c
                foo

                YAML,
            'header' => "--- # c\n",
            'nodeClass' => YamlString::class,
            'expectedHeader' => "--- # c\n",
            'expectedRootNode' => "foo\n",
        ];

        yield 'a mapping below a comment line that is no marker' => [
            'yaml' => <<<'YAML'
                # --- # c
                ---
                a: 1

                YAML,
            'header' => "# --- # c\n---\n",
            'nodeClass' => YamlMapping::class,
            'expectedHeader' => "# --- # c\n---\n",
            'expectedRootNode' => "a: 1\n",
        ];
    }

    #[DataProvider('provideTheWhitespaceInFrontOfTheRootNodeIsRecordedCases')]
    public function testTheWhitespaceInFrontOfTheRootNodeIsRecorded(
        string $yaml,
        string $header,
        string $nodeClass,
        string $expectedWhitespaceAfterHeader,
        string $expectedWhitespaceBeforeRootNode,
    ): void {
        $bodyParser = $this->createStub(NodeParserInterface::class);
        $bodyParser->method('supports')->willReturn(true);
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
            $expectedWhitespaceAfterHeader,
            $document->format->whitespaceAfterHeader,
            'The document should hold the whitespace between the header and the root node or its properties.',
        );
        $this->assertSame(
            $expectedWhitespaceBeforeRootNode,
            $document->format->whitespaceBeforeRootNode,
            'The document should hold the whitespace in front of a root node below its properties or comment lines.',
        );
    }

    /**
     * @return iterable<string, array{
     *     yaml: string,
     *     header: string,
     *     nodeClass: class-string<YamlNode<mixed>>,
     *     expectedWhitespaceAfterHeader: string,
     *     expectedWhitespaceBeforeRootNode: string,
     * }>
     */
    public static function provideTheWhitespaceInFrontOfTheRootNodeIsRecordedCases(): iterable
    {
        yield 'a scalar behind the marker' => [
            'yaml' => "--- foo\n",
            'header' => '--- ',
            'nodeClass' => YamlString::class,
            'expectedWhitespaceAfterHeader' => '',
            'expectedWhitespaceBeforeRootNode' => '',
        ];

        yield 'an indented scalar below the marker' => [
            'yaml' => <<<'YAML'
                ---
                  foo

                YAML,
            'header' => "---\n",
            'nodeClass' => YamlString::class,
            'expectedWhitespaceAfterHeader' => '  ',
            'expectedWhitespaceBeforeRootNode' => '',
        ];

        yield 'a scalar below a blank line without a header' => [
            'yaml' => "\nfoo\n",
            'header' => '',
            'nodeClass' => YamlString::class,
            'expectedWhitespaceAfterHeader' => "\n",
            'expectedWhitespaceBeforeRootNode' => '',
        ];

        yield 'an indented scalar below its comment lines' => [
            'yaml' => <<<'YAML'
                ---

                # c
                  foo

                YAML,
            'header' => "---\n",
            'nodeClass' => YamlString::class,
            'expectedWhitespaceAfterHeader' => '',
            'expectedWhitespaceBeforeRootNode' => '  ',
        ];

        yield 'an indented scalar below its tag' => [
            'yaml' => <<<'YAML'
                --- !t
                  foo

                YAML,
            'header' => '--- ',
            'nodeClass' => YamlString::class,
            'expectedWhitespaceAfterHeader' => '',
            'expectedWhitespaceBeforeRootNode' => '  ',
        ];

        yield 'an indented scalar below its tag and a blank line' => [
            'yaml' => "--- !t\n\n  foo\n",
            'header' => '--- ',
            'nodeClass' => YamlString::class,
            'expectedWhitespaceAfterHeader' => '',
            'expectedWhitespaceBeforeRootNode' => "\n  ",
        ];

        yield 'an indented scalar below its anchor and its tag' => [
            'yaml' => <<<'YAML'
                --- &a !t
                  foo

                YAML,
            'header' => '--- ',
            'nodeClass' => YamlString::class,
            'expectedWhitespaceAfterHeader' => '',
            'expectedWhitespaceBeforeRootNode' => '  ',
        ];

        yield 'a scalar below two blank lines without a header' => [
            'yaml' => "\n\nfoo\n",
            'header' => '',
            'nodeClass' => YamlString::class,
            'expectedWhitespaceAfterHeader' => "\n\n",
            'expectedWhitespaceBeforeRootNode' => '',
        ];

        yield 'a scalar behind its tag' => [
            'yaml' => "--- !t foo\n",
            'header' => '--- ',
            'nodeClass' => YamlString::class,
            'expectedWhitespaceAfterHeader' => '',
            'expectedWhitespaceBeforeRootNode' => '',
        ];

        yield 'an indented tag below the marker' => [
            'yaml' => <<<'YAML'
                ---

                  !t foo

                YAML,
            'header' => "---\n",
            'nodeClass' => YamlString::class,
            'expectedWhitespaceAfterHeader' => "\n  ",
            'expectedWhitespaceBeforeRootNode' => '',
        ];

        yield 'an indented mapping below the marker' => [
            'yaml' => <<<'YAML'
                ---

                # c
                  a: 1

                YAML,
            'header' => "---\n",
            'nodeClass' => YamlMapping::class,
            'expectedWhitespaceAfterHeader' => '  ',
            'expectedWhitespaceBeforeRootNode' => '',
        ];

        yield 'an indented mapping below its tag below a blank line' => [
            'yaml' => <<<'YAML'
                ---

                  !t
                  a: 1

                YAML,
            'header' => "---\n",
            'nodeClass' => YamlMapping::class,
            'expectedWhitespaceAfterHeader' => "\n  ",
            'expectedWhitespaceBeforeRootNode' => '  ',
        ];

        yield 'an indented mapping below its tag and a blank line' => [
            'yaml' => <<<'YAML'
                --- !t

                  a: 1

                YAML,
            'header' => '--- ',
            'nodeClass' => YamlMapping::class,
            'expectedWhitespaceAfterHeader' => '',
            'expectedWhitespaceBeforeRootNode' => '  ',
        ];

        yield 'an indented mapping below a comment behind its anchor' => [
            'yaml' => <<<'YAML'
                --- &a # c
                  a: 1

                YAML,
            'header' => '--- ',
            'nodeClass' => YamlMapping::class,
            'expectedWhitespaceAfterHeader' => '',
            'expectedWhitespaceBeforeRootNode' => '  ',
        ];

        yield 'a mapping below its tag below a comment behind the marker' => [
            'yaml' => <<<'YAML'
                --- # c
                !t
                a: 1

                YAML,
            'header' => "--- # c\n",
            'nodeClass' => YamlMapping::class,
            'expectedWhitespaceAfterHeader' => "\n",
            'expectedWhitespaceBeforeRootNode' => '',
        ];

        yield 'an empty root node' => [
            'yaml' => "---\n\n",
            'header' => "---\n",
            'nodeClass' => YamlNull::class,
            'expectedWhitespaceAfterHeader' => '',
            'expectedWhitespaceBeforeRootNode' => '',
        ];
    }

    #[DataProvider('provideACommentAboveTheRootTagIsRecordedCases')]
    public function testACommentAboveTheRootTagIsRecorded(
        string $yaml,
        string $header,
        string $nodeClass,
        string $expectedWhitespaceAfterHeader,
        string $expectedWhitespaceBeforeRootNode,
    ): void {
        $bodyParser = $this->createStub(NodeParserInterface::class);
        $bodyParser->method('supports')->willReturn(true);
        $bodyParser->method('willReturn')->willReturn($nodeClass);
        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getIterator')->willReturn(new \ArrayIterator([$bodyParser]));

        $document = new YamlDocumentParser($this->createBlockParser())->setNodeParsers($nodeParsers)->parse(
            $this->createYaml($yaml, setLength: true),
            $this->createStub(YamlDocumentCollection::class),
            [YamlDocumentParser::OPTION_DOCUMENT_HEADER => $header],
        );

        $this->assertInstanceOf(YamlDocument::class, $document);
        $this->assertTrue(
            $document->format->isRootNodeCommentInFrontOfProperties,
            'The document should record that the comment lines stand in front of the properties.',
        );
        $this->assertSame(
            $expectedWhitespaceAfterHeader,
            $document->format->whitespaceAfterHeader,
            'The document should hold the indentation of the properties below the comment lines.',
        );
        $this->assertSame(
            $expectedWhitespaceBeforeRootNode,
            $document->format->whitespaceBeforeRootNode,
            'The document should hold the whitespace in front of the root node below its properties.',
        );
        $this->assertSame('c', $document->data->lineComment?->comment, 'The root node should hold the comment.');
    }

    /**
     * @return iterable<string, array{
     *     yaml: string,
     *     header: string,
     *     nodeClass: class-string<YamlNode<mixed>>,
     *     expectedWhitespaceAfterHeader: string,
     *     expectedWhitespaceBeforeRootNode: string,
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
            'expectedWhitespaceAfterHeader' => '  ',
            'expectedWhitespaceBeforeRootNode' => '  ',
        ];

        yield 'a mapping without a header' => [
            'yaml' => <<<'YAML'
                # c
                !t
                a: 1

                YAML,
            'header' => '',
            'nodeClass' => YamlMapping::class,
            'expectedWhitespaceAfterHeader' => '',
            'expectedWhitespaceBeforeRootNode' => '',
        ];
    }

    #[DataProvider('provideTheDocumentRecordsWhereTheCommentOfARootCollectionStoodCases')]
    public function testTheDocumentRecordsWhereTheCommentOfARootCollectionStood(
        string $yaml,
        string $header,
        bool $expectedBehindMarker,
    ): void {
        $bodyParser = $this->createStub(NodeParserInterface::class);
        $bodyParser->method('supports')->willReturn(true);
        $bodyParser->method('willReturn')->willReturn(YamlMapping::class);
        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getIterator')->willReturn(new \ArrayIterator([$bodyParser]));

        $document = new YamlDocumentParser($this->createBlockParser())->setNodeParsers($nodeParsers)->parse(
            $this->createYaml($yaml, setLength: true),
            $this->createStub(YamlDocumentCollection::class),
            [YamlDocumentParser::OPTION_DOCUMENT_HEADER => $header],
        );

        $this->assertInstanceOf(YamlDocument::class, $document);
        $this->assertSame(
            $expectedBehindMarker,
            $document->format->isRootNodeTrailingCommentBehindMarker,
            'The document should record whether the comment stood behind the marker or behind the tag.',
        );
        $this->assertSame('c', $document->data->trailingComment?->comment, 'The root node should hold the comment.');
    }

    /**
     * @return iterable<string, array{yaml: string, header: string, expectedBehindMarker: bool}>
     */
    public static function provideTheDocumentRecordsWhereTheCommentOfARootCollectionStoodCases(): iterable
    {
        yield 'behind the marker above the tag' => [
            'yaml' => <<<'YAML'
                --- # c
                !t
                a: 1

                YAML,
            'header' => "--- # c\n",
            'expectedBehindMarker' => true,
        ];

        yield 'behind the tag below the marker' => [
            'yaml' => <<<'YAML'
                ---
                !t # c
                a: 1

                YAML,
            'header' => "---\n",
            'expectedBehindMarker' => false,
        ];

        yield 'behind the tag without a marker' => [
            'yaml' => <<<'YAML'
                !t # c
                a: 1

                YAML,
            'header' => '',
            'expectedBehindMarker' => false,
        ];
    }

    public function testACommentAboveAnAnchorBelowTheMarkerStaysWithTheRootNode(): void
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
        $this->assertFalse(
            $document->format->isRootNodeCommentInFrontOfProperties,
            'Below the marker, "&a" is no anchor, so the comment stands in front of the root node itself.',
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

    #[DataProvider('provideTheRootNodeBelowACommentBehindTheMarkerIsDetectedPastItsTagCases')]
    public function testTheRootNodeBelowACommentBehindTheMarkerIsDetectedPastItsTag(
        string $yaml,
        string $expectedHeader,
    ): void {
        $mappingParser = $this->createStub(NodeParserInterface::class);
        $mappingParser->method('supports')->willReturnCallback(
            static fn (YamlReference $yaml): bool => !\in_array(
                substr(trim($yaml->firstLine ?? ''), 0, 1),
                ['&', '!'],
                true,
            ),
        );
        $mappingParser->method('willReturn')->willReturn(YamlMapping::class);
        $stringParser = $this->createStub(NodeParserInterface::class);
        $stringParser->method('supports')->willReturn(true);
        $stringParser->method('willReturn')->willReturn(YamlString::class);
        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getIterator')->willReturnCallback(
            static fn (): \ArrayIterator => new \ArrayIterator([$mappingParser, $stringParser]),
        );

        $document = new YamlDocumentParser($this->createBlockParser())->setNodeParsers($nodeParsers)->parse(
            $this->createYaml($yaml, setLength: true),
            $this->createStub(YamlDocumentCollection::class),
            [YamlDocumentParser::OPTION_DOCUMENT_HEADER => "--- # c\n"],
        );

        $this->assertInstanceOf(YamlDocument::class, $document);
        $this->assertSame(
            $expectedHeader,
            $document->documentHeader,
            'The comment behind the marker should move to a mapping below a tag, but not past an anchor.',
        );
    }

    /**
     * @return iterable<string, array{yaml: string, expectedHeader: string}>
     */
    public static function provideTheRootNodeBelowACommentBehindTheMarkerIsDetectedPastItsTagCases(): iterable
    {
        yield 'a mapping below its tag' => [
            'yaml' => <<<'YAML'
                --- # c
                !t
                a: 1

                YAML,
            'expectedHeader' => '---',
        ];

        yield 'an anchor, which can not stand below the marker' => [
            'yaml' => <<<'YAML'
                --- # c
                &a
                a: 1

                YAML,
            'expectedHeader' => "--- # c\n",
        ];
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
