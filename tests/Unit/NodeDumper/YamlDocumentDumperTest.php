<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\NodeDumper;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\DumpOptions;
use YamlSurgeon\Enum\ChompingIndicator;
use YamlSurgeon\Enum\LineCommentPlacement;
use YamlSurgeon\Exception\DumperException;
use YamlSurgeon\Format\BlockCollectionFormat;
use YamlSurgeon\Format\DocumentFormat;
use YamlSurgeon\Format\StringFormat;
use YamlSurgeon\Node\Anchor;
use YamlSurgeon\Node\Directive;
use YamlSurgeon\Node\LineComment;
use YamlSurgeon\Node\Tag;
use YamlSurgeon\Node\TrailingComment;
use YamlSurgeon\Node\YamlDocument;
use YamlSurgeon\Node\YamlMapping;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlNull;
use YamlSurgeon\Node\YamlSequence;
use YamlSurgeon\Node\YamlString;
use YamlSurgeon\NodeDumper\DirectiveDumperInterface;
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
#[UsesClass(DumpOptions::class)]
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
                new YamlDocumentDumper()->setNodeDumpers($nodeDumpers)->dump($document, new DumpOptions()),
                false,
            ),
            'An unchanged document should be copied from its source line by line.',
        );
    }

    public function testDumpCopiesAnUnchangedDocumentWithoutDirectivesWhenTheyAreLeftOut(): void
    {
        $yaml = $this->createMock(YamlReference::class);
        $yaml->expects($this->once())->method('lines')->willReturn(["---\n", "a: 1\n"]);

        $document = $this->createStub(YamlDocument::class);
        $reflection = new \ReflectionObject($document);
        $reflection->getProperty('yaml')->setValue($document, $yaml);
        $reflection->getProperty('directives')->setRawValue($document, []);

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->never())->method('getDumper');

        $this->assertSame(
            ["---\n", "a: 1\n"],
            iterator_to_array(
                new YamlDocumentDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($document, new DumpOptions(withDirectives: false)),
                false,
            ),
            'An unchanged document without directives should be copied from its source.',
        );
    }

    public function testDumpRegeneratesAnUnchangedDocumentToLeaveOutItsDirectives(): void
    {
        $yaml = $this->createMock(YamlReference::class);
        $yaml->expects($this->never())->method('lines');

        $directiveDumper = $this->createMock(DirectiveDumperInterface::class);
        $directiveDumper->expects($this->never())->method('dump');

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
        $reflection->getProperty('directives')->setRawValue($document, [$this->createStub(Directive::class)]);
        $reflection->getProperty('hasStartMarker')->setRawValue($document, true);
        $reflection->getProperty('startMarkerLineComment')->setRawValue($document, null);
        $reflection->getProperty('startMarkerTrailingComment')->setRawValue($document, null);
        $reflection->getProperty('hasEndMarker')->setRawValue($document, false);
        $reflection->getProperty('endMarkerTrailingComment')->setRawValue($document, null);
        $reflection->getProperty('endMarkerClosingComment')->setRawValue($document, null);
        $reflection->getProperty('format')->setRawValue($document, new DocumentFormat());
        $reflection->getProperty('closingComment')->setRawValue($document, null);

        $childDumper = $this->createMock(NodeDumperInterface::class);
        $childDumper->expects($this->once())
            ->method('dump')
            ->with($child, new DumpOptions(withDirectives: false), 0, 0)
            ->willReturn(["a\n"])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($child::class)->willReturn($childDumper);

        $this->assertSame(
            ["---\n", "a\n"],
            iterator_to_array(
                new YamlDocumentDumper($directiveDumper)
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($document, new DumpOptions(withDirectives: false)),
                false,
            ),
            'An unchanged document should be regenerated without its directives, because its source holds them.',
        );
    }

    /**
     * @param list<string> $childChunks
     * @param list<string> $expectedChunks
     */
    #[DataProvider('provideDumpRegeneratesTheDocumentCases')]
    public function testDumpRegeneratesTheDocument(
        bool $hasStartMarker,
        DocumentFormat $format,
        array $childChunks,
        bool $hasEndMarker,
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
        $reflection->getProperty('directives')->setRawValue($document, []);
        $reflection->getProperty('hasStartMarker')->setRawValue($document, $hasStartMarker);
        $reflection->getProperty('startMarkerLineComment')->setRawValue($document, null);
        $reflection->getProperty('startMarkerTrailingComment')->setRawValue($document, null);
        $reflection->getProperty('hasEndMarker')->setRawValue($document, $hasEndMarker);
        $reflection->getProperty('endMarkerTrailingComment')->setRawValue($document, null);
        $reflection->getProperty('endMarkerClosingComment')->setRawValue($document, null);
        $reflection->getProperty('format')->setRawValue($document, $format);
        $reflection->getProperty('closingComment')->setRawValue($document, null);

        $childDumper = $this->createMock(NodeDumperInterface::class);
        $childDumper->expects($this->once())
            ->method('dump')
            ->with($child, new DumpOptions(), 0, $expectedColumn)
            ->willReturn($childChunks)
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($child::class)->willReturn($childDumper);

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(
                new YamlDocumentDumper()->setNodeDumpers($nodeDumpers)->dump($document, new DumpOptions()),
                false,
            ),
            'A document without a source should write its header, its child and its footer.',
        );
    }

    /**
     * @return iterable<string, array{
     *     hasStartMarker: bool,
     *     format: DocumentFormat,
     *     childChunks: list<string>,
     *     hasEndMarker: bool,
     *     expectedColumn: int,
     *     expectedChunks: list<string>,
     * }>
     */
    public static function provideDumpRegeneratesTheDocumentCases(): iterable
    {
        yield 'child without a line break' => [
            'hasStartMarker' => true,
            'format' => new DocumentFormat(),
            'childChunks' => ['a'],
            'hasEndMarker' => true,
            'expectedColumn' => 0,
            'expectedChunks' => ["---\n", 'a', "\n", "...\n"],
        ];

        yield 'child ending in a line break' => [
            'hasStartMarker' => true,
            'format' => new DocumentFormat(),
            'childChunks' => ["a # c\n"],
            'hasEndMarker' => false,
            'expectedColumn' => 0,
            'expectedChunks' => ["---\n", "a # c\n"],
        ];

        yield 'child behind the marker' => [
            'hasStartMarker' => true,
            'format' => new DocumentFormat()->withLineBreaksBeforeRootNode(0),
            'childChunks' => ['a'],
            'hasEndMarker' => false,
            'expectedColumn' => 4,
            'expectedChunks' => ['--- ', 'a', "\n"],
        ];

        yield 'child behind the marker and several spaces' => [
            'hasStartMarker' => true,
            'format' => new DocumentFormat()->withLineBreaksBeforeRootNode(0)->withSpacesBeforeRootNode(3),
            'childChunks' => ['a'],
            'hasEndMarker' => false,
            'expectedColumn' => 6,
            'expectedChunks' => ['---   ', 'a', "\n"],
        ];

        yield 'empty child below the marker' => [
            'hasStartMarker' => true,
            'format' => new DocumentFormat(),
            'childChunks' => [''],
            'hasEndMarker' => false,
            'expectedColumn' => 0,
            'expectedChunks' => ["---\n", ''],
        ];

        yield 'empty child behind the marker' => [
            'hasStartMarker' => true,
            'format' => new DocumentFormat()->withLineBreaksBeforeRootNode(0),
            'childChunks' => [''],
            'hasEndMarker' => false,
            'expectedColumn' => 4,
            'expectedChunks' => ['--- ', '', "\n"],
        ];

        yield 'empty child without a marker' => [
            'hasStartMarker' => false,
            'format' => new DocumentFormat(),
            'childChunks' => [''],
            'hasEndMarker' => false,
            'expectedColumn' => 0,
            'expectedChunks' => ['', ''],
        ];

        yield 'empty child without a marker in front of an end marker' => [
            'hasStartMarker' => false,
            'format' => new DocumentFormat(),
            'childChunks' => [''],
            'hasEndMarker' => true,
            'expectedColumn' => 0,
            'expectedChunks' => ['', '', "...\n"],
        ];
    }

    /**
     * @param list<string> $childChunks
     * @param list<string> $expectedChunks
     */
    #[DataProvider('provideDumpWritesTheLinesBehindTheRootNodeCases')]
    public function testDumpWritesTheLinesBehindTheRootNode(
        array $childChunks,
        int $blankLines,
        ?string $comment,
        int $spacesBefore,
        array $expectedChunks,
    ): void {
        $closingComment = null;
        if ($comment !== null) {
            $closingComment = $this->createStub(LineComment::class);
            $reflection = new \ReflectionClass(LineComment::class);
            $reflection->getProperty('text')->setRawValue($closingComment, $comment);
            $reflection->getProperty('indentation')->setRawValue($closingComment, $spacesBefore);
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
        $reflection->getProperty('directives')->setRawValue($document, []);
        $reflection->getProperty('hasStartMarker')->setRawValue($document, true);
        $reflection->getProperty('startMarkerLineComment')->setRawValue($document, null);
        $reflection->getProperty('startMarkerTrailingComment')->setRawValue($document, null);
        $reflection->getProperty('hasEndMarker')->setRawValue($document, true);
        $reflection->getProperty('endMarkerTrailingComment')->setRawValue($document, null);
        $reflection->getProperty('endMarkerClosingComment')->setRawValue($document, null);
        $reflection->getProperty('format')->setRawValue(
            $document,
            new DocumentFormat()->withBlankLinesBehindRootNode($blankLines),
        );
        $reflection->getProperty('closingComment')->setRawValue($document, $closingComment);

        $childDumper = $this->createStub(NodeDumperInterface::class);
        $childDumper->method('dump')->willReturn($childChunks);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($childDumper);

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(
                new YamlDocumentDumper()->setNodeDumpers($nodeDumpers)->dump($document, new DumpOptions()),
                false,
            ),
            'The document should write the blank lines and the comment lines behind its root node.',
        );
    }

    /**
     * @return iterable<string, array{
     *     childChunks: list<string>,
     *     blankLines: int,
     *     comment: null|string,
     *     spacesBefore: int,
     *     expectedChunks: list<string>,
     * }>
     */
    public static function provideDumpWritesTheLinesBehindTheRootNodeCases(): iterable
    {
        yield 'blank lines behind a regenerated scalar' => [
            'childChunks' => ['a'],
            'blankLines' => 2,
            'comment' => null,
            'spacesBefore' => 0,
            'expectedChunks' => ["---\n", 'a', "\n", "\n\n", "...\n"],
        ];

        yield 'comment lines behind a regenerated scalar' => [
            'childChunks' => ['a'],
            'blankLines' => 0,
            'comment' => "c\nd",
            'spacesBefore' => 2,
            'expectedChunks' => ["---\n", 'a', "\n", "  # c\n  # d\n", "...\n"],
        ];

        yield 'blank lines and comment lines behind a root node ending in a line break' => [
            'childChunks' => ["[1, 2]\n"],
            'blankLines' => 1,
            'comment' => 'c',
            'spacesBefore' => 0,
            'expectedChunks' => ["---\n", "[1, 2]\n", "\n", "# c\n", "...\n"],
        ];

        yield 'comment lines behind an empty root node' => [
            'childChunks' => [''],
            'blankLines' => 0,
            'comment' => 'c',
            'spacesBefore' => 0,
            'expectedChunks' => ["---\n", '', "# c\n", "...\n"],
        ];
    }

    public function testDumpWritesTheDirectivesAndTheCommentsAroundTheMarkers(): void
    {
        $comments = ['production' => null, 'main' => null, 'end' => null, 'generated' => null];
        $commentTexts = [
            'production' => [LineComment::class, 'indentation', 2, 'Production'],
            'main' => [TrailingComment::class, 'spacesBefore', 2, "main\nmore"],
            'end' => [TrailingComment::class, 'spacesBefore', 1, "end\nmore"],
            'generated' => [LineComment::class, 'indentation', 1, 'Generated'],
        ];
        foreach ($commentTexts as $name => [$class, $spacesProperty, $spaces, $text]) {
            $comments[$name] = $this->createStub($class);
            $reflection = new \ReflectionClass($class);
            $reflection->getProperty('text')->setRawValue($comments[$name], $text);
            $reflection->getProperty($spacesProperty)->setRawValue($comments[$name], $spaces);
            $reflection->getProperty('leadingSpaces')->setRawValue($comments[$name], 1);
        }

        $versionDirective = $this->createStub(Directive::class);
        $tagDirective = $this->createStub(Directive::class);

        $directiveDumper = $this->createMock(DirectiveDumperInterface::class);
        $directiveDumper->expects($this->exactly(2))
            ->method('dump')
            ->willReturnMap([
                [$versionDirective, "%YAML 1.2\n"],
                [$tagDirective, "%TAG !a! tag:a,2026:\n"],
            ])
        ;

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
        $reflection->getProperty('directives')->setRawValue($document, [$versionDirective, $tagDirective]);
        $reflection->getProperty('hasStartMarker')->setRawValue($document, true);
        $reflection->getProperty('startMarkerLineComment')->setRawValue($document, $comments['production']);
        $reflection->getProperty('startMarkerTrailingComment')->setRawValue($document, $comments['main']);
        $reflection->getProperty('hasEndMarker')->setRawValue($document, true);
        $reflection->getProperty('endMarkerTrailingComment')->setRawValue($document, $comments['end']);
        $reflection->getProperty('endMarkerClosingComment')->setRawValue($document, $comments['generated']);
        $reflection->getProperty('format')->setRawValue(
            $document,
            new DocumentFormat()
                ->withBlankLinesBeforeStartMarker(1)
                ->withBlankLinesBehindEndMarker(1),
        );
        $reflection->getProperty('closingComment')->setRawValue($document, null);

        $childDumper = $this->createStub(NodeDumperInterface::class);
        $childDumper->method('dump')->willReturn(['a']);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($childDumper);

        $this->assertSame(
            [
                "%YAML 1.2\n%TAG !a! tag:a,2026:\n\n  # Production\n---  # main\n     # more\n",
                'a',
                "\n",
                "... # end\n    # more\n\n # Generated\n",
            ],
            iterator_to_array(
                new YamlDocumentDumper($directiveDumper)
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($document, new DumpOptions()),
                false,
            ),
            'The directives, the markers and the comments and blank lines around them should stand where they were '
                .'read.',
        );
    }

    /**
     * @param class-string<YamlMapping|YamlSequence> $childClass
     */
    #[DataProvider('provideDumpMovesABlockCollectionOffTheMarkerLineCases')]
    public function testDumpMovesABlockCollectionOffTheMarkerLine(string $childClass): void
    {
        $comment = $this->createStub(LineComment::class);
        $reflection = new \ReflectionClass(LineComment::class);
        $reflection->getProperty('text')->setRawValue($comment, 'c');
        $reflection->getProperty('indentation')->setRawValue($comment, 0);
        $reflection->getProperty('leadingSpaces')->setRawValue($comment, 1);
        $reflection->getProperty('blankLines')->setRawValue($comment, []);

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
        $reflection->getProperty('directives')->setRawValue($document, []);
        $reflection->getProperty('hasStartMarker')->setRawValue($document, true);
        $reflection->getProperty('startMarkerLineComment')->setRawValue($document, $comment);
        $reflection->getProperty('startMarkerTrailingComment')->setRawValue($document, null);
        $reflection->getProperty('hasEndMarker')->setRawValue($document, false);
        $reflection->getProperty('endMarkerTrailingComment')->setRawValue($document, null);
        $reflection->getProperty('endMarkerClosingComment')->setRawValue($document, null);
        $reflection->getProperty('format')->setRawValue(
            $document,
            new DocumentFormat()->withLineBreaksBeforeRootNode(0)->withSpacesBeforeRootNode(2),
        );
        $reflection->getProperty('closingComment')->setRawValue($document, null);

        $childDumper = $this->createMock(NodeDumperInterface::class);
        $childDumper->expects($this->once())
            ->method('dump')
            ->with($child, new DumpOptions(), 0, 0)
            ->willReturn(["a: 1\n"])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($child::class)->willReturn($childDumper);

        $this->assertSame(
            ["# c\n---\n", "a: 1\n"],
            iterator_to_array(
                new YamlDocumentDumper()->setNodeDumpers($nodeDumpers)->dump($document, new DumpOptions()),
                false,
            ),
            'A block collection can not start behind "--- ", so it should start on the next line.',
        );
    }

    public function testDumpWritesTheCommentLinesOfABlockCollectionMovedOffTheMarkerLine(): void
    {
        $comment = $this->createStub(LineComment::class);
        $reflection = new \ReflectionClass(LineComment::class);
        $reflection->getProperty('text')->setRawValue($comment, 'c');
        $reflection->getProperty('indentation')->setRawValue($comment, 0);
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
        $reflection->getProperty('directives')->setRawValue($document, []);
        $reflection->getProperty('hasStartMarker')->setRawValue($document, true);
        $reflection->getProperty('startMarkerLineComment')->setRawValue($document, null);
        $reflection->getProperty('startMarkerTrailingComment')->setRawValue($document, null);
        $reflection->getProperty('hasEndMarker')->setRawValue($document, false);
        $reflection->getProperty('endMarkerTrailingComment')->setRawValue($document, null);
        $reflection->getProperty('endMarkerClosingComment')->setRawValue($document, null);
        $reflection->getProperty('format')->setRawValue(
            $document,
            new DocumentFormat()->withLineBreaksBeforeRootNode(0),
        );
        $reflection->getProperty('closingComment')->setRawValue($document, null);

        $childDumper = $this->createMock(NodeDumperInterface::class);
        $childDumper->expects($this->once())
            ->method('dump')
            ->with($child, new DumpOptions(), 0, 0)
            ->willReturn(["a: 1\n"])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($child::class)->willReturn($childDumper);

        $this->assertSame(
            ["---\n", "# c\n", "a: 1\n"],
            iterator_to_array(
                new YamlDocumentDumper()->setNodeDumpers($nodeDumpers)->dump($document, new DumpOptions()),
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
        $reflection->getProperty('directives')->setRawValue($document, []);
        $reflection->getProperty('hasStartMarker')->setRawValue($document, true);
        $reflection->getProperty('startMarkerLineComment')->setRawValue($document, null);
        $reflection->getProperty('startMarkerTrailingComment')->setRawValue($document, null);
        $reflection->getProperty('hasEndMarker')->setRawValue($document, false);
        $reflection->getProperty('endMarkerTrailingComment')->setRawValue($document, null);
        $reflection->getProperty('endMarkerClosingComment')->setRawValue($document, null);
        $reflection->getProperty('format')->setRawValue(
            $document,
            new DocumentFormat()->withLineBreaksBeforeRootNode(0),
        );
        $reflection->getProperty('closingComment')->setRawValue($document, null);

        $childDumper = $this->createMock(NodeDumperInterface::class);
        $childDumper->expects($this->once())
            ->method('dump')
            ->with($child, new DumpOptions(), 0, 4)
            ->willReturn(['{}'])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($child::class)->willReturn($childDumper);

        $this->assertSame(
            ['--- ', '{}', "\n"],
            iterator_to_array(
                new YamlDocumentDumper()->setNodeDumpers($nodeDumpers)->dump($document, new DumpOptions()),
                false,
            ),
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
        $reflection->getProperty('directives')->setRawValue($document, []);
        $reflection->getProperty('hasStartMarker')->setRawValue($document, true);
        $reflection->getProperty('startMarkerLineComment')->setRawValue($document, null);
        $reflection->getProperty('startMarkerTrailingComment')->setRawValue($document, null);
        $reflection->getProperty('hasEndMarker')->setRawValue($document, false);
        $reflection->getProperty('endMarkerTrailingComment')->setRawValue($document, null);
        $reflection->getProperty('endMarkerClosingComment')->setRawValue($document, null);
        $reflection->getProperty('format')->setRawValue($document, new DocumentFormat());
        $reflection->getProperty('closingComment')->setRawValue($document, null);

        $childDumper = $this->createMock(NodeDumperInterface::class);
        $childDumper->expects($this->once())
            ->method('dump')
            ->with($child, new DumpOptions(), 0, 0)
            ->willReturn(["a\n"])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($child::class)->willReturn($childDumper);

        $this->assertSame(
            ["---\n", "a\n"],
            iterator_to_array(
                new YamlDocumentDumper()->setNodeDumpers($nodeDumpers)->dump($document, new DumpOptions()),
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
        $reflection->getProperty('directives')->setRawValue($document, []);
        $reflection->getProperty('hasStartMarker')->setRawValue($document, true);
        $reflection->getProperty('startMarkerLineComment')->setRawValue($document, null);
        $reflection->getProperty('startMarkerTrailingComment')->setRawValue($document, null);
        $reflection->getProperty('hasEndMarker')->setRawValue($document, false);
        $reflection->getProperty('endMarkerTrailingComment')->setRawValue($document, null);
        $reflection->getProperty('endMarkerClosingComment')->setRawValue($document, null);
        $reflection->getProperty('format')->setRawValue($document, new DocumentFormat());
        $reflection->getProperty('closingComment')->setRawValue($document, null);

        $childDumper = $this->createMock(NodeDumperInterface::class);
        $childDumper->expects($this->once())
            ->method('dump')
            ->with($child, new DumpOptions(forceRecreate: true), 0, 0)
            ->willReturn(["a\n"])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($child::class)->willReturn($childDumper);

        $this->assertSame(
            ["---\n", "a\n"],
            iterator_to_array(
                new YamlDocumentDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($document, new DumpOptions(forceRecreate: true)),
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

        iterator_to_array(new YamlDocumentDumper()->dump($document, new DumpOptions()), false);
    }

    /**
     * @param class-string<YamlMapping|YamlString> $childClass
     * @param list<string>                         $expectedChunks
     */
    #[DataProvider('provideDumpWritesTheTagOfTheRootNodeCases')]
    public function testDumpWritesTheTagOfTheRootNode(
        string $childClass,
        bool $hasStartMarker,
        DocumentFormat $format,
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
        $reflection->getProperty('tag')->setRawValue($child, new Tag('!t'));
        $reflection->getProperty('data')->setRawValue(
            $child,
            $childClass === YamlMapping::class ? [$this->createStub(YamlNode::class)] : 'x',
        );

        $document = $this->createStub(YamlDocument::class);
        $reflection = new \ReflectionObject($document);
        $reflection->getProperty('yaml')->setValue($document, null);
        $reflection->getProperty('data')->setRawValue($document, $child);
        $reflection->getProperty('directives')->setRawValue($document, []);
        $reflection->getProperty('hasStartMarker')->setRawValue($document, $hasStartMarker);
        $reflection->getProperty('startMarkerLineComment')->setRawValue($document, null);
        $reflection->getProperty('startMarkerTrailingComment')->setRawValue($document, null);
        $reflection->getProperty('hasEndMarker')->setRawValue($document, false);
        $reflection->getProperty('endMarkerTrailingComment')->setRawValue($document, null);
        $reflection->getProperty('endMarkerClosingComment')->setRawValue($document, null);
        $reflection->getProperty('format')->setRawValue($document, $format);
        $reflection->getProperty('closingComment')->setRawValue($document, null);

        $childDumper = $this->createMock(NodeDumperInterface::class);
        $childDumper->expects($this->once())
            ->method('dump')
            ->with($child, new DumpOptions(), 0, $expectedColumn)
            ->willReturn([$expectedColumn > 0 ? 'x' : "x\n"])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($child::class)->willReturn($childDumper);

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(
                new YamlDocumentDumper()->setNodeDumpers($nodeDumpers)->dump($document, new DumpOptions()),
                false,
            ),
            'The tag should stand in front of the root node, which stays on the line below the tag only when it must.',
        );
    }

    /**
     * @return iterable<string, array{
     *     childClass: class-string<YamlMapping|YamlString>,
     *     hasStartMarker: bool,
     *     format: DocumentFormat,
     *     wasChanged: bool,
     *     expectedColumn: int,
     *     expectedChunks: list<string>,
     * }>
     */
    public static function provideDumpWritesTheTagOfTheRootNodeCases(): iterable
    {
        yield 'scalar behind the marker' => [
            'childClass' => YamlString::class,
            'hasStartMarker' => true,
            'format' => new DocumentFormat()->withLineBreaksBeforeRootNode(0)->withSpacesBeforeRootNode(2),
            'wasChanged' => true,
            'expectedColumn' => 8,
            'expectedChunks' => ['--- ', '!t  ', 'x', "\n"],
        ];

        yield 'scalar without a header' => [
            'childClass' => YamlString::class,
            'hasStartMarker' => false,
            'format' => new DocumentFormat()->withLineBreaksBeforeProperties(1)->withLineBreaksBeforeRootNode(0),
            'wasChanged' => true,
            'expectedColumn' => 3,
            'expectedChunks' => ['', '!t ', 'x', "\n"],
        ];

        yield 'regenerated scalar from the line below the tag' => [
            'childClass' => YamlString::class,
            'hasStartMarker' => true,
            'format' => new DocumentFormat()->withLineBreaksBeforeProperties(1),
            'wasChanged' => true,
            'expectedColumn' => 0,
            'expectedChunks' => ["---\n", "!t\n", "x\n"],
        ];

        yield 'copied scalar from the line below the tag' => [
            'childClass' => YamlString::class,
            'hasStartMarker' => true,
            'format' => new DocumentFormat()->withLineBreaksBeforeProperties(1),
            'wasChanged' => false,
            'expectedColumn' => 0,
            'expectedChunks' => ["---\n", "!t\n", "x\n"],
        ];

        yield 'copied scalar behind the tag' => [
            'childClass' => YamlString::class,
            'hasStartMarker' => true,
            'format' => new DocumentFormat()->withLineBreaksBeforeRootNode(0),
            'wasChanged' => false,
            'expectedColumn' => 7,
            'expectedChunks' => ['--- ', '!t ', 'x', "\n"],
        ];

        yield 'block collection behind the marker' => [
            'childClass' => YamlMapping::class,
            'hasStartMarker' => true,
            'format' => new DocumentFormat(),
            'wasChanged' => true,
            'expectedColumn' => 0,
            'expectedChunks' => ['--- ', "!t\n", "x\n"],
        ];

        yield 'block collection behind a tag that ends in a space' => [
            'childClass' => YamlMapping::class,
            'hasStartMarker' => true,
            'format' => new DocumentFormat()->withLineBreaksBeforeRootNode(0),
            'wasChanged' => true,
            'expectedColumn' => 0,
            'expectedChunks' => ['--- ', "!t\n", "x\n"],
        ];
    }

    #[DataProvider('provideDumpPutsAnAnchoredRootNodeBehindTheMarkerCases')]
    public function testDumpPutsAnAnchoredRootNodeBehindTheMarker(
        bool $hasStartMarker,
        DocumentFormat $format,
        ?string $directive,
        string $expectedHeader,
    ): void {
        $directives = $directive === null ? [] : [$this->createStub(Directive::class)];

        $directiveDumper = $this->createStub(DirectiveDumperInterface::class);
        $directiveDumper->method('dump')->willReturn($directive."\n");

        $child = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($child);
        $reflection->getProperty('yaml')->setValue($child, null);
        $reflection->getProperty('lineComment')->setRawValue($child, null);
        $reflection->getProperty('trailingComment')->setRawValue($child, null);
        $reflection->getProperty('anchor')->setRawValue($child, new Anchor('a'));
        $reflection->getProperty('tag')->setRawValue($child, null);

        $document = $this->createStub(YamlDocument::class);
        $reflection = new \ReflectionObject($document);
        $reflection->getProperty('yaml')->setValue($document, null);
        $reflection->getProperty('data')->setRawValue($document, $child);
        $reflection->getProperty('directives')->setRawValue($document, $directives);
        $reflection->getProperty('hasStartMarker')->setRawValue($document, $hasStartMarker);
        $reflection->getProperty('startMarkerLineComment')->setRawValue($document, null);
        $reflection->getProperty('startMarkerTrailingComment')->setRawValue($document, null);
        $reflection->getProperty('hasEndMarker')->setRawValue($document, false);
        $reflection->getProperty('endMarkerTrailingComment')->setRawValue($document, null);
        $reflection->getProperty('endMarkerClosingComment')->setRawValue($document, null);
        $reflection->getProperty('format')->setRawValue($document, $format);
        $reflection->getProperty('closingComment')->setRawValue($document, null);

        $childDumper = $this->createMock(NodeDumperInterface::class);
        $childDumper->expects($this->once())
            ->method('dump')
            ->with($child, new DumpOptions(), 0, 7)
            ->willReturn(['x'])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($child::class)->willReturn($childDumper);

        $this->assertSame(
            [$expectedHeader, '&a ', 'x', "\n"],
            iterator_to_array(
                new YamlDocumentDumper($directiveDumper)
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($document, new DumpOptions()),
                false,
            ),
            'A root node takes an anchor only behind "---" on the marker\'s line, so it should move there.',
        );
    }

    /**
     * @return iterable<string, array{
     *     hasStartMarker: bool,
     *     format: DocumentFormat,
     *     directive: null|string,
     *     expectedHeader: string,
     * }>
     */
    public static function provideDumpPutsAnAnchoredRootNodeBehindTheMarkerCases(): iterable
    {
        yield 'behind the marker' => [
            'hasStartMarker' => true,
            'format' => new DocumentFormat()->withLineBreaksBeforeRootNode(0),
            'directive' => null,
            'expectedHeader' => '--- ',
        ];

        yield 'below the marker' => [
            'hasStartMarker' => true,
            'format' => new DocumentFormat()->withLineBreaksBeforeProperties(1)->withLineBreaksBeforeRootNode(0),
            'directive' => null,
            'expectedHeader' => '--- ',
        ];

        yield 'below a marker below a directive' => [
            'hasStartMarker' => true,
            'format' => new DocumentFormat()->withLineBreaksBeforeProperties(1)->withLineBreaksBeforeRootNode(0),
            'directive' => '%YAML 1.2',
            'expectedHeader' => "%YAML 1.2\n--- ",
        ];

        yield 'without a marker' => [
            'hasStartMarker' => false,
            'format' => new DocumentFormat()->withLineBreaksBeforeProperties(1)->withLineBreaksBeforeRootNode(0),
            'directive' => null,
            'expectedHeader' => '--- ',
        ];
    }

    #[DataProvider('provideDumpMovesTheCommentOfTheMarkerBehindAnAddedAnchorCases')]
    public function testDumpMovesTheCommentOfTheMarkerBehindAnAddedAnchor(
        ?string $directive,
        Anchor $anchor,
        ?Tag $tag,
        DocumentFormat $format,
        string $expectedHeader,
        string $expectedProperties,
    ): void {
        $comment = $this->createStub(TrailingComment::class);
        $reflection = new \ReflectionClass(TrailingComment::class);
        $reflection->getProperty('text')->setRawValue($comment, "c\nd");
        $reflection->getProperty('spacesBefore')->setRawValue($comment, 1);
        $reflection->getProperty('leadingSpaces')->setRawValue($comment, 1);

        $directives = $directive === null ? [] : [$this->createStub(Directive::class)];

        $directiveDumper = $this->createStub(DirectiveDumperInterface::class);
        $directiveDumper->method('dump')->willReturn($directive."\n");

        $child = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($child);
        $reflection->getProperty('yaml')->setValue($child, null);
        $reflection->getProperty('lineComment')->setRawValue($child, null);
        $reflection->getProperty('trailingComment')->setRawValue($child, null);
        $reflection->getProperty('anchor')->setRawValue($child, $anchor);
        $reflection->getProperty('tag')->setRawValue($child, $tag);

        $document = $this->createStub(YamlDocument::class);
        $reflection = new \ReflectionObject($document);
        $reflection->getProperty('yaml')->setValue($document, null);
        $reflection->getProperty('data')->setRawValue($document, $child);
        $reflection->getProperty('directives')->setRawValue($document, $directives);
        $reflection->getProperty('hasStartMarker')->setRawValue($document, true);
        $reflection->getProperty('startMarkerLineComment')->setRawValue($document, null);
        $reflection->getProperty('startMarkerTrailingComment')->setRawValue($document, $comment);
        $reflection->getProperty('hasEndMarker')->setRawValue($document, false);
        $reflection->getProperty('endMarkerTrailingComment')->setRawValue($document, null);
        $reflection->getProperty('endMarkerClosingComment')->setRawValue($document, null);
        $reflection->getProperty('format')->setRawValue($document, $format);
        $reflection->getProperty('closingComment')->setRawValue($document, null);

        $childDumper = $this->createMock(NodeDumperInterface::class);
        $childDumper->expects($this->once())
            ->method('dump')
            ->with($child, new DumpOptions(), 0, 0)
            ->willReturn(['x'])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($child::class)->willReturn($childDumper);

        $this->assertSame(
            [$expectedHeader, $expectedProperties, 'x', "\n"],
            iterator_to_array(
                new YamlDocumentDumper($directiveDumper)
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($document, new DumpOptions()),
                false,
            ),
            'The anchor should stand behind "---", and the comment of the marker behind the anchor.',
        );
    }

    /**
     * @return iterable<string, array{
     *     directive: null|string,
     *     anchor: Anchor,
     *     tag: null|Tag,
     *     format: DocumentFormat,
     *     expectedHeader: string,
     *     expectedProperties: string,
     * }>
     */
    public static function provideDumpMovesTheCommentOfTheMarkerBehindAnAddedAnchorCases(): iterable
    {
        yield 'marker on the first line' => [
            'directive' => null,
            'anchor' => new Anchor('a'),
            'tag' => null,
            'format' => new DocumentFormat(),
            'expectedHeader' => '--- ',
            'expectedProperties' => "&a # c\n       # d\n",
        ];

        yield 'marker below a directive' => [
            'directive' => '%YAML 1.2',
            'anchor' => new Anchor('a'),
            'tag' => null,
            'format' => new DocumentFormat(),
            'expectedHeader' => "%YAML 1.2\n--- ",
            'expectedProperties' => "&a # c\n       # d\n",
        ];

        yield 'tag on the line below the anchor' => [
            'directive' => null,
            'anchor' => new Anchor('a'),
            'tag' => new Tag('!t'),
            'format' => new DocumentFormat()->withLineBreaksBetweenProperties(1)->withSpacesBetweenProperties(2),
            'expectedHeader' => '--- ',
            'expectedProperties' => "&a\n  !t # c\n     # d\n",
        ];
    }

    public function testDumpKeepsTheTagOfTheRootNodeOnTheLineBelowItsAnchor(): void
    {
        $child = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($child);
        $reflection->getProperty('yaml')->setValue($child, null);
        $reflection->getProperty('lineComment')->setRawValue($child, null);
        $reflection->getProperty('trailingComment')->setRawValue($child, null);
        $reflection->getProperty('anchor')->setRawValue($child, new Anchor('a'));
        $reflection->getProperty('tag')->setRawValue($child, new Tag('!t'));

        $document = $this->createStub(YamlDocument::class);
        $reflection = new \ReflectionObject($document);
        $reflection->getProperty('yaml')->setValue($document, null);
        $reflection->getProperty('data')->setRawValue($document, $child);
        $reflection->getProperty('directives')->setRawValue($document, []);
        $reflection->getProperty('hasStartMarker')->setRawValue($document, true);
        $reflection->getProperty('startMarkerLineComment')->setRawValue($document, null);
        $reflection->getProperty('startMarkerTrailingComment')->setRawValue($document, null);
        $reflection->getProperty('hasEndMarker')->setRawValue($document, false);
        $reflection->getProperty('endMarkerTrailingComment')->setRawValue($document, null);
        $reflection->getProperty('endMarkerClosingComment')->setRawValue($document, null);
        $reflection->getProperty('format')->setRawValue(
            $document,
            new DocumentFormat()
                ->withLineBreaksBetweenProperties(1)
                ->withSpacesBetweenProperties(2)
                ->withLineBreaksBeforeRootNode(0),
        );
        $reflection->getProperty('closingComment')->setRawValue($document, null);

        $childDumper = $this->createStub(NodeDumperInterface::class);
        $childDumper->method('dump')->willReturn(['x']);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($childDumper);

        $this->assertSame(
            ['--- ', "&a\n  !t ", 'x', "\n"],
            iterator_to_array(
                new YamlDocumentDumper()->setNodeDumpers($nodeDumpers)->dump($document, new DumpOptions()),
                false,
            ),
            'A root node sits in no block collection, so the tag on the line below its anchor should not move.',
        );
    }

    public function testDumpWritesTheCommentsAroundTheRootNode(): void
    {
        $lineComment = $this->createStub(LineComment::class);
        $reflection = new \ReflectionClass(LineComment::class);
        $reflection->getProperty('text')->setRawValue($lineComment, "first\n  second");
        $reflection->getProperty('indentation')->setRawValue($lineComment, 1);
        $reflection->getProperty('leadingSpaces')->setRawValue($lineComment, 1);

        $trailingComment = $this->createStub(TrailingComment::class);
        $reflection = new \ReflectionClass(TrailingComment::class);
        $reflection->getProperty('text')->setRawValue($trailingComment, "c\nd");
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
        $reflection->getProperty('directives')->setRawValue($document, []);
        $reflection->getProperty('hasStartMarker')->setRawValue($document, true);
        $reflection->getProperty('startMarkerLineComment')->setRawValue($document, null);
        $reflection->getProperty('startMarkerTrailingComment')->setRawValue($document, null);
        $reflection->getProperty('hasEndMarker')->setRawValue($document, false);
        $reflection->getProperty('endMarkerTrailingComment')->setRawValue($document, null);
        $reflection->getProperty('endMarkerClosingComment')->setRawValue($document, null);
        $reflection->getProperty('format')->setRawValue($document, new DocumentFormat());
        $reflection->getProperty('closingComment')->setRawValue($document, null);

        $childDumper = $this->createStub(NodeDumperInterface::class);
        $childDumper->method('dump')->willReturn(['xy']);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($childDumper);

        $this->assertSame(
            ["---\n", " # first\n #   second\n", 'xy', " # c\n   # d", "\n"],
            iterator_to_array(
                new YamlDocumentDumper()->setNodeDumpers($nodeDumpers)->dump($document, new DumpOptions()),
                false,
            ),
            'The comment lines should stand in front of the root node, and the trailing comment behind it.',
        );
    }

    /**
     * @param list<string> $expectedChunks
     */
    #[DataProvider('provideDumpWritesTheTrailingCommentBehindARootNodeOnTheMarkerLineCases')]
    public function testDumpWritesTheTrailingCommentBehindARootNodeOnTheMarkerLine(
        ?Anchor $anchor,
        DocumentFormat $format,
        string $childChunk,
        array $expectedChunks,
    ): void {
        $trailingComment = $this->createStub(TrailingComment::class);
        $reflection = new \ReflectionClass(TrailingComment::class);
        $reflection->getProperty('text')->setRawValue($trailingComment, "c\nd");
        $reflection->getProperty('spacesBefore')->setRawValue($trailingComment, 1);
        $reflection->getProperty('leadingSpaces')->setRawValue($trailingComment, 1);

        $child = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($child);
        $reflection->getProperty('yaml')->setValue($child, null);
        $reflection->getProperty('lineComment')->setRawValue($child, null);
        $reflection->getProperty('trailingComment')->setRawValue($child, $trailingComment);
        $reflection->getProperty('anchor')->setRawValue($child, $anchor);
        $reflection->getProperty('tag')->setRawValue($child, new Tag('!t'));

        $document = $this->createStub(YamlDocument::class);
        $reflection = new \ReflectionObject($document);
        $reflection->getProperty('yaml')->setValue($document, null);
        $reflection->getProperty('data')->setRawValue($document, $child);
        $reflection->getProperty('directives')->setRawValue($document, []);
        $reflection->getProperty('hasStartMarker')->setRawValue($document, true);
        $reflection->getProperty('startMarkerLineComment')->setRawValue($document, null);
        $reflection->getProperty('startMarkerTrailingComment')->setRawValue($document, null);
        $reflection->getProperty('hasEndMarker')->setRawValue($document, false);
        $reflection->getProperty('endMarkerTrailingComment')->setRawValue($document, null);
        $reflection->getProperty('endMarkerClosingComment')->setRawValue($document, null);
        $reflection->getProperty('format')->setRawValue($document, $format);
        $reflection->getProperty('closingComment')->setRawValue($document, null);

        $childDumper = $this->createStub(NodeDumperInterface::class);
        $childDumper->method('dump')->willReturn([$childChunk]);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($childDumper);

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(
                new YamlDocumentDumper()->setNodeDumpers($nodeDumpers)->dump($document, new DumpOptions()),
                false,
            ),
            'The further lines of the trailing comment should start with its \'#\' sign below the first one, behind '
                .'the marker.',
        );
    }

    /**
     * @return iterable<string, array{
     *     anchor: ?Anchor,
     *     format: DocumentFormat,
     *     childChunk: string,
     *     expectedChunks: list<string>,
     * }>
     */
    public static function provideDumpWritesTheTrailingCommentBehindARootNodeOnTheMarkerLineCases(): iterable
    {
        yield 'tag behind the marker' => [
            'anchor' => null,
            'format' => new DocumentFormat()->withLineBreaksBeforeRootNode(0),
            'childChunk' => 'x',
            'expectedChunks' => ['--- ', '!t ', 'x', " # c\n         # d", "\n"],
        ];

        yield 'tag on the line below the anchor' => [
            'anchor' => new Anchor('a'),
            'format' => new DocumentFormat()
                ->withLineBreaksBetweenProperties(1)
                ->withSpacesBetweenProperties(2)
                ->withLineBreaksBeforeRootNode(0),
            'childChunk' => 'x',
            'expectedChunks' => ['--- ', "&a\n  !t ", 'x', " # c\n       # d", "\n"],
        ];

        yield 'root node spanning lines' => [
            'anchor' => null,
            'format' => new DocumentFormat()->withLineBreaksBeforeRootNode(0),
            'childChunk' => "x\n  yz",
            'expectedChunks' => ['--- ', '!t ', "x\n  yz", " # c\n     # d", "\n"],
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
        $lineComment = $this->createStub(LineComment::class);
        $reflection = new \ReflectionClass(LineComment::class);
        $reflection->getProperty('text')->setRawValue($lineComment, 'c');
        $reflection->getProperty('indentation')->setRawValue($lineComment, 0);
        $reflection->getProperty('leadingSpaces')->setRawValue($lineComment, 1);

        $trailingComment = $this->createStub(TrailingComment::class);
        $reflection = new \ReflectionClass(TrailingComment::class);
        $reflection->getProperty('text')->setRawValue($trailingComment, 'd');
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
            new StringFormat(),
        );

        $document = $this->createStub(YamlDocument::class);
        $reflection = new \ReflectionObject($document);
        $reflection->getProperty('yaml')->setValue($document, null);
        $reflection->getProperty('data')->setRawValue($document, $child);
        $reflection->getProperty('directives')->setRawValue($document, []);
        $reflection->getProperty('hasStartMarker')->setRawValue($document, false);
        $reflection->getProperty('startMarkerLineComment')->setRawValue($document, null);
        $reflection->getProperty('startMarkerTrailingComment')->setRawValue($document, null);
        $reflection->getProperty('hasEndMarker')->setRawValue($document, false);
        $reflection->getProperty('endMarkerTrailingComment')->setRawValue($document, null);
        $reflection->getProperty('endMarkerClosingComment')->setRawValue($document, null);
        $reflection->getProperty('format')->setRawValue($document, new DocumentFormat());
        $reflection->getProperty('closingComment')->setRawValue($document, null);

        $childDumper = $this->createStub(NodeDumperInterface::class);
        $childDumper->method('dump')->willReturn([$wasChanged ? 'x' : "# c\nx # d\n"]);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($childDumper);

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(
                new YamlDocumentDumper()->setNodeDumpers($nodeDumpers)->dump($document, new DumpOptions()),
                false,
            ),
            'A copied root node that holds its comments should write them itself.',
        );
    }

    /**
     * @return iterable<string, array{wasChanged: bool, expectedChunks: list<string>}>
     */
    public static function provideDumpLeavesTheCommentsToTheCopyOfARootNodeThatHoldsThemCases(): iterable
    {
        yield 'copied root node' => ['wasChanged' => false, 'expectedChunks' => ['', "# c\nx # d\n"]];

        yield 'regenerated root node' => [
            'wasChanged' => true,
            'expectedChunks' => ['', "# c\n", 'x', ' # d', "\n"],
        ];
    }

    public function testDumpWritesTheCommentAboveTheTagOfACopiedRootCollectionThatOpensWithAComment(): void
    {
        $lineComment = $this->createStub(LineComment::class);
        $reflection = new \ReflectionClass(LineComment::class);
        $reflection->getProperty('text')->setRawValue($lineComment, 'c');
        $reflection->getProperty('indentation')->setRawValue($lineComment, 0);
        $reflection->getProperty('leadingSpaces')->setRawValue($lineComment, 1);

        $collectionFormat = $this->createStub(BlockCollectionFormat::class);
        new \ReflectionProperty(BlockCollectionFormat::class, 'indentation')->setValue($collectionFormat, 0);

        $child = $this->createStub(YamlMapping::class);
        $reflection = new \ReflectionObject($child);
        $reflection->getProperty('yaml')->setValue(
            $child,
            new YamlReference(new YamlDataHolder("# c\n!t\n# d\na: 1\n"), 7, 9),
        );
        $reflection->getProperty('originalParent')->setValue($child, null);
        $reflection->getProperty('wasChanged')->setValue($child, false);
        $reflection->getProperty('lineComment')->setRawValue($child, $lineComment);
        $reflection->getProperty('trailingComment')->setRawValue($child, null);
        $reflection->getProperty('anchor')->setRawValue($child, null);
        $reflection->getProperty('tag')->setRawValue($child, new Tag('!t'));
        $reflection->getProperty('data')->setRawValue($child, [$this->createStub(YamlNode::class)]);
        $reflection->getProperty('format')->setRawValue($child, $collectionFormat);

        $document = $this->createStub(YamlDocument::class);
        $reflection = new \ReflectionObject($document);
        $reflection->getProperty('yaml')->setValue($document, null);
        $reflection->getProperty('data')->setRawValue($document, $child);
        $reflection->getProperty('directives')->setRawValue($document, []);
        $reflection->getProperty('hasStartMarker')->setRawValue($document, false);
        $reflection->getProperty('startMarkerLineComment')->setRawValue($document, null);
        $reflection->getProperty('startMarkerTrailingComment')->setRawValue($document, null);
        $reflection->getProperty('hasEndMarker')->setRawValue($document, false);
        $reflection->getProperty('endMarkerTrailingComment')->setRawValue($document, null);
        $reflection->getProperty('endMarkerClosingComment')->setRawValue($document, null);
        $reflection->getProperty('format')->setRawValue(
            $document,
            new DocumentFormat()->withRootNodeCommentPlacement(LineCommentPlacement::IN_FRONT_OF_PROPERTIES),
        );
        $reflection->getProperty('closingComment')->setRawValue($document, null);

        $childDumper = $this->createStub(NodeDumperInterface::class);
        $childDumper->method('dump')->willReturn(["# d\na: 1\n"]);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($childDumper);

        $this->assertSame(
            ['', "# c\n!t\n", "# d\na: 1\n"],
            iterator_to_array(
                new YamlDocumentDumper()->setNodeDumpers($nodeDumpers)->dump($document, new DumpOptions()),
                false,
            ),
            'The comment above the tag is not in the source of the copied root node, so the document should write it.',
        );
    }

    public function testDumpLeavesTheTrailingCommentOfABlockScalarToIt(): void
    {
        $trailingComment = $this->createStub(TrailingComment::class);
        $reflection = new \ReflectionClass(TrailingComment::class);
        $reflection->getProperty('text')->setRawValue($trailingComment, 'c');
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
            new StringFormat()
                ->asFolded()
                ->withChomping(ChompingIndicator::CLIP)
                ->withBodyIndentation(2),
        );

        $document = $this->createStub(YamlDocument::class);
        $reflection = new \ReflectionObject($document);
        $reflection->getProperty('yaml')->setValue($document, null);
        $reflection->getProperty('data')->setRawValue($document, $child);
        $reflection->getProperty('directives')->setRawValue($document, []);
        $reflection->getProperty('hasStartMarker')->setRawValue($document, false);
        $reflection->getProperty('startMarkerLineComment')->setRawValue($document, null);
        $reflection->getProperty('startMarkerTrailingComment')->setRawValue($document, null);
        $reflection->getProperty('hasEndMarker')->setRawValue($document, false);
        $reflection->getProperty('endMarkerTrailingComment')->setRawValue($document, null);
        $reflection->getProperty('endMarkerClosingComment')->setRawValue($document, null);
        $reflection->getProperty('format')->setRawValue($document, new DocumentFormat());
        $reflection->getProperty('closingComment')->setRawValue($document, null);

        $childDumper = $this->createStub(NodeDumperInterface::class);
        $childDumper->method('dump')->willReturn(['>', "\n  x"]);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($childDumper);

        $this->assertSame(
            ['', '>', "\n  x", "\n"],
            iterator_to_array(
                new YamlDocumentDumper()->setNodeDumpers($nodeDumpers)->dump($document, new DumpOptions()),
                false,
            ),
            'The comment behind the header of a root block scalar should be left to the scalar.',
        );
    }

    #[DataProvider('provideDumpWritesTheTrailingCommentOfARootBlockCollectionBehindItsPropertiesCases')]
    public function testDumpWritesTheTrailingCommentOfARootBlockCollectionBehindItsProperties(
        ?Tag $tag,
        DocumentFormat $format,
        string $expectedProperties,
    ): void {
        $trailingComment = $this->createStub(TrailingComment::class);
        $reflection = new \ReflectionClass(TrailingComment::class);
        $reflection->getProperty('text')->setRawValue($trailingComment, "c\nd");
        $reflection->getProperty('spacesBefore')->setRawValue($trailingComment, 1);
        $reflection->getProperty('leadingSpaces')->setRawValue($trailingComment, 1);

        $child = $this->createStub(YamlMapping::class);
        $reflection = new \ReflectionObject($child);
        $reflection->getProperty('yaml')->setValue($child, null);
        $reflection->getProperty('lineComment')->setRawValue($child, null);
        $reflection->getProperty('trailingComment')->setRawValue($child, $trailingComment);
        $reflection->getProperty('anchor')->setRawValue($child, new Anchor('a'));
        $reflection->getProperty('tag')->setRawValue($child, $tag);
        $reflection->getProperty('data')->setRawValue($child, [$this->createStub(YamlNode::class)]);

        $document = $this->createStub(YamlDocument::class);
        $reflection = new \ReflectionObject($document);
        $reflection->getProperty('yaml')->setValue($document, null);
        $reflection->getProperty('data')->setRawValue($document, $child);
        $reflection->getProperty('directives')->setRawValue($document, []);
        $reflection->getProperty('hasStartMarker')->setRawValue($document, true);
        $reflection->getProperty('startMarkerLineComment')->setRawValue($document, null);
        $reflection->getProperty('startMarkerTrailingComment')->setRawValue($document, null);
        $reflection->getProperty('hasEndMarker')->setRawValue($document, false);
        $reflection->getProperty('endMarkerTrailingComment')->setRawValue($document, null);
        $reflection->getProperty('endMarkerClosingComment')->setRawValue($document, null);
        $reflection->getProperty('format')->setRawValue($document, $format);
        $reflection->getProperty('closingComment')->setRawValue($document, null);

        $childDumper = $this->createStub(NodeDumperInterface::class);
        $childDumper->method('dump')->willReturn(["a: 1\n"]);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($childDumper);

        $this->assertSame(
            ['--- ', $expectedProperties, "a: 1\n"],
            iterator_to_array(
                new YamlDocumentDumper()->setNodeDumpers($nodeDumpers)->dump($document, new DumpOptions()),
                false,
            ),
            'A root block collection starts on the line below its properties, so its comment should stand behind them.',
        );
    }

    /**
     * @return iterable<string, array{tag: ?Tag, format: DocumentFormat, expectedProperties: string}>
     */
    public static function provideDumpWritesTheTrailingCommentOfARootBlockCollectionBehindItsPropertiesCases(): iterable
    {
        yield 'anchor' => [
            'tag' => null,
            'format' => new DocumentFormat(),
            'expectedProperties' => "&a # c\n       # d\n",
        ];

        yield 'tag on the line below the anchor' => [
            'tag' => new Tag('!tag'),
            'format' => new DocumentFormat()->withLineBreaksBetweenProperties(1)->withSpacesBetweenProperties(2),
            'expectedProperties' => "&a\n  !tag # c\n       # d\n",
        ];
    }

    /**
     * @param list<string> $expectedChunks
     */
    #[DataProvider('provideDumpWritesTheCommentLinesOfARootNodeNextToTheMarkerCases')]
    public function testDumpWritesTheCommentLinesOfARootNodeNextToTheMarker(
        bool $hasStartMarker,
        ?Anchor $anchor,
        DocumentFormat $format,
        array $expectedChunks,
    ): void {
        $lineComment = $this->createStub(LineComment::class);
        $reflection = new \ReflectionClass(LineComment::class);
        $reflection->getProperty('text')->setRawValue($lineComment, 'c');
        $reflection->getProperty('indentation')->setRawValue($lineComment, 0);
        $reflection->getProperty('leadingSpaces')->setRawValue($lineComment, 1);

        $child = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($child);
        $reflection->getProperty('yaml')->setValue($child, null);
        $reflection->getProperty('lineComment')->setRawValue($child, $lineComment);
        $reflection->getProperty('trailingComment')->setRawValue($child, null);
        $reflection->getProperty('anchor')->setRawValue($child, $anchor);
        $reflection->getProperty('tag')->setRawValue($child, null);

        $document = $this->createStub(YamlDocument::class);
        $reflection = new \ReflectionObject($document);
        $reflection->getProperty('yaml')->setValue($document, null);
        $reflection->getProperty('data')->setRawValue($document, $child);
        $reflection->getProperty('directives')->setRawValue($document, []);
        $reflection->getProperty('hasStartMarker')->setRawValue($document, $hasStartMarker);
        $reflection->getProperty('startMarkerLineComment')->setRawValue($document, null);
        $reflection->getProperty('startMarkerTrailingComment')->setRawValue($document, null);
        $reflection->getProperty('hasEndMarker')->setRawValue($document, false);
        $reflection->getProperty('endMarkerTrailingComment')->setRawValue($document, null);
        $reflection->getProperty('endMarkerClosingComment')->setRawValue($document, null);
        $reflection->getProperty('format')->setRawValue($document, $format);
        $reflection->getProperty('closingComment')->setRawValue($document, null);

        $childDumper = $this->createMock(NodeDumperInterface::class);
        $childDumper->expects($this->once())
            ->method('dump')
            ->with($child, new DumpOptions(), 0, $format->spacesBeforeRootNode ?? 0)
            ->willReturn(['x'])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($child::class)->willReturn($childDumper);

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(
                new YamlDocumentDumper()->setNodeDumpers($nodeDumpers)->dump($document, new DumpOptions()),
                false,
            ),
            'The comment lines should follow an anchor on its line, and stand below "---" without one.',
        );
    }

    /**
     * @return iterable<string, array{
     *     hasStartMarker: bool,
     *     anchor: ?Anchor,
     *     format: DocumentFormat,
     *     expectedChunks: list<string>,
     * }>
     */
    public static function provideDumpWritesTheCommentLinesOfARootNodeNextToTheMarkerCases(): iterable
    {
        yield 'root node behind the marker' => [
            'hasStartMarker' => true,
            'anchor' => null,
            'format' => new DocumentFormat()->withLineBreaksBeforeRootNode(0),
            'expectedChunks' => ["---\n", "# c\n", 'x', "\n"],
        ];

        yield 'indented root node below the marker' => [
            'hasStartMarker' => true,
            'anchor' => null,
            'format' => new DocumentFormat()->withSpacesBeforeRootNode(2),
            'expectedChunks' => ["---\n", "  # c\n  ", 'x', "\n"],
        ];

        yield 'anchored root node below the marker' => [
            'hasStartMarker' => true,
            'anchor' => new Anchor('a'),
            'format' => new DocumentFormat()->withLineBreaksBeforeProperties(1)->withLineBreaksBeforeRootNode(0),
            'expectedChunks' => ['--- ', '&a', " # c\n", 'x', "\n"],
        ];

        yield 'anchored root node without a header' => [
            'hasStartMarker' => false,
            'anchor' => new Anchor('a'),
            'format' => new DocumentFormat()->withLineBreaksBeforeProperties(1)->withLineBreaksBeforeRootNode(0),
            'expectedChunks' => ['--- ', '&a', " # c\n", 'x', "\n"],
        ];

        yield 'root node below its anchor' => [
            'hasStartMarker' => true,
            'anchor' => new Anchor('a'),
            'format' => new DocumentFormat(),
            'expectedChunks' => ['--- ', '&a', "\n# c\n", 'x', "\n"],
        ];
    }

    /**
     * @param list<string> $expectedChunks
     */
    #[DataProvider('provideDumpWritesTheCommentLinesOfARootNodeNextToItsTagCases')]
    public function testDumpWritesTheCommentLinesOfARootNodeNextToItsTag(
        bool $hasStartMarker,
        DocumentFormat $format,
        array $expectedChunks,
    ): void {
        $lineComment = $this->createStub(LineComment::class);
        $reflection = new \ReflectionClass(LineComment::class);
        $reflection->getProperty('text')->setRawValue($lineComment, 'c');
        $reflection->getProperty('indentation')->setRawValue($lineComment, 0);
        $reflection->getProperty('leadingSpaces')->setRawValue($lineComment, 1);

        $child = $this->createStub(YamlString::class);
        $reflection = new \ReflectionObject($child);
        $reflection->getProperty('yaml')->setValue($child, null);
        $reflection->getProperty('lineComment')->setRawValue($child, $lineComment);
        $reflection->getProperty('trailingComment')->setRawValue($child, null);
        $reflection->getProperty('anchor')->setRawValue($child, null);
        $reflection->getProperty('tag')->setRawValue($child, new Tag('!t'));

        $document = $this->createStub(YamlDocument::class);
        $reflection = new \ReflectionObject($document);
        $reflection->getProperty('yaml')->setValue($document, null);
        $reflection->getProperty('data')->setRawValue($document, $child);
        $reflection->getProperty('directives')->setRawValue($document, []);
        $reflection->getProperty('hasStartMarker')->setRawValue($document, $hasStartMarker);
        $reflection->getProperty('startMarkerLineComment')->setRawValue($document, null);
        $reflection->getProperty('startMarkerTrailingComment')->setRawValue($document, null);
        $reflection->getProperty('hasEndMarker')->setRawValue($document, false);
        $reflection->getProperty('endMarkerTrailingComment')->setRawValue($document, null);
        $reflection->getProperty('endMarkerClosingComment')->setRawValue($document, null);
        $reflection->getProperty('format')->setRawValue($document, $format);
        $reflection->getProperty('closingComment')->setRawValue($document, null);

        $childDumper = $this->createMock(NodeDumperInterface::class);
        $childDumper->expects($this->once())
            ->method('dump')
            ->with($child, new DumpOptions(), 0, $format->spacesBeforeRootNode ?? 0)
            ->willReturn(['x'])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($child::class)->willReturn($childDumper);

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(
                new YamlDocumentDumper()->setNodeDumpers($nodeDumpers)->dump($document, new DumpOptions()),
                false,
            ),
            'The comment lines should stand in front of the tag or behind it, as the format records.',
        );
    }

    /**
     * @return iterable<string, array{
     *     hasStartMarker: bool,
     *     format: DocumentFormat,
     *     expectedChunks: list<string>,
     * }>
     */
    public static function provideDumpWritesTheCommentLinesOfARootNodeNextToItsTagCases(): iterable
    {
        yield 'below the marker' => [
            'hasStartMarker' => true,
            'format' => new DocumentFormat()
                ->withLineBreaksBeforeProperties(1)
                ->withRootNodeCommentPlacement(LineCommentPlacement::IN_FRONT_OF_PROPERTIES),
            'expectedChunks' => ["---\n", "# c\n!t\n", 'x', "\n"],
        ];

        yield 'comment lines that put the properties on a new line' => [
            'hasStartMarker' => true,
            'format' => new DocumentFormat()
                ->withRootNodeCommentPlacement(LineCommentPlacement::IN_FRONT_OF_PROPERTIES),
            'expectedChunks' => ["---\n", "# c\n!t\n", 'x', "\n"],
        ];

        yield 'indented without a header' => [
            'hasStartMarker' => false,
            'format' => new DocumentFormat()
                ->withLineBreaksBeforeProperties(1)
                ->withSpacesBeforeProperties(2)
                ->withSpacesBeforeRootNode(2)
                ->withRootNodeCommentPlacement(LineCommentPlacement::IN_FRONT_OF_PROPERTIES),
            'expectedChunks' => ['', "  # c\n  !t\n  ", 'x', "\n"],
        ];

        yield 'below a blank line below the marker' => [
            'hasStartMarker' => true,
            'format' => new DocumentFormat()
                ->withLineBreaksBeforeProperties(2)
                ->withSpacesBeforeProperties(2)
                ->withSpacesBeforeRootNode(2)
                ->withRootNodeCommentPlacement(LineCommentPlacement::IN_FRONT_OF_PROPERTIES),
            'expectedChunks' => ["---\n", "\n  # c\n  !t\n  ", 'x', "\n"],
        ];

        yield 'behind the tag' => [
            'hasStartMarker' => true,
            'format' => new DocumentFormat()->withLineBreaksBeforeProperties(1),
            'expectedChunks' => ["---\n", '!t', "\n# c\n", 'x', "\n"],
        ];
    }

    public function testDumpMovesTheCommentLinesOfARootNodeFromDeepInsideAFile(): void
    {
        $lineComment = $this->createStub(LineComment::class);
        $reflection = new \ReflectionClass(LineComment::class);
        $reflection->getProperty('text')->setRawValue($lineComment, 'c');
        $reflection->getProperty('indentation')->setRawValue($lineComment, 0);
        $reflection->getProperty('leadingSpaces')->setRawValue($lineComment, 1);

        $mapping = $this->createStub(YamlMapping::class);
        new \ReflectionProperty(YamlNode::class, 'yaml')->setValue(
            $mapping,
            new YamlReference(new YamlDataHolder("  # c\n  k: 1\n"), 0, 13),
        );

        $child = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($child);
        $reflection->getProperty('yaml')->setValue($child, $this->createStub(YamlReference::class));
        $reflection->getProperty('originalParent')->setValue($child, $mapping);
        $reflection->getProperty('wasChanged')->setValue($child, true);
        $reflection->getProperty('lineComment')->setRawValue($child, $lineComment);
        $reflection->getProperty('trailingComment')->setRawValue($child, null);
        $reflection->getProperty('anchor')->setRawValue($child, null);
        $reflection->getProperty('tag')->setRawValue($child, null);

        $document = $this->createStub(YamlDocument::class);
        $reflection = new \ReflectionObject($document);
        $reflection->getProperty('yaml')->setValue($document, null);
        $reflection->getProperty('data')->setRawValue($document, $child);
        $reflection->getProperty('directives')->setRawValue($document, []);
        $reflection->getProperty('hasStartMarker')->setRawValue($document, false);
        $reflection->getProperty('startMarkerLineComment')->setRawValue($document, null);
        $reflection->getProperty('startMarkerTrailingComment')->setRawValue($document, null);
        $reflection->getProperty('hasEndMarker')->setRawValue($document, false);
        $reflection->getProperty('endMarkerTrailingComment')->setRawValue($document, null);
        $reflection->getProperty('endMarkerClosingComment')->setRawValue($document, null);
        $reflection->getProperty('format')->setRawValue($document, new DocumentFormat());
        $reflection->getProperty('closingComment')->setRawValue($document, null);

        $childDumper = $this->createStub(NodeDumperInterface::class);
        $childDumper->method('dump')->willReturn(['x']);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($childDumper);

        $this->assertSame(
            ['', "# c\n", 'x', "\n"],
            iterator_to_array(
                new YamlDocumentDumper()->setNodeDumpers($nodeDumpers)->dump($document, new DumpOptions()),
                false,
            ),
            'The comment lines should stand at the indentation of the root node, wherever it sat in its file.',
        );
    }

    public function testDumpWritesThePropertiesOfARootNodeFromDeepInsideAFileWithTheGapsOfTheDocument(): void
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
        $reflection->getProperty('anchor')->setRawValue($child, new Anchor('a'));
        $reflection->getProperty('tag')->setRawValue($child, new Tag('!t'));

        $document = $this->createStub(YamlDocument::class);
        $reflection = new \ReflectionObject($document);
        $reflection->getProperty('yaml')->setValue($document, null);
        $reflection->getProperty('data')->setRawValue($document, $child);
        $reflection->getProperty('directives')->setRawValue($document, []);
        $reflection->getProperty('hasStartMarker')->setRawValue($document, true);
        $reflection->getProperty('startMarkerLineComment')->setRawValue($document, null);
        $reflection->getProperty('startMarkerTrailingComment')->setRawValue($document, null);
        $reflection->getProperty('hasEndMarker')->setRawValue($document, false);
        $reflection->getProperty('endMarkerTrailingComment')->setRawValue($document, null);
        $reflection->getProperty('endMarkerClosingComment')->setRawValue($document, null);
        $reflection->getProperty('format')->setRawValue(
            $document,
            new DocumentFormat()
                ->withLineBreaksBetweenProperties(1)
                ->withSpacesBetweenProperties(2)
                ->withLineBreaksBeforeRootNode(0),
        );
        $reflection->getProperty('closingComment')->setRawValue($document, null);

        $childDumper = $this->createStub(NodeDumperInterface::class);
        $childDumper->method('dump')->willReturn(['x']);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($childDumper);

        $this->assertSame(
            ['--- ', "&a\n  !t ", 'x', "\n"],
            iterator_to_array(
                new YamlDocumentDumper()->setNodeDumpers($nodeDumpers)->dump($document, new DumpOptions()),
                false,
            ),
            'A root node from deep inside a file should take the gaps around its properties from the document.',
        );
    }

    /**
     * @param list<string> $expectedChunks
     */
    #[DataProvider('provideDumpWritesTheTrailingCommentOfARootBlockCollectionBehindTheMarkerCases')]
    public function testDumpWritesTheTrailingCommentOfARootBlockCollectionBehindTheMarker(
        bool $hasStartMarker,
        ?string $startMarkerComment,
        DocumentFormat $format,
        int $expectedIndent,
        array $expectedChunks,
    ): void {
        $comment = $this->createStub(TrailingComment::class);
        $reflection = new \ReflectionClass(TrailingComment::class);
        $reflection->getProperty('text')->setRawValue($comment, 'c');
        $reflection->getProperty('spacesBefore')->setRawValue($comment, 1);
        $reflection->getProperty('leadingSpaces')->setRawValue($comment, 1);

        $markerComment = null;
        if ($startMarkerComment !== null) {
            $markerComment = $this->createStub(TrailingComment::class);
            $reflection->getProperty('text')->setRawValue($markerComment, $startMarkerComment);
            $reflection->getProperty('spacesBefore')->setRawValue($markerComment, 1);
            $reflection->getProperty('leadingSpaces')->setRawValue($markerComment, 1);
        }

        $child = $this->createStub(YamlMapping::class);
        $reflection = new \ReflectionObject($child);
        $reflection->getProperty('yaml')->setValue($child, null);
        $reflection->getProperty('lineComment')->setRawValue($child, null);
        $reflection->getProperty('trailingComment')->setRawValue($child, $comment);
        $reflection->getProperty('anchor')->setRawValue($child, null);
        $reflection->getProperty('tag')->setRawValue($child, null);
        $reflection->getProperty('data')->setRawValue($child, [$this->createStub(YamlNode::class)]);

        $document = $this->createStub(YamlDocument::class);
        $reflection = new \ReflectionObject($document);
        $reflection->getProperty('yaml')->setValue($document, null);
        $reflection->getProperty('data')->setRawValue($document, $child);
        $reflection->getProperty('directives')->setRawValue($document, []);
        $reflection->getProperty('hasStartMarker')->setRawValue($document, $hasStartMarker);
        $reflection->getProperty('startMarkerLineComment')->setRawValue($document, null);
        $reflection->getProperty('startMarkerTrailingComment')->setRawValue($document, $markerComment);
        $reflection->getProperty('hasEndMarker')->setRawValue($document, false);
        $reflection->getProperty('endMarkerTrailingComment')->setRawValue($document, null);
        $reflection->getProperty('endMarkerClosingComment')->setRawValue($document, null);
        $reflection->getProperty('format')->setRawValue($document, $format);
        $reflection->getProperty('closingComment')->setRawValue($document, null);

        $childDumper = $this->createMock(NodeDumperInterface::class);
        $childDumper->expects($this->once())
            ->method('dump')
            ->with($child, new DumpOptions(), $expectedIndent, 0)
            ->willReturn(["a: 1\n"])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($child::class)->willReturn($childDumper);

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(
                new YamlDocumentDumper()->setNodeDumpers($nodeDumpers)->dump($document, new DumpOptions()),
                false,
            ),
            'A root block collection starts on the line below "---", so its comment should stand behind "---".',
        );
    }

    /**
     * @return iterable<string, array{
     *     hasStartMarker: bool,
     *     startMarkerComment: null|string,
     *     format: DocumentFormat,
     *     expectedIndent: int,
     *     expectedChunks: list<string>,
     * }>
     */
    public static function provideDumpWritesTheTrailingCommentOfARootBlockCollectionBehindTheMarkerCases(): iterable
    {
        yield 'without a header' => [
            'hasStartMarker' => false,
            'startMarkerComment' => null,
            'format' => new DocumentFormat(),
            'expectedIndent' => 0,
            'expectedChunks' => ["--- # c\n", "a: 1\n"],
        ];

        yield 'behind the marker the comment was cut from' => [
            'hasStartMarker' => true,
            'startMarkerComment' => null,
            'format' => new DocumentFormat()->withSpacesBeforeRootNode(2),
            'expectedIndent' => 2,
            'expectedChunks' => ["--- # c\n", "a: 1\n"],
        ];

        yield 'behind a comment in the header' => [
            'hasStartMarker' => true,
            'startMarkerComment' => 'h',
            'format' => new DocumentFormat(),
            'expectedIndent' => 0,
            'expectedChunks' => ["--- # h # c\n", "a: 1\n"],
        ];
    }

    /**
     * @param class-string<YamlMapping|YamlNull> $childClass
     * @param list<string>                       $childChunks
     */
    #[DataProvider('provideDumpWritesTheMarkerLineAndTheWhitespaceInFrontOfTheRootNodeCases')]
    public function testDumpWritesTheMarkerLineAndTheWhitespaceInFrontOfTheRootNode(
        string $childClass,
        bool $isCopied,
        bool $hasStartMarker,
        ?string $startMarkerComment,
        ?Anchor $anchor,
        ?Tag $tag,
        ?string $lineComment,
        ?string $trailingComment,
        DocumentFormat $format,
        array $childChunks,
        int $expectedIndent,
        int $expectedColumn,
        string $expectedYaml,
    ): void {
        $comments = ['line' => null, 'trailing' => null, 'marker' => null];
        $commentTexts = [
            'line' => [LineComment::class, 'indentation', 0, $lineComment],
            'trailing' => [TrailingComment::class, 'spacesBefore', 1, $trailingComment],
            'marker' => [TrailingComment::class, 'spacesBefore', 1, $startMarkerComment],
        ];
        foreach ($commentTexts as $kind => [$class, $spacesProperty, $spaces, $text]) {
            if ($text !== null) {
                $comments[$kind] = $this->createStub($class);
                $reflection = new \ReflectionClass($class);
                $reflection->getProperty('text')->setRawValue($comments[$kind], $text);
                $reflection->getProperty($spacesProperty)->setRawValue($comments[$kind], $spaces);
                $reflection->getProperty('leadingSpaces')->setRawValue($comments[$kind], 1);
            }
        }

        $child = $this->createStub($childClass);
        $reflection = new \ReflectionObject($child);
        $reflection->getProperty('yaml')->setValue($child, $isCopied ? $this->createStub(YamlReference::class) : null);
        $reflection->getProperty('wasChanged')->setValue($child, !$isCopied);
        $reflection->getProperty('originalParent')->setValue($child, null);
        $reflection->getProperty('lineComment')->setRawValue($child, $comments['line']);
        $reflection->getProperty('trailingComment')->setRawValue($child, $comments['trailing']);
        $reflection->getProperty('anchor')->setRawValue($child, $anchor);
        $reflection->getProperty('tag')->setRawValue($child, $tag);
        if ($childClass === YamlMapping::class) {
            $reflection->getProperty('data')->setRawValue($child, [$this->createStub(YamlNode::class)]);
        }

        $document = $this->createStub(YamlDocument::class);
        $reflection = new \ReflectionObject($document);
        $reflection->getProperty('yaml')->setValue($document, null);
        $reflection->getProperty('data')->setRawValue($document, $child);
        $reflection->getProperty('directives')->setRawValue($document, []);
        $reflection->getProperty('hasStartMarker')->setRawValue($document, $hasStartMarker);
        $reflection->getProperty('startMarkerLineComment')->setRawValue($document, null);
        $reflection->getProperty('startMarkerTrailingComment')->setRawValue($document, $comments['marker']);
        $reflection->getProperty('hasEndMarker')->setRawValue($document, false);
        $reflection->getProperty('endMarkerTrailingComment')->setRawValue($document, null);
        $reflection->getProperty('endMarkerClosingComment')->setRawValue($document, null);
        $reflection->getProperty('format')->setRawValue($document, $format);
        $reflection->getProperty('closingComment')->setRawValue($document, null);

        $childDumper = $this->createMock(NodeDumperInterface::class);
        $childDumper->expects($this->once())
            ->method('dump')
            ->with($child, new DumpOptions(), $expectedIndent, $expectedColumn)
            ->willReturn($childChunks)
        ;

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($childDumper);

        $this->assertSame(
            $expectedYaml,
            implode('', iterator_to_array(
                new YamlDocumentDumper()->setNodeDumpers($nodeDumpers)->dump($document, new DumpOptions()),
                false,
            )),
            'The marker line, the comments and the root node should stand where the document records them.',
        );
    }

    /**
     * @return iterable<string, array{
     *     childClass: class-string<YamlMapping|YamlNull>,
     *     isCopied: bool,
     *     hasStartMarker: bool,
     *     startMarkerComment: null|string,
     *     anchor: ?Anchor,
     *     tag: ?Tag,
     *     lineComment: ?string,
     *     trailingComment: ?string,
     *     format: DocumentFormat,
     *     childChunks: list<string>,
     *     expectedIndent: int,
     *     expectedColumn: int,
     *     expectedYaml: string,
     * }>
     */
    public static function provideDumpWritesTheMarkerLineAndTheWhitespaceInFrontOfTheRootNodeCases(): iterable
    {
        yield 'tag on the marker line in front of the comment of a block collection' => [
            'childClass' => YamlMapping::class,
            'isCopied' => false,
            'hasStartMarker' => true,
            'startMarkerComment' => null,
            'anchor' => null,
            'tag' => new Tag('!t'),
            'lineComment' => null,
            'trailingComment' => 'c',
            'format' => new DocumentFormat(),
            'childChunks' => ["a: 1\n"],
            'expectedIndent' => 0,
            'expectedColumn' => 0,
            'expectedYaml' => "--- !t # c\na: 1\n",
        ];

        yield 'tag below the marker in front of the comment of a block collection' => [
            'childClass' => YamlMapping::class,
            'isCopied' => false,
            'hasStartMarker' => true,
            'startMarkerComment' => null,
            'anchor' => null,
            'tag' => new Tag('!t'),
            'lineComment' => null,
            'trailingComment' => 'c',
            'format' => new DocumentFormat()->withLineBreaksBeforeProperties(1),
            'childChunks' => ["a: 1\n"],
            'expectedIndent' => 0,
            'expectedColumn' => 0,
            'expectedYaml' => "---\n!t # c\na: 1\n",
        ];

        yield 'tag in front of the comment of a block collection without a marker' => [
            'childClass' => YamlMapping::class,
            'isCopied' => false,
            'hasStartMarker' => false,
            'startMarkerComment' => null,
            'anchor' => null,
            'tag' => new Tag('!t'),
            'lineComment' => null,
            'trailingComment' => 'c',
            'format' => new DocumentFormat()->withLineBreaksBeforeProperties(1),
            'childChunks' => ["a: 1\n"],
            'expectedIndent' => 0,
            'expectedColumn' => 0,
            'expectedYaml' => "!t # c\na: 1\n",
        ];

        yield 'anchor on the marker line' => [
            'childClass' => YamlNull::class,
            'isCopied' => false,
            'hasStartMarker' => true,
            'startMarkerComment' => null,
            'anchor' => new Anchor('a'),
            'tag' => null,
            'lineComment' => null,
            'trailingComment' => null,
            'format' => new DocumentFormat()->withLineBreaksBeforeRootNode(0),
            'childChunks' => ['x'],
            'expectedIndent' => 0,
            'expectedColumn' => 7,
            'expectedYaml' => "--- &a x\n",
        ];

        yield 'tag on an open marker line' => [
            'childClass' => YamlNull::class,
            'isCopied' => false,
            'hasStartMarker' => true,
            'startMarkerComment' => null,
            'anchor' => null,
            'tag' => new Tag('!t'),
            'lineComment' => null,
            'trailingComment' => null,
            'format' => new DocumentFormat()->withLineBreaksBeforeRootNode(0),
            'childChunks' => ['x'],
            'expectedIndent' => 0,
            'expectedColumn' => 7,
            'expectedYaml' => "--- !t x\n",
        ];

        yield 'indented tag below the marker' => [
            'childClass' => YamlNull::class,
            'isCopied' => false,
            'hasStartMarker' => true,
            'startMarkerComment' => null,
            'anchor' => null,
            'tag' => new Tag('!t'),
            'lineComment' => null,
            'trailingComment' => null,
            'format' => new DocumentFormat()
                ->withLineBreaksBeforeProperties(1)
                ->withSpacesBeforeProperties(2)
                ->withLineBreaksBeforeRootNode(0),
            'childChunks' => ['x'],
            'expectedIndent' => 0,
            'expectedColumn' => 5,
            'expectedYaml' => "---\n  !t x\n",
        ];

        yield 'tag below a blank line below the marker' => [
            'childClass' => YamlNull::class,
            'isCopied' => false,
            'hasStartMarker' => true,
            'startMarkerComment' => null,
            'anchor' => null,
            'tag' => new Tag('!t'),
            'lineComment' => null,
            'trailingComment' => null,
            'format' => new DocumentFormat()->withLineBreaksBeforeProperties(2)->withLineBreaksBeforeRootNode(0),
            'childChunks' => ['x'],
            'expectedIndent' => 0,
            'expectedColumn' => 3,
            'expectedYaml' => "---\n\n!t x\n",
        ];

        yield 'tag below the comment behind the marker' => [
            'childClass' => YamlMapping::class,
            'isCopied' => false,
            'hasStartMarker' => true,
            'startMarkerComment' => 'c',
            'anchor' => null,
            'tag' => new Tag('!t'),
            'lineComment' => null,
            'trailingComment' => null,
            'format' => new DocumentFormat()->withLineBreaksBeforeProperties(1),
            'childChunks' => ["a: 1\n"],
            'expectedIndent' => 0,
            'expectedColumn' => 0,
            'expectedYaml' => "--- # c\n!t\na: 1\n",
        ];

        yield 'comment lines below the comment of the marker behind an added anchor' => [
            'childClass' => YamlNull::class,
            'isCopied' => false,
            'hasStartMarker' => true,
            'startMarkerComment' => 'h',
            'anchor' => new Anchor('a'),
            'tag' => null,
            'lineComment' => 'c',
            'trailingComment' => null,
            'format' => new DocumentFormat()->withLineBreaksBeforeProperties(1)->withLineBreaksBeforeRootNode(0),
            'childChunks' => ['x'],
            'expectedIndent' => 0,
            'expectedColumn' => 0,
            'expectedYaml' => "--- &a # h\n# c\nx\n",
        ];

        yield 'comment lines behind an anchor without whitespace' => [
            'childClass' => YamlNull::class,
            'isCopied' => false,
            'hasStartMarker' => true,
            'startMarkerComment' => null,
            'anchor' => new Anchor('a'),
            'tag' => null,
            'lineComment' => 'c',
            'trailingComment' => null,
            'format' => new DocumentFormat()->withLineBreaksBeforeRootNode(0),
            'childChunks' => ['x'],
            'expectedIndent' => 0,
            'expectedColumn' => 0,
            'expectedYaml' => "--- &a # c\nx\n",
        ];

        yield 'indented block collection below the comment behind its tag' => [
            'childClass' => YamlMapping::class,
            'isCopied' => false,
            'hasStartMarker' => true,
            'startMarkerComment' => null,
            'anchor' => null,
            'tag' => new Tag('!t'),
            'lineComment' => null,
            'trailingComment' => 'c',
            'format' => new DocumentFormat()->withSpacesBeforeRootNode(2),
            'childChunks' => ["  a: 1\n"],
            'expectedIndent' => 2,
            'expectedColumn' => 0,
            'expectedYaml' => "--- !t # c\n  a: 1\n",
        ];

        yield 'copied block collection indented below the marker' => [
            'childClass' => YamlMapping::class,
            'isCopied' => true,
            'hasStartMarker' => true,
            'startMarkerComment' => null,
            'anchor' => null,
            'tag' => null,
            'lineComment' => null,
            'trailingComment' => null,
            'format' => new DocumentFormat()->withSpacesBeforeRootNode(2),
            'childChunks' => ["  a: 1\n"],
            'expectedIndent' => 2,
            'expectedColumn' => 0,
            'expectedYaml' => "---\n  a: 1\n",
        ];

        yield 'copied indented scalar below the marker' => [
            'childClass' => YamlNull::class,
            'isCopied' => true,
            'hasStartMarker' => true,
            'startMarkerComment' => null,
            'anchor' => null,
            'tag' => null,
            'lineComment' => null,
            'trailingComment' => null,
            'format' => new DocumentFormat()->withSpacesBeforeRootNode(2),
            'childChunks' => ['  x'],
            'expectedIndent' => 0,
            'expectedColumn' => 0,
            'expectedYaml' => "---\n  x\n",
        ];

        yield 'indented scalar below the comment of the marker behind an added anchor' => [
            'childClass' => YamlNull::class,
            'isCopied' => false,
            'hasStartMarker' => true,
            'startMarkerComment' => 'h',
            'anchor' => new Anchor('a'),
            'tag' => null,
            'lineComment' => null,
            'trailingComment' => null,
            'format' => new DocumentFormat()->withSpacesBeforeRootNode(2),
            'childChunks' => ['x'],
            'expectedIndent' => 0,
            'expectedColumn' => 2,
            'expectedYaml' => "--- &a # h\n  x\n",
        ];

        yield 'copied scalar below the comment of the marker behind an added anchor' => [
            'childClass' => YamlNull::class,
            'isCopied' => true,
            'hasStartMarker' => true,
            'startMarkerComment' => 'h',
            'anchor' => new Anchor('a'),
            'tag' => null,
            'lineComment' => null,
            'trailingComment' => null,
            'format' => new DocumentFormat()->withSpacesBeforeRootNode(2),
            'childChunks' => ['x'],
            'expectedIndent' => 0,
            'expectedColumn' => 0,
            'expectedYaml' => "--- &a # h\nx\n",
        ];

        yield 'scalar indented below its tag' => [
            'childClass' => YamlNull::class,
            'isCopied' => false,
            'hasStartMarker' => true,
            'startMarkerComment' => null,
            'anchor' => null,
            'tag' => new Tag('!t'),
            'lineComment' => null,
            'trailingComment' => null,
            'format' => new DocumentFormat()->withSpacesBeforeRootNode(4),
            'childChunks' => ['x'],
            'expectedIndent' => 0,
            'expectedColumn' => 4,
            'expectedYaml' => "--- !t\n    x\n",
        ];

        yield 'copied scalar below its tag' => [
            'childClass' => YamlNull::class,
            'isCopied' => true,
            'hasStartMarker' => true,
            'startMarkerComment' => null,
            'anchor' => null,
            'tag' => new Tag('!t'),
            'lineComment' => null,
            'trailingComment' => null,
            'format' => new DocumentFormat()->withSpacesBeforeRootNode(4),
            'childChunks' => ['x'],
            'expectedIndent' => 0,
            'expectedColumn' => 0,
            'expectedYaml' => "--- !t\nx\n",
        ];

        yield 'scalar below a blank line below the marker' => [
            'childClass' => YamlNull::class,
            'isCopied' => false,
            'hasStartMarker' => true,
            'startMarkerComment' => null,
            'anchor' => null,
            'tag' => null,
            'lineComment' => null,
            'trailingComment' => null,
            'format' => new DocumentFormat()->withLineBreaksBeforeRootNode(2),
            'childChunks' => ['x'],
            'expectedIndent' => 0,
            'expectedColumn' => 0,
            'expectedYaml' => "---\n\nx\n",
        ];

        yield 'scalar that writes an empty chunk first' => [
            'childClass' => YamlNull::class,
            'isCopied' => false,
            'hasStartMarker' => true,
            'startMarkerComment' => null,
            'anchor' => null,
            'tag' => new Tag('!t'),
            'lineComment' => null,
            'trailingComment' => null,
            'format' => new DocumentFormat()->withLineBreaksBeforeRootNode(0),
            'childChunks' => ['', 'x'],
            'expectedIndent' => 0,
            'expectedColumn' => 7,
            'expectedYaml' => "--- !t x\n",
        ];

        yield 'trailing comment over two lines of a scalar below its tag' => [
            'childClass' => YamlNull::class,
            'isCopied' => false,
            'hasStartMarker' => true,
            'startMarkerComment' => null,
            'anchor' => null,
            'tag' => new Tag('!t'),
            'lineComment' => null,
            'trailingComment' => "c\nd",
            'format' => new DocumentFormat()->withSpacesBeforeRootNode(2),
            'childChunks' => ['x'],
            'expectedIndent' => 0,
            'expectedColumn' => 2,
            'expectedYaml' => "--- !t\n  x # c\n    # d\n",
        ];

        yield 'scalar on the marker line with whitespace on record for a line below' => [
            'childClass' => YamlNull::class,
            'isCopied' => false,
            'hasStartMarker' => true,
            'startMarkerComment' => null,
            'anchor' => null,
            'tag' => null,
            'lineComment' => null,
            'trailingComment' => null,
            'format' => new DocumentFormat()->withLineBreaksBeforeRootNode(0),
            'childChunks' => ['x'],
            'expectedIndent' => 0,
            'expectedColumn' => 4,
            'expectedYaml' => "--- x\n",
        ];

        yield 'regenerated scalar indented below the marker' => [
            'childClass' => YamlNull::class,
            'isCopied' => false,
            'hasStartMarker' => true,
            'startMarkerComment' => null,
            'anchor' => null,
            'tag' => null,
            'lineComment' => null,
            'trailingComment' => null,
            'format' => new DocumentFormat()->withSpacesBeforeRootNode(2),
            'childChunks' => ['x'],
            'expectedIndent' => 0,
            'expectedColumn' => 2,
            'expectedYaml' => "---\n  x\n",
        ];

        $case = [
            'childClass' => YamlNull::class,
            'isCopied' => false,
            'hasStartMarker' => true,
            'startMarkerComment' => null,
            'anchor' => null,
            'tag' => null,
            'lineComment' => null,
            'trailingComment' => null,
            'format' => new DocumentFormat()->withLineBreaksBeforeRootNode(0),
            'childChunks' => ['x'],
            'expectedIndent' => 0,
        ];

        yield 'anchor and tag on the marker line' => [
            ...$case,
            'anchor' => new Anchor('a'),
            'tag' => new Tag('!t'),
            'expectedColumn' => 10,
            'expectedYaml' => "--- &a !t x\n",
        ];

        yield 'anchor and tag with fewer spaces between them than YAML needs' => [
            ...$case,
            'anchor' => new Anchor('a'),
            'tag' => new Tag('!t'),
            'format' => new DocumentFormat()->withSpacesBetweenProperties(0)->withLineBreaksBeforeRootNode(0),
            'expectedColumn' => 10,
            'expectedYaml' => "--- &a !t x\n",
        ];

        yield 'tag below the anchor' => [
            ...$case,
            'anchor' => new Anchor('a'),
            'tag' => new Tag('!t'),
            'format' => new DocumentFormat()->withLineBreaksBetweenProperties(1)->withLineBreaksBeforeRootNode(0),
            'expectedColumn' => 3,
            'expectedYaml' => "--- &a\n!t x\n",
        ];

        yield 'tag of a root node without a marker' => [
            ...$case,
            'hasStartMarker' => false,
            'tag' => new Tag('!t'),
            'expectedColumn' => 3,
            'expectedYaml' => "!t x\n",
        ];

        yield 'root node behind the marker with fewer spaces than YAML needs' => [
            ...$case,
            'format' => new DocumentFormat()->withLineBreaksBeforeRootNode(0)->withSpacesBeforeRootNode(0),
            'expectedColumn' => 4,
            'expectedYaml' => "--- x\n",
        ];

        yield 'anchor moved onto the marker line from below it' => [
            ...$case,
            'anchor' => new Anchor('a'),
            'format' => new DocumentFormat()
                ->withLineBreaksBeforeProperties(1)
                ->withSpacesBeforeProperties(2)
                ->withLineBreaksBeforeRootNode(0),
            'expectedColumn' => 7,
            'expectedYaml' => "--- &a x\n",
        ];

        yield 'root node behind its tag with fewer spaces than YAML needs' => [
            ...$case,
            'tag' => new Tag('!t'),
            'format' => new DocumentFormat()->withLineBreaksBeforeRootNode(0)->withSpacesBeforeRootNode(0),
            'expectedColumn' => 7,
            'expectedYaml' => "--- !t x\n",
        ];

        yield 'root node in the first column below its tag' => [
            ...$case,
            'tag' => new Tag('!t'),
            'format' => new DocumentFormat()->withSpacesBeforeRootNode(0),
            'expectedColumn' => 0,
            'expectedYaml' => "--- !t\nx\n",
        ];

        yield 'root node left of the first column below its tag' => [
            ...$case,
            'tag' => new Tag('!t'),
            'format' => new DocumentFormat()->withSpacesBeforeRootNode(-5),
            'expectedColumn' => 0,
            'expectedYaml' => "--- !t\nx\n",
        ];

        yield 'indented root node below its tag and a blank line' => [
            ...$case,
            'tag' => new Tag('!t'),
            'format' => new DocumentFormat()->withLineBreaksBeforeRootNode(2)->withSpacesBeforeRootNode(2),
            'expectedColumn' => 2,
            'expectedYaml' => "--- !t\n\n  x\n",
        ];

        yield 'comment line behind the tag on the marker line' => [
            ...$case,
            'tag' => new Tag('!t'),
            'lineComment' => 'c',
            'format' => new DocumentFormat()->withLineBreaksBeforeRootNode(0)->withSpacesBeforeRootNode(4),
            'expectedColumn' => 4,
            'expectedYaml' => "--- !t     # c\n    x\n",
        ];

        yield 'root block mapping built in code with a tag and a comment line' => [
            ...$case,
            'childClass' => YamlMapping::class,
            'tag' => new Tag('!t'),
            'lineComment' => 'c',
            'childChunks' => ["a: 1\n"],
            'expectedColumn' => 0,
            'expectedYaml' => "--- !t\n# c\na: 1\n",
        ];

        yield 'indented root block mapping below a blank line' => [
            ...$case,
            'childClass' => YamlMapping::class,
            'format' => new DocumentFormat()->withLineBreaksBeforeRootNode(2)->withSpacesBeforeRootNode(2),
            'childChunks' => ["  a: 1\n"],
            'expectedIndent' => 2,
            'expectedColumn' => 0,
            'expectedYaml' => "---\n\n  a: 1\n",
        ];

        yield 'blank line above a marker line that holds the root node' => [
            ...$case,
            'format' => new DocumentFormat()->withBlankLinesBeforeStartMarker(1)->withLineBreaksBeforeRootNode(0),
            'expectedColumn' => 4,
            'expectedYaml' => "\n--- x\n",
        ];
    }
}
