<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\NodeDumper;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\DumpOptions;
use YamlSurgeon\Exception\DumperException;
use YamlSurgeon\Format\DocumentCollectionFormat;
use YamlSurgeon\Format\DocumentFormat;
use YamlSurgeon\Node\Directive;
use YamlSurgeon\Node\LineComment;
use YamlSurgeon\Node\YamlDocument;
use YamlSurgeon\Node\YamlDocumentCollection;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\NodeDumper\NodeDumperCollection;
use YamlSurgeon\NodeDumper\NodeDumperInterface;
use YamlSurgeon\NodeDumper\YamlDocumentCollectionDumper;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversClass(YamlDocumentCollectionDumper::class)]
#[UsesClass(DumpOptions::class)]
final class YamlDocumentCollectionDumperTest extends TestCase
{
    public function testWillDump(): void
    {
        $this->assertSame(YamlDocumentCollection::class, new YamlDocumentCollectionDumper()->willDump());
    }

    public function testDumpCopiesAnUnchangedCollectionFromItsSource(): void
    {
        $yaml = $this->createMock(YamlReference::class);
        $yaml->expects($this->once())->method('lines')->willReturn(["a: 1\n", "---\n", "b: 2\n"]);

        $document = $this->createStub(YamlDocument::class);

        $documents = $this->createStub(YamlDocumentCollection::class);
        new \ReflectionProperty(YamlNode::class, 'yaml')->setValue($documents, $yaml);
        $documents->method('getIterator')->willReturn(new \ArrayIterator([$document]));

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->never())->method('getDumper');

