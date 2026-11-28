<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\Node;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\Runtime\PropertyHook;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Format\FlowSequenceItemFormat;
use YamlSurgeon\Node\YamlFlowSequence;
use YamlSurgeon\Node\YamlFlowSequenceItem;
use YamlSurgeon\Node\YamlMapping;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlSequence;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversClass(YamlFlowSequenceItem::class)]
final class YamlFlowSequenceItemTest extends TestCase
{
    public function testValidDataGetsAccepted(): void
    {
        $value = $this->createStub(YamlNode::class);

        $yamlFlowSequenceItem = new YamlFlowSequenceItem(
            $value,
            format: $this->createStub(FlowSequenceItemFormat::class),
        );

        $this->assertSame($value, $yamlFlowSequenceItem->data, 'The value should be kept as the data of the item.');
    }

    public function testSettingDataWithValidData(): void
    {
        $value1 = $this->createStub(YamlNode::class);
        $value2 = $this->createStub(YamlNode::class);

        $yamlFlowSequenceItem = new YamlFlowSequenceItem(
            $value1,
            format: $this->createStub(FlowSequenceItemFormat::class),
        );
        $yamlFlowSequenceItem->data = $value2;

        $this->assertSame($value2, $yamlFlowSequenceItem->data, 'The data should be replaced by the new value.');
    }

    #[DataProvider('provideSettingDataWithInvalidDataThrowsErrorCases')]
    public function testSettingDataWithInvalidDataThrowsError(mixed $data): void
    {
        $yamlFlowSequenceItem = new YamlFlowSequenceItem(
            $this->createStub(YamlNode::class),
            format: $this->createStub(FlowSequenceItemFormat::class),
        );

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs('YamlFlowSequenceItem data must be a YamlNode.');

        $yamlFlowSequenceItem->data = $data;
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
        $yamlFlowSequenceItem = new YamlFlowSequenceItem(
            $this->createStub(YamlNode::class),
            format: $this->createStub(FlowSequenceItemFormat::class),
        );

        $this->assertFalse($yamlFlowSequenceItem->wasChanged, 'A freshly parsed item is not changed.');

        $yamlFlowSequenceItem->data = $this->createStub(YamlNode::class);

        $this->assertTrue($yamlFlowSequenceItem->wasChanged, 'Replacing the data should mark the item as changed.');
    }

    public function testValueVariableReturnsValue(): void
    {
        $value = $this->createStub(YamlNode::class);

        $yamlFlowSequenceItem = new YamlFlowSequenceItem(
            $value,
            format: $this->createStub(FlowSequenceItemFormat::class),
        );

        $this->assertSame($value, $yamlFlowSequenceItem->value, 'The value variable should return the value.');
    }

    public function testValueVariableUpdatesValue(): void
    {
        $value1 = $this->createStub(YamlNode::class);
        $value2 = $this->createStub(YamlNode::class);

        $yamlFlowSequenceItem = new YamlFlowSequenceItem(
            $value1,
            format: $this->createStub(FlowSequenceItemFormat::class),
        );
        $yamlFlowSequenceItem->value = $value2;

        $this->assertSame($value2, $yamlFlowSequenceItem->value, 'The value variable should return the new value.');
        $this->assertSame($value2, $yamlFlowSequenceItem->data, 'The new value should also be the data of the item.');
    }

    public function testChangingTheFormatMarksTheNodeAsChanged(): void
    {
        $format = $this->createStub(FlowSequenceItemFormat::class);
        $newFormat = $this->createStub(FlowSequenceItemFormat::class);
        $parent = $this->createStub(YamlFlowSequence::class);
        // The stub skips the constructor, so its own parent has to be initialized before markAsChanged() reads it
        new \ReflectionObject($parent)->getProperty('parent')->setRawValue($parent, null);

        $node = new YamlFlowSequenceItem($this->createStub(YamlNode::class), format: $format, parent: $parent);

        $this->assertSame($format, $node->format, 'The node should keep the format it was parsed with.');
        $this->assertFalse($node->wasChanged, 'A freshly parsed node is not changed.');

        $node->format = $newFormat;

        $this->assertSame($newFormat, $node->format, 'The node should carry the format it was given.');
        $this->assertTrue($node->wasChanged, 'Changing the format marks the node as changed.');
        $this->assertTrue($parent->wasChanged, 'Changing the format marks the parent as changed too.');
    }

    public function testDataOnlyIsThePlainDataOfItsValue(): void
    {
        $value = $this->createMock(YamlNode::class);
        $value->expects($this->once())->method(PropertyHook::get('dataOnly'))->willReturn('foo');

        $format = $this->createStub(FlowSequenceItemFormat::class);
        $yamlFlowSequenceItem = new YamlFlowSequenceItem($value, format: $format);

        $this->assertSame('foo', $yamlFlowSequenceItem->dataOnly, 'An item hands out the plain data of its value.');
    }

