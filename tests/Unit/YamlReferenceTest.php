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
    public function testConstructorDefaultValues(): void
    {
        $reference = new YamlReference($this->createStub(YamlDataHolder::class));

        $this->assertSame(0, $reference->start);
        $this->assertNull($reference->length);
    }

    public function testConstructorArgumentsAreApplied(): void
    {
        $reference = new YamlReference($this->createStub(YamlDataHolder::class), 5, 10);

        $this->assertSame(5, $reference->start);
        $this->assertSame(10, $reference->length);
    }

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

    public function testNewFromSelfReturnsNewInstance(): void
    {
        $yaml = $this->createStub(YamlDataHolder::class);

        $reflection = new \ReflectionClass(YamlReference::class);

        $original = new YamlReference($yaml, 5, 100);
        $this->assertSame($yaml, $reflection->getProperty('yaml')->getValue($original));
        $this->assertSame(5, $original->start);
        $this->assertSame(100, $original->length);

        $new = $original->newFromSelf(10, 200);
        $this->assertNotSame($original, $new);
        $this->assertSame($yaml, $reflection->getProperty('yaml')->getValue($new));
        $this->assertSame(10, $new->start);
        $this->assertSame(200, $new->length);
    }

    public function testNewFromSelfWithDefaultValues(): void
    {
        $yaml = $this->createStub(YamlDataHolder::class);

        $reflection = new \ReflectionClass(YamlReference::class);

        $original = new YamlReference($yaml, 5, 100);
        $this->assertSame($yaml, $reflection->getProperty('yaml')->getValue($original));
        $this->assertSame(5, $original->start);
        $this->assertSame(100, $original->length);

        $new = $original->newFromSelf();
        $this->assertNotSame($original, $new);
        $this->assertSame($yaml, $reflection->getProperty('yaml')->getValue($new));
        $this->assertSame(0, $new->start);
        $this->assertNull($new->length);
    }

    public function testReadUsesCorrectStartAndLength(): void
    {
        $yaml = $this->createMock(YamlDataHolder::class);
        $yaml->expects($this->once())->method('seekAndRead')->with(5, 18)->willReturn("foo: bar\nfuz: baz\n");

        $reference = new YamlReference($yaml, 5, 18);
        $this->assertSame("foo: bar\nfuz: baz\n", $reference->read());
    }

    public function testReadUsesPassedLimit(): void
    {
        $yaml = $this->createMock(YamlDataHolder::class);
        $yaml->expects($this->once())->method('seekAndRead')->with(5, 11)->willReturn("foo: bar\nfu");

        $reference = new YamlReference($yaml, 5, 18);
        $this->assertSame("foo: bar\nfu", $reference->read(11));
    }

    public function testReadDoesntReadMoreThanLength(): void
    {
        $yaml = $this->createMock(YamlDataHolder::class);
        $yaml->expects($this->once())->method('seekAndRead')->with(5, 18)->willReturn("foo: bar\nfuz: baz\n");

        $reference = new YamlReference($yaml, 5, 18);
        $this->assertSame("foo: bar\nfuz: baz\n", $reference->read(100));
    }

    public function testReadReturnsUntilYamlEnd(): void
    {
        $yaml = $this->createMock(YamlDataHolder::class);
        $yaml->expects($this->once())->method('seek')->with(5);
        $yaml->expects($this->exactly(3))->method('readLine')->willReturnOnConsecutiveCalls(
            "foo: bar\n",
            "fuz: baz\n",
            false,
        );

        $reference = new YamlReference($yaml, 5);
        $this->assertSame("foo: bar\nfuz: baz\n", $reference->read());
    }

    public function testLinesReturnsAllAvailableLines(): void
    {
        $yaml = $this->createMock(YamlDataHolder::class);
        $yaml->expects($this->once())->method('seek')->with(0);
        $yaml->expects($this->exactly(3))->method('readLine')->with(null)->willReturnOnConsecutiveCalls(
            "foo: bar\n",
            "fuz: baz\n",
            false,
        );

        $reference = new YamlReference($yaml);
        $this->assertSame(
            [
                "foo: bar\n",
                "fuz: baz\n",
            ],
            iterator_to_array($reference->lines()),
        );
    }

    public function testLinesReturnsNotMoreThanTheMaxLinesValue(): void
    {
        $yaml = $this->createMock(YamlDataHolder::class);
        $yaml->expects($this->once())->method('seek')->with(0);
        $yaml->expects($this->exactly(2))->method('readLine')->willReturnOnConsecutiveCalls(
            "foo: bar\n",
            "fuz: baz\n",
        );

        $reference = new YamlReference($yaml);
        $this->assertSame(
            [
                "foo: bar\n",
                "fuz: baz\n",
            ],
            iterator_to_array($reference->lines(2)),
        );
    }

    public function testLinesReadsNoMoreThanTheBytesLeftInTheLength(): void
    {
        $yaml = $this->createMock(YamlDataHolder::class);
        $yaml->expects($this->once())->method('seek')->with(0);
        $yaml->expects($this->exactly(3))->method('readLine')->willReturnMap([
            [11, "foo: bar\n"],
            [2, 'fu'],
            [0, false],
        ]);

        $reference = new YamlReference($yaml, 0, 11);
        $this->assertSame(
            ["foo: bar\n", 'fu'],
            iterator_to_array($reference->lines()),
            'Each line should be read with the bytes the reference has left.',
        );
    }

    public function testLinesStopsAtLengthWhenLengthIsLineLimit(): void
    {
        $yaml = $this->createMock(YamlDataHolder::class);
        $yaml->expects($this->once())->method('seek')->with(0);
        $yaml->expects($this->exactly(3))->method('readLine')->willReturnMap([
            [18, "foo: bar\n"],
            [9, "fuz: baz\n"],
            [0, false],
        ]);

        $reference = new YamlReference($yaml, 0, 18);
        $this->assertSame(
            ["foo: bar\n", "fuz: baz\n"],
            iterator_to_array($reference->lines()),
            'A length that ends at a line break should yield no empty line behind it.',
        );
    }

    public function testFirstLinePropertyShouldReturnFirstLine(): void
    {
        $yaml = $this->createMock(YamlDataHolder::class);
        $yaml->expects($this->once())->method('seek')->with(0);
        $yaml->expects($this->exactly(1))->method('readLine')->with(null)->willReturn("foo: bar\n");

        $reference = new YamlReference($yaml);
        $this->assertSame("foo: bar\n", $reference->firstLine);
    }

    public function testFirstLineReturnsNullIfThereAreNoLines(): void
    {
        $yaml = $this->createMock(YamlDataHolder::class);
        $yaml->expects($this->once())->method('seek')->with(0);
        $yaml->expects($this->exactly(1))->method('readLine')->with(null)->willReturn(false);

        $reference = new YamlReference($yaml);
        $this->assertNull($reference->firstLine);
    }
}
