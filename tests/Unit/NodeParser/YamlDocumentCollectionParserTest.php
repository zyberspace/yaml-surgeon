<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\NodeParser;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Enum\LineBreak;
use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Format\DocumentCollectionFormat;
use YamlSurgeon\Format\DocumentFormat;
use YamlSurgeon\Node\YamlDocument;
use YamlSurgeon\Node\YamlDocumentCollection;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\NodeParser\DefaultPriority;
use YamlSurgeon\NodeParser\NodeParserCollection;
use YamlSurgeon\NodeParser\NodeParserInterface;
use YamlSurgeon\NodeParser\YamlDocumentCollectionParser;
use YamlSurgeon\NodeParser\YamlDocumentParser;
use YamlSurgeon\YamlDataHolder;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversClass(YamlDocumentCollectionParser::class)]
#[UsesClass(DocumentCollectionFormat::class)]
#[UsesClass(YamlDocument::class)]
#[UsesClass(YamlDocumentCollection::class)]
#[UsesClass(ParserException::class)]
#[UsesClass(YamlDataHolder::class)]
#[UsesClass(YamlReference::class)]
final class YamlDocumentCollectionParserTest extends TestCase
{
    use CreateYamlTrait;

    public function testImplementsNodeParserInterface(): void
    {
        $this->assertInstanceOf(NodeParserInterface::class, new YamlDocumentCollectionParser());
    }

    public function testGetPriority(): void
    {
        $this->assertSame(
            DefaultPriority::DOCUMENT_COLLECTION_PARSER,
            new YamlDocumentCollectionParser()->getPriority(),
        );
    }

    public function testSupportsShouldAlwaysReturnFalse(): void
    {
        // @phpstan-ignore method.impossibleType
        $this->assertFalse(new YamlDocumentCollectionParser()->supports($this->createStub(YamlReference::class)));
    }

    public function testWillReturn(): void
    {
        $this->assertSame(YamlDocumentCollection::class, new YamlDocumentCollectionParser()->willReturn());
    }

    public function testParsesUnclaimedTags(): void
    {
        $this->assertFalse(
            new YamlDocumentCollectionParser()->parsesUnclaimedTags(),
            'The parser is reached through getParser() alone, so it should take no unclaimed tag.',
        );
    }

    public function testParseThrowsErrorWhenGivenAParent(): void
    {
        $this->expectException(ParserException::class);
        $this->expectExceptionMessageIs('YamlDocumentCollection can not have a parent but parser was given one.');

        new YamlDocumentCollectionParser()->parse(
            $this->createStub(YamlReference::class),
            $this->createStub(YamlNode::class),
        );
    }

    public function testParseThrowsErrorIfNodeParsersAreNotSet(): void
    {
        $this->expectException(ParserException::class);
        $this->expectExceptionMessageIs('YamlDocumentCollectionParser requires the node parser collection to be set.');

        new YamlDocumentCollectionParser()->parse($this->createStub(YamlReference::class));
    }

    /**
     * @param string[] $expectedHeaders
     * @param string[] $expectedFooters
     */
    #[DataProvider('provideDocumentSplittingCases')]
    public function testDocumentSplitting(string $yaml, array $expectedHeaders, array $expectedFooters): void
    {
        $parsedHeaders = [];
        $parsedFooters = [];
        $documentData = $this->createStub(YamlNode::class);
        $documentParser = $this->createStub(NodeParserInterface::class);
        $documentParser->method('willReturn')->willReturn(YamlDocument::class);
        $documentParser->method('parse')->willReturnCallback(
            function (YamlReference $yaml, ?YamlNode $parent, mixed $options) use (
                &$parsedHeaders,
                &$parsedFooters,
                $documentData,
            ): YamlNode {
                $this->assertIsArray($options);
                $this->assertInstanceOf(
                    YamlDocumentCollection::class,
                    $parent,
                    'A document is parsed with the collection it belongs to as its parent.',
                );
                $parsedHeaders[] = $options[YamlDocumentParser::OPTION_DOCUMENT_HEADER];
                $parsedFooters[] = $options[YamlDocumentParser::OPTION_DOCUMENT_FOOTER];

                return new YamlDocument(
                    $documentData,
                    format: $this->createStub(DocumentFormat::class),
                    parent: $parent,
                );
            },
        );
        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getParser')->willReturn($documentParser);

        $documents = new YamlDocumentCollectionParser()
            ->setNodeParsers($nodeParsers)
            ->parse($this->createYaml($yaml))
        ;

        $this->assertInstanceOf(YamlDocumentCollection::class, $documents);

        foreach ($documents as $document) {
            $this->assertSame($documentData, $document->data);
        }

        $this->assertSame($expectedHeaders, $parsedHeaders, 'Every document has to be handed its own header.');
        $this->assertSame($expectedFooters, $parsedFooters, 'Every document has to be handed its own footer.');
    }

