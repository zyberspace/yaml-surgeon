<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\Node;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Node\YamlNode;

/**
 * @internal
 */
#[CoversClass(YamlNode::class)]
final class YamlNodeTest extends TestCase
{
    public function testConstructorGuardsDataType(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid data on construct');

        new class('initial data', null) extends YamlNode {
            protected function guardData(mixed $data): void
            {
                throw new \InvalidArgumentException('Invalid data on construct');
            }
        };
    }

    public function testDataPropertyGuardsDataType(): void
    {
        $node = new class('initial data', null) extends YamlNode {
            protected function guardData(mixed $data): void
            {
                if ($data === 'invalid data') {
                    throw new \InvalidArgumentException('Invalid data on change');
                }
            }
        };

        $this->assertSame('initial data', $node->data);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid data on change');

        $node->data = 'invalid data';
    }

    public function testChangingDataMarksNodeAsChanged(): void
    {
        $node = new class('initial data', null) extends YamlNode {
            protected function guardData(mixed $data): void
            {
                // Guard check is done in a separate test
            }
        };

        $this->assertSame($node->data, 'initial data');
        $this->assertFalse($node->wasChanged);

        $node->data = 'new data';
        $this->assertSame($node->data, 'new data');
        $this->assertTrue($node->wasChanged);
    }

    public function testChangingChildDataMarksParentAsChanged(): void
    {
        $parent = new class(null, null) extends YamlNode {
            protected function guardData(mixed $data): void
            {
                // Guard check is done in a separate test
            }
        };
        $child = new class('initial data', $parent) extends YamlNode {
            protected function guardData(mixed $data): void
            {
                // Guard check is done in a separate test
            }
        };

        $this->assertSame('initial data', $child->data);
        $this->assertFalse($child->wasChanged);
        $this->assertFalse($parent->wasChanged);

        $child->data = 'new data';
        $this->assertSame('new data', $child->data);
        $this->assertTrue($child->wasChanged);
        $this->assertTrue($parent->wasChanged);
    }

    public function testChangingDataCallsOnDataChangedHook(): void
    {
        $node = new class('initial data', null) extends YamlNode {
            public int $onDataChangedHookCalls = 0;

            protected function guardData(mixed $data): void
            {
                // Guard check is done in a separate test
            }

            protected function onDataChanged(mixed $oldData, mixed $newData): void
            {
                $this->onDataChangedHookCalls++;
            }
        };

        $this->assertSame('initial data', $node->data);
        $this->assertSame(0, $node->onDataChangedHookCalls);

        $node->data = 'new data';
        $this->assertSame('new data', $node->data);
        $this->assertSame(1, $node->onDataChangedHookCalls);
    }

    public function testOnDataChangedHookReceivesOldAndNewData(): void
    {
        $node = new class('initial data', null) extends YamlNode {
            public int $_hookCalls = 0;

            /**
             * @var mixed[]
             */
            public array $_oldData = [];

            /**
             * @var mixed[]
             */
            public array $_newData = [];

            protected function guardData(mixed $data): void
            {
                // Guard check is done in a separate test
            }

            protected function onDataChanged(mixed $oldData, mixed $newData): void
            {
                $this->_hookCalls++;
                $this->_oldData[] = $oldData;
                $this->_newData[] = $newData;
            }
        };

        $this->assertSame('initial data', $node->data);
        $this->assertSame(0, $node->_hookCalls);
        $this->assertCount(0, $node->_oldData);
        $this->assertCount(0, $node->_newData);

        $node->data = 'new data';
        $this->assertSame('new data', $node->data);
        $this->assertSame(1, $node->_hookCalls);
        $this->assertCount(1, $node->_oldData);
        $this->assertCount(1, $node->_newData);
        $this->assertSame('initial data', $node->_oldData[0]);
        $this->assertSame('new data', $node->_newData[0]);
    }
}