        $this->assertSame(
            ["a: 1\n", "---\n", "b: 2\n"],
            iterator_to_array(
                new YamlDocumentCollectionDumper()->setNodeDumpers($nodeDumpers)->dump($documents, new DumpOptions()),
                false,
            ),
            'An unchanged collection should be copied from its source line by line.',
        );
    }

    /**
     * @param list<string> $firstChunks
     * @param list<string> $secondChunks
     * @param list<string> $expectedChunks
     */
    #[DataProvider('provideDumpRegeneratesTheCollectionCases')]
    public function testDumpRegeneratesTheCollection(
        array $firstChunks,
        bool $firstHasEndMarker,
        bool $secondHasStartMarker,
        array $secondChunks,
        array $expectedChunks,
    ): void {
        $options = new DumpOptions();

        $first = $this->createStub(YamlDocument::class);
        $reflection = new \ReflectionObject($first);
        $reflection->getProperty('directives')->setRawValue($first, []);
        $reflection->getProperty('hasStartMarker')->setRawValue($first, false);
        $reflection->getProperty('startMarkerLineComment')->setRawValue($first, null);
        $reflection->getProperty('hasEndMarker')->setRawValue($first, $firstHasEndMarker);
        $reflection->getProperty('format')->setRawValue($first, new DocumentFormat());

        $second = $this->createStub(YamlDocument::class);
        $reflection = new \ReflectionObject($second);
        $reflection->getProperty('directives')->setRawValue($second, []);
        $reflection->getProperty('hasStartMarker')->setRawValue($second, $secondHasStartMarker);
        $reflection->getProperty('startMarkerLineComment')->setRawValue($second, null);
        $reflection->getProperty('hasEndMarker')->setRawValue($second, false);
        $reflection->getProperty('format')->setRawValue($second, new DocumentFormat());

        $documents = $this->createStub(YamlDocumentCollection::class);
        $reflection = new \ReflectionObject($documents);
        $reflection->getProperty('yaml')->setValue($documents, null);
        $reflection->getProperty('format')->setRawValue($documents, new DocumentCollectionFormat());
        $documents->method('getIterator')->willReturn(new \ArrayIterator([$first, $second]));
        $documents->method('count')->willReturn(2);

        $documentDumper = $this->createMock(NodeDumperInterface::class);
        $documentDumper->expects($this->exactly(2))
            ->method('dump')
            ->willReturnMap([
                [$first, $options, 0, 0, $firstChunks],
                [$second, $options, 0, 0, $secondChunks],
            ])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->exactly(2))
            ->method('getDumper')
            ->with($first::class)
            ->willReturn($documentDumper)
        ;

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(
                new YamlDocumentCollectionDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($documents, $options),
                false,
            ),
            'A collection without a source should write its documents one after the other.',
        );
    }

    /**
     * @return iterable<string, array{
     *     firstChunks: list<string>,
     *     firstHasEndMarker: bool,
     *     secondHasStartMarker: bool,
     *     secondChunks: list<string>,
     *     expectedChunks: list<string>,
     * }>
     */
    public static function provideDumpRegeneratesTheCollectionCases(): iterable
    {
        yield 'second document with a start marker' => [
            'firstChunks' => ["a: 1\n"],
            'firstHasEndMarker' => false,
            'secondHasStartMarker' => true,
            'secondChunks' => ["---\n", "b: 2\n"],
            'expectedChunks' => ["a: 1\n", "---\n", "b: 2\n"],
        ];

        yield 'first document with an end marker' => [
            'firstChunks' => ["a: 1\n", "...\n"],
            'firstHasEndMarker' => true,
            'secondHasStartMarker' => false,
            'secondChunks' => ["b: 2\n"],
            'expectedChunks' => ["a: 1\n", "...\n", "b: 2\n"],
        ];

        yield 'neither an end marker nor a start marker' => [
            'firstChunks' => ["a: 1\n"],
            'firstHasEndMarker' => false,
            'secondHasStartMarker' => false,
            'secondChunks' => ["b: 2\n"],
            'expectedChunks' => ["a: 1\n", "---\n", "b: 2\n"],
        ];

        yield 'empty first document' => [
            'firstChunks' => ['', '', ''],
            'firstHasEndMarker' => false,
            'secondHasStartMarker' => true,
            'secondChunks' => ["---\n", "b: 2\n"],
            'expectedChunks' => ['', '', '', "---\n", "---\n", "b: 2\n"],
        ];

        yield 'empty second document behind an end marker' => [
            'firstChunks' => ["a: 1\n", "...\n"],
            'firstHasEndMarker' => true,
            'secondHasStartMarker' => false,
            'secondChunks' => [''],
            'expectedChunks' => ["a: 1\n", "...\n", '', "---\n"],
        ];

        yield 'empty second document without an end marker in front' => [
            'firstChunks' => ["a: 1\n"],
            'firstHasEndMarker' => false,
            'secondHasStartMarker' => false,
            'secondChunks' => [''],
            'expectedChunks' => ["a: 1\n", "---\n", ''],
        ];

        yield 'document ending in an empty chunk' => [
            'firstChunks' => ["a: 1\n", ''],
            'firstHasEndMarker' => false,
            'secondHasStartMarker' => true,
            'secondChunks' => ["---\n", "b: 2\n"],
            'expectedChunks' => ["a: 1\n", '', "---\n", "b: 2\n"],
        ];

        yield 'first document without a final line break' => [
            'firstChunks' => ['a: 1'],
            'firstHasEndMarker' => false,
            'secondHasStartMarker' => false,
            'secondChunks' => ["b: 2\n"],
            'expectedChunks' => ['a: 1', "\n", "---\n", "b: 2\n"],
        ];

        yield 'end marker without a final line break' => [
            'firstChunks' => ["a: 1\n", '...'],
            'firstHasEndMarker' => true,
            'secondHasStartMarker' => false,
            'secondChunks' => ["b: 2\n"],
            'expectedChunks' => ["a: 1\n", '...', "\n", "b: 2\n"],
        ];

        yield 'start marker without a final line break' => [
            'firstChunks' => ['---'],
            'firstHasEndMarker' => false,
            'secondHasStartMarker' => true,
            'secondChunks' => ["---\n", "b: 2\n"],
            'expectedChunks' => ['---', "\n", "---\n", "b: 2\n"],
        ];

        yield 'document ending in an empty chunk without a final line break' => [
            'firstChunks' => ['a: 1', ''],
            'firstHasEndMarker' => false,
            'secondHasStartMarker' => true,
            'secondChunks' => ["---\n", "b: 2\n"],
            'expectedChunks' => ['a: 1', '', "\n", "---\n", "b: 2\n"],
        ];
    }

    /**
     * @param list<string> $expectedChunks
     */
    #[DataProvider('provideDumpEndsTheDocumentAboveLinesThatWouldJoinItCases')]
    public function testDumpEndsTheDocumentAboveLinesThatWouldJoinIt(
        bool $firstHasEndMarker,
        ?string $directiveBlankLines,
        bool $hasDirectiveComment,
        string $markerBlankLines,
        bool $hasMarkerComment,
        array $expectedChunks,
    ): void {
        $options = new DumpOptions();

        $comment = $this->createStub(LineComment::class);

        $directives = [];
        if ($directiveBlankLines !== null) {
            $directives[] = $this->createStub(Directive::class);
            $reflection = new \ReflectionClass(Directive::class);
            $reflection->getProperty('blankLinesBefore')->setRawValue($directives[0], $directiveBlankLines);
            $reflection->getProperty('lineComment')->setRawValue(
                $directives[0],
                $hasDirectiveComment ? $comment : null,
            );
        }

        $format = $this->createStub(DocumentFormat::class);
        new \ReflectionProperty(DocumentFormat::class, 'blankLinesBeforeStartMarker')->setRawValue(
            $format,
            $markerBlankLines,
        );

        $first = $this->createStub(YamlDocument::class);
        new \ReflectionObject($first)->getProperty('hasEndMarker')->setRawValue($first, $firstHasEndMarker);

        $second = $this->createStub(YamlDocument::class);
        $reflection = new \ReflectionObject($second);
        $reflection->getProperty('directives')->setRawValue($second, $directives);
        $reflection->getProperty('hasStartMarker')->setRawValue($second, true);
        $reflection->getProperty('startMarkerLineComment')->setRawValue($second, $hasMarkerComment ? $comment : null);
        $reflection->getProperty('format')->setRawValue($second, $format);

        $documents = $this->createStub(YamlDocumentCollection::class);
        $reflection = new \ReflectionObject($documents);
        $reflection->getProperty('yaml')->setValue($documents, null);
        $reflection->getProperty('format')->setRawValue($documents, new DocumentCollectionFormat());
        $documents->method('getIterator')->willReturn(new \ArrayIterator([$first, $second]));
        $documents->method('count')->willReturn(2);

        $documentDumper = $this->createStub(NodeDumperInterface::class);
        $documentDumper->method('dump')->willReturnMap([
            [$first, $options, 0, 0, ["a: 1\n"]],
            [$second, $options, 0, 0, ["# c\n---\n", "b: 2\n"]],
        ]);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($documentDumper);

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(
                new YamlDocumentCollectionDumper()->setNodeDumpers($nodeDumpers)->dump($documents, $options),
                false,
            ),
            'The lines above the first directive or the "---" of a document should not read back as part of the '
                .'document above.',
        );
    }

    /**
     * @return iterable<string, array{
     *     firstHasEndMarker: bool,
     *     directiveBlankLines: null|string,
     *     hasDirectiveComment: bool,
     *     markerBlankLines: string,
     *     hasMarkerComment: bool,
     *     expectedChunks: list<string>,
     * }>
     */
    public static function provideDumpEndsTheDocumentAboveLinesThatWouldJoinItCases(): iterable
    {
        yield 'comment lines above the marker' => [
            'firstHasEndMarker' => false,
            'directiveBlankLines' => null,
            'hasDirectiveComment' => false,
            'markerBlankLines' => '',
            'hasMarkerComment' => true,
            'expectedChunks' => ["a: 1\n", "...\n", "# c\n---\n", "b: 2\n"],
        ];

        yield 'blank lines above the marker' => [
            'firstHasEndMarker' => false,
            'directiveBlankLines' => null,
            'hasDirectiveComment' => false,
            'markerBlankLines' => "\n",
            'hasMarkerComment' => false,
            'expectedChunks' => ["a: 1\n", "...\n", "# c\n---\n", "b: 2\n"],
        ];

        yield 'nothing above the marker' => [
            'firstHasEndMarker' => false,
            'directiveBlankLines' => null,
            'hasDirectiveComment' => false,
            'markerBlankLines' => '',
            'hasMarkerComment' => false,
            'expectedChunks' => ["a: 1\n", "# c\n---\n", "b: 2\n"],
        ];

        yield 'comment lines above the marker behind an end marker' => [
            'firstHasEndMarker' => true,
            'directiveBlankLines' => null,
            'hasDirectiveComment' => false,
            'markerBlankLines' => '',
            'hasMarkerComment' => true,
            'expectedChunks' => ["a: 1\n", "# c\n---\n", "b: 2\n"],
        ];

        yield 'comment lines above the first directive' => [
            'firstHasEndMarker' => false,
            'directiveBlankLines' => '',
            'hasDirectiveComment' => true,
            'markerBlankLines' => '',
            'hasMarkerComment' => false,
            'expectedChunks' => ["a: 1\n", "...\n", "# c\n---\n", "b: 2\n"],
        ];

        yield 'blank lines above the first directive' => [
            'firstHasEndMarker' => false,
            'directiveBlankLines' => "\n",
            'hasDirectiveComment' => false,
            'markerBlankLines' => '',
            'hasMarkerComment' => false,
            'expectedChunks' => ["a: 1\n", "...\n", "# c\n---\n", "b: 2\n"],
        ];

        yield 'comment lines between the directives and the marker' => [
            'firstHasEndMarker' => false,
            'directiveBlankLines' => '',
            'hasDirectiveComment' => false,
            'markerBlankLines' => "\n",
            'hasMarkerComment' => true,
            'expectedChunks' => ["a: 1\n", "# c\n---\n", "b: 2\n"],
        ];
    }

    public function testDumpWritesTheByteOrderMark(): void
    {
        $document = $this->createStub(YamlDocument::class);

        $format = $this->createStub(DocumentCollectionFormat::class);
        new \ReflectionProperty(DocumentCollectionFormat::class, 'hasByteOrderMark')->setRawValue($format, true);

        $documents = $this->createStub(YamlDocumentCollection::class);
        $reflection = new \ReflectionObject($documents);
        $reflection->getProperty('yaml')->setValue($documents, null);
        $reflection->getProperty('format')->setRawValue($documents, $format);
        $documents->method('getIterator')->willReturn(new \ArrayIterator([$document]));
        $documents->method('count')->willReturn(1);

        $documentDumper = $this->createStub(NodeDumperInterface::class);
        $documentDumper->method('dump')->willReturn(["a: 1\n"]);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($documentDumper);

        $this->assertSame(
            ["\xEF\xBB\xBF", "a: 1\n"],
            iterator_to_array(
                new YamlDocumentCollectionDumper()->setNodeDumpers($nodeDumpers)->dump($documents, new DumpOptions()),
                false,
            ),
            'The byte order mark should stand in front of the first document.',
        );
    }

    public function testDumpEndsAnOpenLineOnlyOnce(): void
    {
        $options = new DumpOptions();

        $first = $this->createStub(YamlDocument::class);
        $reflection = new \ReflectionObject($first);
        $reflection->getProperty('directives')->setRawValue($first, []);
        $reflection->getProperty('hasStartMarker')->setRawValue($first, false);
        $reflection->getProperty('startMarkerLineComment')->setRawValue($first, null);
        $reflection->getProperty('hasEndMarker')->setRawValue($first, false);
        $reflection->getProperty('format')->setRawValue($first, new DocumentFormat());

        $second = $this->createStub(YamlDocument::class);
        $reflection = new \ReflectionObject($second);
        $reflection->getProperty('directives')->setRawValue($second, []);
        $reflection->getProperty('hasStartMarker')->setRawValue($second, false);
        $reflection->getProperty('startMarkerLineComment')->setRawValue($second, null);
        $reflection->getProperty('hasEndMarker')->setRawValue($second, false);
        $reflection->getProperty('format')->setRawValue($second, new DocumentFormat());

        $third = $this->createStub(YamlDocument::class);
        $reflection = new \ReflectionObject($third);
        $reflection->getProperty('directives')->setRawValue($third, []);
        $reflection->getProperty('hasStartMarker')->setRawValue($third, true);
        $reflection->getProperty('startMarkerLineComment')->setRawValue($third, null);
        $reflection->getProperty('hasEndMarker')->setRawValue($third, false);
        $reflection->getProperty('format')->setRawValue($third, new DocumentFormat());

        $documents = $this->createStub(YamlDocumentCollection::class);
        $reflection = new \ReflectionObject($documents);
        $reflection->getProperty('yaml')->setValue($documents, null);
        $reflection->getProperty('format')->setRawValue($documents, new DocumentCollectionFormat());
        $documents->method('getIterator')->willReturn(new \ArrayIterator([$first, $second, $third]));
        $documents->method('count')->willReturn(3);

        $documentDumper = $this->createMock(NodeDumperInterface::class);
        $documentDumper->expects($this->exactly(3))
            ->method('dump')
            ->willReturnMap([
                [$first, $options, 0, 0, ['a: 1']],
                [$second, $options, 0, 0, ['']],
                [$third, $options, 0, 0, ["---\n", "b: 2\n"]],
            ])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->exactly(3))
            ->method('getDumper')
            ->with($first::class)
            ->willReturn($documentDumper)
        ;

        $this->assertSame(
            ['a: 1', "\n", "---\n", '', "---\n", "b: 2\n"],
            iterator_to_array(
                new YamlDocumentCollectionDumper()->setNodeDumpers($nodeDumpers)->dump($documents, $options),
                false,
            ),
            'An empty document behind a line without a line break should not end that line a second time.',
        );
    }

    public function testDumpKeepsASingleEmptyDocumentEmpty(): void
    {
        $document = $this->createStub(YamlDocument::class);

        $documents = $this->createStub(YamlDocumentCollection::class);
        $reflection = new \ReflectionObject($documents);
        $reflection->getProperty('yaml')->setValue($documents, null);
        $reflection->getProperty('format')->setRawValue($documents, new DocumentCollectionFormat());
        $documents->method('getIterator')->willReturn(new \ArrayIterator([$document]));
        $documents->method('count')->willReturn(1);

        $documentDumper = $this->createMock(NodeDumperInterface::class);
        $documentDumper->expects($this->once())
            ->method('dump')
            ->with($document, new DumpOptions())
            ->willReturn(['', '', ''])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($document::class)->willReturn($documentDumper);

        $this->assertSame(
            ['', '', ''],
            iterator_to_array(
                new YamlDocumentCollectionDumper()->setNodeDumpers($nodeDumpers)->dump($documents, new DumpOptions()),
                false,
            ),
            'An empty document should stay empty when it is the only one, as in an empty file.',
        );
    }

    public function testDumpRegeneratesAChangedCollection(): void
    {
        $yaml = $this->createMock(YamlReference::class);
        $yaml->expects($this->never())->method('lines');

        $document = $this->createStub(YamlDocument::class);

        $documents = $this->createStub(YamlDocumentCollection::class);
        new \ReflectionProperty(YamlNode::class, 'yaml')->setValue($documents, $yaml);
        new \ReflectionProperty(YamlNode::class, 'wasChanged')->setValue($documents, true);
        new \ReflectionProperty(YamlNode::class, 'format')->setRawValue($documents, new DocumentCollectionFormat());
        $documents->method('getIterator')->willReturn(new \ArrayIterator([$document]));

        $documentDumper = $this->createMock(NodeDumperInterface::class);
        $documentDumper->expects($this->once())
            ->method('dump')
            ->with($document, new DumpOptions())
            ->willReturn(["a: 1\n"])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($document::class)->willReturn($documentDumper);

        $this->assertSame(
            ["a: 1\n"],
            iterator_to_array(
                new YamlDocumentCollectionDumper()->setNodeDumpers($nodeDumpers)->dump($documents, new DumpOptions()),
                false,
            ),
            'A changed collection should be regenerated instead of copied.',
        );
    }

    public function testDumpRegeneratesAnUnchangedCollectionWhenForced(): void
    {
        $yaml = $this->createMock(YamlReference::class);
        $yaml->expects($this->never())->method('lines');

        $document = $this->createStub(YamlDocument::class);

        $documents = $this->createStub(YamlDocumentCollection::class);
        new \ReflectionProperty(YamlNode::class, 'yaml')->setValue($documents, $yaml);
        new \ReflectionProperty(YamlNode::class, 'format')->setRawValue($documents, new DocumentCollectionFormat());
        $documents->method('getIterator')->willReturn(new \ArrayIterator([$document]));

        $documentDumper = $this->createMock(NodeDumperInterface::class);
        $documentDumper->expects($this->once())
            ->method('dump')
            ->with($document, new DumpOptions(forceRecreate: true))
            ->willReturn(["a: 1\n"])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($document::class)->willReturn($documentDumper);

        $this->assertSame(
            ["a: 1\n"],
            iterator_to_array(
                new YamlDocumentCollectionDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($documents, new DumpOptions(forceRecreate: true)),
                false,
            ),
            'A forced dump should regenerate the collection and pass the flag on to its documents.',
        );
    }

    public function testDumpRegeneratesAnUnchangedCollectionToLeaveOutTheDirectives(): void
    {
        $yaml = $this->createMock(YamlReference::class);
        $yaml->expects($this->never())->method('lines');

        $document = $this->createStub(YamlDocument::class);

        $documents = $this->createStub(YamlDocumentCollection::class);
        new \ReflectionProperty(YamlNode::class, 'yaml')->setValue($documents, $yaml);
        new \ReflectionProperty(YamlNode::class, 'format')->setRawValue($documents, new DocumentCollectionFormat());
        $documents->method('getIterator')->willReturn(new \ArrayIterator([$document]));

        $documentDumper = $this->createMock(NodeDumperInterface::class);
        $documentDumper->expects($this->once())
            ->method('dump')
            ->with($document, new DumpOptions(withDirectives: false))
            ->willReturn(["a: 1\n"])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($document::class)->willReturn($documentDumper);

        $this->assertSame(
            ["a: 1\n"],
            iterator_to_array(
                new YamlDocumentCollectionDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($documents, new DumpOptions(withDirectives: false)),
                false,
            ),
            'A collection without directives should be regenerated and pass the flag on to its documents.',
        );
    }

    public function testDumpIgnoresTheLinesAboveALeftOutDirective(): void
    {
        $options = new DumpOptions(withDirectives: false);

        $directive = $this->createStub(Directive::class);
        $reflection = new \ReflectionClass(Directive::class);
        $reflection->getProperty('blankLinesBefore')->setRawValue($directive, "\n");
        $reflection->getProperty('lineComment')->setRawValue($directive, $this->createStub(LineComment::class));

        $format = $this->createStub(DocumentFormat::class);
        new \ReflectionProperty(DocumentFormat::class, 'blankLinesBeforeStartMarker')->setRawValue($format, '');

        $first = $this->createStub(YamlDocument::class);
        new \ReflectionObject($first)->getProperty('hasEndMarker')->setRawValue($first, false);

        $second = $this->createStub(YamlDocument::class);
        $reflection = new \ReflectionObject($second);
        $reflection->getProperty('directives')->setRawValue($second, [$directive]);
        $reflection->getProperty('hasStartMarker')->setRawValue($second, true);
        $reflection->getProperty('startMarkerLineComment')->setRawValue($second, null);
        $reflection->getProperty('format')->setRawValue($second, $format);

        $documents = $this->createStub(YamlDocumentCollection::class);
        $reflection = new \ReflectionObject($documents);
        $reflection->getProperty('yaml')->setValue($documents, null);
        $reflection->getProperty('format')->setRawValue($documents, new DocumentCollectionFormat());
        $documents->method('getIterator')->willReturn(new \ArrayIterator([$first, $second]));
        $documents->method('count')->willReturn(2);

        $documentDumper = $this->createStub(NodeDumperInterface::class);
        $documentDumper->method('dump')->willReturnMap([
            [$first, $options, 0, 0, ["a: 1\n"]],
            [$second, $options, 0, 0, ["---\n", "b: 2\n"]],
        ]);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($documentDumper);

        $this->assertSame(
            ["a: 1\n", "---\n", "b: 2\n"],
            iterator_to_array(
                new YamlDocumentCollectionDumper()->setNodeDumpers($nodeDumpers)->dump($documents, $options),
                false,
            ),
            'A document that writes no directive needs no "..." above it for the lines above that directive.',
        );
    }

    public function testDumpThrowsWithoutNodeDumpers(): void
    {
        $documents = $this->createStub(YamlDocumentCollection::class);
        new \ReflectionProperty(YamlNode::class, 'yaml')->setValue($documents, null);

        $this->expectException(DumperException::class);
        $this->expectExceptionMessage('YamlDocumentCollectionDumper requires the node dumper collection to be set.');

        iterator_to_array(new YamlDocumentCollectionDumper()->dump($documents, new DumpOptions()), false);
    }
}