    /**
     * @return iterable<string, array{yaml: string, expectedHeaders: string[], expectedFooters: string[]}>
     */
    public static function provideDocumentSplittingCases(): iterable
    {
        yield 'no marker at all' => [
            'yaml' => "foo: bar\n",
            'expectedHeaders' => [''],
            'expectedFooters' => [''],
        ];

        yield 'leading marker' => [
            'yaml' => <<<'YAML'
                ---
                foo: bar

                YAML,
            'expectedHeaders' => ["---\n"],
            'expectedFooters' => [''],
        ];

        yield 'content before the first marker is its own document' => [
            'yaml' => <<<'YAML'
                foo: bar
                ---
                baz: qux

                YAML,
            'expectedHeaders' => ['', "---\n"],
            'expectedFooters' => ['', ''],
        ];

        yield 'front matter' => [
            'yaml' => <<<'YAML'
                ---
                title: x
                ---
                # Heading

                YAML,
            'expectedHeaders' => ["---\n", "---\n"],
            'expectedFooters' => ['', ''],
        ];

        yield 'directives belong to the following document' => [
            'yaml' => <<<'YAML'
                %YAML 1.2
                ---
                foo: bar

                YAML,
            'expectedHeaders' => ["%YAML 1.2\n---\n"],
            'expectedFooters' => [''],
        ];

        // A run of several directives has to be kept whole and has to start at the *first* of them
        yield 'a run of several directives' => [
            'yaml' => <<<'YAML'
                %YAML 1.2
                %TAG !e! tag:example.com,2000:
                ---
                foo: bar

                YAML,
            'expectedHeaders' => ["%YAML 1.2\n%TAG !e! tag:example.com,2000:\n---\n"],
            'expectedFooters' => [''],
        ];

        yield 'a run of several directives after another document' => [
            'yaml' => <<<'YAML'
                a: 1
                ...
                %YAML 1.2
                %TAG !e! tag:example.com,2000:
                ---
                b: 2

                YAML,
            'expectedHeaders' => ['', "%YAML 1.2\n%TAG !e! tag:example.com,2000:\n---\n"],
            'expectedFooters' => ["...\n", ''],
        ];

        yield 'each document carries its own directives' => [
            'yaml' => <<<'YAML'
                %YAML 1.2
                ---
                a: 1
                ...
                %YAML 1.2
                ---
                b: 2

                YAML,
            'expectedHeaders' => ["%YAML 1.2\n---\n", "%YAML 1.2\n---\n"],
            'expectedFooters' => ["...\n", ''],
        ];

        yield 'a directive run that is not followed by a marker is ordinary content' => [
            'yaml' => <<<'YAML'
                %YAML 1.2
                foo: bar
                ---
                baz: qux

                YAML,
            'expectedHeaders' => ['', "---\n"],
            'expectedFooters' => ['', ''],
        ];

        yield 'a blank line before a marker still splits' => [
            'yaml' => <<<'YAML'
                a: 1

                ---
                b: 2

                YAML,
            'expectedHeaders' => ['', "---\n"],
            'expectedFooters' => ['', ''],
        ];

        yield 'a comment in front of the first marker joins its header' => [
            'yaml' => <<<'YAML'
                # c
                ---
                a: 1

                YAML,
            'expectedHeaders' => ["# c\n---\n"],
            'expectedFooters' => [''],
        ];

        yield 'an indented comment in front of the first marker joins its header' => [
            'yaml' => <<<'YAML'
                  # c
                ---
                a: 1

                YAML,
            'expectedHeaders' => ["  # c\n---\n"],
            'expectedFooters' => [''],
        ];

        yield 'a blank line in front of the first marker joins its header' => [
            'yaml' => "\n---\na: 1\n",
            'expectedHeaders' => ["\n---\n"],
            'expectedFooters' => [''],
        ];

        yield 'a comment after an end marker joins the header of the next document' => [
            'yaml' => <<<'YAML'
                a: 1
                ...
                # c
                ---
                b: 2

                YAML,
            'expectedHeaders' => ['', "# c\n---\n"],
            'expectedFooters' => ["...\n", ''],
        ];

        yield 'a comment after content stays with that content' => [
            'yaml' => <<<'YAML'
                a: 1
                # c
                ---
                b: 2

                YAML,
            'expectedHeaders' => ['', "---\n"],
            'expectedFooters' => ['', ''],
        ];

        yield 'a comment between a directive and the marker' => [
            'yaml' => <<<'YAML'
                %YAML 1.2
                # c
                ---
                a: 1

                YAML,
            'expectedHeaders' => ["%YAML 1.2\n# c\n---\n"],
            'expectedFooters' => [''],
        ];

        yield 'a comment in front of a directive' => [
            'yaml' => <<<'YAML'
                # c
                %YAML 1.2
                ---
                a: 1

                YAML,
            'expectedHeaders' => ["# c\n%YAML 1.2\n---\n"],
            'expectedFooters' => [''],
        ];

        yield 'a comment after content and in front of directives stays with that content' => [
            'yaml' => <<<'YAML'
                a: 1
                # c
                %YAML 1.2
                %TAG !e! tag:example.com,2000:
                ---
                b: 2

                YAML,
            'expectedHeaders' => ['', "%YAML 1.2\n%TAG !e! tag:example.com,2000:\n---\n"],
            'expectedFooters' => ['', ''],
        ];

        yield 'a comment without a marker is ordinary content' => [
            'yaml' => "# c\n",
            'expectedHeaders' => [''],
            'expectedFooters' => [''],
        ];

        yield 'a trailing end marker does not open an empty document' => [
            'yaml' => <<<'YAML'
                a: 1
                ...

                YAML,
            'expectedHeaders' => [''],
            'expectedFooters' => ["...\n"],
        ];

        yield 'a comment after the last end marker joins its footer' => [
            'yaml' => <<<'YAML'
                a: 1
                ...
                # c

                YAML,
            'expectedHeaders' => [''],
            'expectedFooters' => ["...\n# c\n"],
        ];

        yield 'a blank line after the last end marker joins its footer' => [
            'yaml' => "a: 1\n...\n\n",
            'expectedHeaders' => [''],
            'expectedFooters' => ["...\n\n"],
        ];

        yield 'a directive after the last end marker is ordinary content' => [
            'yaml' => <<<'YAML'
                a: 1
                ...
                # c
                %YAML 1.2

                YAML,
            'expectedHeaders' => ['', ''],
            'expectedFooters' => ["...\n", ''],
        ];

        yield 'two end markers' => [
            'yaml' => <<<'YAML'
                a: 1
                ...
                b: 2
                ...

                YAML,
            'expectedHeaders' => ['', ''],
            'expectedFooters' => ["...\n", "...\n"],
        ];

        yield 'carriage returns are handled' => [
            'yaml' => "---\r\nfoo: bar\r\n",
            'expectedHeaders' => ["---\r\n"],
            'expectedFooters' => [''],
        ];

        yield 'a marker may carry a comment' => [
            'yaml' => <<<'YAML'
                --- # a comment
                foo: bar

                YAML,
            'expectedHeaders' => ["--- # a comment\n"],
            'expectedFooters' => [''],
        ];

        yield 'a marker may have trailing whitespace' => [
            'yaml' => "--- \nfoo: bar\n",
            'expectedHeaders' => ["--- \n"],
            'expectedFooters' => [''],
        ];

        yield 'content behind a marker starts the document' => [
            'yaml' => <<<'YAML'
                --- foo
                bar

                YAML,
            'expectedHeaders' => ['--- '],
            'expectedFooters' => [''],
        ];

        yield 'every space behind the marker belongs to the header' => [
            'yaml' => "---   foo\n",
            'expectedHeaders' => ['---   '],
            'expectedFooters' => [''],
        ];

        yield 'content behind a marker with carriage returns' => [
            'yaml' => "--- foo\r\n",
            'expectedHeaders' => ['--- '],
            'expectedFooters' => [''],
        ];

        yield 'a comment behind a marker after content does not keep it in the header' => [
            'yaml' => "--- foo # c\n",
            'expectedHeaders' => ['--- '],
            'expectedFooters' => [''],
        ];

        yield 'a marker behind a comment on the marker line is part of that comment' => [
            'yaml' => "--- # c --- foo\n",
            'expectedHeaders' => ["--- # c --- foo\n"],
            'expectedFooters' => [''],
        ];

        yield 'content behind a marker with directives' => [
            'yaml' => <<<'YAML'
                %YAML 1.2
                --- foo

                YAML,
            'expectedHeaders' => ["%YAML 1.2\n--- "],
            'expectedFooters' => [''],
        ];

        yield 'content behind a marker after another document' => [
            'yaml' => <<<'YAML'
                a: 1
                --- [1, 2]

                YAML,
            'expectedHeaders' => ['', '--- '],
            'expectedFooters' => ['', ''],
        ];

        yield 'an end marker may carry a comment' => [
            'yaml' => <<<'YAML'
                a: 1
                ... # a comment

                YAML,
            'expectedHeaders' => [''],
            'expectedFooters' => ["... # a comment\n"],
        ];

        yield 'an end marker may have trailing whitespace' => [
            'yaml' => "a: 1\n... \n",
            'expectedHeaders' => [''],
            'expectedFooters' => ["... \n"],
        ];

        // YAML requires whitespace or the end of the line after a marker, so none of the following are markers
        yield 'a comment glued to the marker' => [
            'yaml' => "---# c\n",
            'expectedHeaders' => [''],
            'expectedFooters' => [''],
        ];

        yield 'four dashes' => [
            'yaml' => "----\n",
            'expectedHeaders' => [''],
            'expectedFooters' => [''],
        ];

        yield 'text glued to the marker' => [
            'yaml' => "---foo\n",
            'expectedHeaders' => [''],
            'expectedFooters' => [''],
        ];

        yield 'an indented marker' => [
            'yaml' => <<<'YAML'
                foo:
                  ---

                YAML,
            'expectedHeaders' => [''],
            'expectedFooters' => [''],
        ];

        yield 'four dots' => [
            'yaml' => "....\n",
            'expectedHeaders' => [''],
            'expectedFooters' => [''],
        ];

        yield 'a byte order mark in front of a marker' => [
            'yaml' => "\xEF\xBB\xBF---\nfoo: bar\n",
            'expectedHeaders' => ["---\n"],
            'expectedFooters' => [''],
        ];

        yield 'a byte order mark in front of a comment above a marker' => [
            'yaml' => "\xEF\xBB\xBF# c\n---\nfoo: bar\n",
            'expectedHeaders' => ["# c\n---\n"],
            'expectedFooters' => [''],
        ];

        yield 'a byte order mark in front of a directive' => [
            'yaml' => "\xEF\xBB\xBF%YAML 1.2\n---\nfoo: bar\n",
            'expectedHeaders' => ["%YAML 1.2\n---\n"],
            'expectedFooters' => [''],
        ];

        yield 'a percent sign that is not at the start of a line' => [
            'yaml' => "foo: 50%\n",
            'expectedHeaders' => [''],
            'expectedFooters' => [''],
        ];
    }

