<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\Node;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Format\StringFormat;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlString;

/**
 * @internal
 */
#[CoversClass(YamlString::class)]
final class YamlStringTest extends TestCase
{
    public function testDataCanBeAString(): void
    {
        $yamlString = new YamlString($this->createStub(StringFormat::class), 'This is a string', null);

        $this->assertSame('This is a string', $yamlString->data);
    }

    #[DataProvider('provideNonStringDataThrowsErrorCases')]
    public function testNonStringDataThrowsError(mixed $nonStringValue): void
    {
        $yamlString = new YamlString($this->createStub(StringFormat::class), 'This is a string', null);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('YamlString data must be a string');

        $yamlString->data = $nonStringValue;
    }

    /**
     * @return iterable<array{0: mixed}>
     */
    public static function provideNonStringDataThrowsErrorCases(): iterable
    {
        yield [23];

        yield [24.0];

        yield [new \stdClass()];
    }

    public function testChangingTheFormatMarksTheStringAsChanged(): void
    {
        $format = $this->createStub(StringFormat::class);
        $newFormat = $this->createStub(StringFormat::class);
        $parent = $this->createStub(YamlNode::class);
        // The stub skips the constructor, so its own parent has to be initialized before markAsChanged() reads it
        new \ReflectionObject($parent)->getProperty('parent')->setRawValue($parent, null);

        $yamlString = new YamlString($format, 'foo', $parent);

        $this->assertSame($format, $yamlString->format, 'The string should keep the format it was parsed with.');
        $this->assertFalse($yamlString->wasChanged, 'A freshly parsed string is not changed.');

        $yamlString->format = $newFormat;

        $this->assertSame($newFormat, $yamlString->format, 'The string should carry the format it was given.');
        $this->assertTrue($yamlString->wasChanged, 'Changing the format marks the string as changed.');
        $this->assertTrue($parent->wasChanged, 'Changing the format marks the parent as changed too.');
    }

    public function testDataOnlyIsTheString(): void
    {
        $yamlString = new YamlString($this->createStub(StringFormat::class), 'This is a string', null);

        $this->assertSame('This is a string', $yamlString->dataOnly, 'A YamlString is its string as plain data.');
    }
}
