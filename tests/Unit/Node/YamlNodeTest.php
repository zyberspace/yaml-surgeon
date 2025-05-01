<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\Node;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversClass(YamlNode::class)]
final class YamlNodeTest extends TestCase
{
    public function testChangingDataMarksNodeAsChanged(): void
    {
        $yaml = $this->createMock(YamlReference::class);

        $node = new class($yaml, 'initial data', null) extends YamlNode {
        };

        $this->assertSame($node->data, 'initial data');
        $this->assertFalse($node->wasChanged);

        $node->data = 'new data';
        $this->assertSame($node->data, 'new data');
        $this->assertTrue($node->wasChanged);
    }

    public function testChangingChildDataMarksParentAsChanged(): void
    {
        $yaml = $this->createMock(YamlReference::class);
        $parent = new class($yaml, null, null) extends YamlNode {
        };
        $child = new class($yaml, 'initial data', $parent) extends YamlNode {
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