    /**
     * @param string[] $expectedSlices
     */
    #[DataProvider('provideEachDocumentCoversExactlyItsOwnSourceRegionCases')]
    public function testEachDocumentCoversExactlyItsOwnSourceRegion(string $yaml, array $expectedSlices): void
    {
        $documentParser = $this->createStub(NodeParserInterface::class);
        $documentParser->method('willReturn')->willReturn($this->createStub(YamlDocument::class)::class);
        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getParser')->willReturn($documentParser);

        $documents = new YamlDocumentCollectionParser()
            ->setNodeParsers($nodeParsers)
            ->parse($this->createYaml($yaml))
        ;

        $this->assertInstanceOf(YamlDocumentCollection::class, $documents);

        $slices = [];
        foreach ($documents as $document) {
            $this->assertNotNull($document->yaml);
            $slices[] = (string) $document->yaml;
        }

        $this->assertSame($expectedSlices, $slices, 'Every document has to cover its own region only.');
        $this->assertSame(
            $yaml,
            ($documents->format->hasByteOrderMark ? "\xEF\xBB\xBF" : '').implode('', $slices),
            'The byte order mark and the documents have to tile the source exactly, or bytes would be lost when '
                .'dumping.',
        );
    }

    /**
     * @return iterable<string, array{yaml: string, expectedSlices: string[]}>
     */
    public static function provideEachDocumentCoversExactlyItsOwnSourceRegionCases(): iterable
    {
        yield 'front matter' => [
            'yaml' => <<<'YAML'
                ---
                title: x
                ---
                # Heading

                Body.

                YAML,
            'expectedSlices' => ["---\ntitle: x\n", "---\n# Heading\n\nBody.\n"],
        ];

        yield 'directives and end markers' => [
            'yaml' => <<<'YAML'
                %YAML 1.2
                ---
                a: 1
                ...
                %YAML 1.2
                ---
                b: 2

                YAML,
            'expectedSlices' => ["%YAML 1.2\n---\na: 1\n...\n", "%YAML 1.2\n---\nb: 2\n"],
        ];

        yield 'a document between two others covers only its own region' => [
            'yaml' => <<<'YAML'
                a: 1
                ---
                b: 2
                ---
                c: 3

                YAML,
            'expectedSlices' => ["a: 1\n", "---\nb: 2\n", "---\nc: 3\n"],
        ];

        yield 'comments around end markers' => [
            'yaml' => <<<'YAML'
                # c
                ---
                a: 1
                ...
                # d
                ---
                b: 2
                ...
                # e

                YAML,
            'expectedSlices' => ["# c\n---\na: 1\n...\n", "# d\n---\nb: 2\n...\n# e\n"],
        ];

        yield 'directives after content' => [
            'yaml' => <<<'YAML'
                a: 1
                # c
                %YAML 1.2
                %TAG !e! tag:example.com,2000:
                ---
                b: 2

                YAML,
            'expectedSlices' => ["a: 1\n# c\n", "%YAML 1.2\n%TAG !e! tag:example.com,2000:\n---\nb: 2\n"],
        ];

        yield 'trailing blank lines stay with the last document' => [
            'yaml' => "a: 1\n---\nb: 2\n\n\n",
            'expectedSlices' => ["a: 1\n", "---\nb: 2\n\n\n"],
        ];

        // An empty document is a valid null document (YAML spec 9.1.2) and the PHP YAML extension reports one for each
        // of the following, so its bytes have to be preserved even though there is nothing to parse in it yet
        yield 'two empty documents' => [
            'yaml' => <<<'YAML'
                ---
                ---

                YAML,
            'expectedSlices' => ["---\n", "---\n"],
        ];

        yield 'empty document then a value' => [
            'yaml' => <<<'YAML'
                ---
                ---
                b: 2

                YAML,
            'expectedSlices' => ["---\n", "---\nb: 2\n"],
        ];

        yield 'value then an empty document' => [
            'yaml' => <<<'YAML'
                a: 1
                ---

                YAML,
            'expectedSlices' => ["a: 1\n", "---\n"],
        ];

        yield 'a byte order mark in front of content' => [
            'yaml' => "\xEF\xBB\xBFa: 1\n",
            'expectedSlices' => ["a: 1\n"],
        ];

        yield 'a byte order mark in front of a marker' => [
            'yaml' => "\xEF\xBB\xBF---\na: 1\n---\nb: 2\n",
            'expectedSlices' => ["---\na: 1\n", "---\nb: 2\n"],
        ];

        yield 'a byte order mark alone' => [
            'yaml' => "\xEF\xBB\xBF",
            'expectedSlices' => [''],
        ];

        yield 'marker and end marker only' => [
            'yaml' => <<<'YAML'
                ---
                ...

                YAML,
            'expectedSlices' => ["---\n...\n"],
        ];
    }

