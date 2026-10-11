<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\NodeDumper;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\NodeDumper\AbstractNodeDumper;
use YamlSurgeon\NodeDumper\NodeDumperCollection;

/**
 * @internal
 */
#[CoversClass(AbstractNodeDumper::class)]
final class AbstractNodeDumperTest extends TestCase
{
    public function testSetNodeDumpers(): void
    {
        $nodeDumpers = $this->createStub(NodeDumperCollection::class);

        $dumper = new class extends AbstractNodeDumper {
            public function readNodeDumpers(): ?NodeDumperCollection
            {
                return $this->nodeDumpers;
            }
        };

        $this->assertSame(
            $dumper,
            $dumper->setNodeDumpers($nodeDumpers),
            'setNodeDumpers() should return the same instance.',
        );
        $this->assertSame(
            $nodeDumpers,
            $dumper->readNodeDumpers(),
            'The dumper should keep the node dumper collection.',
        );
    }
}
