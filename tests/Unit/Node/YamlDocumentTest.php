<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\Node;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\Runtime\PropertyHook;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Node\YamlDocument;
use YamlSurgeon\Node\YamlDocumentCollection;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversClass(YamlDocument::class)]
final class YamlDocumentTest extends TestCase
{
    public function testInvalidDataThrowsError(): void
    {
        $document = new YamlDocument(
            '',
            '',
            $this->createStub(YamlNode::class),
            $this->createStub(YamlDocumentCollection::class),
        );

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('YamlDocument data must be an a YamlNode.');

        $document->data = '';
    }

    public function testChangingDocumentHeaderMarksDocumentAsChanged(): void
    {
        // The stub skips the constructor, so its own parent has to be initialized before markAsChanged() reads it
        $collection = $this->createStub(YamlDocumentCollection::class);
        new \ReflectionObject($collection)->getProperty('parent')->setRawValue($collection, null);

        $document = new YamlDocument(
            "---\n",
            '',
            $this->createStub(YamlNode::class),
            $collection,
        );

        $this->assertSame("---\n", $document->documentHeader);
        $this->assertFalse($document->wasChanged);

        $document->documentHeader = "%YAML 1.2\n---\n";
        $this->assertSame("%YAML 1.2\n---\n", $document->documentHeader);
        $this->assertTrue($document->wasChanged);
    }

    public function testChangingDocumentFooterMarksDocumentAsChanged(): void
    {
        // The stub skips the constructor, so its own parent has to be initialized before markAsChanged() reads it
        $collection = $this->createStub(YamlDocumentCollection::class);
        new \ReflectionObject($collection)->getProperty('parent')->setRawValue($collection, null);

        $document = new YamlDocument(
            '',
            '',
            $this->createStub(YamlNode::class),
            $collection,
        );

        $this->assertSame('', $document->documentFooter);
        $this->assertFalse($document->wasChanged);

        $document->documentFooter = "...\n";
        $this->assertSame("...\n", $document->documentFooter);
        $this->assertTrue($document->wasChanged);
    }

    public function testRawReturnsTheUnmodifiedSourceOfTheDocument(): void
    {
        $yaml = "---\ntitle: x\n";
        $reference = $this->createMock(YamlReference::class);
        $reference->expects($this->once())->method('__toString')->with()->willReturn($yaml);

        $document = new YamlDocument(
            "---\n",
            '',
            $this->createStub(YamlNode::class),
            $this->createStub(YamlDocumentCollection::class),
            $reference,
        );

        $this->assertSame($yaml, $document->raw);
    }

    public function testRawIsEmptyWithoutAYamlReference(): void
    {
        $document = new YamlDocument(
            '',
            '',
            $this->createStub(YamlNode::class),
            $this->createStub(YamlDocumentCollection::class),
        );

        $this->assertSame('', $document->raw);
    }

    public function testDataOnlyIsThePlainDataOfTheNodeItWraps(): void
    {
        $data = $this->createMock(YamlNode::class);
        $data->expects($this->once())->method(PropertyHook::get('dataOnly'))->willReturn(['title' => 'A title']);

        $document = new YamlDocument('', '', $data, $this->createStub(YamlDocumentCollection::class));

        $this->assertSame(
            ['title' => 'A title'],
            $document->dataOnly,
            'A document should hand out the plain data of the node it wraps.',
        );
    }
}
