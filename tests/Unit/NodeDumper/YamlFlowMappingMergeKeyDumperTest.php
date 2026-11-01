<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\NodeDumper;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\Runtime\PropertyHook;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\DumpOptions;
use YamlSurgeon\Exception\DumperException;
use YamlSurgeon\Format\FlowMappingKeyValuePairFormat;
use YamlSurgeon\Node\YamlAlias;
use YamlSurgeon\Node\YamlFlowMappingMergeKey;
use YamlSurgeon\NodeDumper\AbstractFlowMappingKeyValuePairDumper;
use YamlSurgeon\NodeDumper\NodeDumperCollection;
use YamlSurgeon\NodeDumper\NodeDumperInterface;
use YamlSurgeon\NodeDumper\YamlFlowMappingMergeKeyDumper;

/**
 * @internal
 */
#[CoversClass(YamlFlowMappingMergeKeyDumper::class)]
#[UsesClass(AbstractFlowMappingKeyValuePairDumper::class)]
#[UsesClass(DumpOptions::class)]
#[UsesClass(FlowMappingKeyValuePairFormat::class)]
final class YamlFlowMappingMergeKeyDumperTest extends TestCase
{
    public function testWillDump(): void
    {
        $this->assertSame(YamlFlowMappingMergeKey::class, new YamlFlowMappingMergeKeyDumper()->willDump());
    }

    public function testDumpWritesAPlainMergeKey(): void
    {
        $value = $this->createStub(YamlAlias::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('yaml')->setValue($value, null);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);

        $mergeKey = $this->createStub(YamlFlowMappingMergeKey::class);
        $reflection = new \ReflectionObject($mergeKey);
        $reflection->getProperty('parent')->setValue($mergeKey, null);
        $reflection->getProperty('yaml')->setValue($mergeKey, null);
        $reflection->getProperty('lineComment')->setRawValue($mergeKey, null);
        $reflection->getProperty('trailingComment')->setRawValue($mergeKey, null);
        $reflection->getProperty('format')->setRawValue(
            $mergeKey,
            new FlowMappingKeyValuePairFormat()->withSpacesBefore(1)->withSpacesBeforeValue(0),
        );
        $mergeKey->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, new DumpOptions(), 0, 5)
            ->willReturn(['*base'])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($value::class)->willReturn($valueDumper);

        $this->assertSame(
            [' <<:', ' *base', ''],
            iterator_to_array(
                new YamlFlowMappingMergeKeyDumper()->setNodeDumpers($nodeDumpers)->dump($mergeKey, new DumpOptions()),
                false,
            ),
            'A merge key should be written as a plain "<<", with a space between its colon and its value.',
        );
    }

    public function testDumpThrowsWithoutNodeDumpers(): void
    {
        $mergeKey = $this->createStub(YamlFlowMappingMergeKey::class);
        new \ReflectionObject($mergeKey)->getProperty('yaml')->setValue($mergeKey, null);

        $this->expectException(DumperException::class);
        $this->expectExceptionMessage('YamlFlowMappingMergeKeyDumper requires the node dumper collection to be set.');

        iterator_to_array(new YamlFlowMappingMergeKeyDumper()->dump($mergeKey, new DumpOptions()), false);
    }
}