    public function testAnEmptyStreamHoldsOneEmptyDocument(): void
    {
        $documentParser = $this->createStub(NodeParserInterface::class);
        $documentParser->method('willReturn')->willReturn($this->createStub(YamlDocument::class)::class);
        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getParser')->willReturn($documentParser);

        $documents = new YamlDocumentCollectionParser()
            ->setNodeParsers($nodeParsers)
            ->parse($this->createYaml(''))
        ;

        $this->assertInstanceOf(YamlDocumentCollection::class, $documents);
        $this->assertCount(1, $documents, 'A stream without any bytes holds one empty document.');
        $this->assertSame('', (string) $documents[0]->yaml, 'The empty document should cover no bytes.');
    }

    #[DataProvider('provideTheFirstLineBreakDecidesTheFormatCases')]
    public function testTheFirstLineBreakDecidesTheFormat(string $yaml, LineBreak $expectedLineBreak): void
    {
        $documentParser = $this->createStub(NodeParserInterface::class);
        $documentParser->method('willReturn')->willReturn($this->createStub(YamlDocument::class)::class);
        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getParser')->willReturn($documentParser);

        $documents = new YamlDocumentCollectionParser()
            ->setNodeParsers($nodeParsers)
            ->parse($this->createYaml($yaml))
        ;

        $this->assertInstanceOf(YamlDocumentCollection::class, $documents);
        $this->assertSame(
            $expectedLineBreak,
            $documents->format->lineBreak,
            'The collection should be written with the line break of its first line.',
        );
    }

