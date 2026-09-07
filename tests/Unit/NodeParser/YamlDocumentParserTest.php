<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\NodeParser;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Node\Tag;
use YamlSurgeon\Node\YamlDocument;
use YamlSurgeon\Node\YamlDocumentCollection;
use YamlSurgeon\Node\YamlNode;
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
#[UsesClass(Tag::class)]
#[UsesClass(YamlDocument::class)]
#[UsesClass(ParserException::class)]
#[UsesClass(YamlDataHolder::class)]
#[UsesClass(YamlReference::class)]
final class YamlDocumentParserTest extends TestCase
{
    use CreateYamlTrait;

    public function testImplementsNodeParserInterface(): void
    {
        $this->assertInstanceOf(NodeParserInterface::class, new YamlDocumentParser());
    }

    public function testGetPriority(): void
    {
        $this->assertSame(DefaultPriority::DOCUMENT_PARSER, new YamlDocumentParser()->getPriority());
    }

    public function testSupportsShouldAlwaysReturnFalse(): void
    {
        // @phpstan-ignore method.impossibleType
        $this->assertFalse(new YamlDocumentParser()->supports($this->createStub(YamlReference::class)));
    }

    public function testWillReturn(): void
    {
        $this->assertSame(YamlDocument::class, new YamlDocumentParser()->willReturn());
    }

    public function testParseThrowsErrorIfProvidedYamlReferenceHasNoLength(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'YamlDocumentParser requires the length of yaml reference to be set.',
        );

        new YamlDocumentParser()->parse(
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

        new YamlDocumentParser()->parse($this->createYaml('Not relevant', setLength: true), $parent);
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

        $parser = new YamlDocumentParser()->setNodeParsers($nodeParsers);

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

        $document = new YamlDocumentParser()->setNodeParsers($nodeParsers)->parse(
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

        $document = new YamlDocumentParser()->setNodeParsers($nodeParsers)->parse(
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

        new YamlDocumentParser()->parse(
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

        new YamlDocumentParser()->parse(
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

        $document = new YamlDocumentParser()->setNodeParsers($nodeParsers)->parse(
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

        $parser = new YamlDocumentParser()->setNodeParsers($nodeParsers);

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
}
