<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\YamlDataHolder;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversClass(YamlReference::class)]
final class YamlReferenceTest extends TestCase
{
    public function testToStringUsesStartAndLengthParameters(): void
    {
        $yaml = $this->createMock(YamlDataHolder::class);
        $yaml->expects($this->once())->method('seekAndRead')->with(7, 9)->willReturn("foo: bar\n");

        $reference = new YamlReference($yaml, 7, 9);
        $this->assertSame("foo: bar\n", (string) $reference);
    }

    public function testToStringWithoutLengthParameter(): void
    {
        $yaml = $this->createMock(YamlDataHolder::class);
        $yaml->expects($this->once())->method('seek')->with(9);
        $yaml->expects($this->exactly(3))->method('readLine')->willReturnOnConsecutiveCalls(
            "foo: bar\n",
            "fuz: baz\n",
            false,
        );

        $reference = new YamlReference($yaml, 9);
        $this->assertSame("foo: bar\nfuz: baz\n", (string) $reference);
    }

    public function testConstructorDefaultValues(): void
    {
        $reference = new YamlReference($this->createMock(YamlDataHolder::class));
        $reflection = new \ReflectionClass($reference);

        $this->assertSame(0, $reflection->getProperty('start')->getValue($reference));
        $this->assertNull($reflection->getProperty('length')->getValue($reference));
    }
}
