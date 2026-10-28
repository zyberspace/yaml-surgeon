<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\NodeDumper;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\DumpOptions;
use YamlSurgeon\Enum\ChompingIndicator;
use YamlSurgeon\Exception\DumperException;
use YamlSurgeon\Format\BlockCollectionFormat;
use YamlSurgeon\Format\DocumentFormat;
use YamlSurgeon\Format\StringFormat;
use YamlSurgeon\Node\Anchor;
use YamlSurgeon\Node\Comment;
use YamlSurgeon\Node\Directive;
use YamlSurgeon\Node\Tag;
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
        string $whitespaceBehindStartMarker,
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
        $reflection->getProperty('format')->setRawValue(
            $document,
            new DocumentFormat()->withWhitespaceBehindStartMarker($whitespaceBehindStartMarker),
        );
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
     *     whitespaceBehindStartMarker: string,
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
            'whitespaceBehindStartMarker' => '',
            'childChunks' => ['a'],
            'hasEndMarker' => true,
            'expectedColumn' => 0,
            'expectedChunks' => ["---\n", 'a', "\n", "...\n"],
        ];

        yield 'child ending in a line break' => [
            'hasStartMarker' => true,
            'whitespaceBehindStartMarker' => '',
            'childChunks' => ["a # c\n"],
            'hasEndMarker' => false,
            'expectedColumn' => 0,
            'expectedChunks' => ["---\n", "a # c\n"],
        ];

        yield 'child behind the marker' => [
            'hasStartMarker' => true,
            'whitespaceBehindStartMarker' => ' ',
            'childChunks' => ['a'],
            'hasEndMarker' => false,
            'expectedColumn' => 4,
            'expectedChunks' => ['--- ', 'a', "\n"],
        ];

        yield 'child behind the marker and several spaces' => [
            'hasStartMarker' => true,
            'whitespaceBehindStartMarker' => '   ',
            'childChunks' => ['a'],
            'hasEndMarker' => false,
            'expectedColumn' => 6,
            'expectedChunks' => ['---   ', 'a', "\n"],
        ];

        yield 'empty child below the marker' => [
            'hasStartMarker' => true,
            'whitespaceBehindStartMarker' => '',
            'childChunks' => [''],
            'hasEndMarker' => false,
            'expectedColumn' => 0,
            'expectedChunks' => ["---\n", ''],
        ];

        yield 'empty child behind the marker' => [
            'hasStartMarker' => true,
            'whitespaceBehindStartMarker' => ' ',
            'childChunks' => [''],
            'hasEndMarker' => false,
            'expectedColumn' => 4,
            'expectedChunks' => ['--- ', '', "\n"],
        ];

        yield 'empty child without a marker' => [
            'hasStartMarker' => false,
            'whitespaceBehindStartMarker' => '',
            'childChunks' => [''],
            'hasEndMarker' => false,
            'expectedColumn' => 0,
            'expectedChunks' => ['', ''],
        ];

        yield 'empty child without a marker in front of an end marker' => [
            'hasStartMarker' => false,
            'whitespaceBehindStartMarker' => '',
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
        string $blankLines,
        ?string $comment,
        int $spacesBefore,
        array $expectedChunks,
    ): void {
        $closingComment = null;
        if ($comment !== null) {
            $closingComment = $this->createStub(Comment::class);
            $reflection = new \ReflectionClass(Comment::class);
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
            'blankLines' => "\n\n",
            'comment' => null,
            'spacesBefore' => 0,
            'expectedChunks' => ["---\n", 'a', "\n", "\n\n", "...\n"],
        ];

        yield 'comment lines behind a regenerated scalar' => [
            'childChunks' => ['a'],
            'blankLines' => '',
            'comment' => "c\nd",
            'spacesBefore' => 2,
            'expectedChunks' => ["---\n", 'a', "\n", "  # c\n  # d\n", "...\n"],
        ];

        yield 'blank lines and comment lines behind a root node ending in a line break' => [
            'childChunks' => ["[1, 2]\n"],
            'blankLines' => "\n",
            'comment' => 'c',
            'spacesBefore' => 0,
            'expectedChunks' => ["---\n", "[1, 2]\n", "\n", "# c\n", "...\n"],
        ];

        yield 'comment lines behind an empty root node' => [
            'childChunks' => [''],
            'blankLines' => '',
            'comment' => 'c',
            'spacesBefore' => 0,
            'expectedChunks' => ["---\n", '', "# c\n", "...\n"],
        ];
    }

    public function testDumpWritesTheDirectivesAndTheCommentsAroundTheMarkers(): void
    {
        $comments = [];
        $commentTexts = [
            'production' => [2, 'Production'],
            'main' => [2, "main\nmore"],
            'end' => [1, "end\nmore"],
            'generated' => [1, 'Generated'],
        ];
        foreach ($commentTexts as $name => [$spacesBefore, $text]) {
            $comments[$name] = $this->createStub(Comment::class);
            $reflection = new \ReflectionClass(Comment::class);
            $reflection->getProperty('comment')->setRawValue($comments[$name], $text);
            $reflection->getProperty('spacesBefore')->setRawValue($comments[$name], $spacesBefore);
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
                ->withBlankLinesBeforeStartMarker("\n")
                ->withBlankLinesBehindEndMarker(" \n"),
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
                "... # end\n    # more\n \n # Generated\n",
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
        $comment = $this->createStub(Comment::class);
        $reflection = new \ReflectionClass(Comment::class);
        $reflection->getProperty('comment')->setRawValue($comment, 'c');
        $reflection->getProperty('spacesBefore')->setRawValue($comment, 0);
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
            new DocumentFormat()->withWhitespaceBehindStartMarker('  '),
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
        $comment = $this->createStub(Comment::class);
        $reflection = new \ReflectionClass(Comment::class);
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
        $reflection->getProperty('directives')->setRawValue($document, []);
        $reflection->getProperty('hasStartMarker')->setRawValue($document, true);
        $reflection->getProperty('startMarkerLineComment')->setRawValue($document, null);
        $reflection->getProperty('startMarkerTrailingComment')->setRawValue($document, null);
        $reflection->getProperty('hasEndMarker')->setRawValue($document, false);
        $reflection->getProperty('endMarkerTrailingComment')->setRawValue($document, null);
        $reflection->getProperty('endMarkerClosingComment')->setRawValue($document, null);
        $reflection->getProperty('format')->setRawValue(
            $document,
            new DocumentFormat()->withWhitespaceBehindStartMarker(' '),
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
            new DocumentFormat()->withWhitespaceBehindStartMarker(' '),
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
        string $whitespaceBehindStartMarker,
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
        $reflection->getProperty('tag')->setRawValue($child, new Tag(name: '!t')->withWhitespaceAfter($whitespace));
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
        $reflection->getProperty('format')->setRawValue(
            $document,
            new DocumentFormat()->withWhitespaceBehindStartMarker($whitespaceBehindStartMarker),
        );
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
     *     whitespaceBehindStartMarker: string,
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
            'hasStartMarker' => true,
            'whitespaceBehindStartMarker' => ' ',
            'whitespace' => '  ',
            'wasChanged' => true,
            'expectedColumn' => 8,
            'expectedChunks' => ['--- ', '!t  ', 'x', "\n"],
        ];

        yield 'scalar without a header' => [
            'childClass' => YamlString::class,
            'hasStartMarker' => false,
            'whitespaceBehindStartMarker' => '',
            'whitespace' => ' ',
            'wasChanged' => true,
            'expectedColumn' => 3,
            'expectedChunks' => ['', '!t ', 'x', "\n"],
        ];

        yield 'regenerated scalar from the line below the tag' => [
            'childClass' => YamlString::class,
            'hasStartMarker' => true,
            'whitespaceBehindStartMarker' => '',
            'whitespace' => "\n",
            'wasChanged' => true,
            'expectedColumn' => 0,
            'expectedChunks' => ["---\n", "!t\n", "x\n"],
        ];

        yield 'copied scalar from the line below the tag' => [
            'childClass' => YamlString::class,
            'hasStartMarker' => true,
            'whitespaceBehindStartMarker' => '',
            'whitespace' => "\n",
            'wasChanged' => false,
            'expectedColumn' => 0,
            'expectedChunks' => ["---\n", "!t\n", "x\n"],
        ];

        yield 'copied scalar behind the tag' => [
            'childClass' => YamlString::class,
            'hasStartMarker' => true,
            'whitespaceBehindStartMarker' => ' ',
            'whitespace' => ' ',
            'wasChanged' => false,
            'expectedColumn' => 7,
            'expectedChunks' => ['--- ', '!t ', 'x', "\n"],
        ];

        yield 'block collection behind the marker' => [
            'childClass' => YamlMapping::class,
            'hasStartMarker' => true,
            'whitespaceBehindStartMarker' => ' ',
            'whitespace' => "\n",
            'wasChanged' => true,
            'expectedColumn' => 0,
            'expectedChunks' => ['--- ', "!t\n", "x\n"],
        ];

        yield 'block collection behind a tag that ends in a space' => [
            'childClass' => YamlMapping::class,
            'hasStartMarker' => true,
            'whitespaceBehindStartMarker' => ' ',
            'whitespace' => ' ',
            'wasChanged' => true,
            'expectedColumn' => 0,
            'expectedChunks' => ['--- ', "!t\n", "x\n"],
        ];
    }

    #[DataProvider('provideDumpPutsAnAnchoredRootNodeBehindTheMarkerCases')]
    public function testDumpPutsAnAnchoredRootNodeBehindTheMarker(
        bool $hasStartMarker,
        string $whitespaceBehindStartMarker,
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
        $reflection->getProperty('anchor')->setRawValue($child, new Anchor(name: 'a'));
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
        $reflection->getProperty('format')->setRawValue(
            $document,
            new DocumentFormat()->withWhitespaceBehindStartMarker($whitespaceBehindStartMarker),
        );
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
     *     whitespaceBehindStartMarker: string,
     *     directive: null|string,
     *     expectedHeader: string,
     * }>
     */
    public static function provideDumpPutsAnAnchoredRootNodeBehindTheMarkerCases(): iterable
    {
        yield 'behind the marker' => [
            'hasStartMarker' => true,
            'whitespaceBehindStartMarker' => ' ',
            'directive' => null,
            'expectedHeader' => '--- ',
        ];

        yield 'below the marker' => [
            'hasStartMarker' => true,
            'whitespaceBehindStartMarker' => '',
            'directive' => null,
            'expectedHeader' => '--- ',
        ];

        yield 'below a marker below a directive' => [
            'hasStartMarker' => true,
            'whitespaceBehindStartMarker' => '',
            'directive' => '%YAML 1.2',
            'expectedHeader' => "%YAML 1.2\n--- ",
        ];

        yield 'without a marker' => [
            'hasStartMarker' => false,
            'whitespaceBehindStartMarker' => '',
            'directive' => null,
            'expectedHeader' => '--- ',
        ];
    }

    #[DataProvider('provideDumpMovesTheCommentOfTheMarkerBehindAnAddedAnchorCases')]
    public function testDumpMovesTheCommentOfTheMarkerBehindAnAddedAnchor(
        ?string $directive,
        Anchor $anchor,
        ?Tag $tag,
        string $expectedHeader,
        string $expectedProperties,
    ): void {
        $comment = $this->createStub(Comment::class);
        $reflection = new \ReflectionClass(Comment::class);
        $reflection->getProperty('comment')->setRawValue($comment, "c\nd");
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
        $reflection->getProperty('format')->setRawValue($document, new DocumentFormat());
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
     *     expectedHeader: string,
     *     expectedProperties: string,
     * }>
     */
    public static function provideDumpMovesTheCommentOfTheMarkerBehindAnAddedAnchorCases(): iterable
    {
        yield 'marker on the first line' => [
            'directive' => null,
            'anchor' => new Anchor(name: 'a'),
            'tag' => null,
            'expectedHeader' => '--- ',
            'expectedProperties' => "&a # c\n       # d\n",
        ];

        yield 'marker below a directive' => [
            'directive' => '%YAML 1.2',
            'anchor' => new Anchor(name: 'a'),
            'tag' => null,
            'expectedHeader' => "%YAML 1.2\n--- ",
            'expectedProperties' => "&a # c\n       # d\n",
        ];

        yield 'tag on the line below the anchor' => [
            'directive' => null,
            'anchor' => new Anchor(name: 'a', start: 4)->withWhitespaceAfter("\n  "),
            'tag' => new Tag(name: '!t', start: 9),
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
        $reflection->getProperty('anchor')->setRawValue(
            $child,
            new Anchor(name: 'a', start: 4)->withWhitespaceAfter("\n  "),
        );
        $reflection->getProperty('tag')->setRawValue($child, new Tag(name: '!t', start: 9));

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
            new DocumentFormat()->withWhitespaceBehindStartMarker(' '),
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
        string $childChunk,
        array $expectedChunks,
    ): void {
        $trailingComment = $this->createStub(Comment::class);
        $reflection = new \ReflectionClass(Comment::class);
        $reflection->getProperty('comment')->setRawValue($trailingComment, "c\nd");
        $reflection->getProperty('spacesBefore')->setRawValue($trailingComment, 1);
        $reflection->getProperty('leadingSpaces')->setRawValue($trailingComment, 1);

        $child = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($child);
        $reflection->getProperty('yaml')->setValue($child, null);
        $reflection->getProperty('lineComment')->setRawValue($child, null);
        $reflection->getProperty('trailingComment')->setRawValue($child, $trailingComment);
        $reflection->getProperty('anchor')->setRawValue($child, $anchor);
        $reflection->getProperty('tag')->setRawValue($child, new Tag(name: '!t', start: 9));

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
            new DocumentFormat()->withWhitespaceBehindStartMarker(' '),
        );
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
     * @return iterable<string, array{anchor: ?Anchor, childChunk: string, expectedChunks: list<string>}>
     */
    public static function provideDumpWritesTheTrailingCommentBehindARootNodeOnTheMarkerLineCases(): iterable
    {
        yield 'tag behind the marker' => [
            'anchor' => null,
            'childChunk' => 'x',
            'expectedChunks' => ['--- ', '!t ', 'x', " # c\n         # d", "\n"],
        ];

        yield 'tag on the line below the anchor' => [
            'anchor' => new Anchor(name: 'a', start: 4)->withWhitespaceAfter("\n  "),
            'childChunk' => 'x',
            'expectedChunks' => ['--- ', "&a\n  !t ", 'x', " # c\n       # d", "\n"],
        ];

        yield 'root node spanning lines' => [
            'anchor' => null,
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
        $lineComment = $this->createStub(Comment::class);
        $reflection = new \ReflectionClass(Comment::class);
        $reflection->getProperty('comment')->setRawValue($lineComment, 'c');
        $reflection->getProperty('spacesBefore')->setRawValue($lineComment, 0);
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
        $reflection->getProperty('tag')->setRawValue($child, new Tag(name: '!t')->withWhitespaceAfter("\n"));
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
            new DocumentFormat()->withIsRootNodeCommentInFrontOfProperties(true),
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
        $trailingComment = $this->createStub(Comment::class);
        $reflection = new \ReflectionClass(Comment::class);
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
        string $expectedProperties,
    ): void {
        $trailingComment = $this->createStub(Comment::class);
        $reflection = new \ReflectionClass(Comment::class);
        $reflection->getProperty('comment')->setRawValue($trailingComment, "c\nd");
        $reflection->getProperty('spacesBefore')->setRawValue($trailingComment, 1);
        $reflection->getProperty('leadingSpaces')->setRawValue($trailingComment, 1);

        $child = $this->createStub(YamlMapping::class);
        $reflection = new \ReflectionObject($child);
        $reflection->getProperty('yaml')->setValue($child, null);
        $reflection->getProperty('lineComment')->setRawValue($child, null);
        $reflection->getProperty('trailingComment')->setRawValue($child, $trailingComment);
        $reflection->getProperty('anchor')->setRawValue($child, new Anchor(name: 'a', start: 4)
            ->withWhitespaceAfter($tag === null ? "  \n" : "\n  "));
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
        $reflection->getProperty('format')->setRawValue(
            $document,
            new DocumentFormat()->withWhitespaceBehindStartMarker(' '),
        );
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
     * @return iterable<string, array{tag: ?Tag, expectedProperties: string}>
     */
    public static function provideDumpWritesTheTrailingCommentOfARootBlockCollectionBehindItsPropertiesCases(): iterable
    {
        yield 'anchor' => ['tag' => null, 'expectedProperties' => "&a # c\n       # d\n"];

        yield 'tag on the line below the anchor' => [
            'tag' => new Tag(name: '!tag', start: 9)->withWhitespaceAfter("  \n"),
            'expectedProperties' => "&a\n  !tag # c\n       # d\n",
        ];
    }

    /**
     * @param list<string> $expectedChunks
     */
    #[DataProvider('provideDumpWritesTheCommentLinesOfARootNodeNextToTheMarkerCases')]
    public function testDumpWritesTheCommentLinesOfARootNodeNextToTheMarker(
        bool $hasStartMarker,
        string $whitespaceBehindStartMarker,
        ?Anchor $anchor,
        DocumentFormat $format,
        array $expectedChunks,
    ): void {
        $lineComment = $this->createStub(Comment::class);
        $reflection = new \ReflectionClass(Comment::class);
        $reflection->getProperty('comment')->setRawValue($lineComment, 'c');
        $reflection->getProperty('spacesBefore')->setRawValue($lineComment, 0);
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
        $reflection->getProperty('format')->setRawValue(
            $document,
            $format->withWhitespaceBehindStartMarker($whitespaceBehindStartMarker),
        );
        $reflection->getProperty('closingComment')->setRawValue($document, null);

        $childDumper = $this->createMock(NodeDumperInterface::class);
        $childDumper->expects($this->once())
            ->method('dump')
            ->with($child, new DumpOptions(), 0, \strlen($format->whitespaceBeforeRootNode))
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
     *     whitespaceBehindStartMarker: string,
     *     anchor: ?Anchor,
     *     format: DocumentFormat,
     *     expectedChunks: list<string>,
     * }>
     */
    public static function provideDumpWritesTheCommentLinesOfARootNodeNextToTheMarkerCases(): iterable
    {
        yield 'root node behind the marker' => [
            'hasStartMarker' => true,
            'whitespaceBehindStartMarker' => ' ',
            'anchor' => null,
            'format' => new DocumentFormat(),
            'expectedChunks' => ["---\n", "# c\n", 'x', "\n"],
        ];

        yield 'indented root node below the marker' => [
            'hasStartMarker' => true,
            'whitespaceBehindStartMarker' => '',
            'anchor' => null,
            'format' => new DocumentFormat()->withWhitespaceBeforeRootNode('  '),
            'expectedChunks' => ["---\n", "# c\n  ", 'x', "\n"],
        ];

        yield 'anchored root node below the marker' => [
            'hasStartMarker' => true,
            'whitespaceBehindStartMarker' => '',
            'anchor' => new Anchor(name: 'a'),
            'format' => new DocumentFormat(),
            'expectedChunks' => ['--- ', '&a', " # c\n", 'x', "\n"],
        ];

        yield 'anchored root node without a header' => [
            'hasStartMarker' => false,
            'whitespaceBehindStartMarker' => '',
            'anchor' => new Anchor(name: 'a'),
            'format' => new DocumentFormat(),
            'expectedChunks' => ['--- ', '&a', " # c\n", 'x', "\n"],
        ];

        yield 'root node below its anchor' => [
            'hasStartMarker' => true,
            'whitespaceBehindStartMarker' => ' ',
            'anchor' => new Anchor(name: 'a')->withWhitespaceAfter("\n  "),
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
        string $whitespaceBehindStartMarker,
        DocumentFormat $format,
        array $expectedChunks,
    ): void {
        $lineComment = $this->createStub(Comment::class);
        $reflection = new \ReflectionClass(Comment::class);
        $reflection->getProperty('comment')->setRawValue($lineComment, 'c');
        $reflection->getProperty('spacesBefore')->setRawValue($lineComment, 0);
        $reflection->getProperty('leadingSpaces')->setRawValue($lineComment, 1);

        $child = $this->createStub(YamlString::class);
        $reflection = new \ReflectionObject($child);
        $reflection->getProperty('yaml')->setValue($child, null);
        $reflection->getProperty('lineComment')->setRawValue($child, $lineComment);
        $reflection->getProperty('trailingComment')->setRawValue($child, null);
        $reflection->getProperty('anchor')->setRawValue($child, null);
        $reflection->getProperty('tag')->setRawValue($child, new Tag(name: '!t')->withWhitespaceAfter("\n"));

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
        $reflection->getProperty('format')->setRawValue(
            $document,
            $format->withWhitespaceBehindStartMarker($whitespaceBehindStartMarker),
        );
        $reflection->getProperty('closingComment')->setRawValue($document, null);

        $childDumper = $this->createMock(NodeDumperInterface::class);
        $childDumper->expects($this->once())
            ->method('dump')
            ->with($child, new DumpOptions(), 0, \strlen($format->whitespaceBeforeRootNode))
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
     *     whitespaceBehindStartMarker: string,
     *     format: DocumentFormat,
     *     expectedChunks: list<string>,
     * }>
     */
    public static function provideDumpWritesTheCommentLinesOfARootNodeNextToItsTagCases(): iterable
    {
        yield 'below the marker' => [
            'hasStartMarker' => true,
            'whitespaceBehindStartMarker' => '',
            'format' => new DocumentFormat()->withIsRootNodeCommentInFrontOfProperties(true),
            'expectedChunks' => ["---\n", "# c\n!t\n", 'x', "\n"],
        ];

        yield 'indented without a header' => [
            'hasStartMarker' => false,
            'whitespaceBehindStartMarker' => '',
            'format' => new DocumentFormat()
                ->withWhitespaceAfterHeader('  ')
                ->withWhitespaceBeforeRootNode('  ')
                ->withIsRootNodeCommentInFrontOfProperties(true),
            'expectedChunks' => ['', "# c\n  !t\n  ", 'x', "\n"],
        ];

        yield 'below a blank line on record behind the marker' => [
            'hasStartMarker' => true,
            'whitespaceBehindStartMarker' => ' ',
            'format' => new DocumentFormat()
                ->withWhitespaceAfterHeader("\n\n  ")
                ->withWhitespaceBeforeRootNode('  ')
                ->withIsRootNodeCommentInFrontOfProperties(true),
            'expectedChunks' => ['--- ', "\n\n# c\n  !t\n  ", 'x', "\n"],
        ];

        yield 'behind the tag' => [
            'hasStartMarker' => true,
            'whitespaceBehindStartMarker' => '',
            'format' => new DocumentFormat(),
            'expectedChunks' => ["---\n", '!t', "\n# c\n", 'x', "\n"],
        ];
    }

    #[DataProvider('provideDumpMovesTheCommentLinesOfARootNodeFromDeepInsideAFileCases')]
    public function testDumpMovesTheCommentLinesOfARootNodeFromDeepInsideAFile(
        bool $hasSource,
        bool $hasOriginalParent,
        string $expectedComment,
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
            ['', $expectedComment, 'x', "\n"],
            iterator_to_array(
                new YamlDocumentDumper()->setNodeDumpers($nodeDumpers)->dump($document, new DumpOptions()),
                false,
            ),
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
        $reflection->getProperty('anchor')->setRawValue($child, new Anchor(name: 'a', start: 7)
            ->withWhitespaceAfter("\n    "));
        $reflection->getProperty('tag')->setRawValue($child, new Tag(name: '!t', start: 14));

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
            new DocumentFormat()->withWhitespaceBehindStartMarker(' '),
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
            'A property on the line below the first one should move by as many columns as the root node moved.',
        );
    }

    /**
     * @param list<string> $expectedChunks
     */
    #[DataProvider('provideDumpWritesTheTrailingCommentOfARootBlockCollectionBehindTheMarkerCases')]
    public function testDumpWritesTheTrailingCommentOfARootBlockCollectionBehindTheMarker(
        bool $hasStartMarker,
        string $whitespaceBehindStartMarker,
        ?string $startMarkerComment,
        DocumentFormat $format,
        int $expectedIndent,
        array $expectedChunks,
    ): void {
        $comment = $this->createStub(Comment::class);
        $reflection = new \ReflectionClass(Comment::class);
        $reflection->getProperty('comment')->setRawValue($comment, 'c');
        $reflection->getProperty('spacesBefore')->setRawValue($comment, 1);
        $reflection->getProperty('leadingSpaces')->setRawValue($comment, 1);

        $markerComment = null;
        if ($startMarkerComment !== null) {
            $markerComment = $this->createStub(Comment::class);
            $reflection->getProperty('comment')->setRawValue($markerComment, $startMarkerComment);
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
        $reflection->getProperty('format')->setRawValue(
            $document,
            $format->withWhitespaceBehindStartMarker($whitespaceBehindStartMarker),
        );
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
     *     whitespaceBehindStartMarker: string,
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
            'whitespaceBehindStartMarker' => '',
            'startMarkerComment' => null,
            'format' => new DocumentFormat(),
            'expectedIndent' => 0,
            'expectedChunks' => ["--- # c\n", "a: 1\n"],
        ];

        yield 'behind the marker the comment was cut from' => [
            'hasStartMarker' => true,
            'whitespaceBehindStartMarker' => '',
            'startMarkerComment' => null,
            'format' => new DocumentFormat()->withWhitespaceAfterHeader("\n  "),
            'expectedIndent' => 2,
            'expectedChunks' => ["--- # c\n", "a: 1\n"],
        ];

        yield 'behind a comment in the header' => [
            'hasStartMarker' => true,
            'whitespaceBehindStartMarker' => '',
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
        string $whitespaceBehindStartMarker,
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
        $comments = [];
        $commentTexts = [
            'line' => [$lineComment, 0],
            'trailing' => [$trailingComment, 1],
            'marker' => [$startMarkerComment, 1],
        ];
        foreach ($commentTexts as $kind => [$text, $spacesBefore]) {
            $comments[$kind] = null;
            if ($text !== null) {
                $comments[$kind] = $this->createStub(Comment::class);
                $reflection = new \ReflectionClass(Comment::class);
                $reflection->getProperty('comment')->setRawValue($comments[$kind], $text);
                $reflection->getProperty('spacesBefore')->setRawValue($comments[$kind], $spacesBefore);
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
        $reflection->getProperty('format')->setRawValue(
            $document,
            $format->withWhitespaceBehindStartMarker($whitespaceBehindStartMarker),
        );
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
     *     whitespaceBehindStartMarker: string,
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
            'whitespaceBehindStartMarker' => ' ',
            'startMarkerComment' => null,
            'anchor' => null,
            'tag' => new Tag(name: '!t')->withWhitespaceAfter("\n"),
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
            'whitespaceBehindStartMarker' => '',
            'startMarkerComment' => null,
            'anchor' => null,
            'tag' => new Tag(name: '!t')->withWhitespaceAfter("\n"),
            'lineComment' => null,
            'trailingComment' => 'c',
            'format' => new DocumentFormat(),
            'childChunks' => ["a: 1\n"],
            'expectedIndent' => 0,
            'expectedColumn' => 0,
            'expectedYaml' => "---\n!t # c\na: 1\n",
        ];

        yield 'tag in front of the comment of a block collection without a marker' => [
            'childClass' => YamlMapping::class,
            'isCopied' => false,
            'hasStartMarker' => false,
            'whitespaceBehindStartMarker' => '',
            'startMarkerComment' => null,
            'anchor' => null,
            'tag' => new Tag(name: '!t')->withWhitespaceAfter("\n"),
            'lineComment' => null,
            'trailingComment' => 'c',
            'format' => new DocumentFormat(),
            'childChunks' => ["a: 1\n"],
            'expectedIndent' => 0,
            'expectedColumn' => 0,
            'expectedYaml' => "!t # c\na: 1\n",
        ];

        yield 'anchor on the marker line' => [
            'childClass' => YamlNull::class,
            'isCopied' => false,
            'hasStartMarker' => true,
            'whitespaceBehindStartMarker' => ' ',
            'startMarkerComment' => null,
            'anchor' => new Anchor(name: 'a'),
            'tag' => null,
            'lineComment' => null,
            'trailingComment' => null,
            'format' => new DocumentFormat()->withWhitespaceAfterHeader("\n  "),
            'childChunks' => ['x'],
            'expectedIndent' => 0,
            'expectedColumn' => 7,
            'expectedYaml' => "--- &a x\n",
        ];

        yield 'tag on an open marker line' => [
            'childClass' => YamlNull::class,
            'isCopied' => false,
            'hasStartMarker' => true,
            'whitespaceBehindStartMarker' => ' ',
            'startMarkerComment' => null,
            'anchor' => null,
            'tag' => new Tag(name: '!t'),
            'lineComment' => null,
            'trailingComment' => null,
            'format' => new DocumentFormat(),
            'childChunks' => ['x'],
            'expectedIndent' => 0,
            'expectedColumn' => 7,
            'expectedYaml' => "--- !t x\n",
        ];

        yield 'indented tag below the marker' => [
            'childClass' => YamlNull::class,
            'isCopied' => false,
            'hasStartMarker' => true,
            'whitespaceBehindStartMarker' => '',
            'startMarkerComment' => null,
            'anchor' => null,
            'tag' => new Tag(name: '!t'),
            'lineComment' => null,
            'trailingComment' => null,
            'format' => new DocumentFormat()->withWhitespaceAfterHeader('  '),
            'childChunks' => ['x'],
            'expectedIndent' => 0,
            'expectedColumn' => 5,
            'expectedYaml' => "---\n  !t x\n",
        ];

        yield 'tag below a blank line below the marker' => [
            'childClass' => YamlNull::class,
            'isCopied' => false,
            'hasStartMarker' => true,
            'whitespaceBehindStartMarker' => '',
            'startMarkerComment' => null,
            'anchor' => null,
            'tag' => new Tag(name: '!t'),
            'lineComment' => null,
            'trailingComment' => null,
            'format' => new DocumentFormat()->withWhitespaceAfterHeader("\n"),
            'childChunks' => ['x'],
            'expectedIndent' => 0,
            'expectedColumn' => 3,
            'expectedYaml' => "---\n\n!t x\n",
        ];

        yield 'tag below the comment behind the marker' => [
            'childClass' => YamlMapping::class,
            'isCopied' => false,
            'hasStartMarker' => true,
            'whitespaceBehindStartMarker' => '',
            'startMarkerComment' => 'c',
            'anchor' => null,
            'tag' => new Tag(name: '!t')->withWhitespaceAfter("\n"),
            'lineComment' => null,
            'trailingComment' => null,
            'format' => new DocumentFormat(),
            'childChunks' => ["a: 1\n"],
            'expectedIndent' => 0,
            'expectedColumn' => 0,
            'expectedYaml' => "--- # c\n!t\na: 1\n",
        ];

        yield 'comment lines below the comment of the marker behind an added anchor' => [
            'childClass' => YamlNull::class,
            'isCopied' => false,
            'hasStartMarker' => true,
            'whitespaceBehindStartMarker' => '',
            'startMarkerComment' => 'h',
            'anchor' => new Anchor(name: 'a'),
            'tag' => null,
            'lineComment' => 'c',
            'trailingComment' => null,
            'format' => new DocumentFormat(),
            'childChunks' => ['x'],
            'expectedIndent' => 0,
            'expectedColumn' => 0,
            'expectedYaml' => "--- &a # h\n# c\nx\n",
        ];

        yield 'comment lines behind an anchor without whitespace' => [
            'childClass' => YamlNull::class,
            'isCopied' => false,
            'hasStartMarker' => true,
            'whitespaceBehindStartMarker' => ' ',
            'startMarkerComment' => null,
            'anchor' => new Anchor(name: 'a')->withWhitespaceAfter(''),
            'tag' => null,
            'lineComment' => 'c',
            'trailingComment' => null,
            'format' => new DocumentFormat(),
            'childChunks' => ['x'],
            'expectedIndent' => 0,
            'expectedColumn' => 0,
            'expectedYaml' => "--- &a # c\nx\n",
        ];

        yield 'indented block collection below the comment behind its tag' => [
            'childClass' => YamlMapping::class,
            'isCopied' => false,
            'hasStartMarker' => true,
            'whitespaceBehindStartMarker' => ' ',
            'startMarkerComment' => null,
            'anchor' => null,
            'tag' => new Tag(name: '!t')->withWhitespaceAfter("\n"),
            'lineComment' => null,
            'trailingComment' => 'c',
            'format' => new DocumentFormat()->withWhitespaceBeforeRootNode('  '),
            'childChunks' => ["  a: 1\n"],
            'expectedIndent' => 2,
            'expectedColumn' => 0,
            'expectedYaml' => "--- !t # c\n  a: 1\n",
        ];

        yield 'copied block collection indented below the marker' => [
            'childClass' => YamlMapping::class,
            'isCopied' => true,
            'hasStartMarker' => true,
            'whitespaceBehindStartMarker' => '',
            'startMarkerComment' => null,
            'anchor' => null,
            'tag' => null,
            'lineComment' => null,
            'trailingComment' => null,
            'format' => new DocumentFormat()->withWhitespaceAfterHeader('  '),
            'childChunks' => ["  a: 1\n"],
            'expectedIndent' => 2,
            'expectedColumn' => 0,
            'expectedYaml' => "---\n  a: 1\n",
        ];

        yield 'copied indented scalar below the marker' => [
            'childClass' => YamlNull::class,
            'isCopied' => true,
            'hasStartMarker' => true,
            'whitespaceBehindStartMarker' => '',
            'startMarkerComment' => null,
            'anchor' => null,
            'tag' => null,
            'lineComment' => null,
            'trailingComment' => null,
            'format' => new DocumentFormat()->withWhitespaceAfterHeader('  '),
            'childChunks' => ['  x'],
            'expectedIndent' => 0,
            'expectedColumn' => 0,
            'expectedYaml' => "---\n  x\n",
        ];

        yield 'indented scalar below the comment of the marker behind an added anchor' => [
            'childClass' => YamlNull::class,
            'isCopied' => false,
            'hasStartMarker' => true,
            'whitespaceBehindStartMarker' => '',
            'startMarkerComment' => 'h',
            'anchor' => new Anchor(name: 'a'),
            'tag' => null,
            'lineComment' => null,
            'trailingComment' => null,
            'format' => new DocumentFormat()->withWhitespaceBeforeRootNode('  '),
            'childChunks' => ['x'],
            'expectedIndent' => 0,
            'expectedColumn' => 2,
            'expectedYaml' => "--- &a # h\n  x\n",
        ];

        yield 'copied scalar below the comment of the marker behind an added anchor' => [
            'childClass' => YamlNull::class,
            'isCopied' => true,
            'hasStartMarker' => true,
            'whitespaceBehindStartMarker' => '',
            'startMarkerComment' => 'h',
            'anchor' => new Anchor(name: 'a'),
            'tag' => null,
            'lineComment' => null,
            'trailingComment' => null,
            'format' => new DocumentFormat()->withWhitespaceBeforeRootNode('  '),
            'childChunks' => ['x'],
            'expectedIndent' => 0,
            'expectedColumn' => 0,
            'expectedYaml' => "--- &a # h\nx\n",
        ];

        yield 'scalar below its tag with spaces behind its line break' => [
            'childClass' => YamlNull::class,
            'isCopied' => false,
            'hasStartMarker' => true,
            'whitespaceBehindStartMarker' => ' ',
            'startMarkerComment' => null,
            'anchor' => null,
            'tag' => new Tag(name: '!t')->withWhitespaceAfter("\n  "),
            'lineComment' => null,
            'trailingComment' => null,
            'format' => new DocumentFormat()->withWhitespaceBeforeRootNode('    '),
            'childChunks' => ['x'],
            'expectedIndent' => 0,
            'expectedColumn' => 4,
            'expectedYaml' => "--- !t\n    x\n",
        ];

        yield 'copied scalar below its tag' => [
            'childClass' => YamlNull::class,
            'isCopied' => true,
            'hasStartMarker' => true,
            'whitespaceBehindStartMarker' => ' ',
            'startMarkerComment' => null,
            'anchor' => null,
            'tag' => new Tag(name: '!t')->withWhitespaceAfter("\n  "),
            'lineComment' => null,
            'trailingComment' => null,
            'format' => new DocumentFormat()->withWhitespaceBeforeRootNode('    '),
            'childChunks' => ['x'],
            'expectedIndent' => 0,
            'expectedColumn' => 0,
            'expectedYaml' => "--- !t\nx\n",
        ];

        yield 'scalar below a blank line below the marker' => [
            'childClass' => YamlNull::class,
            'isCopied' => false,
            'hasStartMarker' => true,
            'whitespaceBehindStartMarker' => '',
            'startMarkerComment' => null,
            'anchor' => null,
            'tag' => null,
            'lineComment' => null,
            'trailingComment' => null,
            'format' => new DocumentFormat()->withWhitespaceAfterHeader("\n"),
            'childChunks' => ['x'],
            'expectedIndent' => 0,
            'expectedColumn' => 0,
            'expectedYaml' => "---\n\nx\n",
        ];

        yield 'scalar that writes an empty chunk first' => [
            'childClass' => YamlNull::class,
            'isCopied' => false,
            'hasStartMarker' => true,
            'whitespaceBehindStartMarker' => ' ',
            'startMarkerComment' => null,
            'anchor' => null,
            'tag' => new Tag(name: '!t'),
            'lineComment' => null,
            'trailingComment' => null,
            'format' => new DocumentFormat(),
            'childChunks' => ['', 'x'],
            'expectedIndent' => 0,
            'expectedColumn' => 7,
            'expectedYaml' => "--- !t x\n",
        ];

        yield 'trailing comment over two lines of a scalar below its tag' => [
            'childClass' => YamlNull::class,
            'isCopied' => false,
            'hasStartMarker' => true,
            'whitespaceBehindStartMarker' => ' ',
            'startMarkerComment' => null,
            'anchor' => null,
            'tag' => new Tag(name: '!t')->withWhitespaceAfter("\n"),
            'lineComment' => null,
            'trailingComment' => "c\nd",
            'format' => new DocumentFormat()->withWhitespaceBeforeRootNode('  '),
            'childChunks' => ['x'],
            'expectedIndent' => 0,
            'expectedColumn' => 2,
            'expectedYaml' => "--- !t\n  x # c\n    # d\n",
        ];

        yield 'scalar on the marker line with whitespace on record for a line below' => [
            'childClass' => YamlNull::class,
            'isCopied' => false,
            'hasStartMarker' => true,
            'whitespaceBehindStartMarker' => ' ',
            'startMarkerComment' => null,
            'anchor' => null,
            'tag' => null,
            'lineComment' => null,
            'trailingComment' => null,
            'format' => new DocumentFormat()->withWhitespaceAfterHeader('  '),
            'childChunks' => ['x'],
            'expectedIndent' => 0,
            'expectedColumn' => 4,
            'expectedYaml' => "--- x\n",
        ];

        yield 'regenerated scalar indented below the marker' => [
            'childClass' => YamlNull::class,
            'isCopied' => false,
            'hasStartMarker' => true,
            'whitespaceBehindStartMarker' => '',
            'startMarkerComment' => null,
            'anchor' => null,
            'tag' => null,
            'lineComment' => null,
            'trailingComment' => null,
            'format' => new DocumentFormat()->withWhitespaceAfterHeader('  '),
            'childChunks' => ['x'],
            'expectedIndent' => 0,
            'expectedColumn' => 2,
            'expectedYaml' => "---\n  x\n",
        ];
    }
}