    /**
     * @return iterable<string, array{yaml: string, expectedLineBreak: LineBreak}>
     */
    public static function provideTheFirstLineBreakDecidesTheFormatCases(): iterable
    {
        yield 'line feed' => [
            'yaml' => "a: 1\nb: 2\n",
            'expectedLineBreak' => LineBreak::LF,
        ];

        yield 'carriage return and line feed' => [
            'yaml' => "a: 1\r\nb: 2\r\n",
            'expectedLineBreak' => LineBreak::CRLF,
        ];

        yield 'line feed in front of a carriage return and line feed' => [
            'yaml' => "a: 1\nb: 2\r\n",
            'expectedLineBreak' => LineBreak::LF,
        ];

        yield 'carriage return and line feed in front of a line feed' => [
            'yaml' => "a: 1\r\nb: 2\n",
            'expectedLineBreak' => LineBreak::CRLF,
        ];

        yield 'carriage return and line feed in front of a last line without one' => [
            'yaml' => "a: 1\r\nb: 2",
            'expectedLineBreak' => LineBreak::CRLF,
        ];

        yield 'no line break' => [
            'yaml' => 'a: 1',
            'expectedLineBreak' => LineBreak::LF,
        ];

        yield 'empty stream' => [
            'yaml' => '',
            'expectedLineBreak' => LineBreak::LF,
        ];
    }

