<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\NodeDumper;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Enum\LineBreak;
use YamlSurgeon\Exception\DumperException;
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
        new \ReflectionObject($document)->getProperty('documentHeader')->setRawValue($document, '');

        $documents = $this->createStub(YamlDocumentCollection::class);
        new \ReflectionProperty(YamlNode::class, 'yaml')->setValue($documents, $yaml);
        $documents->method('getIterator')->willReturn(new \ArrayIterator([$document]));

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->never())->method('getDumper');

        $this->assertSame(
            ["a: 1\n", "---\n", "b: 2\n"],
            iterator_to_array(
                new YamlDocumentCollectionDumper()->setNodeDumpers($nodeDumpers)->dump($documents, false),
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
        string $firstFooter,
        string $secondHeader,
        array $secondChunks,
        array $expectedChunks,
    ): void {
        $first = $this->createStub(YamlDocument::class);
        $reflection = new \ReflectionObject($first);
        $reflection->getProperty('documentHeader')->setRawValue($first, '');
        $reflection->getProperty('documentFooter')->setRawValue($first, $firstFooter);

        $second = $this->createStub(YamlDocument::class);
        $reflection = new \ReflectionObject($second);
        $reflection->getProperty('documentHeader')->setRawValue($second, $secondHeader);
        $reflection->getProperty('documentFooter')->setRawValue($second, '');

        $documents = $this->createStub(YamlDocumentCollection::class);
        $reflection = new \ReflectionObject($documents);
        $reflection->getProperty('yaml')->setValue($documents, null);
        $documents->method('getIterator')->willReturn(new \ArrayIterator([$first, $second]));
        $documents->method('count')->willReturn(2);

        $documentDumper = $this->createMock(NodeDumperInterface::class);
        $documentDumper->expects($this->exactly(2))
            ->method('dump')
            ->willReturnMap([
                [$first, false, LineBreak::CRLF, 0, 0, $firstChunks],
                [$second, false, LineBreak::CRLF, 0, 0, $secondChunks],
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
                    ->dump($documents, false, LineBreak::CRLF),
                false,
            ),
            'A collection without a source should write its documents one after the other.',
        );
    }

    /**
     * @return iterable<string, array{
     *     firstChunks: list<string>,
     *     firstFooter: string,
     *     secondHeader: string,
     *     secondChunks: list<string>,
     *     expectedChunks: list<string>,
     * }>
     */
    public static function provideDumpRegeneratesTheCollectionCases(): iterable
    {
        yield 'second document with a header' => [
            'firstChunks' => ["a: 1\r\n"],
            'firstFooter' => '',
            'secondHeader' => "---\r\n",
            'secondChunks' => ["---\r\n", "b: 2\r\n"],
            'expectedChunks' => ["a: 1\r\n", "---\r\n", "b: 2\r\n"],
        ];

        yield 'first document with a footer' => [
            'firstChunks' => ["a: 1\r\n", "...\r\n"],
            'firstFooter' => "...\r\n",
            'secondHeader' => '',
            'secondChunks' => ["b: 2\r\n"],
            'expectedChunks' => ["a: 1\r\n", "...\r\n", "b: 2\r\n"],
        ];

        yield 'neither a footer nor a header' => [
            'firstChunks' => ["a: 1\r\n"],
            'firstFooter' => '',
            'secondHeader' => '',
            'secondChunks' => ["b: 2\r\n"],
            'expectedChunks' => ["a: 1\r\n", "---\r\n", "b: 2\r\n"],
        ];

        yield 'empty first document' => [
            'firstChunks' => ['', '', ''],
            'firstFooter' => '',
            'secondHeader' => "---\r\n",
            'secondChunks' => ["---\r\n", "b: 2\r\n"],
            'expectedChunks' => ['', '', '', "---\r\n", "---\r\n", "b: 2\r\n"],
        ];

        yield 'empty second document behind a footer' => [
            'firstChunks' => ["a: 1\r\n", "...\r\n"],
            'firstFooter' => "...\r\n",
            'secondHeader' => '',
            'secondChunks' => [''],
            'expectedChunks' => ["a: 1\r\n", "...\r\n", '', "---\r\n"],
        ];

        yield 'empty second document without a footer in front' => [
            'firstChunks' => ["a: 1\r\n"],
            'firstFooter' => '',
            'secondHeader' => '',
            'secondChunks' => [''],
            'expectedChunks' => ["a: 1\r\n", "---\r\n", ''],
        ];

        yield 'document ending in an empty chunk' => [
            'firstChunks' => ["a: 1\r\n", ''],
            'firstFooter' => '',
            'secondHeader' => "---\r\n",
            'secondChunks' => ["---\r\n", "b: 2\r\n"],
            'expectedChunks' => ["a: 1\r\n", '', "---\r\n", "b: 2\r\n"],
        ];

        yield 'first document without a final line break' => [
            'firstChunks' => ['a: 1'],
            'firstFooter' => '',
            'secondHeader' => '',
            'secondChunks' => ["b: 2\r\n"],
            'expectedChunks' => ['a: 1', "\r\n", "---\r\n", "b: 2\r\n"],
        ];

        yield 'footer without a final line break' => [
            'firstChunks' => ["a: 1\r\n", '...'],
            'firstFooter' => '...',
            'secondHeader' => '',
            'secondChunks' => ["b: 2\r\n"],
            'expectedChunks' => ["a: 1\r\n", '...', "\r\n", "b: 2\r\n"],
        ];

        yield 'header without a final line break' => [
            'firstChunks' => ['---'],
            'firstFooter' => '',
            'secondHeader' => "---\r\n",
            'secondChunks' => ["---\r\n", "b: 2\r\n"],
            'expectedChunks' => ['---', "\r\n", "---\r\n", "b: 2\r\n"],
        ];

        yield 'document ending in an empty chunk without a final line break' => [
            'firstChunks' => ['a: 1', ''],
            'firstFooter' => '',
            'secondHeader' => "---\r\n",
            'secondChunks' => ["---\r\n", "b: 2\r\n"],
            'expectedChunks' => ['a: 1', '', "\r\n", "---\r\n", "b: 2\r\n"],
        ];
    }

    public function testDumpEndsAnOpenLineOnlyOnce(): void
    {
        $first = $this->createStub(YamlDocument::class);
        $reflection = new \ReflectionObject($first);
        $reflection->getProperty('documentHeader')->setRawValue($first, '');
        $reflection->getProperty('documentFooter')->setRawValue($first, '');

        $second = $this->createStub(YamlDocument::class);
        $reflection = new \ReflectionObject($second);
        $reflection->getProperty('documentHeader')->setRawValue($second, '');
        $reflection->getProperty('documentFooter')->setRawValue($second, '');

        $third = $this->createStub(YamlDocument::class);
        $reflection = new \ReflectionObject($third);
        $reflection->getProperty('documentHeader')->setRawValue($third, "---\n");
        $reflection->getProperty('documentFooter')->setRawValue($third, '');

        $documents = $this->createStub(YamlDocumentCollection::class);
        $reflection = new \ReflectionObject($documents);
        $reflection->getProperty('yaml')->setValue($documents, null);
        $documents->method('getIterator')->willReturn(new \ArrayIterator([$first, $second, $third]));
        $documents->method('count')->willReturn(3);

        $documentDumper = $this->createMock(NodeDumperInterface::class);
        $documentDumper->expects($this->exactly(3))
            ->method('dump')
            ->willReturnMap([
                [$first, false, LineBreak::LF, 0, 0, ['a: 1']],
                [$second, false, LineBreak::LF, 0, 0, ['']],
                [$third, false, LineBreak::LF, 0, 0, ["---\n", "b: 2\n"]],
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
                new YamlDocumentCollectionDumper()->setNodeDumpers($nodeDumpers)->dump($documents, false),
                false,
            ),
            'An empty document behind a line without a line break should not end that line a second time.',
        );
    }

    public function testDumpKeepsASingleEmptyDocumentEmpty(): void
    {
        $document = $this->createStub(YamlDocument::class);
        new \ReflectionObject($document)->getProperty('documentHeader')->setRawValue($document, '');

        $documents = $this->createStub(YamlDocumentCollection::class);
        $reflection = new \ReflectionObject($documents);
        $reflection->getProperty('yaml')->setValue($documents, null);
        $documents->method('getIterator')->willReturn(new \ArrayIterator([$document]));
        $documents->method('count')->willReturn(1);

        $documentDumper = $this->createMock(NodeDumperInterface::class);
        $documentDumper->expects($this->once())
            ->method('dump')
            ->with($document, false, LineBreak::LF)
            ->willReturn(['', '', ''])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($document::class)->willReturn($documentDumper);

        $this->assertSame(
            ['', '', ''],
            iterator_to_array(
                new YamlDocumentCollectionDumper()->setNodeDumpers($nodeDumpers)->dump($documents, false),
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
        new \ReflectionObject($document)->getProperty('documentHeader')->setRawValue($document, '');

        $documents = $this->createStub(YamlDocumentCollection::class);
        new \ReflectionProperty(YamlNode::class, 'yaml')->setValue($documents, $yaml);
        new \ReflectionProperty(YamlNode::class, 'wasChanged')->setValue($documents, true);
        $documents->method('getIterator')->willReturn(new \ArrayIterator([$document]));

        $documentDumper = $this->createMock(NodeDumperInterface::class);
        $documentDumper->expects($this->once())
            ->method('dump')
            ->with($document, false, LineBreak::LF)
            ->willReturn(["a: 1\n"])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($document::class)->willReturn($documentDumper);

        $this->assertSame(
            ["a: 1\n"],
            iterator_to_array(
                new YamlDocumentCollectionDumper()->setNodeDumpers($nodeDumpers)->dump($documents, false),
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
        new \ReflectionObject($document)->getProperty('documentHeader')->setRawValue($document, '');

        $documents = $this->createStub(YamlDocumentCollection::class);
        new \ReflectionProperty(YamlNode::class, 'yaml')->setValue($documents, $yaml);
        $documents->method('getIterator')->willReturn(new \ArrayIterator([$document]));

        $documentDumper = $this->createMock(NodeDumperInterface::class);
        $documentDumper->expects($this->once())
            ->method('dump')
            ->with($document, true, LineBreak::LF)
            ->willReturn(["a: 1\n"])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($document::class)->willReturn($documentDumper);

        $this->assertSame(
            ["a: 1\n"],
            iterator_to_array(
                new YamlDocumentCollectionDumper()->setNodeDumpers($nodeDumpers)->dump($documents, true),
                false,
            ),
            'A forced dump should regenerate the collection and pass the flag on to its documents.',
        );
    }

    public function testDumpThrowsWithoutNodeDumpers(): void
    {
        $documents = $this->createStub(YamlDocumentCollection::class);
        new \ReflectionProperty(YamlNode::class, 'yaml')->setValue($documents, null);

        $this->expectException(DumperException::class);
        $this->expectExceptionMessage('YamlDocumentCollectionDumper requires the node dumper collection to be set.');

        iterator_to_array(new YamlDocumentCollectionDumper()->dump($documents, false), false);
    }
}
