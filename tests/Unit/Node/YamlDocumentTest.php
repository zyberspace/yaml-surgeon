<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\Node;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Node\YamlDocument;
use YamlSurgeon\Node\YamlNode;

/**
 * @internal
 */
#[CoversClass(YamlDocument::class)]
final class YamlDocumentTest extends TestCase
{
    public function testInvalidDataThrowsError(): void
    {
        $document = new YamlDocument('', $this->createStub(YamlNode::class));

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('YamlDocument data must be an a YamlNode.');

        $document->data = '';
    }

    public function testChangingDocumentHeaderMarksDocumentAsChanged(): void
    {
        $innerNode = $this->createStub(YamlNode::class);

        $document = new YamlDocument("Initial Header\n---\n", $innerNode);

        $this->assertSame("Initial Header\n---\n", $document->documentHeader);
        $this->assertFalse($document->wasChanged);

        $document->documentHeader = "Updated Header\n---\n";
        $this->assertSame("Updated Header\n---\n", $document->documentHeader);
        $this->assertTrue($document->wasChanged);
    }
}
