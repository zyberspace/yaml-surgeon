<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\NodeDumper;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\Runtime\PropertyHook;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\DumpOptions;
use YamlSurgeon\Exception\DumperException;
use YamlSurgeon\Format\MappingKeyValuePairFormat;
use YamlSurgeon\Node\YamlAlias;
use YamlSurgeon\Node\YamlMappingMergeKey;
use YamlSurgeon\NodeDumper\AbstractMappingKeyValuePairDumper;
use YamlSurgeon\NodeDumper\NodeDumperCollection;
use YamlSurgeon\NodeDumper\NodeDumperInterface;
use YamlSurgeon\NodeDumper\YamlMappingMergeKeyDumper;

/**
 * @internal
 */
#[CoversClass(YamlMappingMergeKeyDumper::class)]
#[UsesClass(AbstractMappingKeyValuePairDumper::class)]
#[UsesClass(DumpOptions::class)]
#[UsesClass(MappingKeyValuePairFormat::class)]
final class YamlMappingMergeKeyDumperTest extends TestCase
{
    public function testWillDump(): void
    {
        $this->assertSame(YamlMappingMergeKey::class, new YamlMappingMergeKeyDumper()->willDump());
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

        $mergeKey = $this->createStub(YamlMappingMergeKey::class);
        $reflection = new \ReflectionObject($mergeKey);
        $reflection->getProperty('format')->setRawValue(
            $mergeKey,
            new MappingKeyValuePairFormat(),
        );
        $reflection->getProperty('yaml')->setValue($mergeKey, null);
        $reflection->getProperty('lineComment')->setRawValue($mergeKey, null);
        $reflection->getProperty('trailingComment')->setRawValue($mergeKey, null);
        $mergeKey->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, new DumpOptions(), 2, 6)
            ->willReturn(['*base'])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($value::class)->willReturn($valueDumper);

        $this->assertSame(
            ['  <<:', ' *base'],
            iterator_to_array(
                new YamlMappingMergeKeyDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($mergeKey, new DumpOptions(), 2),
                false,
            ),
            'A merge key should be written as a plain "<<", because a quoted "<<" is an ordinary key.',
        );
    }

    public function testDumpThrowsWithoutNodeDumpers(): void
    {
        $mergeKey = $this->createStub(YamlMappingMergeKey::class);
        new \ReflectionObject($mergeKey)->getProperty('yaml')->setValue($mergeKey, null);

        $this->expectException(DumperException::class);
        $this->expectExceptionMessage('YamlMappingMergeKeyDumper requires the node dumper collection to be set.');

        iterator_to_array(new YamlMappingMergeKeyDumper()->dump($mergeKey, new DumpOptions()), false);
    }
}
