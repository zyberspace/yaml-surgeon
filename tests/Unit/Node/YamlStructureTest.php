<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\Node;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Node\YamlStructure;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversClass(YamlStructure::class)]
final class YamlStructureTest extends TestCase
{
    public function testChangingDataMarksStructureAsChanged(): void
    {
        $yaml = $this->createMock(YamlReference::class);

        $structure = new class($yaml, 'initial data', null) extends YamlStructure {
        };

        $this->assertSame($structure->data, 'initial data');
        $this->assertFalse($structure->wasChanged);

        $structure->data = 'new data';
        $this->assertSame($structure->data, 'new data');
        $this->assertTrue($structure->wasChanged);
    }

    public function testChangingChildDataMarksParentAsChanged(): void
    {
        $yaml = $this->createMock(YamlReference::class);
        $parent = new class($yaml, null, null) extends YamlStructure {
        };
        $child = new class($yaml, 'initial data', $parent) extends YamlStructure {
        };

        $this->assertSame('initial data', $child->data);
        $this->assertFalse($child->wasChanged);
        $this->assertFalse($parent->wasChanged);

        $child->data = 'new data';
        $this->assertSame('new data', $child->data);
        $this->assertTrue($child->wasChanged);
        $this->assertTrue($parent->wasChanged);
    }
}
