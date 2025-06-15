<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\Node;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Node\YamlDocument;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversClass(YamlDocument::class)]
final class YamlDocumentTest extends TestCase
{
    public function testMustExtendYamlNode(): void
    {
        // Ensure that we cover the basic data functionality via the extension of the base YamlNode
        $this->assertTrue(
            // @phpstan-ignore-next-line
            is_a(YamlDocument::class, YamlNode::class, true),
            'YamlDocument must extend YamlNode',
        );
    }

    public function testChangingDocumentHeaderMarksDocumentAsChanged(): void
    {
        $yaml = $this->createMock(YamlReference::class);
        $innerNode = $this->createMock(YamlNode::class);

        $document = new YamlDocument($yaml, "Initial Header\n---\n", $innerNode);

        $this->assertSame("Initial Header\n---\n", $document->documentHeader);
        $this->assertFalse($document->wasChanged);

        $document->documentHeader = "Updated Header\n---\n";
        $this->assertSame("Updated Header\n---\n", $document->documentHeader);
        $this->assertTrue($document->wasChanged);
    }
}
