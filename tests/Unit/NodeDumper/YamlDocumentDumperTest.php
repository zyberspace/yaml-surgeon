<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\NodeDumper;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Enum\ChompingIndicator;
use YamlSurgeon\Enum\LineBreak;
use YamlSurgeon\Enum\StringType;
use YamlSurgeon\Exception\DumperException;
use YamlSurgeon\Format\DocumentFormat;
use YamlSurgeon\Format\StringFormat;
use YamlSurgeon\Node\Anchor;
use YamlSurgeon\Node\Comment;
use YamlSurgeon\Node\Tag;
use YamlSurgeon\Node\YamlDocument;
use YamlSurgeon\Node\YamlMapping;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlNull;
use YamlSurgeon\Node\YamlSequence;
use YamlSurgeon\Node\YamlString;
use YamlSurgeon\NodeDumper\NodeDumperCollection;
use YamlSurgeon\NodeDumper\NodeDumperInterface;
use YamlSurgeon\NodeDumper\YamlDocumentDumper;
use YamlSurgeon\YamlDataHolder;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversClass(YamlDocumentDumper::class)]
#[UsesClass(Anchor::class)]
#[UsesClass(DocumentFormat::class)]
#[UsesClass(StringFormat::class)]
#[UsesClass(Tag::class)]
#[UsesClass(YamlDataHolder::class)]
#[UsesClass(YamlReference::class)]
final class YamlDocumentDumperTest extends TestCase
{
    public function testWillDump(): void
    {
        $this->assertSame(YamlDocument::class, new YamlDocumentDumper()->willDump());
    }

    public function testDumpCopiesAnUnchangedDocumentFromItsSource(): void
    {
        $yaml = $this->createMock(YamlReference::class);
        $yaml->expects($this->once())->method('lines')->willReturn(["---\n", "a: 1\n", "...\n"]);

        $document = $this->createStub(YamlDocument::class);
        new \ReflectionProperty(YamlNode::class, 'yaml')->setValue($document, $yaml);

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->never())->method('getDumper');