    public function testSettingTheValueMakesTheNodeItsParent(): void
    {
        $format = $this->createStub(FlowSequenceItemFormat::class);
        $node = new YamlFlowSequenceItem($this->createStub(YamlNode::class), format: $format);
        $value = $this->createStub(YamlNode::class);

        $node->data = $value;

        $this->assertSame($node, $value->parent, 'The node should become the parent of its new value.');
    }

    /**
     * @param class-string<YamlMapping|YamlSequence> $class
     */
    #[DataProvider('provideABlockCollectionWithSourceThrowsErrorCases')]
    public function testABlockCollectionWithSourceThrowsError(
        string $class,
        ?int $length,
        string $expectedMessage,
    ): void {
        $yaml = $this->createStub(YamlReference::class);
        new \ReflectionProperty(YamlReference::class, 'length')->setValue($yaml, $length);
        $collection = $this->createStub($class);
        new \ReflectionProperty(YamlNode::class, 'yaml')->setValue($collection, $yaml);
        $format = $this->createStub(FlowSequenceItemFormat::class);
        $node = new YamlFlowSequenceItem($this->createStub(YamlNode::class), format: $format);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs($expectedMessage);

        $node->value = $collection;
    }

    /**
     * @return iterable<string, array{
     *     class: class-string<YamlMapping|YamlSequence>,
     *     length: ?int,
     *     expectedMessage: string,
     * }>
     */
    public static function provideABlockCollectionWithSourceThrowsErrorCases(): iterable
    {
        yield 'block mapping' => [
            'class' => YamlMapping::class,
            'length' => 1,
            'expectedMessage' => 'YamlFlowSequenceItem can not hold a YamlMapping. '
                .'Convert it with NodeConverter::blockMappingToFlowMapping() first.',
        ];

        yield 'block sequence reaching the end of the file' => [
            'class' => YamlSequence::class,
            'length' => null,
            'expectedMessage' => 'YamlFlowSequenceItem can not hold a YamlSequence. '
                .'Convert it with NodeConverter::blockSequenceToFlowSequence() first.',
        ];
    }

    /**
     * @param class-string<YamlMapping|YamlSequence> $class
     */
    #[DataProvider('provideANewBlockCollectionThrowsErrorCases')]
    public function testANewBlockCollectionThrowsError(string $class, string $expectedMessage): void
    {
        $collection = $this->createStub($class);
        new \ReflectionProperty(YamlNode::class, 'yaml')->setValue($collection, null);
        $format = $this->createStub(FlowSequenceItemFormat::class);
        $node = new YamlFlowSequenceItem($this->createStub(YamlNode::class), format: $format);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs($expectedMessage);

        $node->value = $collection;
    }

    /**
     * @return iterable<string, array{class: class-string<YamlMapping|YamlSequence>, expectedMessage: string}>
     */
    public static function provideANewBlockCollectionThrowsErrorCases(): iterable
    {
        yield 'block mapping' => [
            'class' => YamlMapping::class,
            'expectedMessage' => 'YamlFlowSequenceItem can not hold a YamlMapping. '
                .'Convert it with NodeConverter::blockMappingToFlowMapping() first.',
        ];

        yield 'block sequence' => [
            'class' => YamlSequence::class,
            'expectedMessage' => 'YamlFlowSequenceItem can not hold a YamlSequence. '
                .'Convert it with NodeConverter::blockSequenceToFlowSequence() first.',
        ];
    }

    /**
     * @param class-string<YamlMapping|YamlSequence> $class
     */
    #[DataProvider('provideABlockCollectionWithAnEmptySourceIsAcceptedCases')]
    public function testABlockCollectionWithAnEmptySourceIsAccepted(string $class): void
    {
        $yaml = $this->createStub(YamlReference::class);
        new \ReflectionProperty(YamlReference::class, 'length')->setValue($yaml, 0);
        $collection = $this->createStub($class);
        new \ReflectionProperty(YamlNode::class, 'yaml')->setValue($collection, $yaml);
        $format = $this->createStub(FlowSequenceItemFormat::class);
        $node = new YamlFlowSequenceItem($this->createStub(YamlNode::class), format: $format);

        $node->value = $collection;

        $this->assertSame(
            $collection,
            $node->value,
            'A tag without content, as in `[!!seq ]`, is parsed as a block collection with an empty source.',
        );
    }

    /**
     * @return iterable<string, array{class: class-string<YamlMapping|YamlSequence>}>
     */
    public static function provideABlockCollectionWithAnEmptySourceIsAcceptedCases(): iterable
    {
        yield 'block mapping' => [
            'class' => YamlMapping::class,
        ];

        yield 'block sequence' => [
            'class' => YamlSequence::class,
        ];
    }

    public function testAFormatOfAnotherClassThrows(): void
    {
        $node = new YamlFlowSequenceItem(
            $this->createStub(YamlNode::class),
            format: $this->createStub(FlowSequenceItemFormat::class),
        );

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs('YamlFlowSequenceItem format must be a FlowSequenceItemFormat.');

        $node->format = new \stdClass();
    }
}
