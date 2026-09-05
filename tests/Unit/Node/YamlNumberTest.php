<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\Node;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Enum\NumberType;
use YamlSurgeon\Format\NumberFormat;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlNumber;

/**
 * @internal
 */
#[CoversClass(YamlNumber::class)]
final class YamlNumberTest extends TestCase
{
    public function testDataCanBeAnInteger(): void
    {
        $yamlNumber = new YamlNumber($this->createStub(NumberFormat::class), 23, null);

        $this->assertSame(23, $yamlNumber->data);
    }

    public function testDataCanBeAFloat(): void
    {
        $yamlNumber = new YamlNumber($this->createStub(NumberFormat::class), 24.0, null);

        $this->assertSame(24.0, $yamlNumber->data);
    }

    #[DataProvider('provideNonNumberDataThrowsErrorCases')]
    public function testNonNumberDataThrowsError(mixed $nonNumberValue): void
    {
        $yamlNumber = new YamlNumber($this->createStub(NumberFormat::class), 23, null);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('YamlNumber data must be an integer or a float');

        $yamlNumber->data = $nonNumberValue;
    }

    /**
     * @return iterable<array{0: mixed}>
     */
    public static function provideNonNumberDataThrowsErrorCases(): iterable
    {
        yield ['This is a string'];

        yield [new \stdClass()];
    }

    public function testChangingTheFormatMarksTheNumberAsChanged(): void
    {
        $format = $this->createStub(NumberFormat::class);
        $newFormat = $this->createStub(NumberFormat::class);
        $parent = $this->createStub(YamlNode::class);
        // The stub skips the constructor, so its own parent has to be initialized before markAsChanged() reads it
        new \ReflectionObject($parent)->getProperty('parent')->setRawValue($parent, null);

        $yamlNumber = new YamlNumber($format, 23, $parent);

        $this->assertSame($format, $yamlNumber->format, 'The number should keep the format it was parsed with.');
        $this->assertFalse($yamlNumber->wasChanged, 'A freshly parsed number is not changed.');

        $yamlNumber->format = $newFormat;

        $this->assertSame($newFormat, $yamlNumber->format, 'Writing the format should store the new format.');
        $this->assertTrue($yamlNumber->wasChanged, 'Writing the format should mark the number as changed.');
        $this->assertTrue($parent->wasChanged, 'Writing the format should mark the parent as changed.');
    }

    public function testAFormatChangeThatThrowsLeavesTheNumberUnchanged(): void
    {
        $format = $this->createStub(NumberFormat::class);
        $format->method('withType')->willThrowException(new \InvalidArgumentException());

        $yamlNumber = new YamlNumber($format, 23, null);

        try {
            $yamlNumber->format = $yamlNumber->format->withType(NumberType::HEXADECIMAL);
        } catch (\InvalidArgumentException) {
            // The format throws before the assignment, which is the point of the test
        }

        $this->assertSame($format, $yamlNumber->format, 'A failed format change should keep the old format.');
        $this->assertFalse($yamlNumber->wasChanged, 'A failed format change should not mark the number as changed.');
    }

    public function testDataOnlyIsTheNumber(): void
    {
        $yamlInteger = new YamlNumber($this->createStub(NumberFormat::class), 23, null);
        $yamlFloat = new YamlNumber($this->createStub(NumberFormat::class), 24.0, null);

        $this->assertSame(23, $yamlInteger->dataOnly, 'An integer YamlNumber is its integer as plain PHP data.');
        $this->assertSame(24.0, $yamlFloat->dataOnly, 'A float YamlNumber is its float as plain PHP data.');
    }
}