        $this->assertSame(
            ["---\n", "a: 1\n", "...\n"],
            iterator_to_array(
                new YamlDocumentDumper()->setNodeDumpers($nodeDumpers)->dump($document, false),
                false,
            ),
            'An unchanged document should be copied from its source line by line.',
        );
    }

    /**
     * @param list<string> $childChunks
     * @param list<string> $expectedChunks
     */
    #[DataProvider('provideDumpRegeneratesTheDocumentCases')]
    public function testDumpRegeneratesTheDocument(
        string $header,
        array $childChunks,
        string $footer,
        int $expectedColumn,
        array $expectedChunks,
    ): void {
        $child = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($child);
        $reflection->getProperty('yaml')->setValue($child, null);
        $reflection->getProperty('lineComment')->setRawValue($child, null);
        $reflection->getProperty('trailingComment')->setRawValue($child, null);
        $reflection->getProperty('anchor')->setRawValue($child, null);
        $reflection->getProperty('tag')->setRawValue($child, null);

        $document = $this->createStub(YamlDocument::class);
        $reflection = new \ReflectionObject($document);
        $reflection->getProperty('yaml')->setValue($document, null);
        $reflection->getProperty('data')->setRawValue($document, $child);
        $reflection->getProperty('documentHeader')->setRawValue($document, $header);
        $reflection->getProperty('documentFooter')->setRawValue($document, $footer);
        $reflection->getProperty('format')->setRawValue($document, new DocumentFormat());
        $reflection->getProperty('closingComment')->setRawValue($document, null);

        $childDumper = $this->createMock(NodeDumperInterface::class);
        $childDumper->expects($this->once())
            ->method('dump')
            ->with($child, false, LineBreak::CRLF, 0, $expectedColumn)
            ->willReturn($childChunks)
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($child::class)->willReturn($childDumper);

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(
                new YamlDocumentDumper()->setNodeDumpers($nodeDumpers)->dump($document, false, LineBreak::CRLF),
                false,
            ),
            'A document without a source should write its header, its child and its footer.',
        );
    }

    /**
     * @return iterable<string, array{
     *     header: string,
     *     childChunks: list<string>,
     *     footer: string,
     *     expectedColumn: int,
     *     expectedChunks: list<string>,
     * }>
     */
    public static function provideDumpRegeneratesTheDocumentCases(): iterable
    {
        yield 'child without a line break' => [
            'header' => "---\n",
            'childChunks' => ['a'],
            'footer' => "...\n",
            'expectedColumn' => 0,
            'expectedChunks' => ["---\n", 'a', "\r\n", "...\n"],
        ];

        yield 'child ending in a line break' => [
            'header' => "---\n",
            'childChunks' => ["a # c\n"],
            'footer' => '',
            'expectedColumn' => 0,
            'expectedChunks' => ["---\n", "a # c\n", ''],
        ];

        yield 'child behind the marker' => [
            'header' => '--- ',
            'childChunks' => ['a'],
            'footer' => '',
            'expectedColumn' => 4,
            'expectedChunks' => ['--- ', 'a', "\r\n", ''],
        ];

        yield 'empty child below the marker' => [
            'header' => "---\n",
            'childChunks' => [''],
            'footer' => '',
            'expectedColumn' => 0,
            'expectedChunks' => ["---\n", '', ''],
        ];

        yield 'empty child behind the marker' => [
            'header' => '--- ',
            'childChunks' => [''],
            'footer' => '',
            'expectedColumn' => 4,
            'expectedChunks' => ['--- ', '', "\r\n", ''],
        ];

        yield 'empty child without a header' => [
            'header' => '',
            'childChunks' => [''],
            'footer' => '',
            'expectedColumn' => 0,
            'expectedChunks' => ['', '', ''],
        ];
    }

    /**
     * @param list<string> $childChunks
     * @param list<string> $expectedChunks
     */
    #[DataProvider('provideDumpWritesTheLinesBehindTheRootNodeCases')]
    public function testDumpWritesTheLinesBehindTheRootNode(
        array $childChunks,
        string $blankLines,
        ?string $comment,
        int $spacesBefore,
        array $expectedChunks,
    ): void {
        $closingComment = null;
        if ($comment !== null) {
            $closingComment = $this->createStub(Comment::class);
            $reflection = new \ReflectionObject($closingComment);
            $reflection->getProperty('comment')->setRawValue($closingComment, $comment);
            $reflection->getProperty('spacesBefore')->setRawValue($closingComment, $spacesBefore);
            $reflection->getProperty('leadingSpaces')->setRawValue($closingComment, 1);
        }

        $child = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($child);
        $reflection->getProperty('yaml')->setValue($child, null);
        $reflection->getProperty('lineComment')->setRawValue($child, null);
        $reflection->getProperty('trailingComment')->setRawValue($child, null);
        $reflection->getProperty('anchor')->setRawValue($child, null);
        $reflection->getProperty('tag')->setRawValue($child, null);

        $document = $this->createStub(YamlDocument::class);
        $reflection = new \ReflectionObject($document);
        $reflection->getProperty('yaml')->setValue($document, null);
        $reflection->getProperty('data')->setRawValue($document, $child);
        $reflection->getProperty('documentHeader')->setRawValue($document, "---\r\n");
        $reflection->getProperty('documentFooter')->setRawValue($document, "...\r\n");
        $reflection->getProperty('format')->setRawValue($document, new DocumentFormat($blankLines));
        $reflection->getProperty('closingComment')->setRawValue($document, $closingComment);

        $childDumper = $this->createStub(NodeDumperInterface::class);
        $childDumper->method('dump')->willReturn($childChunks);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($childDumper);

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(
                new YamlDocumentDumper()->setNodeDumpers($nodeDumpers)->dump($document, false, LineBreak::CRLF),
                false,
            ),
            'The document should write the blank lines and the comment lines behind its root node.',
        );
    }

    /**
     * @return iterable<string, array{
     *     childChunks: list<string>,
     *     blankLines: string,
     *     comment: null|string,
     *     spacesBefore: int,
     *     expectedChunks: list<string>,
     * }>
     */
    public static function provideDumpWritesTheLinesBehindTheRootNodeCases(): iterable
    {
        yield 'blank lines behind a regenerated scalar' => [
            'childChunks' => ['a'],
            'blankLines' => "\r\n\r\n",
            'comment' => null,
            'spacesBefore' => 0,
            'expectedChunks' => ["---\r\n", 'a', "\r\n", "\r\n\r\n", "...\r\n"],
        ];

        yield 'comment lines behind a regenerated scalar' => [
            'childChunks' => ['a'],
            'blankLines' => '',
            'comment' => "c\nd",
            'spacesBefore' => 2,
            'expectedChunks' => ["---\r\n", 'a', "\r\n", "  # c\r\n  # d\r\n", "...\r\n"],
        ];

        yield 'blank lines and comment lines behind a root node ending in a line break' => [
            'childChunks' => ["[1, 2]\r\n"],
            'blankLines' => "\r\n",
            'comment' => 'c',
            'spacesBefore' => 0,
            'expectedChunks' => ["---\r\n", "[1, 2]\r\n", "\r\n", "# c\r\n", "...\r\n"],
        ];

        yield 'comment lines behind an empty root node' => [
            'childChunks' => [''],
            'blankLines' => '',
            'comment' => 'c',
            'spacesBefore' => 0,
            'expectedChunks' => ["---\r\n", '', "# c\r\n", "...\r\n"],
        ];
    }

    /**
     * @param class-string<YamlMapping|YamlSequence> $childClass
     */
    #[DataProvider('provideDumpMovesABlockCollectionOffTheMarkerLineCases')]
    public function testDumpMovesABlockCollectionOffTheMarkerLine(string $childClass): void
    {
        $child = $this->createStub($childClass);
        $reflection = new \ReflectionObject($child);
        $reflection->getProperty('yaml')->setValue($child, null);
        $reflection->getProperty('lineComment')->setRawValue($child, null);
        $reflection->getProperty('trailingComment')->setRawValue($child, null);
        $reflection->getProperty('anchor')->setRawValue($child, null);
        $reflection->getProperty('tag')->setRawValue($child, null);
        $reflection->getProperty('data')->setRawValue($child, [$this->createStub(YamlNode::class)]);

        $document = $this->createStub(YamlDocument::class);
        $reflection = new \ReflectionObject($document);
        $reflection->getProperty('yaml')->setValue($document, null);
        $reflection->getProperty('data')->setRawValue($document, $child);
        $reflection->getProperty('documentHeader')->setRawValue($document, "# c\n---  ");
        $reflection->getProperty('documentFooter')->setRawValue($document, '');
        $reflection->getProperty('format')->setRawValue($document, new DocumentFormat());
        $reflection->getProperty('closingComment')->setRawValue($document, null);

        $childDumper = $this->createMock(NodeDumperInterface::class);
        $childDumper->expects($this->once())
            ->method('dump')
            ->with($child, false, LineBreak::CRLF, 0, 0)
            ->willReturn(["a: 1\r\n"])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($child::class)->willReturn($childDumper);

        $this->assertSame(
            ["# c\n---\r\n", "a: 1\r\n", ''],
            iterator_to_array(
                new YamlDocumentDumper()->setNodeDumpers($nodeDumpers)->dump($document, false, LineBreak::CRLF),
                false,
            ),
            'A block collection can not start behind "--- ", so it should start on the next line.',
        );
    }

    public function testDumpWritesTheCommentLinesOfABlockCollectionMovedOffTheMarkerLine(): void
    {
        $comment = $this->createStub(Comment::class);
        $reflection = new \ReflectionObject($comment);
        $reflection->getProperty('comment')->setRawValue($comment, 'c');
        $reflection->getProperty('spacesBefore')->setRawValue($comment, 0);
        $reflection->getProperty('leadingSpaces')->setRawValue($comment, 1);

        $child = $this->createStub(YamlMapping::class);
        $reflection = new \ReflectionObject($child);
        $reflection->getProperty('yaml')->setValue($child, null);
        $reflection->getProperty('lineComment')->setRawValue($child, $comment);
        $reflection->getProperty('trailingComment')->setRawValue($child, null);
        $reflection->getProperty('anchor')->setRawValue($child, null);
        $reflection->getProperty('tag')->setRawValue($child, null);
        $reflection->getProperty('data')->setRawValue($child, [$this->createStub(YamlNode::class)]);

        $document = $this->createStub(YamlDocument::class);
        $reflection = new \ReflectionObject($document);
        $reflection->getProperty('yaml')->setValue($document, null);
        $reflection->getProperty('data')->setRawValue($document, $child);
        $reflection->getProperty('documentHeader')->setRawValue($document, '--- ');
        $reflection->getProperty('documentFooter')->setRawValue($document, '');
        $reflection->getProperty('format')->setRawValue($document, new DocumentFormat());
        $reflection->getProperty('closingComment')->setRawValue($document, null);

        $childDumper = $this->createMock(NodeDumperInterface::class);
        $childDumper->expects($this->once())
            ->method('dump')
            ->with($child, false, LineBreak::LF, 0, 0)
            ->willReturn(["a: 1\n"])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($child::class)->willReturn($childDumper);

        $this->assertSame(
            ["---\n", "# c\n", "a: 1\n", ''],
            iterator_to_array(
                new YamlDocumentDumper()->setNodeDumpers($nodeDumpers)->dump($document, false),
                false,
            ),
            'A block collection moved off the marker line starts a line, so its comment lines should stand above it.',
        );
    }

    /**
     * @param class-string<YamlMapping|YamlSequence> $childClass
     */
    #[DataProvider('provideDumpMovesABlockCollectionOffTheMarkerLineCases')]
    public function testDumpKeepsAnEmptyBlockCollectionBehindTheMarker(string $childClass): void
    {
        $child = $this->createStub($childClass);
        $reflection = new \ReflectionObject($child);
        $reflection->getProperty('yaml')->setValue($child, null);
        $reflection->getProperty('lineComment')->setRawValue($child, null);
        $reflection->getProperty('trailingComment')->setRawValue($child, null);
        $reflection->getProperty('anchor')->setRawValue($child, null);
        $reflection->getProperty('tag')->setRawValue($child, null);
        $reflection->getProperty('data')->setRawValue($child, []);

        $document = $this->createStub(YamlDocument::class);
        $reflection = new \ReflectionObject($document);
        $reflection->getProperty('yaml')->setValue($document, null);
        $reflection->getProperty('data')->setRawValue($document, $child);
        $reflection->getProperty('documentHeader')->setRawValue($document, '--- ');
        $reflection->getProperty('documentFooter')->setRawValue($document, '');
        $reflection->getProperty('format')->setRawValue($document, new DocumentFormat());
        $reflection->getProperty('closingComment')->setRawValue($document, null);

        $childDumper = $this->createMock(NodeDumperInterface::class);
        $childDumper->expects($this->once())
            ->method('dump')
            ->with($child, false, LineBreak::LF, 0, 4)
            ->willReturn(['{}'])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($child::class)->willReturn($childDumper);

        $this->assertSame(
            ['--- ', '{}', "\n", ''],
            iterator_to_array(new YamlDocumentDumper()->setNodeDumpers($nodeDumpers)->dump($document, false), false),
            'An empty collection is written in flow style, which may stand behind "--- ".',
        );
    }

    /**
     * @return iterable<string, array{childClass: class-string<YamlMapping|YamlSequence>}>
     */
    public static function provideDumpMovesABlockCollectionOffTheMarkerLineCases(): iterable
    {
        yield 'mapping' => ['childClass' => YamlMapping::class];

        yield 'sequence' => ['childClass' => YamlSequence::class];
    }

    public function testDumpRegeneratesAChangedDocument(): void
    {
        $yaml = $this->createMock(YamlReference::class);
        $yaml->expects($this->never())->method('lines');

        $child = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($child);
        $reflection->getProperty('yaml')->setValue($child, null);
        $reflection->getProperty('lineComment')->setRawValue($child, null);
        $reflection->getProperty('trailingComment')->setRawValue($child, null);
        $reflection->getProperty('anchor')->setRawValue($child, null);
        $reflection->getProperty('tag')->setRawValue($child, null);

        $document = $this->createStub(YamlDocument::class);
        $reflection = new \ReflectionObject($document);
        $reflection->getProperty('yaml')->setValue($document, $yaml);
        $reflection->getProperty('wasChanged')->setValue($document, true);
        $reflection->getProperty('data')->setRawValue($document, $child);
        $reflection->getProperty('documentHeader')->setRawValue($document, "---\n");
        $reflection->getProperty('documentFooter')->setRawValue($document, '');
        $reflection->getProperty('format')->setRawValue($document, new DocumentFormat());
        $reflection->getProperty('closingComment')->setRawValue($document, null);

        $childDumper = $this->createMock(NodeDumperInterface::class);
        $childDumper->expects($this->once())
            ->method('dump')
            ->with($child, false, LineBreak::LF, 0, 0)
            ->willReturn(["a\n"])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($child::class)->willReturn($childDumper);

        $this->assertSame(
            ["---\n", "a\n", ''],
            iterator_to_array(
                new YamlDocumentDumper()->setNodeDumpers($nodeDumpers)->dump($document, false),
                false,
            ),
            'A changed document should be regenerated instead of copied.',
        );
    }

    public function testDumpRegeneratesAnUnchangedDocumentWhenForced(): void
    {
        $yaml = $this->createMock(YamlReference::class);
        $yaml->expects($this->never())->method('lines');

        $child = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($child);
        $reflection->getProperty('yaml')->setValue($child, null);
        $reflection->getProperty('lineComment')->setRawValue($child, null);
        $reflection->getProperty('trailingComment')->setRawValue($child, null);
        $reflection->getProperty('anchor')->setRawValue($child, null);
        $reflection->getProperty('tag')->setRawValue($child, null);

        $document = $this->createStub(YamlDocument::class);
        $reflection = new \ReflectionObject($document);
        $reflection->getProperty('yaml')->setValue($document, $yaml);
        $reflection->getProperty('data')->setRawValue($document, $child);
        $reflection->getProperty('documentHeader')->setRawValue($document, "---\n");
        $reflection->getProperty('documentFooter')->setRawValue($document, '');
        $reflection->getProperty('format')->setRawValue($document, new DocumentFormat());
        $reflection->getProperty('closingComment')->setRawValue($document, null);

        $childDumper = $this->createMock(NodeDumperInterface::class);
        $childDumper->expects($this->once())
            ->method('dump')
            ->with($child, true, LineBreak::LF, 0, 0)
            ->willReturn(["a\n"])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($child::class)->willReturn($childDumper);

        $this->assertSame(
            ["---\n", "a\n", ''],
            iterator_to_array(
                new YamlDocumentDumper()->setNodeDumpers($nodeDumpers)->dump($document, true),
                false,
            ),
            'A forced dump should regenerate the document and pass the flag on to its child.',
        );
    }

    public function testDumpThrowsWithoutNodeDumpers(): void
    {
        $document = $this->createStub(YamlDocument::class);
        new \ReflectionProperty(YamlNode::class, 'yaml')->setValue($document, null);

        $this->expectException(DumperException::class);
        $this->expectExceptionMessage('YamlDocumentDumper requires the node dumper collection to be set.');

        iterator_to_array(new YamlDocumentDumper()->dump($document, false), false);
    }

    /**
     * @param class-string<YamlMapping|YamlString> $childClass
     * @param list<string>                         $expectedChunks
     */
    #[DataProvider('provideDumpWritesTheTagOfTheRootNodeCases')]
    public function testDumpWritesTheTagOfTheRootNode(
        string $childClass,
        string $header,
        string $whitespace,
        bool $wasChanged,
        int $expectedColumn,
        array $expectedChunks,
    ): void {
        $child = $this->createStub($childClass);
        $reflection = new \ReflectionObject($child);
        $reflection->getProperty('yaml')->setValue($child, $this->createStub(YamlReference::class));
        $reflection->getProperty('wasChanged')->setValue($child, $wasChanged);
        $reflection->getProperty('originalParent')->setValue($child, null);
        $reflection->getProperty('lineComment')->setRawValue($child, null);
        $reflection->getProperty('trailingComment')->setRawValue($child, null);
        $reflection->getProperty('anchor')->setRawValue($child, null);
        $reflection->getProperty('tag')->setRawValue($child, new Tag('!t', $whitespace));
        $reflection->getProperty('data')->setRawValue(
            $child,
            $childClass === YamlMapping::class ? [$this->createStub(YamlNode::class)] : 'x',
        );

        $document = $this->createStub(YamlDocument::class);
        $reflection = new \ReflectionObject($document);
        $reflection->getProperty('yaml')->setValue($document, null);
        $reflection->getProperty('data')->setRawValue($document, $child);
        $reflection->getProperty('documentHeader')->setRawValue($document, $header);
        $reflection->getProperty('documentFooter')->setRawValue($document, '');
        $reflection->getProperty('format')->setRawValue($document, new DocumentFormat());
        $reflection->getProperty('closingComment')->setRawValue($document, null);

        $childDumper = $this->createMock(NodeDumperInterface::class);
        $childDumper->expects($this->once())
            ->method('dump')
            ->with($child, false, LineBreak::CRLF, 0, $expectedColumn)
            ->willReturn([$expectedColumn > 0 ? 'x' : "x\r\n"])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($child::class)->willReturn($childDumper);

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(
                new YamlDocumentDumper()->setNodeDumpers($nodeDumpers)->dump($document, false, LineBreak::CRLF),
                false,
            ),
            'The tag should stand in front of the root node, which stays on the line below the tag only when it must.',
        );
    }

    /**
     * @return iterable<string, array{
     *     childClass: class-string<YamlMapping|YamlString>,
     *     header: string,
     *     whitespace: string,
     *     wasChanged: bool,
     *     expectedColumn: int,
     *     expectedChunks: list<string>,
     * }>
     */
    public static function provideDumpWritesTheTagOfTheRootNodeCases(): iterable
    {
        yield 'scalar behind the marker' => [
            'childClass' => YamlString::class,
            'header' => '--- ',
            'whitespace' => '  ',
            'wasChanged' => true,
            'expectedColumn' => 8,
            'expectedChunks' => ['--- ', '!t  ', 'x', "\r\n", ''],
        ];

        yield 'scalar without a header' => [
            'childClass' => YamlString::class,
            'header' => '',
            'whitespace' => ' ',
            'wasChanged' => true,
            'expectedColumn' => 3,
            'expectedChunks' => ['', '!t ', 'x', "\r\n", ''],
        ];

        yield 'regenerated scalar from the line below the tag' => [
            'childClass' => YamlString::class,
            'header' => "---\r\n",
            'whitespace' => "\r\n",
            'wasChanged' => true,
            'expectedColumn' => 3,
            'expectedChunks' => ["---\r\n", '!t ', 'x', "\r\n", ''],
        ];

        yield 'copied scalar from the line below the tag' => [
            'childClass' => YamlString::class,
            'header' => "---\r\n",
            'whitespace' => "\r\n",
            'wasChanged' => false,
            'expectedColumn' => 0,
            'expectedChunks' => ["---\r\n", "!t\r\n", "x\r\n", ''],
        ];

        yield 'copied scalar behind the tag' => [
            'childClass' => YamlString::class,
            'header' => '--- ',
            'whitespace' => ' ',
            'wasChanged' => false,
            'expectedColumn' => 7,
            'expectedChunks' => ['--- ', '!t ', 'x', "\r\n", ''],
        ];

        yield 'block collection behind the marker' => [
            'childClass' => YamlMapping::class,
            'header' => '--- ',
            'whitespace' => "\r\n",
            'wasChanged' => true,
            'expectedColumn' => 0,
            'expectedChunks' => ['--- ', "!t\r\n", "x\r\n", ''],
        ];

        yield 'block collection behind a tag that ends in a space' => [
            'childClass' => YamlMapping::class,
            'header' => '--- ',
            'whitespace' => ' ',
            'wasChanged' => true,
            'expectedColumn' => 0,
            'expectedChunks' => ['--- ', "!t\r\n", "x\r\n", ''],
        ];
    }

    #[DataProvider('provideDumpPutsAnAnchoredRootNodeBehindTheMarkerCases')]
    public function testDumpPutsAnAnchoredRootNodeBehindTheMarker(string $header, string $expectedHeader): void
    {
        $child = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($child);
        $reflection->getProperty('yaml')->setValue($child, null);
        $reflection->getProperty('lineComment')->setRawValue($child, null);
        $reflection->getProperty('trailingComment')->setRawValue($child, null);
        $reflection->getProperty('anchor')->setRawValue($child, new Anchor('a', ' '));
        $reflection->getProperty('tag')->setRawValue($child, null);

        $document = $this->createStub(YamlDocument::class);
        $reflection = new \ReflectionObject($document);
        $reflection->getProperty('yaml')->setValue($document, null);
        $reflection->getProperty('data')->setRawValue($document, $child);
        $reflection->getProperty('documentHeader')->setRawValue($document, $header);
        $reflection->getProperty('documentFooter')->setRawValue($document, '');
        $reflection->getProperty('format')->setRawValue($document, new DocumentFormat());
        $reflection->getProperty('closingComment')->setRawValue($document, null);

        $childDumper = $this->createMock(NodeDumperInterface::class);
        $childDumper->expects($this->once())
            ->method('dump')
            ->with($child, false, LineBreak::LF, 0, 7)
            ->willReturn(['x'])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($child::class)->willReturn($childDumper);

        $this->assertSame(
            [$expectedHeader, '&a ', 'x', "\n", ''],
            iterator_to_array(new YamlDocumentDumper()->setNodeDumpers($nodeDumpers)->dump($document, false), false),
            'A root node takes an anchor only behind "---" on the marker\'s line, so it should move there.',
        );
    }

    /**
     * @return iterable<string, array{header: string, expectedHeader: string}>
     */
    public static function provideDumpPutsAnAnchoredRootNodeBehindTheMarkerCases(): iterable
    {
        yield 'behind the marker' => ['header' => '--- ', 'expectedHeader' => '--- '];

        yield 'below the marker' => ['header' => "%YAML 1.2\r\n---\r\n", 'expectedHeader' => "%YAML 1.2\r\n--- "];

        yield 'without a header' => ['header' => '', 'expectedHeader' => '--- '];

        yield 'below comment lines without a marker' => ['header' => "# c\n", 'expectedHeader' => "# c\n--- "];

        yield 'below a comment line that ends in a marker' => [
            'header' => "# ---\n",
            'expectedHeader' => "# ---\n--- ",
        ];
    }

    #[DataProvider('provideDumpThrowsForAnAnchoredRootNodeBelowAMarkerWithACommentCases')]
    public function testDumpThrowsForAnAnchoredRootNodeBelowAMarkerWithAComment(string $header): void
    {
        $child = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($child);
        $reflection->getProperty('yaml')->setValue($child, null);
        $reflection->getProperty('lineComment')->setRawValue($child, null);
        $reflection->getProperty('trailingComment')->setRawValue($child, null);
        $reflection->getProperty('anchor')->setRawValue($child, new Anchor('a', ' '));
        $reflection->getProperty('tag')->setRawValue($child, null);

        $document = $this->createStub(YamlDocument::class);
        $reflection = new \ReflectionObject($document);
        $reflection->getProperty('yaml')->setValue($document, null);
        $reflection->getProperty('data')->setRawValue($document, $child);
        $reflection->getProperty('documentHeader')->setRawValue($document, $header);

        $this->expectException(DumperException::class);
        $this->expectExceptionMessage('Not implemented.');

        iterator_to_array(
            new YamlDocumentDumper()
                ->setNodeDumpers($this->createStub(NodeDumperCollection::class))
                ->dump($document, false),
            false,
        );
    }

    /**
     * @return iterable<string, array{header: string}>
     */
    public static function provideDumpThrowsForAnAnchoredRootNodeBelowAMarkerWithACommentCases(): iterable
    {
        yield 'marker on the first line' => ['header' => "--- # c\n"];

        yield 'marker below a directive' => ['header' => "%YAML 1.2\n--- # c\n"];
    }

    public function testDumpKeepsTheTagOfTheRootNodeOnTheLineBelowItsAnchor(): void
    {
        $child = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($child);
        $reflection->getProperty('yaml')->setValue($child, null);
        $reflection->getProperty('lineComment')->setRawValue($child, null);
        $reflection->getProperty('trailingComment')->setRawValue($child, null);
        $reflection->getProperty('anchor')->setRawValue($child, new Anchor('a', "\n  ", 4));
        $reflection->getProperty('tag')->setRawValue($child, new Tag('!t', ' ', 9));

        $document = $this->createStub(YamlDocument::class);
        $reflection = new \ReflectionObject($document);
        $reflection->getProperty('yaml')->setValue($document, null);
        $reflection->getProperty('data')->setRawValue($document, $child);
        $reflection->getProperty('documentHeader')->setRawValue($document, '--- ');
        $reflection->getProperty('documentFooter')->setRawValue($document, '');
        $reflection->getProperty('format')->setRawValue($document, new DocumentFormat());
        $reflection->getProperty('closingComment')->setRawValue($document, null);

        $childDumper = $this->createStub(NodeDumperInterface::class);
        $childDumper->method('dump')->willReturn(['x']);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($childDumper);

        $this->assertSame(
            ['--- ', "&a\n  !t ", 'x', "\n", ''],
            iterator_to_array(new YamlDocumentDumper()->setNodeDumpers($nodeDumpers)->dump($document, false), false),
            'A root node sits in no block collection, so the tag on the line below its anchor should not move.',
        );
    }

    public function testDumpWritesTheCommentsAroundTheRootNode(): void
    {
        $lineComment = $this->createStub(Comment::class);
        $reflection = new \ReflectionObject($lineComment);
        $reflection->getProperty('comment')->setRawValue($lineComment, "first\n  second");
        $reflection->getProperty('spacesBefore')->setRawValue($lineComment, 1);
        $reflection->getProperty('leadingSpaces')->setRawValue($lineComment, 1);

        $trailingComment = $this->createStub(Comment::class);
        $reflection = new \ReflectionObject($trailingComment);
        $reflection->getProperty('comment')->setRawValue($trailingComment, "c\nd");
        $reflection->getProperty('spacesBefore')->setRawValue($trailingComment, 1);
        $reflection->getProperty('leadingSpaces')->setRawValue($trailingComment, 1);

        $child = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($child);
        $reflection->getProperty('yaml')->setValue($child, null);
        $reflection->getProperty('lineComment')->setRawValue($child, $lineComment);
        $reflection->getProperty('trailingComment')->setRawValue($child, $trailingComment);
        $reflection->getProperty('anchor')->setRawValue($child, null);
        $reflection->getProperty('tag')->setRawValue($child, null);

        $document = $this->createStub(YamlDocument::class);
        $reflection = new \ReflectionObject($document);
        $reflection->getProperty('yaml')->setValue($document, null);
        $reflection->getProperty('data')->setRawValue($document, $child);
        $reflection->getProperty('documentHeader')->setRawValue($document, "---\n");
        $reflection->getProperty('documentFooter')->setRawValue($document, '');
        $reflection->getProperty('format')->setRawValue($document, new DocumentFormat());
        $reflection->getProperty('closingComment')->setRawValue($document, null);

        $childDumper = $this->createStub(NodeDumperInterface::class);
        $childDumper->method('dump')->willReturn(['xy']);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($childDumper);

        $this->assertSame(
            ["---\n", " # first\n #   second\n", 'xy', " # c\n   # d", "\n", ''],
            iterator_to_array(new YamlDocumentDumper()->setNodeDumpers($nodeDumpers)->dump($document, false), false),
            'The comment lines should stand in front of the root node, and the trailing comment behind it.',
        );
    }

    /**
     * @param list<string> $expectedChunks
     */
    #[DataProvider('provideDumpWritesTheTrailingCommentBehindARootNodeOnTheMarkerLineCases')]
    public function testDumpWritesTheTrailingCommentBehindARootNodeOnTheMarkerLine(
        ?Anchor $anchor,
        string $childChunk,
        array $expectedChunks,
    ): void {
        $trailingComment = $this->createStub(Comment::class);
        $reflection = new \ReflectionObject($trailingComment);
        $reflection->getProperty('comment')->setRawValue($trailingComment, "c\nd");
        $reflection->getProperty('spacesBefore')->setRawValue($trailingComment, 1);
        $reflection->getProperty('leadingSpaces')->setRawValue($trailingComment, 1);

        $child = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($child);
        $reflection->getProperty('yaml')->setValue($child, null);
        $reflection->getProperty('lineComment')->setRawValue($child, null);
        $reflection->getProperty('trailingComment')->setRawValue($child, $trailingComment);
        $reflection->getProperty('anchor')->setRawValue($child, $anchor);
        $reflection->getProperty('tag')->setRawValue($child, new Tag('!t', ' ', 9));

        $document = $this->createStub(YamlDocument::class);
        $reflection = new \ReflectionObject($document);
        $reflection->getProperty('yaml')->setValue($document, null);
        $reflection->getProperty('data')->setRawValue($document, $child);
        $reflection->getProperty('documentHeader')->setRawValue($document, '--- ');
        $reflection->getProperty('documentFooter')->setRawValue($document, '');
        $reflection->getProperty('format')->setRawValue($document, new DocumentFormat());
        $reflection->getProperty('closingComment')->setRawValue($document, null);

        $childDumper = $this->createStub(NodeDumperInterface::class);
        $childDumper->method('dump')->willReturn([$childChunk]);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($childDumper);

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(new YamlDocumentDumper()->setNodeDumpers($nodeDumpers)->dump($document, false), false),
            'The further lines of the trailing comment should start with its \'#\' sign below the first one, behind '
                .'the marker.',
        );
    }

    /**
     * @return iterable<string, array{anchor: ?Anchor, childChunk: string, expectedChunks: list<string>}>
     */
    public static function provideDumpWritesTheTrailingCommentBehindARootNodeOnTheMarkerLineCases(): iterable
    {
        yield 'tag behind the marker' => [
            'anchor' => null,
            'childChunk' => 'x',
            'expectedChunks' => ['--- ', '!t ', 'x', " # c\n         # d", "\n", ''],
        ];

        yield 'tag on the line below the anchor' => [
            'anchor' => new Anchor('a', "\n  ", 4),
            'childChunk' => 'x',
            'expectedChunks' => ['--- ', "&a\n  !t ", 'x', " # c\n       # d", "\n", ''],
        ];

        yield 'root node spanning lines' => [
            'anchor' => null,
            'childChunk' => "x\n  yz",
            'expectedChunks' => ['--- ', '!t ', "x\n  yz", " # c\n     # d", "\n", ''],
        ];
    }

    /**
     * @param list<string> $expectedChunks
     */
    #[DataProvider('provideDumpLeavesTheCommentsToTheCopyOfARootNodeThatHoldsThemCases')]
    public function testDumpLeavesTheCommentsToTheCopyOfARootNodeThatHoldsThem(
        bool $wasChanged,
        array $expectedChunks,
    ): void {
        $lineComment = $this->createStub(Comment::class);
        $reflection = new \ReflectionObject($lineComment);
        $reflection->getProperty('comment')->setRawValue($lineComment, 'c');
        $reflection->getProperty('spacesBefore')->setRawValue($lineComment, 0);
        $reflection->getProperty('leadingSpaces')->setRawValue($lineComment, 1);

        $trailingComment = $this->createStub(Comment::class);
        $reflection = new \ReflectionObject($trailingComment);
        $reflection->getProperty('comment')->setRawValue($trailingComment, 'd');
        $reflection->getProperty('spacesBefore')->setRawValue($trailingComment, 1);
        $reflection->getProperty('leadingSpaces')->setRawValue($trailingComment, 1);

        $child = $this->createStub(YamlString::class);
        $reflection = new \ReflectionObject($child);
        $reflection->getProperty('yaml')->setValue(
            $child,
            new YamlReference(new YamlDataHolder("# c\nx # d\n"), 0, 10),
        );
        $reflection->getProperty('originalParent')->setValue($child, null);
        $reflection->getProperty('wasChanged')->setValue($child, $wasChanged);
        $reflection->getProperty('lineComment')->setRawValue($child, $lineComment);
        $reflection->getProperty('trailingComment')->setRawValue($child, $trailingComment);
        $reflection->getProperty('anchor')->setRawValue($child, null);
        $reflection->getProperty('tag')->setRawValue($child, null);
        $reflection->getProperty('format')->setRawValue(
            $child,
            new StringFormat(StringType::PLAIN, null, null, null, null, null),
        );

        $document = $this->createStub(YamlDocument::class);
        $reflection = new \ReflectionObject($document);
        $reflection->getProperty('yaml')->setValue($document, null);
        $reflection->getProperty('data')->setRawValue($document, $child);
        $reflection->getProperty('documentHeader')->setRawValue($document, '');
        $reflection->getProperty('documentFooter')->setRawValue($document, '');
        $reflection->getProperty('format')->setRawValue($document, new DocumentFormat());
        $reflection->getProperty('closingComment')->setRawValue($document, null);

        $childDumper = $this->createStub(NodeDumperInterface::class);
        $childDumper->method('dump')->willReturn([$wasChanged ? 'x' : "# c\nx # d\n"]);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($childDumper);

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(new YamlDocumentDumper()->setNodeDumpers($nodeDumpers)->dump($document, false), false),
            'A copied root node that holds its comments should write them itself.',
        );
    }

    /**
     * @return iterable<string, array{wasChanged: bool, expectedChunks: list<string>}>
     */
    public static function provideDumpLeavesTheCommentsToTheCopyOfARootNodeThatHoldsThemCases(): iterable
    {
        yield 'copied root node' => ['wasChanged' => false, 'expectedChunks' => ['', "# c\nx # d\n", '']];

        yield 'regenerated root node' => [
            'wasChanged' => true,
            'expectedChunks' => ['', "# c\n", 'x', ' # d', "\n", ''],
        ];
    }

    public function testDumpLeavesTheTrailingCommentOfABlockScalarToIt(): void
    {
        $trailingComment = $this->createStub(Comment::class);
        $reflection = new \ReflectionObject($trailingComment);
        $reflection->getProperty('comment')->setRawValue($trailingComment, 'c');
        $reflection->getProperty('spacesBefore')->setRawValue($trailingComment, 1);
        $reflection->getProperty('leadingSpaces')->setRawValue($trailingComment, 1);

        $child = $this->createStub(YamlString::class);
        $reflection = new \ReflectionObject($child);
        $reflection->getProperty('yaml')->setValue($child, null);
        $reflection->getProperty('lineComment')->setRawValue($child, null);
        $reflection->getProperty('trailingComment')->setRawValue($child, $trailingComment);
        $reflection->getProperty('anchor')->setRawValue($child, null);
        $reflection->getProperty('tag')->setRawValue($child, null);
        $reflection->getProperty('format')->setRawValue(
            $child,
            new StringFormat(StringType::FOLDED, ChompingIndicator::CLIP, null, null, 2, null),
        );

        $document = $this->createStub(YamlDocument::class);
        $reflection = new \ReflectionObject($document);
        $reflection->getProperty('yaml')->setValue($document, null);
        $reflection->getProperty('data')->setRawValue($document, $child);
        $reflection->getProperty('documentHeader')->setRawValue($document, '');
        $reflection->getProperty('documentFooter')->setRawValue($document, '');
        $reflection->getProperty('format')->setRawValue($document, new DocumentFormat());
        $reflection->getProperty('closingComment')->setRawValue($document, null);

        $childDumper = $this->createStub(NodeDumperInterface::class);
        $childDumper->method('dump')->willReturn(['>', "\n  x"]);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($childDumper);

        $this->assertSame(
            ['', '>', "\n  x", "\n", ''],
            iterator_to_array(new YamlDocumentDumper()->setNodeDumpers($nodeDumpers)->dump($document, false), false),
            'The comment behind the header of a root block scalar should be left to the scalar.',
        );
    }

    #[DataProvider('provideDumpWritesTheTrailingCommentOfARootBlockCollectionBehindItsPropertiesCases')]
    public function testDumpWritesTheTrailingCommentOfARootBlockCollectionBehindItsProperties(
        ?Tag $tag,
        string $expectedProperties,
    ): void {
        $trailingComment = $this->createStub(Comment::class);
        $reflection = new \ReflectionObject($trailingComment);
        $reflection->getProperty('comment')->setRawValue($trailingComment, "c\nd");
        $reflection->getProperty('spacesBefore')->setRawValue($trailingComment, 1);
        $reflection->getProperty('leadingSpaces')->setRawValue($trailingComment, 1);

        $child = $this->createStub(YamlMapping::class);
        $reflection = new \ReflectionObject($child);
        $reflection->getProperty('yaml')->setValue($child, null);
        $reflection->getProperty('lineComment')->setRawValue($child, null);
        $reflection->getProperty('trailingComment')->setRawValue($child, $trailingComment);
        $reflection->getProperty('anchor')->setRawValue($child, new Anchor('a', $tag === null ? "  \n" : "\n  ", 4));
        $reflection->getProperty('tag')->setRawValue($child, $tag);
        $reflection->getProperty('data')->setRawValue($child, [$this->createStub(YamlNode::class)]);

        $document = $this->createStub(YamlDocument::class);
        $reflection = new \ReflectionObject($document);
        $reflection->getProperty('yaml')->setValue($document, null);
        $reflection->getProperty('data')->setRawValue($document, $child);
        $reflection->getProperty('documentHeader')->setRawValue($document, '--- ');
        $reflection->getProperty('documentFooter')->setRawValue($document, '');
        $reflection->getProperty('format')->setRawValue($document, new DocumentFormat());
        $reflection->getProperty('closingComment')->setRawValue($document, null);

        $childDumper = $this->createStub(NodeDumperInterface::class);
        $childDumper->method('dump')->willReturn(["a: 1\n"]);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($childDumper);

        $this->assertSame(
            ['--- ', $expectedProperties, "a: 1\n", ''],
            iterator_to_array(new YamlDocumentDumper()->setNodeDumpers($nodeDumpers)->dump($document, false), false),
            'A root block collection starts on the line below its properties, so its comment should stand behind them.',
        );
    }

    /**
     * @return iterable<string, array{tag: ?Tag, expectedProperties: string}>
     */
    public static function provideDumpWritesTheTrailingCommentOfARootBlockCollectionBehindItsPropertiesCases(): iterable
    {
        yield 'anchor' => ['tag' => null, 'expectedProperties' => "&a # c\n       # d\n"];

        yield 'tag on the line below the anchor' => [
            'tag' => new Tag('!tag', "  \n", 9),
            'expectedProperties' => "&a\n  !tag # c\n       # d\n",
        ];
    }

    #[DataProvider('provideDumpThrowsForCommentLinesInFrontOfARootNodeBehindTheMarkerCases')]
    public function testDumpThrowsForCommentLinesInFrontOfARootNodeBehindTheMarker(
        string $header,
        ?Anchor $anchor,
    ): void {
        $child = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($child);
        $reflection->getProperty('yaml')->setValue($child, null);
        $reflection->getProperty('lineComment')->setRawValue($child, $this->createStub(Comment::class));
        $reflection->getProperty('trailingComment')->setRawValue($child, null);
        $reflection->getProperty('anchor')->setRawValue($child, $anchor);
        $reflection->getProperty('tag')->setRawValue($child, null);

        $document = $this->createStub(YamlDocument::class);
        $reflection = new \ReflectionObject($document);
        $reflection->getProperty('yaml')->setValue($document, null);
        $reflection->getProperty('data')->setRawValue($document, $child);
        $reflection->getProperty('documentHeader')->setRawValue($document, $header);

        $this->expectException(DumperException::class);
        $this->expectExceptionMessage('Not implemented.');

        iterator_to_array(
            new YamlDocumentDumper()
                ->setNodeDumpers($this->createStub(NodeDumperCollection::class))
                ->dump($document, false),
            false,
        );
    }

    /**
     * @return iterable<string, array{header: string, anchor: ?Anchor}>
     */
    public static function provideDumpThrowsForCommentLinesInFrontOfARootNodeBehindTheMarkerCases(): iterable
    {
        yield 'root node behind the marker' => ['header' => '--- ', 'anchor' => null];

        yield 'anchored root node below the marker' => ['header' => "---\n", 'anchor' => new Anchor('a', ' ')];

        yield 'anchored root node without a header' => ['header' => '', 'anchor' => new Anchor('a', ' ')];
    }

    #[DataProvider('provideDumpMovesTheCommentLinesOfARootNodeFromDeepInsideAFileCases')]
    public function testDumpMovesTheCommentLinesOfARootNodeFromDeepInsideAFile(
        bool $hasSource,
        bool $hasOriginalParent,
        string $expectedComment,
    ): void {
        $lineComment = $this->createStub(Comment::class);
        $reflection = new \ReflectionObject($lineComment);
        $reflection->getProperty('comment')->setRawValue($lineComment, 'c');
        $reflection->getProperty('spacesBefore')->setRawValue($lineComment, 2);
        $reflection->getProperty('leadingSpaces')->setRawValue($lineComment, 1);

        $mapping = $this->createStub(YamlMapping::class);
        new \ReflectionProperty(YamlNode::class, 'yaml')->setValue(
            $mapping,
            new YamlReference(new YamlDataHolder("  k: 1\n"), 0, 7),
        );

        $child = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($child);
        $reflection->getProperty('yaml')->setValue($child, $hasSource ? $this->createStub(YamlReference::class) : null);
        $reflection->getProperty('originalParent')->setValue($child, $hasOriginalParent ? $mapping : null);
        $reflection->getProperty('wasChanged')->setValue($child, true);
        $reflection->getProperty('lineComment')->setRawValue($child, $lineComment);
        $reflection->getProperty('trailingComment')->setRawValue($child, null);
        $reflection->getProperty('anchor')->setRawValue($child, null);
        $reflection->getProperty('tag')->setRawValue($child, null);

        $document = $this->createStub(YamlDocument::class);
        $reflection = new \ReflectionObject($document);
        $reflection->getProperty('yaml')->setValue($document, null);
        $reflection->getProperty('data')->setRawValue($document, $child);
        $reflection->getProperty('documentHeader')->setRawValue($document, '');
        $reflection->getProperty('documentFooter')->setRawValue($document, '');
        $reflection->getProperty('format')->setRawValue($document, new DocumentFormat());
        $reflection->getProperty('closingComment')->setRawValue($document, null);

        $childDumper = $this->createStub(NodeDumperInterface::class);
        $childDumper->method('dump')->willReturn(['x']);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($childDumper);

        $this->assertSame(
            ['', $expectedComment, 'x', "\n", ''],
            iterator_to_array(new YamlDocumentDumper()->setNodeDumpers($nodeDumpers)->dump($document, false), false),
            'The comment lines should move by as many columns as the block collection of the root node moved.',
        );
    }

    /**
     * @return iterable<string, array{hasSource: bool, hasOriginalParent: bool, expectedComment: string}>
     */
    public static function provideDumpMovesTheCommentLinesOfARootNodeFromDeepInsideAFileCases(): iterable
    {
        yield 'root node from deep inside a file' => [
            'hasSource' => true,
            'hasOriginalParent' => true,
            'expectedComment' => "# c\n",
        ];

        yield 'new root node below a parent' => [
            'hasSource' => false,
            'hasOriginalParent' => true,
            'expectedComment' => "  # c\n",
        ];

        yield 'root node with a source but without a parent' => [
            'hasSource' => true,
            'hasOriginalParent' => false,
            'expectedComment' => "  # c\n",
        ];
    }

    public function testDumpMovesThePropertiesOfARootNodeFromDeepInsideAFile(): void
    {
        $mapping = $this->createStub(YamlMapping::class);
        new \ReflectionProperty(YamlNode::class, 'yaml')->setValue(
            $mapping,
            new YamlReference(new YamlDataHolder("  k: 1\n"), 0, 7),
        );

        $child = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($child);
        $reflection->getProperty('yaml')->setValue($child, $this->createStub(YamlReference::class));
        $reflection->getProperty('originalParent')->setValue($child, $mapping);
        $reflection->getProperty('wasChanged')->setValue($child, true);
        $reflection->getProperty('lineComment')->setRawValue($child, null);
        $reflection->getProperty('trailingComment')->setRawValue($child, null);
        $reflection->getProperty('anchor')->setRawValue($child, new Anchor('a', "\n    ", 7));
        $reflection->getProperty('tag')->setRawValue($child, new Tag('!t', ' ', 14));

        $document = $this->createStub(YamlDocument::class);
        $reflection = new \ReflectionObject($document);
        $reflection->getProperty('yaml')->setValue($document, null);
        $reflection->getProperty('data')->setRawValue($document, $child);
        $reflection->getProperty('documentHeader')->setRawValue($document, '--- ');
        $reflection->getProperty('documentFooter')->setRawValue($document, '');
        $reflection->getProperty('format')->setRawValue($document, new DocumentFormat());
        $reflection->getProperty('closingComment')->setRawValue($document, null);

        $childDumper = $this->createStub(NodeDumperInterface::class);
        $childDumper->method('dump')->willReturn(['x']);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($childDumper);

        $this->assertSame(
            ['--- ', "&a\n  !t ", 'x', "\n", ''],
            iterator_to_array(new YamlDocumentDumper()->setNodeDumpers($nodeDumpers)->dump($document, false), false),
            'A property on the line below the first one should move by as many columns as the root node moved.',
        );
    }

    public function testDumpThrowsForATrailingCommentOfARootBlockCollection(): void
    {
        $child = $this->createStub(YamlMapping::class);
        $reflection = new \ReflectionObject($child);
        $reflection->getProperty('yaml')->setValue($child, null);
        $reflection->getProperty('lineComment')->setRawValue($child, null);
        $reflection->getProperty('trailingComment')->setRawValue($child, $this->createStub(Comment::class));
        $reflection->getProperty('anchor')->setRawValue($child, null);
        $reflection->getProperty('tag')->setRawValue($child, null);
        $reflection->getProperty('data')->setRawValue($child, [$this->createStub(YamlNode::class)]);

        $document = $this->createStub(YamlDocument::class);
        $reflection = new \ReflectionObject($document);
        $reflection->getProperty('yaml')->setValue($document, null);
        $reflection->getProperty('data')->setRawValue($document, $child);
        $reflection->getProperty('documentHeader')->setRawValue($document, '');

        $this->expectException(DumperException::class);
        $this->expectExceptionMessage('Not implemented.');

        iterator_to_array(
            new YamlDocumentDumper()
                ->setNodeDumpers($this->createStub(NodeDumperCollection::class))
                ->dump($document, false),
            false,
        );
    }
}
