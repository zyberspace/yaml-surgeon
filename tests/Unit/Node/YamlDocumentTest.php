<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\Node;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Node\YamlDocument;
use YamlSurgeon\Node\YamlStructure;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversClass(YamlDocument::class)]
final class YamlDocumentTest extends TestCase
{
    public function testMustExtendYamlStructure(): void
    {
        // Ensure that we cover the basic data functionality via the extension of the base YamlStructure
        $this->assertTrue(
            is_a(YamlDocument::class, YamlStructure::class, true),
            'YamlDocument must extend YamlStructure',
        );
    }

    public function testChangingDocumentHeaderMarksDocumentAsChanged(): void
    {
        $yaml = $this->createMock(YamlReference::class);
        $innerStructure = $this->createMock(YamlStructure::class);
        $document = new YamlDocument($yaml, $innerStructure);

        $reflection = new \ReflectionClass($document);
        $reflection->getProperty('documentHeader')->setRawValue($document, "Initial Header\n---\n");

        $this->assertSame("Initial Header\n---\n", $document->documentHeader);
        $this->assertFalse($document->wasChanged);

        $document->documentHeader = "Updated Header\n---\n";
        $this->assertSame("Updated Header\n---\n", $document->documentHeader);
        $this->assertTrue($document->wasChanged);
    }
}
