<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\NodeDumper;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Exception\DumperException;
use YamlSurgeon\Node\YamlDocumentCollection;
use YamlSurgeon\Node\YamlNode;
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

        $documents = $this->createStub(YamlDocumentCollection::class);
        new \ReflectionProperty(YamlNode::class, 'yaml')->setValue($documents, $yaml);

        $this->assertSame(
            ["a: 1\n", "---\n", "b: 2\n"],
            iterator_to_array(new YamlDocumentCollectionDumper()->dump($documents, false), false),
            'An unchanged collection should be copied from its source line by line.',
        );
    }

    public function testDumpThrowsForAChangedCollection(): void
    {
        $yaml = $this->createMock(YamlReference::class);
        $yaml->expects($this->never())->method('lines');

        $documents = $this->createStub(YamlDocumentCollection::class);
        new \ReflectionProperty(YamlNode::class, 'yaml')->setValue($documents, $yaml);
        new \ReflectionProperty(YamlNode::class, 'wasChanged')->setValue($documents, true);

        $this->expectException(DumperException::class);
        $this->expectExceptionMessage('Not implemented.');

        iterator_to_array(new YamlDocumentCollectionDumper()->dump($documents, false), false);
    }

    public function testDumpThrowsForACollectionWithoutSource(): void
    {
        $documents = $this->createStub(YamlDocumentCollection::class);
        new \ReflectionProperty(YamlNode::class, 'yaml')->setValue($documents, null);

        $this->expectException(DumperException::class);
        $this->expectExceptionMessage('Not implemented.');

        iterator_to_array(new YamlDocumentCollectionDumper()->dump($documents, false), false);
    }

    public function testDumpThrowsForAnUnchangedCollectionWhenForced(): void
    {
        $yaml = $this->createMock(YamlReference::class);
        $yaml->expects($this->never())->method('lines');

        $documents = $this->createStub(YamlDocumentCollection::class);
        new \ReflectionProperty(YamlNode::class, 'yaml')->setValue($documents, $yaml);

        $this->expectException(DumperException::class);
        $this->expectExceptionMessage('Not implemented.');

        iterator_to_array(new YamlDocumentCollectionDumper()->dump($documents, true), false);
    }
}