    #[DataProvider('provideTheByteOrderMarkIsRecordedCases')]
    public function testTheByteOrderMarkIsRecorded(string $yaml, bool $expectedHasByteOrderMark): void
    {
        $documentParser = $this->createStub(NodeParserInterface::class);
        $documentParser->method('willReturn')->willReturn($this->createStub(YamlDocument::class)::class);
        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getParser')->willReturn($documentParser);

        $documents = new YamlDocumentCollectionParser()
            ->setNodeParsers($nodeParsers)
            ->parse($this->createYaml($yaml))
        ;

        $this->assertInstanceOf(YamlDocumentCollection::class, $documents);
        $this->assertSame(
            $expectedHasByteOrderMark,
            $documents->format->hasByteOrderMark,
            'The collection should record whether the file starts with a byte order mark.',
        );
    }

    /**
     * @return iterable<string, array{yaml: string, expectedHasByteOrderMark: bool}>
     */
    public static function provideTheByteOrderMarkIsRecordedCases(): iterable
    {
        yield 'a byte order mark' => [
            'yaml' => "\xEF\xBB\xBFa: 1\n",
            'expectedHasByteOrderMark' => true,
        ];

        yield 'no byte order mark' => [
            'yaml' => "a: 1\n",
            'expectedHasByteOrderMark' => false,
        ];

        yield 'a character that starts like the byte order mark' => [
            'yaml' => "\xEF\xBB\xBEa: 1\n",
            'expectedHasByteOrderMark' => false,
        ];

        yield 'a byte order mark on the second line' => [
            'yaml' => "a: 1\n\xEF\xBB\xBFb: 2\n",
            'expectedHasByteOrderMark' => false,
        ];

        yield 'an empty file' => [
            'yaml' => '',
            'expectedHasByteOrderMark' => false,
        ];
    }

