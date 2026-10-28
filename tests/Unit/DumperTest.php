<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Dumper;
use YamlSurgeon\DumpOptions;
use YamlSurgeon\Enum\ChompingIndicator;
use YamlSurgeon\Enum\LineBreak;
use YamlSurgeon\Exception\DumperException;
use YamlSurgeon\Format\DocumentCollectionFormat;
use YamlSurgeon\Format\StringFormat;
use YamlSurgeon\Node\Anchor;
use YamlSurgeon\Node\Comment;
use YamlSurgeon\Node\Directive;
use YamlSurgeon\Node\Tag;
use YamlSurgeon\Node\YamlDocument;
use YamlSurgeon\Node\YamlDocumentCollection;
use YamlSurgeon\Node\YamlFlowMappingKeyValuePair;
use YamlSurgeon\Node\YamlFlowMappingMergeKey;
use YamlSurgeon\Node\YamlFlowSequenceItem;
use YamlSurgeon\Node\YamlMapping;
use YamlSurgeon\Node\YamlMappingKeyValuePair;
use YamlSurgeon\Node\YamlMappingMergeKey;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlNull;
use YamlSurgeon\Node\YamlSequence;
use YamlSurgeon\Node\YamlSequenceItem;
use YamlSurgeon\Node\YamlString;
use YamlSurgeon\NodeDumper\DirectiveDumperInterface;
use YamlSurgeon\NodeDumper\NodeDumperCollection;
use YamlSurgeon\NodeDumper\NodeDumperInterface;
use YamlSurgeon\Tests\Support\InMemoryFileWrapper;
use YamlSurgeon\YamlDataHolder;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversClass(Dumper::class)]
#[CoversClass(DumperException::class)]
#[UsesClass(Anchor::class)]
#[UsesClass(DocumentCollectionFormat::class)]
#[UsesClass(DumpOptions::class)]
#[UsesClass(StringFormat::class)]
#[UsesClass(Tag::class)]
#[UsesClass(YamlDataHolder::class)]
#[UsesClass(YamlReference::class)]
final class DumperTest extends TestCase
{
    #[DataProvider('provideForceRecreateCases')]
    public function testAsStringJoinsTheChunksOfTheNodeDumper(bool $forceRecreate): void
    {
        $documents = $this->createStub(YamlDocumentCollection::class);
        $reflection = new \ReflectionObject($documents);
        $reflection->getProperty('parent')->setValue($documents, null);
        $reflection->getProperty('format')->setRawValue($documents, new DocumentCollectionFormat());

        $nodeDumper = $this->createMock(NodeDumperInterface::class);
        $nodeDumper->expects($this->once())
            ->method('dump')
            ->with($documents, new DumpOptions(forceRecreate: $forceRecreate))
            ->willReturn(["foo: bar\n", "---\n", "baz: qux\n"])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())
            ->method('getDumper')
            ->with($documents::class)
            ->willReturn($nodeDumper)
        ;

