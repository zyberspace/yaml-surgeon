<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\NodeDumper;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Enum\LineBreak;
use YamlSurgeon\Exception\DumperException;
use YamlSurgeon\Format\DocumentCollectionFormat;
use YamlSurgeon\Node\Anchor;
use YamlSurgeon\Node\Tag;
use YamlSurgeon\Node\YamlDocument;
use YamlSurgeon\Node\YamlDocumentCollection;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlNull;
use YamlSurgeon\NodeDumper\NodeDumperCollection;
use YamlSurgeon\NodeDumper\NodeDumperInterface;
use YamlSurgeon\NodeDumper\YamlDocumentDumper;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversClass(YamlDocumentDumper::class)]
#[UsesClass(Anchor::class)]
#[UsesClass(DocumentCollectionFormat::class)]
#[UsesClass(Tag::class)]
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
        array $expectedChunks,
    ): void {
        $child = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($child);
        $reflection->getProperty('anchor')->setRawValue($child, null);
        $reflection->getProperty('tag')->setRawValue($child, null);

        $collection = $this->createStub(YamlDocumentCollection::class);
        new \ReflectionObject($collection)->getProperty('format')->setRawValue(
            $collection,
            new DocumentCollectionFormat(LineBreak::CRLF),
        );

        $document = $this->createStub(YamlDocument::class);
        $reflection = new \ReflectionObject($document);
        $reflection->getProperty('yaml')->setValue($document, null);
        $reflection->getProperty('parent')->setValue($document, $collection);
        $reflection->getProperty('data')->setRawValue($document, $child);
        $reflection->getProperty('documentHeader')->setRawValue($document, $header);
        $reflection->getProperty('documentFooter')->setRawValue($document, $footer);

        $childDumper = $this->createMock(NodeDumperInterface::class);
        $childDumper->expects($this->once())->method('dump')->with($child, false)->willReturn($childChunks);

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($child::class)->willReturn($childDumper);

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(
                new YamlDocumentDumper()->setNodeDumpers($nodeDumpers)->dump($document, false),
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
     *     expectedChunks: list<string>,
     * }>
     */
    public static function provideDumpRegeneratesTheDocumentCases(): iterable
    {
        yield 'child without a line break' => [
            'header' => "---\n",
            'childChunks' => ['a'],
            'footer' => "...\n",
            'expectedChunks' => ["---\n", 'a', "\r\n", "...\n"],
        ];

        yield 'child ending in a line break' => [
            'header' => "---\n",
            'childChunks' => ["a # c\n"],
            'footer' => '',
            'expectedChunks' => ["---\n", "a # c\n", ''],
        ];

        yield 'child behind the marker' => [
            'header' => '--- ',
            'childChunks' => ['a'],
            'footer' => '',
            'expectedChunks' => ['--- ', 'a', "\r\n", ''],
        ];

        yield 'empty child below the marker' => [
            'header' => "---\n",
            'childChunks' => [''],
            'footer' => '',
            'expectedChunks' => ["---\n", '', ''],
        ];

        yield 'empty child behind the marker' => [
            'header' => '--- ',
            'childChunks' => [''],
            'footer' => '',
            'expectedChunks' => ['--- ', '', "\r\n", ''],
        ];

        yield 'empty child without a header' => [
            'header' => '',
            'childChunks' => [''],
            'footer' => '',
            'expectedChunks' => ['', '', ''],
        ];
    }

    public function testDumpRegeneratesAChangedDocument(): void
    {
        $yaml = $this->createMock(YamlReference::class);
        $yaml->expects($this->never())->method('lines');

        $child = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($child);
        $reflection->getProperty('anchor')->setRawValue($child, null);
        $reflection->getProperty('tag')->setRawValue($child, null);

        $document = $this->createStub(YamlDocument::class);
        $reflection = new \ReflectionObject($document);
        $reflection->getProperty('yaml')->setValue($document, $yaml);
        $reflection->getProperty('wasChanged')->setValue($document, true);
        $reflection->getProperty('data')->setRawValue($document, $child);
        $reflection->getProperty('documentHeader')->setRawValue($document, "---\n");
        $reflection->getProperty('documentFooter')->setRawValue($document, '');

        $childDumper = $this->createMock(NodeDumperInterface::class);
        $childDumper->expects($this->once())->method('dump')->with($child, false)->willReturn(["a\n"]);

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
        $reflection->getProperty('anchor')->setRawValue($child, null);
        $reflection->getProperty('tag')->setRawValue($child, null);

        $document = $this->createStub(YamlDocument::class);
        $reflection = new \ReflectionObject($document);
        $reflection->getProperty('yaml')->setValue($document, $yaml);
        $reflection->getProperty('data')->setRawValue($document, $child);
        $reflection->getProperty('documentHeader')->setRawValue($document, "---\n");
        $reflection->getProperty('documentFooter')->setRawValue($document, '');

        $childDumper = $this->createMock(NodeDumperInterface::class);
        $childDumper->expects($this->once())->method('dump')->with($child, true)->willReturn(["a\n"]);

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

    public function testDumpThrowsForAChildWithAnAnchor(): void
    {
        $child = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($child);
        $reflection->getProperty('anchor')->setRawValue($child, new Anchor('a', ' '));
        $reflection->getProperty('tag')->setRawValue($child, null);

        $document = $this->createStub(YamlDocument::class);
        $reflection = new \ReflectionObject($document);
        $reflection->getProperty('yaml')->setValue($document, null);
        $reflection->getProperty('data')->setRawValue($document, $child);

        $this->expectException(DumperException::class);
        $this->expectExceptionMessage('Not implemented.');

        iterator_to_array(
            new YamlDocumentDumper()
                ->setNodeDumpers($this->createStub(NodeDumperCollection::class))
                ->dump($document, false),
            false,
        );
    }

    public function testDumpThrowsForAChildWithATag(): void
    {
        $child = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($child);
        $reflection->getProperty('anchor')->setRawValue($child, null);
        $reflection->getProperty('tag')->setRawValue($child, new Tag('!!null', ' '));

        $document = $this->createStub(YamlDocument::class);
        $reflection = new \ReflectionObject($document);
        $reflection->getProperty('yaml')->setValue($document, null);
        $reflection->getProperty('data')->setRawValue($document, $child);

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