    #[DataProvider('provideAFileThatIsNoUtf8ThrowsCases')]
    public function testAFileThatIsNoUtf8Throws(string $yaml, string $expectedMessage): void
    {
        $documentParser = $this->createStub(NodeParserInterface::class);
        $documentParser->method('willReturn')->willReturn($this->createStub(YamlDocument::class)::class);
        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getParser')->willReturn($documentParser);

        $this->expectException(ParserException::class);
        $this->expectExceptionMessageIs($expectedMessage);

        new YamlDocumentCollectionParser()->setNodeParsers($nodeParsers)->parse($this->createYaml($yaml));
    }

    /**
     * @return iterable<string, array{yaml: string, expectedMessage: string}>
     */
    public static function provideAFileThatIsNoUtf8ThrowsCases(): iterable
    {
        $message = 'The YAML is encoded in %s, but YAML Surgeon reads UTF-8 only.';

        yield 'UTF-32BE with a byte order mark' => [
            'yaml' => "\x00\x00\xFE\xFF\x00\x00\x00a",
            'expectedMessage' => \sprintf($message, 'UTF-32BE'),
        ];

        yield 'UTF-32BE' => [
            'yaml' => "\x00\x00\x00a",
            'expectedMessage' => \sprintf($message, 'UTF-32BE'),
        ];

        yield 'UTF-32LE with a byte order mark' => [
            'yaml' => "\xFF\xFE\x00\x00a\x00\x00\x00",
            'expectedMessage' => \sprintf($message, 'UTF-32LE'),
        ];

        yield 'UTF-32LE' => [
            'yaml' => "a\x00\x00\x00:\x00\x00\x00",
            'expectedMessage' => \sprintf($message, 'UTF-32LE'),
        ];

        yield 'UTF-16BE with a byte order mark' => [
            'yaml' => "\xFE\xFF\x00a",
            'expectedMessage' => \sprintf($message, 'UTF-16BE'),
        ];

        yield 'UTF-16BE' => [
            'yaml' => "\x00a\x00:",
            'expectedMessage' => \sprintf($message, 'UTF-16BE'),
        ];

        yield 'UTF-16LE with a byte order mark' => [
            'yaml' => "\xFF\xFEa\x00",
            'expectedMessage' => \sprintf($message, 'UTF-16LE'),
        ];

        yield 'UTF-16LE' => [
            'yaml' => "a\x00:\x00",
            'expectedMessage' => \sprintf($message, 'UTF-16LE'),
        ];

        yield 'UTF-16LE of a single character' => [
            'yaml' => "a\x00",
            'expectedMessage' => \sprintf($message, 'UTF-16LE'),
        ];

        yield 'an invalid byte on the first line' => [
            'yaml' => "a: \xC3x\n",
            'expectedMessage' => 'The YAML is not valid UTF-8 on line 1.',
        ];

        yield 'an invalid byte on the third line' => [
            'yaml' => "a: ä\nb: 2\nc: \xFF\n",
            'expectedMessage' => 'The YAML is not valid UTF-8 on line 3.',
        ];

        yield 'a character cut off by the end of the file' => [
            'yaml' => "a: 1\nb: \xC3",
            'expectedMessage' => 'The YAML is not valid UTF-8 on line 2.',
        ];
    }