        $this->assertSame(
            "foo: bar\n---\nbaz: qux\n",
            new Dumper($nodeDumpers)->asString($documents, forceRecreate: $forceRecreate),
            'The dumper should join the chunks the node dumper yields.',
        );
    }

    #[DataProvider('provideForceRecreateCases')]
    public function testWriteFileWritesTheChunksOfTheNodeDumper(bool $forceRecreate): void
    {
        $filename = tempnam(sys_get_temp_dir(), 'DumperTest');
        $documents = $this->createStub(YamlDocumentCollection::class);
        $reflection = new \ReflectionObject($documents);
        $reflection->getProperty('parent')->setValue($documents, null);
        $reflection->getProperty('format')->setRawValue($documents, new DocumentCollectionFormat());

        $nodeDumper = $this->createMock(NodeDumperInterface::class);
        $nodeDumper->expects($this->once())
            ->method('dump')
            ->with($documents, new DumpOptions(forceRecreate: $forceRecreate))
            ->willReturn(["foo: bar\n", "---\n", "baz: qux\n"])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())
            ->method('getDumper')
            ->with($documents::class)
            ->willReturn($nodeDumper)
        ;

        new Dumper($nodeDumpers)->writeFile($documents, $filename, forceRecreate: $forceRecreate);

        $this->assertSame(
            "foo: bar\n---\nbaz: qux\n",
            file_get_contents($filename),
            'The file should hold the chunks the node dumper yields.',
        );

        unlink($filename);
    }

    /**
     * @return iterable<string, array{forceRecreate: bool}>
     */
    public static function provideForceRecreateCases(): iterable
    {
        yield 'copy unchanged nodes' => [
            'forceRecreate' => false,
        ];

        yield 'regenerate every node' => [
            'forceRecreate' => true,
        ];
    }

    #[DataProvider('provideEveryLineEndsWithTheLineBreakOfTheDocumentCollectionCases')]
    public function testEveryLineEndsWithTheLineBreakOfTheDocumentCollection(
        LineBreak $lineBreak,
        string $expectedYaml,
    ): void {
        $documents = $this->createStub(YamlDocumentCollection::class);
        $reflection = new \ReflectionObject($documents);
        $reflection->getProperty('parent')->setValue($documents, null);
        $reflection->getProperty('format')->setRawValue(
            $documents,
            new DocumentCollectionFormat()->withLineBreak($lineBreak),
        );

        $nodeDumper = $this->createStub(NodeDumperInterface::class);
        $nodeDumper->method('dump')->willReturn(["a: 1\r\n", "b:\n  - 2\r\n", "\n"]);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($nodeDumper);

        $this->assertSame(
            $expectedYaml,
            new Dumper($nodeDumpers)->asString($documents),
            'Every line should end with the line break of the document collection, the copied lines included.',
        );
    }

    /**
     * @return iterable<string, array{lineBreak: LineBreak, expectedYaml: string}>
     */
    public static function provideEveryLineEndsWithTheLineBreakOfTheDocumentCollectionCases(): iterable
    {
        yield 'line feeds' => ['lineBreak' => LineBreak::LF, 'expectedYaml' => "a: 1\nb:\n  - 2\n\n"];

        yield 'carriage returns and line feeds' => [
            'lineBreak' => LineBreak::CRLF,
            'expectedYaml' => "a: 1\r\nb:\r\n  - 2\r\n\r\n",
        ];
    }

    public function testAsStringDoesNotRegenerateByDefault(): void
    {
        $documents = $this->createStub(YamlDocumentCollection::class);
        $reflection = new \ReflectionObject($documents);
        $reflection->getProperty('parent')->setValue($documents, null);
        $reflection->getProperty('format')->setRawValue($documents, new DocumentCollectionFormat()
            ->withLineBreak(LineBreak::CRLF));

        $nodeDumper = $this->createMock(NodeDumperInterface::class);
        $nodeDumper->expects($this->once())
            ->method('dump')
            ->with($documents, new DumpOptions())
            ->willReturn([])
        ;

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($nodeDumper);

        new Dumper($nodeDumpers)->asString($documents);
    }

    public function testANodeBelowADocumentCollectionIsDumpedWithItsLineBreak(): void
    {
        $documents = $this->createStub(YamlDocumentCollection::class);
        $reflection = new \ReflectionObject($documents);
        $reflection->getProperty('parent')->setValue($documents, null);
        $reflection->getProperty('format')->setRawValue($documents, new DocumentCollectionFormat()
            ->withLineBreak(LineBreak::CRLF));

        $document = $this->createStub(YamlDocument::class);
        new \ReflectionProperty(YamlNode::class, 'parent')->setValue($document, $documents);

        $node = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($node);
        $reflection->getProperty('parent')->setValue($node, $document);
        $reflection->getProperty('yaml')->setValue($node, null);
        $reflection->getProperty('lineComment')->setRawValue($node, null);
        $reflection->getProperty('trailingComment')->setRawValue($node, null);
        $reflection->getProperty('anchor')->setRawValue($node, null);
        $reflection->getProperty('tag')->setRawValue($node, null);

        $nodeDumper = $this->createMock(NodeDumperInterface::class);
        $nodeDumper->expects($this->once())
            ->method('dump')
            ->with($node, new DumpOptions(), 0, 0)
            ->willReturn(['x'])
        ;

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($nodeDumper);

        $this->assertSame(
            "x\r\n",
            new Dumper($nodeDumpers)->asString($node),
            'The line break behind the node should be the one of its file.',
        );
    }

    public function testANodeOutsideADocumentCollectionIsDumpedWithALineFeed(): void
    {
        $parent = $this->createStub(YamlMapping::class);
        new \ReflectionProperty(YamlNode::class, 'parent')->setValue($parent, null);

        $node = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($node);
        $reflection->getProperty('parent')->setValue($node, $parent);
        $reflection->getProperty('yaml')->setValue($node, null);
        $reflection->getProperty('lineComment')->setRawValue($node, null);
        $reflection->getProperty('trailingComment')->setRawValue($node, null);
        $reflection->getProperty('anchor')->setRawValue($node, null);
        $reflection->getProperty('tag')->setRawValue($node, null);

        $nodeDumper = $this->createMock(NodeDumperInterface::class);
        $nodeDumper->expects($this->once())
            ->method('dump')
            ->with($node, new DumpOptions(), 0, 0)
            ->willReturn(['x'])
        ;

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($nodeDumper);

        $this->assertSame(
            "x\n",
            new Dumper($nodeDumpers)->asString($node),
            'A node outside a file should end in a line feed.',
        );
    }

    #[DataProvider('provideTheDirectivesOfItsDocumentStandAboveANodeCases')]
    public function testTheDirectivesOfItsDocumentStandAboveANode(
        ?Anchor $anchor,
        bool $isBlockCollection,
        int $expectedColumn,
        string $expectedYaml,
    ): void {
        $documents = $this->createStub(YamlDocumentCollection::class);
        $reflection = new \ReflectionObject($documents);
        $reflection->getProperty('parent')->setValue($documents, null);
        $reflection->getProperty('format')->setRawValue($documents, new DocumentCollectionFormat());

        $directives = [$this->createStub(Directive::class), $this->createStub(Directive::class)];

        $directiveDumper = $this->createMock(DirectiveDumperInterface::class);
        $directiveDumper->expects($this->exactly(2))
            ->method('dump')
            ->willReturnMap([
                [$directives[0], "%YAML 1.2\n"],
                [$directives[1], "%TAG !e! tag:e.com,2026:\n"],
            ])
        ;

        $document = $this->createStub(YamlDocument::class);
        $reflection = new \ReflectionObject($document);
        $reflection->getProperty('parent')->setValue($document, $documents);
        $reflection->getProperty('directives')->setRawValue($document, $directives);

        $trailingComment = $this->createStub(Comment::class);
        $reflection = new \ReflectionClass(Comment::class);
        $reflection->getProperty('comment')->setRawValue($trailingComment, 'c');
        $reflection->getProperty('spacesBefore')->setRawValue($trailingComment, 1);
        $reflection->getProperty('leadingSpaces')->setRawValue($trailingComment, 1);

        $node = $this->createStub($isBlockCollection ? YamlMapping::class : YamlNull::class);
        $reflection = new \ReflectionObject($node);
        $reflection->getProperty('parent')->setValue($node, $document);
        $reflection->getProperty('yaml')->setValue($node, null);
        $reflection->getProperty('lineComment')->setRawValue($node, null);
        $reflection->getProperty('trailingComment')->setRawValue($node, $isBlockCollection ? $trailingComment : null);
        $reflection->getProperty('anchor')->setRawValue($node, $anchor);
        $reflection->getProperty('tag')->setRawValue($node, null);
        if ($isBlockCollection) {
            $reflection->getProperty('data')->setRawValue($node, [$this->createStub(YamlNode::class)]);
        }

        $nodeDumper = $this->createMock(NodeDumperInterface::class);
        $nodeDumper->expects($this->once())
            ->method('dump')
            ->with($node, new DumpOptions(), 0, $expectedColumn)
            ->willReturn([$isBlockCollection ? "a: 1\n" : 'x'])
        ;

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($nodeDumper);

        $this->assertSame(
            $expectedYaml,
            new Dumper($nodeDumpers, $directiveDumper)->asString($node),
            'A tag of the node can depend on a directive, so the directives should stand above the node.',
        );
    }

    /**
     * @return iterable<string, array{
     *     anchor: ?Anchor,
     *     isBlockCollection: bool,
     *     expectedColumn: int,
     *     expectedYaml: string,
     * }>
     */
    public static function provideTheDirectivesOfItsDocumentStandAboveANodeCases(): iterable
    {
        yield 'a scalar' => [
            'anchor' => null,
            'isBlockCollection' => false,
            'expectedColumn' => 0,
            'expectedYaml' => "%YAML 1.2\n%TAG !e! tag:e.com,2026:\n---\nx\n",
        ];

        yield 'an anchored scalar' => [
            'anchor' => new Anchor(name: 'a'),
            'isBlockCollection' => false,
            'expectedColumn' => 7,
            'expectedYaml' => "%YAML 1.2\n%TAG !e! tag:e.com,2026:\n--- &a x\n",
        ];

        yield 'a block collection with a trailing comment' => [
            'anchor' => null,
            'isBlockCollection' => true,
            'expectedColumn' => 0,
            'expectedYaml' => "%YAML 1.2\n%TAG !e! tag:e.com,2026:\n--- # c\na: 1\n",
        ];
    }

    public function testTheDirectivesOfItsDocumentStandAboveAnEntry(): void
    {
        $documents = $this->createStub(YamlDocumentCollection::class);
        $reflection = new \ReflectionObject($documents);
        $reflection->getProperty('parent')->setValue($documents, null);
        $reflection->getProperty('format')->setRawValue($documents, new DocumentCollectionFormat()
            ->withLineBreak(LineBreak::CRLF));

        $directive = $this->createStub(Directive::class);

        $directiveDumper = $this->createMock(DirectiveDumperInterface::class);
        $directiveDumper->expects($this->once())->method('dump')->with($directive)->willReturn("%YAML 1.2\n");

        $document = $this->createStub(YamlDocument::class);
        $reflection = new \ReflectionObject($document);
        $reflection->getProperty('parent')->setValue($document, $documents);
        $reflection->getProperty('directives')->setRawValue($document, [$directive]);

        $mapping = $this->createStub(YamlMapping::class);
        new \ReflectionProperty(YamlNode::class, 'parent')->setValue($mapping, $document);

        $entry = $this->createStub(YamlMappingKeyValuePair::class);
        new \ReflectionProperty(YamlNode::class, 'parent')->setValue($entry, $mapping);

        $nodeDumper = $this->createStub(NodeDumperInterface::class);
        $nodeDumper->method('dump')->willReturn(["a: 1\r\n"]);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($nodeDumper);

        $this->assertSame(
            "%YAML 1.2\r\n---\r\na: 1\r\n",
            new Dumper($nodeDumpers, $directiveDumper)->asString($entry),
            'The directives of the document should stand above an entry too, with the line break of the file.',
        );
    }

    #[DataProvider('provideTheDirectivesOfItsDocumentCanBeLeftOutCases')]
    public function testTheDirectivesOfItsDocumentCanBeLeftOut(bool $writesFile): void
    {
        $documents = $this->createStub(YamlDocumentCollection::class);
        $reflection = new \ReflectionObject($documents);
        $reflection->getProperty('parent')->setValue($documents, null);
        $reflection->getProperty('format')->setRawValue($documents, new DocumentCollectionFormat());

        $directiveDumper = $this->createMock(DirectiveDumperInterface::class);
        $directiveDumper->expects($this->never())->method('dump');

        $document = $this->createStub(YamlDocument::class);
        $reflection = new \ReflectionObject($document);
        $reflection->getProperty('parent')->setValue($document, $documents);
        $reflection->getProperty('directives')->setRawValue($document, [$this->createStub(Directive::class)]);

        $node = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($node);
        $reflection->getProperty('parent')->setValue($node, $document);
        $reflection->getProperty('yaml')->setValue($node, null);
        $reflection->getProperty('lineComment')->setRawValue($node, null);
        $reflection->getProperty('trailingComment')->setRawValue($node, null);
        $reflection->getProperty('anchor')->setRawValue($node, null);
        $reflection->getProperty('tag')->setRawValue($node, null);

        $nodeDumper = $this->createStub(NodeDumperInterface::class);
        $nodeDumper->method('dump')->willReturn(["x\n"]);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($nodeDumper);

        if ($writesFile) {
            $filename = tempnam(sys_get_temp_dir(), 'DumperTest');
            new Dumper($nodeDumpers, $directiveDumper)->writeFile($node, $filename, withDirectives: false);
            $yaml = file_get_contents($filename);
            unlink($filename);
        } else {
            $yaml = new Dumper($nodeDumpers, $directiveDumper)->asString($node, withDirectives: false);
        }

        $this->assertSame("x\n", $yaml, 'The YAML should hold the node without the directives of its document.');
    }

    /**
     * @return iterable<string, array{writesFile: bool}>
     */
    public static function provideTheDirectivesOfItsDocumentCanBeLeftOutCases(): iterable
    {
        yield 'as a string' => ['writesFile' => false];

        yield 'to a file' => ['writesFile' => true];
    }

    public function testADocumentIsLeftToItsDumperWithoutItsDirectives(): void
    {
        $document = $this->createStub(YamlDocument::class);
        new \ReflectionProperty(YamlNode::class, 'parent')->setValue($document, null);

        $documentDumper = $this->createMock(NodeDumperInterface::class);
        $documentDumper->expects($this->once())
            ->method('dump')
            ->with($document, new DumpOptions(withDirectives: false))
            ->willReturn(["a: 1\n"])
        ;

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($documentDumper);

        $this->assertSame(
            "a: 1\n",
            new Dumper($nodeDumpers)->asString($document, withDirectives: false),
            'The document dumper should be told to leave out the directives.',
        );
    }

    /**
     * @param class-string<YamlNode<mixed>> $nodeClass
     */
    #[DataProvider('provideADocumentOrAnEntryIsLeftToItsDumperCases')]
    public function testADocumentOrAnEntryIsLeftToItsDumper(string $nodeClass): void
    {
        $node = $this->createStub($nodeClass);
        new \ReflectionProperty(YamlNode::class, 'parent')->setValue($node, null);

        $nodeDumper = $this->createMock(NodeDumperInterface::class);
        $nodeDumper->expects($this->once())
            ->method('dump')
            ->with($node, new DumpOptions(forceRecreate: true))
            ->willReturn(['a: 1'])
        ;

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($nodeDumper);

        $this->assertSame(
            'a: 1',
            new Dumper($nodeDumpers)->asString($node, forceRecreate: true),
            'A document or an entry writes the comments and properties of its value itself.',
        );
    }

    /**
     * @return iterable<string, array{nodeClass: class-string<YamlNode<mixed>>}>
     */
    public static function provideADocumentOrAnEntryIsLeftToItsDumperCases(): iterable
    {
        yield 'document' => ['nodeClass' => YamlDocument::class];

        yield 'mapping key/value pair' => ['nodeClass' => YamlMappingKeyValuePair::class];

        yield 'mapping merge key' => ['nodeClass' => YamlMappingMergeKey::class];

        yield 'sequence item' => ['nodeClass' => YamlSequenceItem::class];

        yield 'flow mapping key/value pair' => ['nodeClass' => YamlFlowMappingKeyValuePair::class];

        yield 'flow mapping merge key' => ['nodeClass' => YamlFlowMappingMergeKey::class];

        yield 'flow sequence item' => ['nodeClass' => YamlFlowSequenceItem::class];
    }

    /**
     * @param list<string> $chunks
     */
    #[DataProvider('provideANodeEndsInALineBreakCases')]
    public function testANodeEndsInALineBreak(array $chunks, string $expectedYaml): void
    {
        $node = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($node);
        $reflection->getProperty('parent')->setValue($node, null);
        $reflection->getProperty('yaml')->setValue($node, null);
        $reflection->getProperty('lineComment')->setRawValue($node, null);
        $reflection->getProperty('trailingComment')->setRawValue($node, null);
        $reflection->getProperty('anchor')->setRawValue($node, null);
        $reflection->getProperty('tag')->setRawValue($node, null);

        $nodeDumper = $this->createStub(NodeDumperInterface::class);
        $nodeDumper->method('dump')->willReturn($chunks);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($nodeDumper);

        $this->assertSame(
            $expectedYaml,
            new Dumper($nodeDumpers)->asString($node),
            'A node should end in a line break unless it writes nothing.',
        );
    }

    /**
     * @return iterable<string, array{chunks: list<string>, expectedYaml: string}>
     */
    public static function provideANodeEndsInALineBreakCases(): iterable
    {
        yield 'node without a line break' => ['chunks' => ['a'], 'expectedYaml' => "a\n"];

        yield 'node ending in a line break' => ['chunks' => ["a # c\n"], 'expectedYaml' => "a # c\n"];

        yield 'node ending in an empty chunk' => ['chunks' => ['a', ''], 'expectedYaml' => "a\n"];

        yield 'node that writes nothing' => ['chunks' => [], 'expectedYaml' => ''];
    }

    public function testAnAnchoredNodeIsDumpedBehindADocumentMarker(): void
    {
        $node = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($node);
        $reflection->getProperty('parent')->setValue($node, null);
        $reflection->getProperty('yaml')->setValue($node, null);
        $reflection->getProperty('lineComment')->setRawValue($node, null);
        $reflection->getProperty('trailingComment')->setRawValue($node, null);
        $reflection->getProperty('anchor')->setRawValue($node, new Anchor(name: 'a'));
        $reflection->getProperty('tag')->setRawValue($node, null);

        $nodeDumper = $this->createMock(NodeDumperInterface::class);
        $nodeDumper->expects($this->once())
            ->method('dump')
            ->with($node, new DumpOptions(), 0, 7)
            ->willReturn(['x'])
        ;

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($nodeDumper);

        $this->assertSame(
            "--- &a x\n",
            new Dumper($nodeDumpers)->asString($node),
            'A root node takes an anchor only behind "---" on the marker\'s line, so the marker should be written.',
        );
    }

    #[DataProvider('provideTheCommentLinesOfAnAnchoredNodeFollowItsAnchorCases')]
    public function testTheCommentLinesOfAnAnchoredNodeFollowItsAnchor(
        string $whitespaceAfterAnchor,
        string $expectedYaml,
    ): void {
        $lineComment = $this->createStub(Comment::class);
        $reflection = new \ReflectionClass(Comment::class);
        $reflection->getProperty('comment')->setRawValue($lineComment, 'c');
        $reflection->getProperty('spacesBefore')->setRawValue($lineComment, 0);
        $reflection->getProperty('leadingSpaces')->setRawValue($lineComment, 1);

        $node = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($node);
        $reflection->getProperty('parent')->setValue($node, null);
        $reflection->getProperty('yaml')->setValue($node, null);
        $reflection->getProperty('lineComment')->setRawValue($node, $lineComment);
        $reflection->getProperty('trailingComment')->setRawValue($node, null);
        $reflection->getProperty('anchor')->setRawValue($node, new Anchor(name: 'a')
            ->withWhitespaceAfter($whitespaceAfterAnchor));
        $reflection->getProperty('tag')->setRawValue($node, null);

        $nodeDumper = $this->createMock(NodeDumperInterface::class);
        $nodeDumper->expects($this->once())
            ->method('dump')
            ->with($node, new DumpOptions(), 0, 0)
            ->willReturn(['x'])
        ;

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($nodeDumper);

        $this->assertSame(
            $expectedYaml,
            new Dumper($nodeDumpers)->asString($node),
            'A root node takes an anchor only behind "---", so its comment lines should follow the anchor.',
        );
    }

    /**
     * @return iterable<string, array{whitespaceAfterAnchor: string, expectedYaml: string}>
     */
    public static function provideTheCommentLinesOfAnAnchoredNodeFollowItsAnchorCases(): iterable
    {
        yield 'behind the anchor' => [
            'whitespaceAfterAnchor' => ' ',
            'expectedYaml' => <<<'YAML'
                --- &a # c
                x

                YAML,
        ];

        yield 'below the anchor' => [
            'whitespaceAfterAnchor' => "\n  ",
            'expectedYaml' => <<<'YAML'
                --- &a
                # c
                x

                YAML,
        ];
    }

    /**
     * @param class-string<YamlMapping|YamlSequence> $nodeClass
     */
    #[DataProvider('provideTheTrailingCommentOfABlockCollectionStandsBehindADocumentMarkerCases')]
    public function testTheTrailingCommentOfABlockCollectionStandsBehindADocumentMarker(string $nodeClass): void
    {
        $trailingComment = $this->createStub(Comment::class);
        $reflection = new \ReflectionClass(Comment::class);
        $reflection->getProperty('comment')->setRawValue($trailingComment, "c\nd");
        $reflection->getProperty('spacesBefore')->setRawValue($trailingComment, 1);
        $reflection->getProperty('leadingSpaces')->setRawValue($trailingComment, 1);

        $node = $this->createStub($nodeClass);
        $reflection = new \ReflectionObject($node);
        $reflection->getProperty('parent')->setValue($node, null);
        $reflection->getProperty('yaml')->setValue($node, null);
        $reflection->getProperty('lineComment')->setRawValue($node, null);
        $reflection->getProperty('trailingComment')->setRawValue($node, $trailingComment);
        $reflection->getProperty('anchor')->setRawValue($node, null);
        $reflection->getProperty('tag')->setRawValue($node, null);
        $reflection->getProperty('data')->setRawValue($node, [$this->createStub(YamlNode::class)]);

        $nodeDumper = $this->createMock(NodeDumperInterface::class);
        $nodeDumper->expects($this->once())
            ->method('dump')
            ->with($node, new DumpOptions(), 0, 0)
            ->willReturn(["a: 1\n"])
        ;

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($nodeDumper);

        $this->assertSame(
            <<<'YAML'
                --- # c
                    # d
                a: 1

                YAML,
            new Dumper($nodeDumpers)->asString($node),
            'A root block collection starts on the line below "---", so its comment should stand behind "---".',
        );
    }

    /**
     * @return iterable<string, array{nodeClass: class-string<YamlMapping|YamlSequence>}>
     */
    public static function provideTheTrailingCommentOfABlockCollectionStandsBehindADocumentMarkerCases(): iterable
    {
        yield 'mapping' => ['nodeClass' => YamlMapping::class];

        yield 'sequence' => ['nodeClass' => YamlSequence::class];
    }

    public function testAnEmptyBlockCollectionIsFollowedByItsTrailingComment(): void
    {
        $trailingComment = $this->createStub(Comment::class);
        $reflection = new \ReflectionClass(Comment::class);
        $reflection->getProperty('comment')->setRawValue($trailingComment, 'c');
        $reflection->getProperty('spacesBefore')->setRawValue($trailingComment, 1);
        $reflection->getProperty('leadingSpaces')->setRawValue($trailingComment, 1);

        $node = $this->createStub(YamlMapping::class);
        $reflection = new \ReflectionObject($node);
        $reflection->getProperty('parent')->setValue($node, null);
        $reflection->getProperty('yaml')->setValue($node, null);
        $reflection->getProperty('lineComment')->setRawValue($node, null);
        $reflection->getProperty('trailingComment')->setRawValue($node, $trailingComment);
        $reflection->getProperty('anchor')->setRawValue($node, null);
        $reflection->getProperty('tag')->setRawValue($node, null);
        $reflection->getProperty('data')->setRawValue($node, []);

        $nodeDumper = $this->createStub(NodeDumperInterface::class);
        $nodeDumper->method('dump')->willReturn(['{}']);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($nodeDumper);

        $this->assertSame(
            "{} # c\n",
            new Dumper($nodeDumpers)->asString($node),
            'An empty block collection is written on one line, so its trailing comment should stand behind it.',
        );
    }

    /**
     * @param class-string<YamlMapping|YamlString> $nodeClass
     */
    #[DataProvider('provideTheTagOfANodeIsWrittenInFrontOfItCases')]
    public function testTheTagOfANodeIsWrittenInFrontOfIt(
        string $nodeClass,
        string $whitespace,
        bool $wasChanged,
        bool $forceRecreate,
        int $expectedColumn,
        string $expectedYaml,
    ): void {
        $node = $this->createStub($nodeClass);
        $reflection = new \ReflectionObject($node);
        $reflection->getProperty('parent')->setValue($node, null);
        $reflection->getProperty('yaml')->setValue($node, $this->createStub(YamlReference::class));
        $reflection->getProperty('originalParent')->setValue($node, null);
        $reflection->getProperty('wasChanged')->setValue($node, $wasChanged);
        $reflection->getProperty('lineComment')->setRawValue($node, null);
        $reflection->getProperty('trailingComment')->setRawValue($node, null);
        $reflection->getProperty('anchor')->setRawValue($node, null);
        $reflection->getProperty('tag')->setRawValue($node, new Tag(name: '!t')->withWhitespaceAfter($whitespace));
        $reflection->getProperty('data')->setRawValue(
            $node,
            $nodeClass === YamlMapping::class ? [$this->createStub(YamlNode::class)] : 'x',
        );

        $nodeDumper = $this->createMock(NodeDumperInterface::class);
        $nodeDumper->expects($this->once())
            ->method('dump')
            ->with($node, new DumpOptions(forceRecreate: $forceRecreate), 0, $expectedColumn)
            ->willReturn([$expectedColumn > 0 ? 'x' : "x\n"])
        ;

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($nodeDumper);

        $this->assertSame(
            $expectedYaml,
            new Dumper($nodeDumpers)->asString($node, forceRecreate: $forceRecreate),
            'The tag should stand in front of the node, which stays on the line below the tag only when it must.',
        );
    }

    /**
     * @return iterable<string, array{
     *     nodeClass: class-string<YamlMapping|YamlString>,
     *     whitespace: string,
     *     wasChanged: bool,
     *     forceRecreate: bool,
     *     expectedColumn: int,
     *     expectedYaml: string,
     * }>
     */
    public static function provideTheTagOfANodeIsWrittenInFrontOfItCases(): iterable
    {
        yield 'scalar behind its tag' => [
            'nodeClass' => YamlString::class,
            'whitespace' => '  ',
            'wasChanged' => true,
            'forceRecreate' => false,
            'expectedColumn' => 4,
            'expectedYaml' => "!t  x\n",
        ];

        yield 'copied scalar behind its tag' => [
            'nodeClass' => YamlString::class,
            'whitespace' => ' ',
            'wasChanged' => false,
            'forceRecreate' => false,
            'expectedColumn' => 3,
            'expectedYaml' => "!t x\n",
        ];

        yield 'changed scalar from the line below its tag' => [
            'nodeClass' => YamlString::class,
            'whitespace' => "\n",
            'wasChanged' => true,
            'forceRecreate' => false,
            'expectedColumn' => 3,
            'expectedYaml' => "!t x\n",
        ];

        yield 'regenerated scalar from the line below its tag' => [
            'nodeClass' => YamlString::class,
            'whitespace' => "\n",
            'wasChanged' => false,
            'forceRecreate' => true,
            'expectedColumn' => 3,
            'expectedYaml' => "!t x\n",
        ];

        yield 'copied scalar from the line below its tag' => [
            'nodeClass' => YamlString::class,
            'whitespace' => "\n",
            'wasChanged' => false,
            'forceRecreate' => false,
            'expectedColumn' => 0,
            'expectedYaml' => "!t\nx\n",
        ];

        yield 'block collection below its tag' => [
            'nodeClass' => YamlMapping::class,
            'whitespace' => "\n",
            'wasChanged' => true,
            'forceRecreate' => false,
            'expectedColumn' => 0,
            'expectedYaml' => "!t\nx\n",
        ];

        yield 'block collection behind a tag that ends in a space' => [
            'nodeClass' => YamlMapping::class,
            'whitespace' => ' ',
            'wasChanged' => true,
            'forceRecreate' => false,
            'expectedColumn' => 0,
            'expectedYaml' => "!t\nx\n",
        ];
    }

    public function testTheCommentsOfANodeAreWrittenAroundIt(): void
    {
        $documents = $this->createStub(YamlDocumentCollection::class);
        $reflection = new \ReflectionObject($documents);
        $reflection->getProperty('parent')->setValue($documents, null);
        $reflection->getProperty('format')->setRawValue($documents, new DocumentCollectionFormat()
            ->withLineBreak(LineBreak::CRLF));

        $lineComment = $this->createStub(Comment::class);
        $reflection = new \ReflectionClass(Comment::class);
        $reflection->getProperty('comment')->setRawValue($lineComment, "first\n  second");
        $reflection->getProperty('spacesBefore')->setRawValue($lineComment, 1);
        $reflection->getProperty('leadingSpaces')->setRawValue($lineComment, 1);

        $trailingComment = $this->createStub(Comment::class);
        $reflection = new \ReflectionClass(Comment::class);
        $reflection->getProperty('comment')->setRawValue($trailingComment, "c\nd");
        $reflection->getProperty('spacesBefore')->setRawValue($trailingComment, 1);
        $reflection->getProperty('leadingSpaces')->setRawValue($trailingComment, 1);

        $node = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($node);
        $reflection->getProperty('parent')->setValue($node, $documents);
        $reflection->getProperty('yaml')->setValue($node, null);
        $reflection->getProperty('lineComment')->setRawValue($node, $lineComment);
        $reflection->getProperty('trailingComment')->setRawValue($node, $trailingComment);
        $reflection->getProperty('anchor')->setRawValue($node, null);
        $reflection->getProperty('tag')->setRawValue($node, null);

        $nodeDumper = $this->createStub(NodeDumperInterface::class);
        $nodeDumper->method('dump')->willReturn(['xy']);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($nodeDumper);

        $this->assertSame(
            " # first\r\n #   second\r\nxy # c\r\n   # d\r\n",
            new Dumper($nodeDumpers)->asString($node),
            'The comment lines should stand in front of the node, and the trailing comment behind it.',
        );
    }

    #[DataProvider('provideTheTrailingCommentStartsEachLineBelowItsFirstSignCases')]
    public function testTheTrailingCommentStartsEachLineBelowItsFirstSign(
        ?Anchor $anchor,
        string $chunk,
        string $expectedYaml,
    ): void {
        $trailingComment = $this->createStub(Comment::class);
        $reflection = new \ReflectionClass(Comment::class);
        $reflection->getProperty('comment')->setRawValue($trailingComment, "c\nd");
        $reflection->getProperty('spacesBefore')->setRawValue($trailingComment, 1);
        $reflection->getProperty('leadingSpaces')->setRawValue($trailingComment, 1);

        $node = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($node);
        $reflection->getProperty('parent')->setValue($node, null);
        $reflection->getProperty('yaml')->setValue($node, null);
        $reflection->getProperty('lineComment')->setRawValue($node, null);
        $reflection->getProperty('trailingComment')->setRawValue($node, $trailingComment);
        $reflection->getProperty('anchor')->setRawValue($node, $anchor);
        $reflection->getProperty('tag')->setRawValue($node, new Tag(name: '!t', start: 9));

        $nodeDumper = $this->createStub(NodeDumperInterface::class);
        $nodeDumper->method('dump')->willReturn([$chunk]);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($nodeDumper);

        $this->assertSame(
            $expectedYaml,
            new Dumper($nodeDumpers)->asString($node),
            'The further lines of the trailing comment should start with its \'#\' sign below the first one.',
        );
    }

    /**
     * @return iterable<string, array{anchor: ?Anchor, chunk: string, expectedYaml: string}>
     */
    public static function provideTheTrailingCommentStartsEachLineBelowItsFirstSignCases(): iterable
    {
        yield 'tag' => [
            'anchor' => null,
            'chunk' => 'x',
            'expectedYaml' => "!t x # c\n     # d\n",
        ];

        yield 'anchor and tag' => [
            'anchor' => new Anchor(name: 'a', start: 4),
            'chunk' => 'x',
            'expectedYaml' => "--- &a !t x # c\n            # d\n",
        ];

        yield 'tag on the line below the anchor' => [
            'anchor' => new Anchor(name: 'a', start: 4)->withWhitespaceAfter("\n  "),
            'chunk' => 'x',
            'expectedYaml' => "--- &a\n  !t x # c\n       # d\n",
        ];

        yield 'node spanning lines' => [
            'anchor' => null,
            'chunk' => "x\n  yz",
            'expectedYaml' => "!t x\n  yz # c\n     # d\n",
        ];
    }

    #[DataProvider('provideTheCommentsAreLeftToTheCopyOfANodeThatHoldsThemCases')]
    public function testTheCommentsAreLeftToTheCopyOfANodeThatHoldsThem(
        string $source,
        bool $wasChanged,
        bool $forceRecreate,
        string $chunk,
    ): void {
        $lineComment = $this->createStub(Comment::class);
        $reflection = new \ReflectionClass(Comment::class);
        $reflection->getProperty('comment')->setRawValue($lineComment, 'c');
        $reflection->getProperty('spacesBefore')->setRawValue($lineComment, 0);
        $reflection->getProperty('leadingSpaces')->setRawValue($lineComment, 1);

        $trailingComment = $this->createStub(Comment::class);
        $reflection = new \ReflectionClass(Comment::class);
        $reflection->getProperty('comment')->setRawValue($trailingComment, 'd');
        $reflection->getProperty('spacesBefore')->setRawValue($trailingComment, 1);
        $reflection->getProperty('leadingSpaces')->setRawValue($trailingComment, 1);

        $node = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($node);
        $reflection->getProperty('parent')->setValue($node, null);
        $reflection->getProperty('yaml')->setValue(
            $node,
            new YamlReference(new YamlDataHolder($source), 0, \strlen($source)),
        );
        $reflection->getProperty('originalParent')->setValue($node, null);
        $reflection->getProperty('wasChanged')->setValue($node, $wasChanged);
        $reflection->getProperty('lineComment')->setRawValue($node, $lineComment);
        $reflection->getProperty('trailingComment')->setRawValue($node, $trailingComment);
        $reflection->getProperty('anchor')->setRawValue($node, null);
        $reflection->getProperty('tag')->setRawValue($node, null);

        $nodeDumper = $this->createStub(NodeDumperInterface::class);
        $nodeDumper->method('dump')->willReturn([$chunk]);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($nodeDumper);

        $this->assertSame(
            "# c\nx # d\n",
            new Dumper($nodeDumpers)->asString($node, forceRecreate: $forceRecreate),
            'Each comment should be written once, by the copy of the node when its source holds it.',
        );
    }

    /**
     * @return iterable<string, array{source: string, wasChanged: bool, forceRecreate: bool, chunk: string}>
     */
    public static function provideTheCommentsAreLeftToTheCopyOfANodeThatHoldsThemCases(): iterable
    {
        yield 'copied node holding both comments' => [
            'source' => "# c\nx # d\n",
            'wasChanged' => false,
            'forceRecreate' => false,
            'chunk' => "# c\nx # d\n",
        ];

        yield 'copied node holding its trailing comment only' => [
            'source' => "x # d\n",
            'wasChanged' => false,
            'forceRecreate' => false,
            'chunk' => "x # d\n",
        ];

        yield 'changed node' => [
            'source' => "# c\nx # d\n",
            'wasChanged' => true,
            'forceRecreate' => false,
            'chunk' => 'x',
        ];

        yield 'regenerated node' => [
            'source' => "# c\nx # d\n",
            'wasChanged' => false,
            'forceRecreate' => true,
            'chunk' => 'x',
        ];
    }

    /**
     * @param list<string> $chunks
     */
    #[DataProvider('provideTheTrailingCommentOfABlockScalarIsLeftToItCases')]
    public function testTheTrailingCommentOfABlockScalarIsLeftToIt(
        StringFormat $format,
        array $chunks,
        string $expectedYaml,
    ): void {
        $trailingComment = $this->createStub(Comment::class);
        $reflection = new \ReflectionClass(Comment::class);
        $reflection->getProperty('comment')->setRawValue($trailingComment, 'c');
        $reflection->getProperty('spacesBefore')->setRawValue($trailingComment, 1);
        $reflection->getProperty('leadingSpaces')->setRawValue($trailingComment, 1);

        $node = $this->createStub(YamlString::class);
        $reflection = new \ReflectionObject($node);
        $reflection->getProperty('parent')->setValue($node, null);
        $reflection->getProperty('yaml')->setValue($node, null);
        $reflection->getProperty('lineComment')->setRawValue($node, null);
        $reflection->getProperty('trailingComment')->setRawValue($node, $trailingComment);
        $reflection->getProperty('anchor')->setRawValue($node, null);
        $reflection->getProperty('tag')->setRawValue($node, null);
        $reflection->getProperty('format')->setRawValue($node, $format);

        $nodeDumper = $this->createStub(NodeDumperInterface::class);
        $nodeDumper->method('dump')->willReturn($chunks);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($nodeDumper);

        $this->assertSame(
            $expectedYaml,
            new Dumper($nodeDumpers)->asString($node),
            'The comment behind the header of a block scalar should be left to the scalar, and only there.',
        );
    }

    /**
     * @return iterable<string, array{format: StringFormat, chunks: list<string>, expectedYaml: string}>
     */
    public static function provideTheTrailingCommentOfABlockScalarIsLeftToItCases(): iterable
    {
        yield 'literal' => [
            'format' => new StringFormat()
                ->asLiteral()
                ->withChomping(ChompingIndicator::CLIP)
                ->withBodyIndentation(2),
            'chunks' => ['| # c', "\n  x"],
            'expectedYaml' => "| # c\n  x\n",
        ];

        yield 'folded' => [
            'format' => new StringFormat()
                ->asFolded()
                ->withChomping(ChompingIndicator::CLIP)
                ->withBodyIndentation(2),
            'chunks' => ['> # c', "\n  x"],
            'expectedYaml' => "> # c\n  x\n",
        ];

        yield 'plain' => [
            'format' => new StringFormat(),
            'chunks' => ['x'],
            'expectedYaml' => "x # c\n",
        ];
    }

    #[DataProvider('provideTheTrailingCommentOfABlockCollectionStandsBehindItsPropertiesCases')]
    public function testTheTrailingCommentOfABlockCollectionStandsBehindItsProperties(
        ?Tag $tag,
        string $expectedYaml,
    ): void {
        $trailingComment = $this->createStub(Comment::class);
        $reflection = new \ReflectionClass(Comment::class);
        $reflection->getProperty('comment')->setRawValue($trailingComment, "c\nd");
        $reflection->getProperty('spacesBefore')->setRawValue($trailingComment, 1);
        $reflection->getProperty('leadingSpaces')->setRawValue($trailingComment, 1);

        $node = $this->createStub(YamlMapping::class);
        $reflection = new \ReflectionObject($node);
        $reflection->getProperty('parent')->setValue($node, null);
        $reflection->getProperty('yaml')->setValue($node, null);
        $reflection->getProperty('lineComment')->setRawValue($node, null);
        $reflection->getProperty('trailingComment')->setRawValue($node, $trailingComment);
        $reflection->getProperty('anchor')->setRawValue($node, new Anchor(name: 'a', start: 4)
            ->withWhitespaceAfter($tag === null ? "  \n" : "\n  "));
        $reflection->getProperty('tag')->setRawValue($node, $tag);
        $reflection->getProperty('data')->setRawValue($node, [$this->createStub(YamlNode::class)]);

        $nodeDumper = $this->createMock(NodeDumperInterface::class);
        $nodeDumper->expects($this->once())
            ->method('dump')
            ->with($node, new DumpOptions(), 0, 0)
            ->willReturn(["a: 1\n"])
        ;

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($nodeDumper);

        $this->assertSame(
            $expectedYaml,
            new Dumper($nodeDumpers)->asString($node),
            'A block collection starts on the line below its properties, so its comment should stand behind them.',
        );
    }

    /**
     * @return iterable<string, array{tag: ?Tag, expectedYaml: string}>
     */
    public static function provideTheTrailingCommentOfABlockCollectionStandsBehindItsPropertiesCases(): iterable
    {
        yield 'anchor' => ['tag' => null, 'expectedYaml' => "--- &a # c\n       # d\na: 1\n"];

        yield 'tag on the line below the anchor' => [
            'tag' => new Tag(name: '!tag', start: 9)->withWhitespaceAfter("  \n"),
            'expectedYaml' => "--- &a\n  !tag # c\n       # d\na: 1\n",
        ];
    }

    #[DataProvider('provideTheCommentLinesOfANodeFromDeepInsideAFileMoveWithItCases')]
    public function testTheCommentLinesOfANodeFromDeepInsideAFileMoveWithIt(
        bool $hasSource,
        bool $hasOriginalParent,
        string $expectedYaml,
    ): void {
        $lineComment = $this->createStub(Comment::class);
        $reflection = new \ReflectionClass(Comment::class);
        $reflection->getProperty('comment')->setRawValue($lineComment, 'c');
        $reflection->getProperty('spacesBefore')->setRawValue($lineComment, 2);
        $reflection->getProperty('leadingSpaces')->setRawValue($lineComment, 1);

        $mapping = $this->createStub(YamlMapping::class);
        new \ReflectionProperty(YamlNode::class, 'yaml')->setValue(
            $mapping,
            new YamlReference(new YamlDataHolder("  k: 1\n"), 0, 7),
        );

        $node = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($node);
        $reflection->getProperty('parent')->setValue($node, null);
        $reflection->getProperty('yaml')->setValue($node, $hasSource ? $this->createStub(YamlReference::class) : null);
        $reflection->getProperty('originalParent')->setValue($node, $hasOriginalParent ? $mapping : null);
        $reflection->getProperty('wasChanged')->setValue($node, true);
        $reflection->getProperty('lineComment')->setRawValue($node, $lineComment);
        $reflection->getProperty('trailingComment')->setRawValue($node, null);
        $reflection->getProperty('anchor')->setRawValue($node, null);
        $reflection->getProperty('tag')->setRawValue($node, null);

        $nodeDumper = $this->createStub(NodeDumperInterface::class);
        $nodeDumper->method('dump')->willReturn(['x']);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($nodeDumper);

        $this->assertSame(
            $expectedYaml,
            new Dumper($nodeDumpers)->asString($node),
            'The comment lines should move by as many columns as the block collection of the node moved.',
        );
    }

    /**
     * @return iterable<string, array{hasSource: bool, hasOriginalParent: bool, expectedYaml: string}>
     */
    public static function provideTheCommentLinesOfANodeFromDeepInsideAFileMoveWithItCases(): iterable
    {
        yield 'node from deep inside a file' => [
            'hasSource' => true,
            'hasOriginalParent' => true,
            'expectedYaml' => "# c\nx\n",
        ];

        yield 'new node below a parent' => [
            'hasSource' => false,
            'hasOriginalParent' => true,
            'expectedYaml' => "  # c\nx\n",
        ];

        yield 'node with a source but without a parent' => [
            'hasSource' => true,
            'hasOriginalParent' => false,
            'expectedYaml' => "  # c\nx\n",
        ];
    }

    public function testThePropertiesOfANodeFromDeepInsideAFileMoveWithIt(): void
    {
        $mapping = $this->createStub(YamlMapping::class);
        new \ReflectionProperty(YamlNode::class, 'yaml')->setValue(
            $mapping,
            new YamlReference(new YamlDataHolder("  k: 1\n"), 0, 7),
        );

        $node = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($node);
        $reflection->getProperty('parent')->setValue($node, null);
        $reflection->getProperty('yaml')->setValue($node, $this->createStub(YamlReference::class));
        $reflection->getProperty('originalParent')->setValue($node, $mapping);
        $reflection->getProperty('wasChanged')->setValue($node, true);
        $reflection->getProperty('lineComment')->setRawValue($node, null);
        $reflection->getProperty('trailingComment')->setRawValue($node, null);
        $reflection->getProperty('anchor')->setRawValue($node, new Anchor(name: 'a', start: 7)
            ->withWhitespaceAfter("\n    "));
        $reflection->getProperty('tag')->setRawValue($node, new Tag(name: '!t', start: 14));

        $nodeDumper = $this->createStub(NodeDumperInterface::class);
        $nodeDumper->method('dump')->willReturn(['x']);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($nodeDumper);

        $this->assertSame(
            "--- &a\n  !t x\n",
            new Dumper($nodeDumpers)->asString($node),
            'A property on the line below the first one should move by as many columns as the node moved.',
        );
    }

    public function testWriteFileDoesNotRegenerateByDefault(): void
    {
        $filename = tempnam(sys_get_temp_dir(), 'DumperTest');
        $documents = $this->createStub(YamlDocumentCollection::class);
        $reflection = new \ReflectionObject($documents);
        $reflection->getProperty('parent')->setValue($documents, null);
        $reflection->getProperty('format')->setRawValue($documents, new DocumentCollectionFormat()
            ->withLineBreak(LineBreak::CRLF));

        $nodeDumper = $this->createMock(NodeDumperInterface::class);
        $nodeDumper->expects($this->once())
            ->method('dump')
            ->with($documents, new DumpOptions())
            ->willReturn([])
        ;

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($nodeDumper);

        new Dumper($nodeDumpers)->writeFile($documents, $filename);

        unlink($filename);
    }

    public function testWriteFileLeavesTheFileAsItWasWhenTheNodeDumperFails(): void
    {
        $directory = tempnam(sys_get_temp_dir(), 'DumperTest');
        unlink($directory);
        mkdir($directory);
        file_put_contents($directory.'/config.yaml', "old: value\n");

        $documents = $this->createStub(YamlDocumentCollection::class);
        $reflection = new \ReflectionObject($documents);
        $reflection->getProperty('parent')->setValue($documents, null);
        $reflection->getProperty('format')->setRawValue($documents, new DocumentCollectionFormat());

        $nodeDumper = $this->createStub(NodeDumperInterface::class);
        $nodeDumper->method('dump')->willReturnCallback(static function (): \Generator {
            yield "new: value\n";

            throw new \RuntimeException('Dumping failed.');
        });

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($nodeDumper);

        try {
            new Dumper($nodeDumpers)->writeFile(
                $documents,
                $directory.'/config.yaml',
            );
            $this->fail('A failing node dumper should throw.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Dumping failed.', $exception->getMessage(), 'The exception should be passed on.');
            $this->assertSame(
                [$directory.'/config.yaml'],
                glob($directory.'/*'),
                'The temporary file should be removed.',
            );
            $this->assertStringEqualsFile(
                $directory.'/config.yaml',
                "old: value\n",
                'The file should be untouched.',
            );
        } finally {
            unlink($directory.'/config.yaml');
            rmdir($directory);
        }
    }

    public function testWriteFileReplacesTheFileAndLeavesNoTemporaryFileBehind(): void
    {
        $directory = tempnam(sys_get_temp_dir(), 'DumperTest');
        unlink($directory);
        mkdir($directory);
        file_put_contents($directory.'/config.yaml', "old: value\n");

        $documents = $this->createStub(YamlDocumentCollection::class);
        $reflection = new \ReflectionObject($documents);
        $reflection->getProperty('parent')->setValue($documents, null);
        $reflection->getProperty('format')->setRawValue($documents, new DocumentCollectionFormat());

        $nodeDumper = $this->createStub(NodeDumperInterface::class);
        $nodeDumper->method('dump')->willReturn(["new: value\n"]);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($nodeDumper);

        new Dumper($nodeDumpers)->writeFile(
            $documents,
            $directory.'/config.yaml',
        );

        $this->assertSame(
            "new: value\n",
            file_get_contents($directory.'/config.yaml'),
            'The file should hold the dumped YAML.',
        );
        $this->assertSame(
            [$directory.'/config.yaml'],
            glob($directory.'/*'),
            'The temporary file should be gone after it replaced the file.',
        );

        unlink($directory.'/config.yaml');
        rmdir($directory);
    }

    public function testWriteFileCreatesAMissingFileWithTheDefaultPermissions(): void
    {
        $filename = tempnam(sys_get_temp_dir(), 'DumperTest');
        unlink($filename);

        $documents = $this->createStub(YamlDocumentCollection::class);
        $reflection = new \ReflectionObject($documents);
        $reflection->getProperty('parent')->setValue($documents, null);
        $reflection->getProperty('format')->setRawValue($documents, new DocumentCollectionFormat());

        $nodeDumper = $this->createStub(NodeDumperInterface::class);
        $nodeDumper->method('dump')->willReturn(["foo: bar\n"]);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($nodeDumper);

        new Dumper($nodeDumpers)->writeFile($documents, $filename);

        $this->assertSame("foo: bar\n", file_get_contents($filename), 'A missing file should be created.');
        $this->assertSame(
            0o666 & ~umask(),
            fileperms($filename) & 0o777,
            'A new file should get the permissions any new file gets.',
        );

        unlink($filename);
    }

    #[DataProvider('provideWriteFileKeepsThePermissionsCases')]
    public function testWriteFileKeepsThePermissions(int $permissions): void
    {
        $filename = tempnam(sys_get_temp_dir(), 'DumperTest');
        chmod($filename, $permissions);

        $documents = $this->createStub(YamlDocumentCollection::class);
        $reflection = new \ReflectionObject($documents);
        $reflection->getProperty('parent')->setValue($documents, null);
        $reflection->getProperty('format')->setRawValue($documents, new DocumentCollectionFormat());

        $nodeDumper = $this->createStub(NodeDumperInterface::class);
        $nodeDumper->method('dump')->willReturn(["foo: bar\n"]);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($nodeDumper);

        new Dumper($nodeDumpers)->writeFile($documents, $filename);

        clearstatcache();
        $this->assertSame(
            $permissions,
            fileperms($filename) & 0o7777,
            'The new file should get the permissions of the file it replaces.',
        );

        unlink($filename);
    }

    /**
     * @return iterable<string, array{permissions: int}>
     */
    public static function provideWriteFileKeepsThePermissionsCases(): iterable
    {
        yield 'only the owner may read and write' => [
            'permissions' => 0o600,
        ];

        yield 'everyone may read and execute' => [
            'permissions' => 0o755,
        ];
    }

    public function testWriteFileReplacesTheFileASymbolicLinkPointsTo(): void
    {
        $directory = tempnam(sys_get_temp_dir(), 'DumperTest');
        unlink($directory);
        mkdir($directory);
        file_put_contents($directory.'/config.yaml', "old: value\n");
        symlink($directory.'/config.yaml', $directory.'/link.yaml');

        $documents = $this->createStub(YamlDocumentCollection::class);
        $reflection = new \ReflectionObject($documents);
        $reflection->getProperty('parent')->setValue($documents, null);
        $reflection->getProperty('format')->setRawValue($documents, new DocumentCollectionFormat());

        $nodeDumper = $this->createStub(NodeDumperInterface::class);
        $nodeDumper->method('dump')->willReturn(["new: value\n"]);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($nodeDumper);

        new Dumper($nodeDumpers)->writeFile(
            $documents,
            $directory.'/link.yaml',
        );

        $this->assertTrue(is_link($directory.'/link.yaml'), 'The symbolic link should stay in place.');
        $this->assertSame(
            "new: value\n",
            file_get_contents($directory.'/config.yaml'),
            'The file the symbolic link points to should hold the dumped YAML.',
        );

        unlink($directory.'/link.yaml');
        unlink($directory.'/config.yaml');
        rmdir($directory);
    }

    public function testWriteFileThrowsWhenTheTemporaryFileCanNotBeCreated(): void
    {
        $documents = $this->createStub(YamlDocumentCollection::class);
        $reflection = new \ReflectionObject($documents);
        $reflection->getProperty('parent')->setValue($documents, null);
        $reflection->getProperty('format')->setRawValue($documents, new DocumentCollectionFormat());

        $nodeDumper = $this->createStub(NodeDumperInterface::class);
        $nodeDumper->method('dump')->willReturn(["foo: bar\n"]);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($nodeDumper);

        $this->expectException(DumperException::class);
        $this->expectExceptionMessageMatches(
            '#^Can not create temporary file "/missing/directory/config\.yaml\.[0-9a-f]{8}\.tmp"\.$#',
        );

        new Dumper($nodeDumpers)->writeFile(
            $documents,
            '/missing/directory/config.yaml',
        );
    }

    public function testWriteFileThrowsWhenThePermissionsCanNotBeCopied(): void
    {
        InMemoryFileWrapper::$files['memory://config.yaml'] = ['content' => "old: value\n", 'mode' => 0o100600];
        InMemoryFileWrapper::$failToChmod = true;
        stream_wrapper_register('memory', InMemoryFileWrapper::class);

        $documents = $this->createStub(YamlDocumentCollection::class);
        $reflection = new \ReflectionObject($documents);
        $reflection->getProperty('parent')->setValue($documents, null);
        $reflection->getProperty('format')->setRawValue($documents, new DocumentCollectionFormat());

        $nodeDumper = $this->createStub(NodeDumperInterface::class);
        $nodeDumper->method('dump')->willReturn(["new: value\n"]);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($nodeDumper);

        try {
            new Dumper($nodeDumpers)->writeFile(
                $documents,
                'memory://config.yaml',
            );
            $this->fail('A failed chmod() should throw.');
        } catch (DumperException $exception) {
            $this->assertMatchesRegularExpression(
                '#^Can not copy the permissions of "memory://config\.yaml" to temporary file '
                .'"memory://config\.yaml\.[0-9a-f]{8}\.tmp"\.$#',
                $exception->getMessage(),
                'The message should name the file and the temporary file.',
            );
            $this->assertSame(
                ['memory://config.yaml' => ['content' => "old: value\n", 'mode' => 0o100600]],
                InMemoryFileWrapper::$files,
                'The file should be untouched and the temporary file removed.',
            );
        } finally {
            stream_wrapper_unregister('memory');
            InMemoryFileWrapper::reset();
        }
    }

    public function testWriteFileThrowsWhenTheTemporaryFileCanNotBeWritten(): void
    {
        InMemoryFileWrapper::$files['memory://config.yaml'] = ['content' => "old: value\n", 'mode' => 0o100644];
        InMemoryFileWrapper::$failToWrite = true;
        stream_wrapper_register('memory', InMemoryFileWrapper::class);

        $documents = $this->createStub(YamlDocumentCollection::class);
        $reflection = new \ReflectionObject($documents);
        $reflection->getProperty('parent')->setValue($documents, null);
        $reflection->getProperty('format')->setRawValue($documents, new DocumentCollectionFormat());

        $nodeDumper = $this->createStub(NodeDumperInterface::class);
        $nodeDumper->method('dump')->willReturn(["new: value\n"]);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($nodeDumper);

        try {
            new Dumper($nodeDumpers)->writeFile(
                $documents,
                'memory://config.yaml',
            );
            $this->fail('A failed fwrite() should throw.');
        } catch (DumperException $exception) {
            $this->assertMatchesRegularExpression(
                '#^Can not write to temporary file "memory://config\.yaml\.[0-9a-f]{8}\.tmp"\.$#',
                $exception->getMessage(),
                'The message should name the temporary file.',
            );
            $this->assertSame(
                ['memory://config.yaml' => ['content' => "old: value\n", 'mode' => 0o100644]],
                InMemoryFileWrapper::$files,
                'The file should be untouched and the temporary file removed.',
            );
        } finally {
            stream_wrapper_unregister('memory');
            InMemoryFileWrapper::reset();
        }
    }

    public function testWriteFileThrowsWhenTheTemporaryFileCanNotBeMoved(): void
    {
        $directory = tempnam(sys_get_temp_dir(), 'DumperTest');
        unlink($directory);
        mkdir($directory);
        mkdir($directory.'/config.yaml');

        $documents = $this->createStub(YamlDocumentCollection::class);
        $reflection = new \ReflectionObject($documents);
        $reflection->getProperty('parent')->setValue($documents, null);
        $reflection->getProperty('format')->setRawValue($documents, new DocumentCollectionFormat());

        $nodeDumper = $this->createStub(NodeDumperInterface::class);
        $nodeDumper->method('dump')->willReturn(["foo: bar\n"]);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($nodeDumper);

        try {
            new Dumper($nodeDumpers)->writeFile(
                $documents,
                $directory.'/config.yaml',
            );
            $this->fail('A failed rename() should throw.');
        } catch (DumperException $exception) {
            $this->assertMatchesRegularExpression(
                '#^Can not move temporary file "(/.+/config\.yaml)\.[0-9a-f]{8}\.tmp" to "\1"\.$#',
                $exception->getMessage(),
                'The message should name the temporary file and the file.',
            );
            $this->assertSame(
                [$directory.'/config.yaml'],
                glob($directory.'/*'),
                'The temporary file should be removed.',
            );
            $this->assertDirectoryExists($directory.'/config.yaml', 'The target should be untouched.');
        } finally {
            rmdir($directory.'/config.yaml');
            rmdir($directory);
        }
    }
}
