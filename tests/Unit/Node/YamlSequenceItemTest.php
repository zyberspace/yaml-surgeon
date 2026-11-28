<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\Node;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\Runtime\PropertyHook;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Format\SequenceItemFormat;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlSequenceItem;

/**
 * @internal
 */
#[CoversClass(YamlSequenceItem::class)]
final class YamlSequenceItemTest extends TestCase
{
    public function testValidDataGetsAccepted(): void
    {
        $value = $this->createStub(YamlNode::class);

        $yamlSequenceItem = new YamlSequenceItem($value, format: $this->createStub(SequenceItemFormat::class));

        $this->assertSame($value, $yamlSequenceItem->data, 'The value should be kept as the data of the item.');
    }

    public function testSettingDataWithValidData(): void
    {
        $value1 = $this->createStub(YamlNode::class);
        $value2 = $this->createStub(YamlNode::class);

        $yamlSequenceItem = new YamlSequenceItem($value1, format: $this->createStub(SequenceItemFormat::class));
        $yamlSequenceItem->data = $value2;

        $this->assertSame($value2, $yamlSequenceItem->data, 'The data should be replaced by the new value.');
    }

    #[DataProvider('provideSettingDataWithInvalidDataThrowsErrorCases')]
    public function testSettingDataWithInvalidDataThrowsError(mixed $data): void
    {
        $yamlSequenceItem = new YamlSequenceItem(
            $this->createStub(YamlNode::class),
            format: $this->createStub(SequenceItemFormat::class),
        );

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs('YamlSequenceItem data must be a YamlNode.');

        $yamlSequenceItem->data = $data;
    }

    /**
     * @return iterable<string, array{data: mixed}>
     */
    public static function provideSettingDataWithInvalidDataThrowsErrorCases(): iterable
    {
        yield 'string' => [
            'data' => 'A string',
        ];

        yield 'integer' => [
            'data' => 57,
        ];

        yield 'null' => [
            'data' => null,
        ];

        yield 'array of nodes' => [
            'data' => [self::createStub(YamlNode::class)],
        ];

        yield 'object that is no node' => [
            'data' => new \stdClass(),
        ];
    }

    public function testChangingDataMarksNodeAsChanged(): void
    {
        $yamlSequenceItem = new YamlSequenceItem(
            $this->createStub(YamlNode::class),
            format: $this->createStub(SequenceItemFormat::class),
        );

        $this->assertFalse($yamlSequenceItem->wasChanged, 'A freshly parsed item is not changed.');

        $yamlSequenceItem->data = $this->createStub(YamlNode::class);

        $this->assertTrue($yamlSequenceItem->wasChanged, 'Replacing the data should mark the item as changed.');
    }

    public function testValueVariableReturnsValue(): void
    {
        $value = $this->createStub(YamlNode::class);

        $yamlSequenceItem = new YamlSequenceItem($value, format: $this->createStub(SequenceItemFormat::class));

        $this->assertSame($value, $yamlSequenceItem->value, 'The value variable should return the value.');
    }

    public function testValueVariableUpdatesValue(): void
    {
        $value1 = $this->createStub(YamlNode::class);
        $value2 = $this->createStub(YamlNode::class);

        $yamlSequenceItem = new YamlSequenceItem($value1, format: $this->createStub(SequenceItemFormat::class));
        $yamlSequenceItem->value = $value2;

        $this->assertSame($value2, $yamlSequenceItem->value, 'The value variable should return the new value.');
        $this->assertSame($value2, $yamlSequenceItem->data, 'The new value should also be the data of the item.');
    }

    public function testDataOnlyIsThePlainDataOfItsValue(): void
    {
        $value = $this->createMock(YamlNode::class);
        $value->expects($this->once())->method(PropertyHook::get('dataOnly'))->willReturn('foo');

        $yamlSequenceItem = new YamlSequenceItem($value, format: $this->createStub(SequenceItemFormat::class));

        $this->assertSame('foo', $yamlSequenceItem->dataOnly, 'An item hands out the plain data of its value.');
    }

    public function testSettingTheValueMakesTheNodeItsParent(): void
    {
        $node = new YamlSequenceItem(
            $this->createStub(YamlNode::class),
            format: $this->createStub(SequenceItemFormat::class),
        );
        $value = $this->createStub(YamlNode::class);

        $node->data = $value;

        $this->assertSame($node, $value->parent, 'The node should become the parent of its new value.');
    }

    public function testTheFormatIsTakenFromTheConstructorWithoutMarkingTheNodeAsChanged(): void
    {
        $format = $this->createStub(SequenceItemFormat::class);

        $item = new YamlSequenceItem($this->createStub(YamlNode::class), format: $format);

        $this->assertSame($format, $item->format, 'The item should keep the format it was parsed with.');
        $this->assertFalse($item->wasChanged, 'A freshly parsed item is not changed.');
    }

    public function testChangingTheFormatMarksTheNodeAsChanged(): void
    {
        $newFormat = $this->createStub(SequenceItemFormat::class);
        $item = new YamlSequenceItem(
            $this->createStub(YamlNode::class),
            format: $this->createStub(SequenceItemFormat::class),
        );

        $item->format = $newFormat;

        $this->assertSame($newFormat, $item->format, 'The item should carry the format it was given.');
        $this->assertTrue($item->wasChanged, 'Changing the format marks the item as changed.');
    }

    public function testAFormatOfAnotherClassThrows(): void
    {
        $node = new YamlSequenceItem(
            $this->createStub(YamlNode::class),
            format: $this->createStub(SequenceItemFormat::class),
        );

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs('YamlSequenceItem format must be a SequenceItemFormat.');

        $node->format = new \stdClass();
    }
}