    public function testValidUtf8IsRead(): void
    {
        $documentParser = $this->createStub(NodeParserInterface::class);
        $documentParser->method('willReturn')->willReturn($this->createStub(YamlDocument::class)::class);
        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getParser')->willReturn($documentParser);

        $documents = new YamlDocumentCollectionParser()
            ->setNodeParsers($nodeParsers)
            ->parse($this->createYaml("a: ä\nb: 😀\n"))
        ;

        $this->assertInstanceOf(YamlDocumentCollection::class, $documents);
        $this->assertCount(1, $documents, 'Characters of more than one byte are valid UTF-8.');
    }

    public function testDocumentsAreParentedToTheCollectionAndStayLazy(): void
    {
        $documentParser = $this->createStub(NodeParserInterface::class);
        $documentParser->method('willReturn')->willReturn($this->createStub(YamlDocument::class)::class);
        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getParser')->willReturn($documentParser);

        $documents = new YamlDocumentCollectionParser()
            ->setNodeParsers($nodeParsers)
            ->parse($this->createYaml("a: 1\n---\nb: 2\n"))
        ;

        $this->assertInstanceOf(YamlDocumentCollection::class, $documents);

        foreach ($documents as $document) {
            $this->assertSame($documents, $document->parent, 'The collection is the parent of every document.');
            $this->assertTrue(
                new \ReflectionClass($document)->isUninitializedLazyObject($document),
                'A document is only parsed once it is touched, which is what makes front matter work.',
            );
        }
    }

    #[DataProvider('provideInvalidMarkerThrowsErrorCases')]
    public function testInvalidMarkerThrowsError(string $yaml, string $expectedMessage): void
    {
        $documentParser = $this->createStub(NodeParserInterface::class);
        $documentParser->method('willReturn')->willReturn($this->createStub(YamlDocument::class)::class);
        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getParser')->willReturn($documentParser);

        $this->expectException(ParserException::class);
        $this->expectExceptionMessageIs($expectedMessage);

        new YamlDocumentCollectionParser()->setNodeParsers($nodeParsers)->parse($this->createYaml($yaml));
    }

    /**
     * @return iterable<string, array{yaml: string, expectedMessage: string}>
     */
    public static function provideInvalidMarkerThrowsErrorCases(): iterable
    {
        yield 'content after an end marker' => [
            'yaml' => <<<'YAML'
                foo: bar
                ... junk

                YAML,
            'expectedMessage' => 'Invalid YAML document marker "... junk".',
        ];
    }
}
