<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\Node;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\Runtime\PropertyHook;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Node\YamlMapping;
use YamlSurgeon\Node\YamlMappingKeyValuePair;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlString;

/**
 * @internal
 */
#[CoversClass(YamlMapping::class)]
#[UsesClass(ParserException::class)]
#[UsesClass(YamlMappingKeyValuePair::class)]
final class YamlMappingTest extends TestCase
{
    public function testValidDataGetsAccepted(): void
    {
        $keyValuePairs = [
            $this->createStub(YamlMappingKeyValuePair::class),
            $this->createStub(YamlMappingKeyValuePair::class),
            $this->createStub(YamlMappingKeyValuePair::class),
        ];

        $yamlMapping1 = new YamlMapping($keyValuePairs, null);
        $this->assertSame($keyValuePairs, $yamlMapping1->data);

        $yamlMapping2 = new YamlMapping([], null);
        $this->assertSame([], $yamlMapping2->data);
    }

    /**
     * @param array<mixed> $data
     */
    #[DataProvider('provideInvalidDataThrowsErrorCases')]
    public function testInvalidDataThrowsError(mixed $data): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'YamlMapping data must be a non-associative array of YamlMappingKeyValuePair elements.',
        );

        // @phpstan-ignore argument.type
        new YamlMapping($data, null);
    }

    /**
     * @return iterable<array{0: mixed}>
     */
    public static function provideInvalidDataThrowsErrorCases(): iterable
    {
        // A string is no array
        yield ['String'];

        // An associative array is no list
        yield [[
            'foo' => 'bar',
        ]];

        // Every element has to be a YamlMappingKeyValuePair
        yield [[
            'foo',
            'bar',
        ]];

        yield [[
            self::createStub(YamlMappingKeyValuePair::class),
            self::createStub(YamlMappingKeyValuePair::class),
            'foo',
            self::createStub(YamlMappingKeyValuePair::class),
        ]];
    }

    public function testDataWithInvalidNodeTypeThrowsError(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'YamlMapping data must be a non-associative array of YamlMappingKeyValuePair elements.',
        );

        // @phpstan-ignore argument.type
        new YamlMapping([
            $this->createStub(YamlMappingKeyValuePair::class),
            $this->createStub(YamlMappingKeyValuePair::class),
            $this->createStub(YamlMappingKeyValuePair::class),
            $this->createStub(YamlString::class),
        ], null);
    }

    public function testUpdatingDataMarksNodeAsChanged(): void
    {
        $keyValuePairs = [
            $this->createStub(YamlMappingKeyValuePair::class),
            $this->createStub(YamlMappingKeyValuePair::class),
            $this->createStub(YamlMappingKeyValuePair::class),
        ];

        $yamlMapping1 = new YamlMapping([], null);
        $this->assertSame([], $yamlMapping1->data);
        $this->assertFalse($yamlMapping1->wasChanged, 'Data should not be marked as changed after node initiation.');
        $yamlMapping1->data = $keyValuePairs;
        $this->assertSame($keyValuePairs, $yamlMapping1->data);
        $this->assertTrue($yamlMapping1->wasChanged, 'Data should be marked as changed after node initiation.');

        $yamlMapping2 = new YamlMapping($keyValuePairs, null);
        $this->assertSame($keyValuePairs, $yamlMapping2->data);
        $this->assertFalse($yamlMapping2->wasChanged, 'Data should not be marked as changed after node initiation.');
        $yamlMapping2->data = [];
        $this->assertSame([], $yamlMapping2->data);
        $this->assertTrue($yamlMapping2->wasChanged, 'Data should be marked as changed after node initiation.');
    }

    /**
     * @param array<mixed> $data
     */
    #[DataProvider('provideInvalidDataThrowsErrorCases')]
    public function testUpdatingDataWithInvalidDataThrowsError(mixed $data): void
    {
        $yamlMapping = new YamlMapping([], null);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'YamlMapping data must be a non-associative array of YamlMappingKeyValuePair elements.',
        );

        $yamlMapping->data = $data;
    }

    public function testUpdatingDataResetsKeyToIndexMap(): void
    {
        $fooKeyValuePair = $this->createMock(YamlMappingKeyValuePair::class);
        $fooKeyValuePair->expects($this->once())->method(PropertyHook::get('key'))->willReturn('foo');
        $barKeyValuePair = $this->createMock(YamlMappingKeyValuePair::class);
        $barKeyValuePair->expects($this->once())->method(PropertyHook::get('key'))->willReturn('bar');

        $yamlMappingReflection = new \ReflectionClass(YamlMapping::class);
        $keyToIndexMapReflection = $yamlMappingReflection->getProperty('keyToIndexMap');

        $yamlMapping = new YamlMapping([
            $fooKeyValuePair,
            $barKeyValuePair,
        ], null);
        isset($yamlMapping['foo']); // @phpstan-ignore expr.resultUnused
        $this->assertSame(['foo' => 0, 'bar' => 1], $keyToIndexMapReflection->getValue($yamlMapping));

        $yamlMapping->data = [$fooKeyValuePair];
        $this->assertNull($keyToIndexMapReflection->getValue($yamlMapping));
    }

    public function testMethodMarkKeyToIndexMapAsOutdatedResetsKeyToIndexMap(): void
    {
        $fooKeyValuePair = $this->createMock(YamlMappingKeyValuePair::class);
        $fooKeyValuePair->expects($this->once())->method(PropertyHook::get('key'))->willReturn('foo');
        $barKeyValuePair = $this->createMock(YamlMappingKeyValuePair::class);
        $barKeyValuePair->expects($this->once())->method(PropertyHook::get('key'))->willReturn('bar');

        $yamlMappingReflection = new \ReflectionClass(YamlMapping::class);
        $keyToIndexMapReflection = $yamlMappingReflection->getProperty('keyToIndexMap');

        $yamlMapping = new YamlMapping([
            $fooKeyValuePair,
            $barKeyValuePair,
        ], null);

        $this->assertNull($keyToIndexMapReflection->getValue($yamlMapping));

        isset($yamlMapping['foo']); // @phpstan-ignore expr.resultUnused
        $this->assertSame(['foo' => 0, 'bar' => 1], $keyToIndexMapReflection->getValue($yamlMapping));

        $yamlMapping->markKeyToIndexMapAsOutdated();
        $this->assertNull($keyToIndexMapReflection->getValue($yamlMapping));
    }

    public function testOffsetExistsBuildsKeyToIndexMap(): void
    {
        $fooKeyValuePair = $this->createMock(YamlMappingKeyValuePair::class);
        $fooKeyValuePair->expects($this->once())->method(PropertyHook::get('key'))->willReturn('foo');
        $barKeyValuePair = $this->createMock(YamlMappingKeyValuePair::class);
        $barKeyValuePair->expects($this->once())->method(PropertyHook::get('key'))->willReturn('bar');

        $yamlMappingReflection = new \ReflectionClass(YamlMapping::class);
        $keyToIndexMapReflection = $yamlMappingReflection->getProperty('keyToIndexMap');

        $yamlMapping = new YamlMapping([
            $fooKeyValuePair,
            $barKeyValuePair,
        ], null);

        $this->assertNull($keyToIndexMapReflection->getValue($yamlMapping));

        $this->assertArrayHasKey('foo', $yamlMapping); // @phpstan-ignore argument.type
        $this->assertArrayHasKey('bar', $yamlMapping); // @phpstan-ignore argument.type
        $this->assertArrayNotHasKey('doesnotexist', $yamlMapping); // @phpstan-ignore argument.type
        $this->assertSame(['foo' => 0, 'bar' => 1], $keyToIndexMapReflection->getValue($yamlMapping));
    }

    public function testDuplicateKeysThrowError(): void
    {
        $firstKeyValuePair = $this->createStub(YamlMappingKeyValuePair::class);
        $firstKeyValuePair->method(PropertyHook::get('key'))->willReturn('foo');
        $secondKeyValuePair = $this->createStub(YamlMappingKeyValuePair::class);
        $secondKeyValuePair->method(PropertyHook::get('key'))->willReturn('foo');

        $yamlMapping = new YamlMapping([$firstKeyValuePair, $secondKeyValuePair], null);

        $this->expectException(ParserException::class);
        $this->expectExceptionMessage('Duplicate key "foo" detected.');

        isset($yamlMapping['foo']); // @phpstan-ignore expr.resultUnused
    }

    public function testOffsetExistsThrowsErrorOnWrongOffsetType(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('YamlMapping keys have to be either integers or strings.');

        $yamlMapping = new YamlMapping([], null);
        $yamlMapping[56.3]; // @phpstan-ignore expr.resultUnused,  offsetAccess.notFound
    }

    public function testOffsetGetThrowsErrorOnInvalidOffset(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown key "doesnotexist" in YamlMapping with keys foo, bar.');

        $fooKeyValuePair = $this->createMock(YamlMappingKeyValuePair::class);
        $fooKeyValuePair->expects($this->once())->method(PropertyHook::get('key'))->willReturn('foo');
        $barKeyValuePair = $this->createMock(YamlMappingKeyValuePair::class);
        $barKeyValuePair->expects($this->once())->method(PropertyHook::get('key'))->willReturn('bar');

        $yamlMapping = new YamlMapping([
            $fooKeyValuePair,
            $barKeyValuePair,
        ], null);

        $yamlMapping['doesnotexist']; // @phpstan-ignore expr.resultUnused
    }

    public function testOffsetGetReturnsCorrectEntry(): void
    {
        $fooValue = $this->createStub(YamlNode::class);
        $fooKeyValuePair = $this->createMock(YamlMappingKeyValuePair::class);
        $fooKeyValuePair->expects($this->once())->method(PropertyHook::get('key'))->willReturn('foo');
        $fooKeyValuePair->expects($this->once())->method(PropertyHook::get('value'))->willReturn($fooValue);

        $barValue = $this->createStub(YamlNode::class);
        $barKeyValuePair = $this->createMock(YamlMappingKeyValuePair::class);
        $barKeyValuePair->expects($this->once())->method(PropertyHook::get('key'))->willReturn('bar');
        $barKeyValuePair->expects($this->once())->method(PropertyHook::get('value'))->willReturn($barValue);

        $yamlMapping = new YamlMapping([
            $fooKeyValuePair,
            $barKeyValuePair,
        ], null);

        $this->assertSame($fooValue, $yamlMapping['foo']);
        $this->assertSame($barValue, $yamlMapping['bar']);
    }

    public function testAddingArrayValueViaShorthandThrowsError(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('YamlMapping requires setting a key when adding new key value pairs.');

        $yamlMapping = new YamlMapping([], null);
        $yamlMapping[] = $this->createStub(YamlNode::class); // @phpstan-ignore offsetAssign.valueType
    }

    public function testValueHasToBeAYamlNodeInstance(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('YamlMapping only allows YamlNodes as value.');

        $yamlMapping = new YamlMapping([], null);
        $yamlMapping['foo'] = 'bar'; // @phpstan-ignore offsetAssign.valueType
    }

    public function testOffsetSetUpdatesExistingValue(): void
    {
        $fooValue = $this->createStub(YamlNode::class);
        $fooKeyValuePair = $this->createMock(YamlMappingKeyValuePair::class);
        $fooKeyValuePair->expects($this->once())->method(PropertyHook::get('key'))->willReturn('foo');
        $fooKeyValuePair->expects($this->never())->method(PropertyHook::set('key'));
        $fooKeyValuePair->expects($this->exactly(2))->method(PropertyHook::get('value'))->willReturn($fooValue);
        $fooKeyValuePair->expects($this->never())->method(PropertyHook::set('value'));

        $barValue1 = $this->createStub(YamlNode::class);
        $barValue2 = $this->createStub(YamlNode::class);
        $barKeyValuePair = $this->createMock(YamlMappingKeyValuePair::class);
        $barKeyValuePair->expects($this->once())->method(PropertyHook::get('key'))->willReturn('bar');
        $barKeyValuePair->expects($this->never())->method(PropertyHook::set('key'));
        $barKeyValuePair->expects($this->exactly(2))->method(PropertyHook::get('value'))->willReturnOnConsecutiveCalls(
            $barValue1,
            $barValue2,
        );
        $barKeyValuePair->expects($this->once())->method(PropertyHook::set('value'))->with($barValue2);

        $yamlMapping = new YamlMapping([
            $fooKeyValuePair,
            $barKeyValuePair,
        ], null);

        $this->assertSame($fooValue, $yamlMapping['foo']);
        $this->assertSame($barValue1, $yamlMapping['bar']);

        $yamlMapping['bar'] = $barValue2; // @phpstan-ignore offsetAssign.valueType

        $this->assertSame($fooValue, $yamlMapping['foo']);
        $this->assertSame($barValue2, $yamlMapping['bar']);
    }

    public function testOffsetSetAddsNewValue(): void
    {
        $fooValue = $this->createStub(YamlNode::class);
        $fooKeyValuePair = $this->createMock(YamlMappingKeyValuePair::class);
        $fooKeyValuePair->expects($this->exactly(2))->method(PropertyHook::get('key'))->willReturn('foo');
        $fooKeyValuePair->expects($this->never())->method(PropertyHook::set('key'));
        $fooKeyValuePair->expects($this->exactly(2))->method(PropertyHook::get('value'))->willReturn($fooValue);
        $fooKeyValuePair->expects($this->never())->method(PropertyHook::set('value'));

        $barValue = $this->createStub(YamlNode::class);
        $barKeyValuePair = $this->createMock(YamlMappingKeyValuePair::class);
        $barKeyValuePair->expects($this->exactly(2))->method(PropertyHook::get('key'))->willReturn('bar');
        $barKeyValuePair->expects($this->never())->method(PropertyHook::set('key'));
        $barKeyValuePair->expects($this->exactly(2))->method(PropertyHook::get('value'))->willReturn($barValue);
        $barKeyValuePair->expects($this->never())->method(PropertyHook::set('value'));

        $newValue = $this->createStub(YamlNode::class);

        $yamlMapping = new YamlMapping([
            $fooKeyValuePair,
            $barKeyValuePair,
        ], null);

        $this->assertCount(2, $yamlMapping->data);
        $this->assertSame($fooValue, $yamlMapping['foo']);
        $this->assertSame($barValue, $yamlMapping['bar']);
        $this->assertArrayNotHasKey('anewkey', $yamlMapping); // @phpstan-ignore argument.type

        $yamlMapping['anewkey'] = $newValue; // @phpstan-ignore offsetAssign.valueType

        $this->assertCount(3, $yamlMapping->data);
        $this->assertInstanceOf(YamlMappingKeyValuePair::class, $yamlMapping->data[2]);
        $this->assertSame($fooValue, $yamlMapping['foo']);
        $this->assertSame($barValue, $yamlMapping['bar']);
        $this->assertArrayHasKey('anewkey', $yamlMapping); // @phpstan-ignore argument.type
        $this->assertSame($yamlMapping['anewkey'], $newValue);
    }

    public function testRemovingInvalidOffsetThrowsError(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown key "doesnotexist" in YamlMapping with keys foo, bar.');

        $fooKeyValuePair = $this->createMock(YamlMappingKeyValuePair::class);
        $fooKeyValuePair->expects($this->once())->method(PropertyHook::get('key'))->willReturn('foo');
        $barKeyValuePair = $this->createMock(YamlMappingKeyValuePair::class);
        $barKeyValuePair->expects($this->once())->method(PropertyHook::get('key'))->willReturn('bar');

        $yamlMapping = new YamlMapping([
            $fooKeyValuePair,
            $barKeyValuePair,
        ], null);

        unset($yamlMapping['doesnotexist']);
    }

    public function testUnsetRemovesCorrectKeyValuePair(): void
    {
        $fooKeyValuePair = $this->createMock(YamlMappingKeyValuePair::class);
        $fooKeyValuePair->expects($this->exactly(2))->method(PropertyHook::get('key'))->willReturn('foo');
        $barKeyValuePair = $this->createMock(YamlMappingKeyValuePair::class);
        $barKeyValuePair->expects($this->once())->method(PropertyHook::get('key'))->willReturn('bar');
        $anotherKeyValuePair = $this->createMock(YamlMappingKeyValuePair::class);
        $anotherKeyValuePair->expects($this->exactly(2))->method(PropertyHook::get('key'))->willReturn('another');

        $yamlMapping = new YamlMapping([
            $fooKeyValuePair,
            $barKeyValuePair,
            $anotherKeyValuePair,
        ], null);

        $this->assertCount(3, $yamlMapping);
        $this->assertArrayHasKey('foo', $yamlMapping); // @phpstan-ignore argument.type
        $this->assertArrayHasKey('bar', $yamlMapping); // @phpstan-ignore argument.type
        $this->assertArrayHasKey('another', $yamlMapping); // @phpstan-ignore argument.type

        unset($yamlMapping['bar']);

        $this->assertCount(2, $yamlMapping);
        $this->assertArrayHasKey('foo', $yamlMapping); // @phpstan-ignore argument.type
        $this->assertArrayHasKey('another', $yamlMapping); // @phpstan-ignore argument.type
        $this->assertArrayNotHasKey('bar', $yamlMapping); // @phpstan-ignore argument.type
    }

    public function testCount(): void
    {
        $yamlMapping = new YamlMapping([], null);

        $this->assertCount(0, $yamlMapping);
        $this->assertCount(0, $yamlMapping->data);

        $yamlMapping['foo'] = $this->createStub(YamlNode::class); // @phpstan-ignore offsetAssign.valueType
        $yamlMapping['bar'] = $this->createStub(YamlNode::class); // @phpstan-ignore offsetAssign.valueType

        $this->assertCount(2, $yamlMapping);
        $this->assertCount(2, $yamlMapping->data);
    }

    public function testIterator(): void
    {
        $yamlMapping = new YamlMapping([], null);
        $this->assertCount(0, iterator_to_array($yamlMapping));

        $node1 = $this->createStub(YamlNode::class);
        $node2 = $this->createStub(YamlNode::class);

        $yamlMapping['foo'] = $node1; // @phpstan-ignore offsetAssign.valueType
        $this->assertCount(1, iterator_to_array($yamlMapping));
        $yamlMapping['bar'] = $node2; // @phpstan-ignore offsetAssign.valueType
        $this->assertCount(2, iterator_to_array($yamlMapping));

        $this->assertSame([
            'foo' => $node1,
            'bar' => $node2,
        ], iterator_to_array($yamlMapping));
    }

    public function testDataOnlyIsItsKeysWithThePlainDataOfTheirValues(): void
    {
        $fooValue = $this->createMock(YamlNode::class);
        $fooValue->expects($this->once())->method(PropertyHook::get('dataOnly'))->willReturn('bar');
        $fooKeyValuePair = $this->createMock(YamlMappingKeyValuePair::class);
        $fooKeyValuePair->expects($this->once())->method(PropertyHook::get('key'))->willReturn('foo');
        $fooKeyValuePair->expects($this->once())->method(PropertyHook::get('value'))->willReturn($fooValue);

        $nestedValue = $this->createMock(YamlNode::class);
        $nestedValue->expects($this->once())->method(PropertyHook::get('dataOnly'))->willReturn(['deep' => true]);
        $nestedKeyValuePair = $this->createMock(YamlMappingKeyValuePair::class);
        $nestedKeyValuePair->expects($this->once())->method(PropertyHook::get('key'))->willReturn(39);
        $nestedKeyValuePair->expects($this->once())->method(PropertyHook::get('value'))->willReturn($nestedValue);

        $yamlMapping = new YamlMapping([$fooKeyValuePair, $nestedKeyValuePair], null);

        $this->assertSame(
            ['foo' => 'bar', 39 => ['deep' => true]],
            $yamlMapping->dataOnly,
            'The pairs should come out keyed and in order, with an integer key kept an integer.',
        );
    }
}
