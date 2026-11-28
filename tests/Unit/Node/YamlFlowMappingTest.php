<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\Node;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\Runtime\PropertyHook;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Enum\StringType;
use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Format\FlowCollectionFormat;
use YamlSurgeon\Format\FlowMappingKeyValuePairFormat;
use YamlSurgeon\Format\StringFormat;
use YamlSurgeon\Node\LineComment;
use YamlSurgeon\Node\YamlAlias;
use YamlSurgeon\Node\YamlDocument;
use YamlSurgeon\Node\YamlFlowMapping;
use YamlSurgeon\Node\YamlFlowMappingKeyValuePair;
use YamlSurgeon\Node\YamlFlowMappingMergeKey;
use YamlSurgeon\Node\YamlFlowSequence;
use YamlSurgeon\Node\YamlFlowSequenceItem;
use YamlSurgeon\Node\YamlMapping;
use YamlSurgeon\Node\YamlMappingKeyValuePair;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlSequence;
use YamlSurgeon\Node\YamlSequenceItem;
use YamlSurgeon\Node\YamlString;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversClass(YamlFlowMapping::class)]
#[UsesClass(LineComment::class)]
#[UsesClass(ParserException::class)]
#[UsesClass(YamlFlowMappingKeyValuePair::class)]
#[UsesClass(FlowCollectionFormat::class)]
#[UsesClass(FlowMappingKeyValuePairFormat::class)]
#[UsesClass(StringFormat::class)]
#[UsesClass(YamlString::class)]
#[UsesClass(YamlDocument::class)]
final class YamlFlowMappingTest extends TestCase
{
    public function testValidDataGetsAccepted(): void
    {
        $keyValuePairs = [
            $this->createStub(YamlFlowMappingKeyValuePair::class),
            $this->createStub(YamlFlowMappingKeyValuePair::class),
            $this->createStub(YamlFlowMappingKeyValuePair::class),
        ];

        $yamlFlowMapping1 = new YamlFlowMapping($keyValuePairs);
        $this->assertSame($keyValuePairs, $yamlFlowMapping1->data);

        $yamlFlowMapping2 = new YamlFlowMapping();
        $this->assertSame([], $yamlFlowMapping2->data);
    }

    /**
     * @param array<mixed> $data
     */
    #[DataProvider('provideInvalidDataThrowsErrorCases')]
    public function testInvalidDataThrowsError(mixed $data): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs(
            'YamlFlowMapping data must be a non-associative array of YamlFlowMappingKeyValuePair and '
            .'YamlFlowMappingMergeKey elements.',
        );

        // @phpstan-ignore argument.type
        new YamlFlowMapping($data);
    }

    /**
     * @return iterable<string, array{data: mixed}>
     */
    public static function provideInvalidDataThrowsErrorCases(): iterable
    {
        yield 'no indexed array' => ['data' => [
            'foo' => self::createStub(YamlFlowMappingKeyValuePair::class),
        ]];

        yield 'no list' => ['data' => [
            2 => self::createStub(YamlFlowMappingKeyValuePair::class),
        ]];

        yield 'no key value pairs at all' => [
            'data' => ['foo', 'bar'],
        ];

        yield 'one element that is not a key value pair' => ['data' => [
            self::createStub(YamlFlowMappingKeyValuePair::class),
            'foo',
            self::createStub(YamlFlowMappingKeyValuePair::class),
        ]];

        yield 'the value instead of the key value pair' => [
            'data' => [self::createStub(YamlNode::class)],
        ];
    }

    public function testReplacingTheDataWithSomethingThatIsNoArrayThrowsError(): void
    {
        $yamlFlowMapping = new YamlFlowMapping();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs(
            'YamlFlowMapping data must be a non-associative array of YamlFlowMappingKeyValuePair and '
            .'YamlFlowMappingMergeKey elements.',
        );

        $yamlFlowMapping->data = 'A string';
    }

    public function testUpdatingDataMarksNodeAsChanged(): void
    {
        $keyValuePairs = [
            $this->createStub(YamlFlowMappingKeyValuePair::class),
            $this->createStub(YamlFlowMappingKeyValuePair::class),
            $this->createStub(YamlFlowMappingKeyValuePair::class),
        ];

        $format = $this->createStub(FlowCollectionFormat::class);
        new \ReflectionProperty(FlowCollectionFormat::class, 'hasBraces')->setValue($format, true);
        $yamlFlowMapping1 = new YamlFlowMapping(format: $format);
        $this->assertSame([], $yamlFlowMapping1->data);
        $this->assertFalse($yamlFlowMapping1->wasChanged, 'Data should not be marked as changed after node initiation.');
        $yamlFlowMapping1->data = $keyValuePairs;
        $this->assertSame($keyValuePairs, $yamlFlowMapping1->data);
        $this->assertTrue($yamlFlowMapping1->wasChanged, 'Data should be marked as changed after node initiation.');

        $yamlFlowMapping2 = new YamlFlowMapping($keyValuePairs, format: $format);
        $this->assertSame($keyValuePairs, $yamlFlowMapping2->data);
        $this->assertFalse($yamlFlowMapping2->wasChanged, 'Data should not be marked as changed after node initiation.');
        $yamlFlowMapping2->data = [];
        $this->assertSame([], $yamlFlowMapping2->data);
        $this->assertTrue($yamlFlowMapping2->wasChanged, 'Data should be marked as changed after node initiation.');
    }

    /**
     * @param array<mixed> $data
     */
    #[DataProvider('provideInvalidDataThrowsErrorCases')]
    public function testUpdatingDataWithInvalidDataThrowsError(mixed $data): void
    {
        $yamlFlowMapping = new YamlFlowMapping();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs(
            'YamlFlowMapping data must be a non-associative array of YamlFlowMappingKeyValuePair and '
            .'YamlFlowMappingMergeKey elements.',
        );

        $yamlFlowMapping->data = $data;
    }

    public function testUpdatingDataResetsKeyToIndexMap(): void
    {
        $fooKeyValuePair = $this->createMock(YamlFlowMappingKeyValuePair::class);
        $fooKeyValuePair->expects($this->exactly(2))->method(PropertyHook::get('key'))->willReturn('foo');
        $barKeyValuePair = $this->createMock(YamlFlowMappingKeyValuePair::class);
        $barKeyValuePair->expects($this->exactly(2))->method(PropertyHook::get('key'))->willReturn('bar');

        $yamlFlowMappingReflection = new \ReflectionClass(YamlFlowMapping::class);
        $keyToIndexMapReflection = $yamlFlowMappingReflection->getProperty('keyToIndexMap');

        $format = $this->createStub(FlowCollectionFormat::class);
        new \ReflectionProperty(FlowCollectionFormat::class, 'hasBraces')->setValue($format, true);
        $yamlFlowMapping = new YamlFlowMapping([
            $fooKeyValuePair,
            $barKeyValuePair,
        ], format: $format);
        isset($yamlFlowMapping['foo']); // @phpstan-ignore expr.resultUnused
        $this->assertSame(['foo' => 0, 'bar' => 1], $keyToIndexMapReflection->getValue($yamlFlowMapping));

        $yamlFlowMapping->data = [$fooKeyValuePair];
        $this->assertNull($keyToIndexMapReflection->getValue($yamlFlowMapping));
    }

    public function testMethodMarkKeyToIndexMapAsOutdatedResetsKeyToIndexMap(): void
    {
        $fooKeyValuePair = $this->createMock(YamlFlowMappingKeyValuePair::class);
        $fooKeyValuePair->expects($this->exactly(2))->method(PropertyHook::get('key'))->willReturn('foo');
        $barKeyValuePair = $this->createMock(YamlFlowMappingKeyValuePair::class);
        $barKeyValuePair->expects($this->exactly(2))->method(PropertyHook::get('key'))->willReturn('bar');

        $yamlFlowMappingReflection = new \ReflectionClass(YamlFlowMapping::class);
        $keyToIndexMapReflection = $yamlFlowMappingReflection->getProperty('keyToIndexMap');

        $yamlFlowMapping = new YamlFlowMapping([
            $fooKeyValuePair,
            $barKeyValuePair,
        ]);

        $this->assertNull($keyToIndexMapReflection->getValue($yamlFlowMapping));

        isset($yamlFlowMapping['foo']); // @phpstan-ignore expr.resultUnused
        $this->assertSame(['foo' => 0, 'bar' => 1], $keyToIndexMapReflection->getValue($yamlFlowMapping));

        $yamlFlowMapping->markKeyToIndexMapAsOutdated();
        $this->assertNull($keyToIndexMapReflection->getValue($yamlFlowMapping));
    }

    public function testOffsetExistsBuildsKeyToIndexMap(): void
    {
        $fooKeyValuePair = $this->createMock(YamlFlowMappingKeyValuePair::class);
        $fooKeyValuePair->expects($this->exactly(2))->method(PropertyHook::get('key'))->willReturn('foo');
        $barKeyValuePair = $this->createMock(YamlFlowMappingKeyValuePair::class);
        $barKeyValuePair->expects($this->exactly(2))->method(PropertyHook::get('key'))->willReturn('bar');

        $yamlFlowMappingReflection = new \ReflectionClass(YamlFlowMapping::class);
        $keyToIndexMapReflection = $yamlFlowMappingReflection->getProperty('keyToIndexMap');

        $yamlFlowMapping = new YamlFlowMapping([
            $fooKeyValuePair,
            $barKeyValuePair,
        ]);

        $this->assertNull($keyToIndexMapReflection->getValue($yamlFlowMapping));

        $this->assertArrayHasKey('foo', $yamlFlowMapping);
        $this->assertArrayHasKey('bar', $yamlFlowMapping);
        $this->assertArrayNotHasKey('doesnotexist', $yamlFlowMapping);
        $this->assertSame(['foo' => 0, 'bar' => 1], $keyToIndexMapReflection->getValue($yamlFlowMapping));
    }

    public function testDuplicateKeysThrowError(): void
    {
        $firstKeyValuePair = $this->createStub(YamlFlowMappingKeyValuePair::class);
        $firstKeyValuePair->method(PropertyHook::get('key'))->willReturn('foo');
        $secondKeyValuePair = $this->createStub(YamlFlowMappingKeyValuePair::class);
        $secondKeyValuePair->method(PropertyHook::get('key'))->willReturn('foo');

        $yamlFlowMapping = new YamlFlowMapping([
            $firstKeyValuePair,
            $secondKeyValuePair,
        ]);

        $this->expectException(ParserException::class);
        $this->expectExceptionMessageIs('Duplicate key "foo" detected.');

        isset($yamlFlowMapping['foo']); // @phpstan-ignore expr.resultUnused
    }

    public function testOffsetExistsThrowsErrorOnWrongOffsetType(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs('YamlFlowMapping keys have to be either integers or strings.');

        $yamlFlowMapping = new YamlFlowMapping();
        $yamlFlowMapping[56.3]; // @phpstan-ignore expr.resultUnused,  offsetAccess.notFound
    }

    public function testIssetThrowsErrorOnWrongOffsetType(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs('YamlFlowMapping keys have to be either integers or strings.');

        $yamlFlowMapping = new YamlFlowMapping();
        isset($yamlFlowMapping[56.3]); // @phpstan-ignore expr.resultUnused, isset.offset
    }

    public function testOffsetSetThrowsErrorOnWrongOffsetType(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs('YamlFlowMapping keys have to be either integers or strings.');

        $yamlFlowMapping = new YamlFlowMapping();
        // @phpstan-ignore offsetAssign.dimType, offsetAssign.valueType
        $yamlFlowMapping[56.3] = $this->createStub(YamlNode::class);
    }

    public function testOffsetUnsetThrowsErrorOnWrongOffsetType(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs('YamlFlowMapping keys have to be either integers or strings.');

        $yamlFlowMapping = new YamlFlowMapping();
        unset($yamlFlowMapping[56.3]); // @phpstan-ignore unset.offset
    }

    public function testOffsetGetThrowsErrorOnInvalidOffset(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs('Unknown key "doesnotexist" in YamlFlowMapping with keys foo, bar.');

        $fooKeyValuePair = $this->createMock(YamlFlowMappingKeyValuePair::class);
        $fooKeyValuePair->expects($this->exactly(4))->method(PropertyHook::get('key'))->willReturn('foo');
        $barKeyValuePair = $this->createMock(YamlFlowMappingKeyValuePair::class);
        $barKeyValuePair->expects($this->exactly(4))->method(PropertyHook::get('key'))->willReturn('bar');

        $yamlFlowMapping = new YamlFlowMapping([
            $fooKeyValuePair,
            $barKeyValuePair,
        ]);

        $yamlFlowMapping['doesnotexist']; // @phpstan-ignore expr.resultUnused
    }

    public function testOffsetGetReturnsCorrectEntry(): void
    {
        $fooValue = $this->createStub(YamlNode::class);
        $fooKeyValuePair = $this->createMock(YamlFlowMappingKeyValuePair::class);
        $fooKeyValuePair->expects($this->exactly(2))->method(PropertyHook::get('key'))->willReturn('foo');
        $fooKeyValuePair->expects($this->once())->method(PropertyHook::get('value'))->willReturn($fooValue);

        $barValue = $this->createStub(YamlNode::class);
        $barKeyValuePair = $this->createMock(YamlFlowMappingKeyValuePair::class);
        $barKeyValuePair->expects($this->exactly(2))->method(PropertyHook::get('key'))->willReturn('bar');
        $barKeyValuePair->expects($this->once())->method(PropertyHook::get('value'))->willReturn($barValue);

        $yamlFlowMapping = new YamlFlowMapping([
            $fooKeyValuePair,
            $barKeyValuePair,
        ]);

        $this->assertSame($fooValue, $yamlFlowMapping['foo']);
        $this->assertSame($barValue, $yamlFlowMapping['bar']);
    }

    public function testAddingArrayValueViaShorthandThrowsError(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs('YamlFlowMapping requires setting a key when adding new key value pairs.');

        $yamlFlowMapping = new YamlFlowMapping();
        $yamlFlowMapping[] = $this->createStub(YamlNode::class); // @phpstan-ignore offsetAssign.valueType
    }

    public function testValueHasToBeAYamlNodeInstance(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs('YamlFlowMapping only allows YamlNodes as value.');

        $yamlFlowMapping = new YamlFlowMapping();
        $yamlFlowMapping['foo'] = 'bar'; // @phpstan-ignore offsetAssign.valueType
    }

    public function testOffsetSetUpdatesExistingValue(): void
    {
        $fooValue = $this->createStub(YamlNode::class);
        $fooKeyValuePair = $this->createMock(YamlFlowMappingKeyValuePair::class);
        $fooKeyValuePair->expects($this->exactly(2))->method(PropertyHook::get('key'))->willReturn('foo');
        $fooKeyValuePair->expects($this->never())->method(PropertyHook::set('key'));
        $fooKeyValuePair->expects($this->exactly(2))->method(PropertyHook::get('value'))->willReturn($fooValue);
        $fooKeyValuePair->expects($this->never())->method(PropertyHook::set('value'));

        $barValue1 = $this->createStub(YamlNode::class);
        $barValue2 = $this->createStub(YamlNode::class);
        $barKeyValuePair = $this->createMock(YamlFlowMappingKeyValuePair::class);
        $barKeyValuePair->expects($this->exactly(2))->method(PropertyHook::get('key'))->willReturn('bar');
        $barKeyValuePair->expects($this->never())->method(PropertyHook::set('key'));
        $barKeyValuePair->expects($this->exactly(2))->method(PropertyHook::get('value'))->willReturnOnConsecutiveCalls(
            $barValue1,
            $barValue2,
        );
        $barKeyValuePair->expects($this->once())->method(PropertyHook::set('value'))->with($barValue2);

        $yamlFlowMapping = new YamlFlowMapping([
            $fooKeyValuePair,
            $barKeyValuePair,
        ]);

        $this->assertSame($fooValue, $yamlFlowMapping['foo']);
        $this->assertSame($barValue1, $yamlFlowMapping['bar']);

        $yamlFlowMapping['bar'] = $barValue2; // @phpstan-ignore offsetAssign.valueType

        $this->assertSame($fooValue, $yamlFlowMapping['foo']);
        $this->assertSame($barValue2, $yamlFlowMapping['bar']);
    }

    public function testOffsetSetAddsNewValue(): void
    {
        $fooValue = $this->createStub(YamlNode::class);
        $fooKeyValuePair = $this->createMock(YamlFlowMappingKeyValuePair::class);
        $fooKeyValuePair->expects($this->exactly(4))->method(PropertyHook::get('key'))->willReturn('foo');
        $fooKeyValuePair->expects($this->never())->method(PropertyHook::set('key'));
        $fooKeyValuePair->expects($this->exactly(2))->method(PropertyHook::get('value'))->willReturn($fooValue);
        $fooKeyValuePair->expects($this->never())->method(PropertyHook::set('value'));

        $barValue = $this->createStub(YamlNode::class);
        $barKeyValuePair = $this->createMock(YamlFlowMappingKeyValuePair::class);
        $barKeyValuePair->expects($this->exactly(4))->method(PropertyHook::get('key'))->willReturn('bar');
        $barKeyValuePair->expects($this->never())->method(PropertyHook::set('key'));
        $barKeyValuePair->expects($this->exactly(2))->method(PropertyHook::get('value'))->willReturn($barValue);
        $barKeyValuePair->expects($this->never())->method(PropertyHook::set('value'));

        $newValue = $this->createStub(YamlNode::class);

        $format = $this->createStub(FlowCollectionFormat::class);
        new \ReflectionProperty(FlowCollectionFormat::class, 'hasBraces')->setValue($format, true);
        $yamlFlowMapping = new YamlFlowMapping([
            $fooKeyValuePair,
            $barKeyValuePair,
        ], format: $format);

        $this->assertCount(2, $yamlFlowMapping->data);
        $this->assertSame($fooValue, $yamlFlowMapping['foo']);
        $this->assertSame($barValue, $yamlFlowMapping['bar']);
        $this->assertArrayNotHasKey('anewkey', $yamlFlowMapping);

        $yamlFlowMapping['anewkey'] = $newValue; // @phpstan-ignore offsetAssign.valueType

        $this->assertCount(3, $yamlFlowMapping->data);
        $this->assertInstanceOf(YamlFlowMappingKeyValuePair::class, $yamlFlowMapping->data[2]);
        $this->assertSame($fooValue, $yamlFlowMapping['foo']);
        $this->assertSame($barValue, $yamlFlowMapping['bar']);
        $this->assertArrayHasKey('anewkey', $yamlFlowMapping);
        $this->assertSame($yamlFlowMapping['anewkey'], $newValue);
    }

    public function testRemovingInvalidOffsetThrowsError(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs('Unknown key "doesnotexist" in YamlFlowMapping with keys foo, bar.');

        $fooKeyValuePair = $this->createMock(YamlFlowMappingKeyValuePair::class);
        $fooKeyValuePair->expects($this->exactly(3))->method(PropertyHook::get('key'))->willReturn('foo');
        $barKeyValuePair = $this->createMock(YamlFlowMappingKeyValuePair::class);
        $barKeyValuePair->expects($this->exactly(3))->method(PropertyHook::get('key'))->willReturn('bar');

        $yamlFlowMapping = new YamlFlowMapping([
            $fooKeyValuePair,
            $barKeyValuePair,
        ]);

        unset($yamlFlowMapping['doesnotexist']);
    }

    public function testUnsetRemovesCorrectKeyValuePair(): void
    {
        $fooKeyValuePair = $this->createMock(YamlFlowMappingKeyValuePair::class);
        $fooKeyValuePair->expects($this->exactly(4))->method(PropertyHook::get('key'))->willReturn('foo');
        $barKeyValuePair = $this->createMock(YamlFlowMappingKeyValuePair::class);
        $barKeyValuePair->expects($this->exactly(2))->method(PropertyHook::get('key'))->willReturn('bar');
        $anotherKeyValuePair = $this->createMock(YamlFlowMappingKeyValuePair::class);
        $anotherKeyValuePair->expects($this->exactly(4))->method(PropertyHook::get('key'))->willReturn('another');

        $format = $this->createStub(FlowCollectionFormat::class);
        new \ReflectionProperty(FlowCollectionFormat::class, 'hasBraces')->setValue($format, true);
        $yamlFlowMapping = new YamlFlowMapping([
            $fooKeyValuePair,
            $barKeyValuePair,
            $anotherKeyValuePair,
        ], format: $format);

        $this->assertCount(3, $yamlFlowMapping);
        $this->assertArrayHasKey('foo', $yamlFlowMapping);
        $this->assertArrayHasKey('bar', $yamlFlowMapping);
        $this->assertArrayHasKey('another', $yamlFlowMapping);

        unset($yamlFlowMapping['bar']);

        $this->assertCount(2, $yamlFlowMapping);
        $this->assertArrayHasKey('foo', $yamlFlowMapping);
        $this->assertArrayHasKey('another', $yamlFlowMapping);
        $this->assertArrayNotHasKey('bar', $yamlFlowMapping);
    }

    public function testCount(): void
    {
        $format = $this->createStub(FlowCollectionFormat::class);
        new \ReflectionProperty(FlowCollectionFormat::class, 'hasBraces')->setValue($format, true);
        $yamlFlowMapping = new YamlFlowMapping(format: $format);

        $this->assertCount(0, $yamlFlowMapping);
        $this->assertCount(0, $yamlFlowMapping->data);

        $yamlFlowMapping['foo'] = $this->createStub(YamlNode::class); // @phpstan-ignore offsetAssign.valueType
        $yamlFlowMapping['bar'] = $this->createStub(YamlNode::class); // @phpstan-ignore offsetAssign.valueType

        $this->assertCount(2, $yamlFlowMapping);
        $this->assertCount(2, $yamlFlowMapping->data);
    }

    public function testIterator(): void
    {
        $format = $this->createStub(FlowCollectionFormat::class);
        new \ReflectionProperty(FlowCollectionFormat::class, 'hasBraces')->setValue($format, true);
        $yamlFlowMapping = new YamlFlowMapping(format: $format);
        $this->assertCount(0, iterator_to_array($yamlFlowMapping));

        $node1 = $this->createStub(YamlNode::class);
        $node2 = $this->createStub(YamlNode::class);

        $yamlFlowMapping['foo'] = $node1; // @phpstan-ignore offsetAssign.valueType
        $this->assertCount(1, iterator_to_array($yamlFlowMapping));
        $yamlFlowMapping['bar'] = $node2; // @phpstan-ignore offsetAssign.valueType
        $this->assertCount(2, iterator_to_array($yamlFlowMapping));

        $this->assertSame([
            'foo' => $node1,
            'bar' => $node2,
        ], iterator_to_array($yamlFlowMapping));
    }

    public function testChangingTheFormatMarksTheNodeAsChanged(): void
    {
        $format = $this->createStub(FlowCollectionFormat::class);
        $newFormat = $this->createStub(FlowCollectionFormat::class);
        $parent = $this->createStub(YamlNode::class);
        // The stub skips the constructor, so its own parent has to be initialized before markAsChanged() reads it
        new \ReflectionObject($parent)->getProperty('parent')->setRawValue($parent, null);

        $node = new YamlFlowMapping(format: $format, parent: $parent, yaml: $this->createStub(YamlReference::class));

        $this->assertSame($format, $node->format, 'The node should keep the format it was parsed with.');
        $this->assertFalse($node->wasChanged, 'A freshly parsed node is not changed.');

        $node->format = $newFormat;

        $this->assertSame($newFormat, $node->format, 'The node should carry the format it was given.');
        $this->assertTrue($node->wasChanged, 'Changing the format marks the node as changed.');
        $this->assertTrue($parent->wasChanged, 'Changing the format marks the parent as changed too.');
    }

    public function testAClosingCommentIsKeptWithoutMarkingTheNodeAsChanged(): void
    {
        $closingComment = new LineComment('done');

        $node = new YamlFlowMapping(closingComment: $closingComment);

        $this->assertSame(
            $closingComment,
            $node->closingComment,
            'The node should keep the closing comment it was parsed with.',
        );
        $this->assertFalse($node->wasChanged, 'A freshly parsed node is not changed.');
    }

    public function testSettingAClosingCommentMarksTheNodeAsChanged(): void
    {
        $closingComment = new LineComment('done');

        $node = new YamlFlowMapping();
        $this->assertNull($node->closingComment, 'A collection without a closing comment carries none.');

        $node->closingComment = $closingComment;

        $this->assertSame($closingComment, $node->closingComment, 'The node should carry the comment it was given.');
        $this->assertTrue($node->wasChanged, 'Setting a closing comment marks the node as changed.');
    }

    public function testAClosingCommentCanBeRemoved(): void
    {
        $closingComment = new LineComment('done');

        $node = new YamlFlowMapping(closingComment: $closingComment);

        $node->closingComment = null;

        $this->assertNull($node->closingComment, 'The closing comment should be gone.');
        $this->assertTrue($node->wasChanged, 'Removing the closing comment marks the node as changed.');
    }

    public function testAnAppendedPairIsWrittenInThePlainestSpellingThereIs(): void
    {
        $format = $this->createStub(FlowCollectionFormat::class);
        new \ReflectionProperty(FlowCollectionFormat::class, 'hasBraces')->setValue($format, true);
        $yamlFlowMapping = new YamlFlowMapping(format: $format);

        $yamlFlowMapping['a'] = $this->createStub(YamlNode::class); // @phpstan-ignore offsetAssign.valueType
        $yamlFlowMapping['b'] = $this->createStub(YamlNode::class); // @phpstan-ignore offsetAssign.valueType

        $this->assertSame(
            StringType::PLAIN,
            $yamlFlowMapping->data[0]->format->keyType,
            'An added key is written without quotes, so its colon can not be glued on.',
        );
        $this->assertNull(
            $yamlFlowMapping->data[0]->format->spacesBefore,
            'The first pair of a collection writes the usual spacing, which is no space behind the opener.',
        );
        $this->assertNull(
            $yamlFlowMapping->data[1]->format->spacesBefore,
            'Every pair behind it writes the usual spacing, which is one space behind a comma.',
        );
        $this->assertNull(
            $yamlFlowMapping->data[1]->format->spacesBeforeValue,
            'And its value writes the usual spacing behind the colon as well.',
        );
        $this->assertNull(
            $yamlFlowMapping->data[1]->format->spacesBeforeColon,
            'The usual spacing puts nothing between the key and the colon.',
        );
    }

    public function testDataOnlyIsItsKeysWithThePlainDataOfTheirValues(): void
    {
        $fooValue = $this->createMock(YamlNode::class);
        $fooValue->expects($this->once())->method(PropertyHook::get('dataOnly'))->willReturn('bar');
        $fooKeyValuePair = $this->createMock(YamlFlowMappingKeyValuePair::class);
        $fooKeyValuePair->expects($this->exactly(2))->method(PropertyHook::get('key'))->willReturn('foo');
        $fooKeyValuePair->expects($this->once())->method(PropertyHook::get('value'))->willReturn($fooValue);

        $nestedValue = $this->createMock(YamlNode::class);
        $nestedValue->expects($this->once())->method(PropertyHook::get('dataOnly'))->willReturn(['deep' => true]);
        $nestedKeyValuePair = $this->createMock(YamlFlowMappingKeyValuePair::class);
        $nestedKeyValuePair->expects($this->exactly(2))->method(PropertyHook::get('key'))->willReturn(39);
        $nestedKeyValuePair->expects($this->once())->method(PropertyHook::get('value'))->willReturn($nestedValue);

        $format = $this->createStub(FlowCollectionFormat::class);
        $yamlFlowMapping = new YamlFlowMapping(
            [$fooKeyValuePair, $nestedKeyValuePair],
            format: $format,
            yaml: $this->createStub(YamlReference::class),
        );

        $this->assertSame(
            ['foo' => 'bar', 39 => ['deep' => true]],
            $yamlFlowMapping->dataOnly,
            'The pairs should come out keyed and in order, with an integer key kept an integer.',
        );
    }

    public function testAMergedKeyIsReadLikeAnOwnKey(): void
    {
        $ownValue = $this->createStub(YamlNode::class);
        $ownPair = $this->createStub(YamlFlowMappingKeyValuePair::class);
        $ownPair->method(PropertyHook::get('key'))->willReturn('own');
        $ownPair->method(PropertyHook::get('value'))->willReturn($ownValue);

        $mergedValue = $this->createStub(YamlNode::class);
        $collection = $this->createStub(YamlMapping::class);
        $collection->method('getIterator')->willReturn(new \ArrayIterator(['merged' => $mergedValue]));
        $mergeKey = $this->createStub(YamlFlowMappingMergeKey::class);
        $mergeKey->method(PropertyHook::get('mergedCollections'))->willReturn([$collection]);

        $yamlFlowMapping = new YamlFlowMapping([$ownPair, $mergeKey]);

        $this->assertTrue(isset($yamlFlowMapping['merged']), 'A merged key should exist in the mapping.');
        $this->assertSame($mergedValue, $yamlFlowMapping['merged'], 'A merged key should hand out the merged value.');
        $this->assertSame($ownValue, $yamlFlowMapping['own'], 'An own key should still hand out its own value.');
        $this->assertCount(2, $yamlFlowMapping, 'The count should include the merged key.');
        $this->assertSame(
            ['own', 'merged'],
            iterator_to_array($yamlFlowMapping->keys),
            'The keys should include the merged key.',
        );
        $this->assertSame(
            ['own' => $ownValue, 'merged' => $mergedValue],
            iterator_to_array($yamlFlowMapping),
            'Iterating should hand out the merged key as well.',
        );
    }

    public function testAnOwnKeyBehindAMergeKeyKeepsThePlaceOfTheMergedKey(): void
    {
        $firstValue = $this->createStub(YamlNode::class);
        $firstPair = $this->createStub(YamlFlowMappingKeyValuePair::class);
        $firstPair->method(PropertyHook::get('key'))->willReturn('first');
        $firstPair->method(PropertyHook::get('value'))->willReturn($firstValue);

        $mergedValue = $this->createStub(YamlNode::class);
        $collection = $this->createStub(YamlMapping::class);
        $collection->method('getIterator')->willReturn(new \ArrayIterator([
            'merged' => $mergedValue,
            'overridden' => $this->createStub(YamlNode::class),
        ]));
        $mergeKey = $this->createStub(YamlFlowMappingMergeKey::class);
        $mergeKey->method(PropertyHook::get('mergedCollections'))->willReturn([$collection]);

        $ownValue = $this->createStub(YamlNode::class);
        $ownPair = $this->createStub(YamlFlowMappingKeyValuePair::class);
        $ownPair->method(PropertyHook::get('key'))->willReturn('overridden');
        $ownPair->method(PropertyHook::get('value'))->willReturn($ownValue);

        $yamlFlowMapping = new YamlFlowMapping([$firstPair, $mergeKey, $ownPair]);

        $this->assertSame($ownValue, $yamlFlowMapping['overridden'], 'An own key should win over a merged key.');
        $this->assertSame(
            ['first' => $firstValue, 'merged' => $mergedValue, 'overridden' => $ownValue],
            iterator_to_array($yamlFlowMapping),
            'The own key should sit where the merge key put it first, as in Symfony.',
        );
    }

    public function testAnOwnKeyBehindAMergeKeyIsRead(): void
    {
        $mergedValue = $this->createStub(YamlNode::class);
        $collection = $this->createStub(YamlMapping::class);
        $collection->method('getIterator')->willReturn(new \ArrayIterator(['merged' => $mergedValue]));
        $mergeKey = $this->createStub(YamlFlowMappingMergeKey::class);
        $mergeKey->method(PropertyHook::get('mergedCollections'))->willReturn([$collection]);

        $ownValue = $this->createStub(YamlNode::class);
        $ownPair = $this->createStub(YamlFlowMappingKeyValuePair::class);
        $ownPair->method(PropertyHook::get('key'))->willReturn('own');
        $ownPair->method(PropertyHook::get('value'))->willReturn($ownValue);

        $yamlFlowMapping = new YamlFlowMapping([$mergeKey, $ownPair]);

        $this->assertSame(
            ['merged' => $mergedValue, 'own' => $ownValue],
            iterator_to_array($yamlFlowMapping),
            'An own key behind a merge key should be read as well.',
        );
    }

    public function testAnOwnKeyInFrontOfAMergeKeyKeepsItsPlace(): void
    {
        $ownValue = $this->createStub(YamlNode::class);
        $ownPair = $this->createStub(YamlFlowMappingKeyValuePair::class);
        $ownPair->method(PropertyHook::get('key'))->willReturn('overridden');
        $ownPair->method(PropertyHook::get('value'))->willReturn($ownValue);

        $mergedValue = $this->createStub(YamlNode::class);
        $collection = $this->createStub(YamlMapping::class);
        $collection->method('getIterator')->willReturn(new \ArrayIterator([
            'merged' => $mergedValue,
            'overridden' => $this->createStub(YamlNode::class),
        ]));
        $mergeKey = $this->createStub(YamlFlowMappingMergeKey::class);
        $mergeKey->method(PropertyHook::get('mergedCollections'))->willReturn([$collection]);

        $yamlFlowMapping = new YamlFlowMapping([$ownPair, $mergeKey]);

        $this->assertSame(
            ['overridden' => $ownValue, 'merged' => $mergedValue],
            iterator_to_array($yamlFlowMapping),
            'An own key in front of the merge key should win and keep its own place.',
        );
    }

    public function testTheFirstMergedCollectionWins(): void
    {
        $firstValue = $this->createStub(YamlNode::class);
        $firstCollection = $this->createStub(YamlMapping::class);
        $firstCollection->method('getIterator')->willReturn(new \ArrayIterator(['x' => $firstValue]));
        $secondCollection = $this->createStub(YamlFlowMapping::class);
        $secondCollection->method('getIterator')->willReturn(new \ArrayIterator([
            'x' => $this->createStub(YamlNode::class),
        ]));
        $mergeKey = $this->createStub(YamlFlowMappingMergeKey::class);
        $mergeKey->method(PropertyHook::get('mergedCollections'))->willReturn([$firstCollection, $secondCollection]);

        $yamlFlowMapping = new YamlFlowMapping([$mergeKey]);

        $this->assertSame(
            ['x' => $firstValue],
            iterator_to_array($yamlFlowMapping),
            'A key in more than one merged collection should take the value of the first one.',
        );
    }

    public function testSettingAMergedKeyChangesTheCollectionItComesFrom(): void
    {
        $ownPair = $this->createStub(YamlFlowMappingKeyValuePair::class);
        $ownPair->method(PropertyHook::get('key'))->willReturn('own');

        $newValue = $this->createStub(YamlNode::class);
        $firstCollection = $this->createMock(YamlMapping::class);
        $firstCollection->expects($this->once())->method('offsetExists')->with('merged')->willReturn(false);
        $firstCollection->method('getIterator')->willReturn(new \ArrayIterator([]));
        $secondCollection = $this->createMock(YamlFlowMapping::class);
        $secondCollection->expects($this->once())->method('offsetExists')->with('merged')->willReturn(true);
        $secondCollection->expects($this->once())->method('offsetSet')->with('merged', $newValue);
        $secondCollection->method('getIterator')->willReturn(new \ArrayIterator([
            'merged' => $this->createStub(YamlNode::class),
        ]));
        $thirdCollection = $this->createMock(YamlMapping::class);
        $thirdCollection->expects($this->never())->method('offsetExists');
        $thirdCollection->expects($this->never())->method('offsetSet');
        $mergeKey = $this->createStub(YamlFlowMappingMergeKey::class);
        $mergeKey->method(PropertyHook::get('mergedCollections'))->willReturn([
            $firstCollection,
            $secondCollection,
            $thirdCollection,
        ]);

        $yamlFlowMapping = new YamlFlowMapping([$ownPair, $mergeKey]);
        $yamlFlowMapping['merged'] = $newValue; // @phpstan-ignore offsetAssign.valueType

        $this->assertSame([$ownPair, $mergeKey], $yamlFlowMapping->data, 'Setting a merged key should not add a pair.');
        $this->assertFalse($yamlFlowMapping->wasChanged, 'Only the collection the key comes from should change.');
    }

    public function testSettingAMergedIndexChangesTheSequenceItComesFrom(): void
    {
        $newValue = $this->createStub(YamlNode::class);
        $sequence = $this->createMock(YamlSequence::class);
        $sequence->expects($this->once())->method('offsetExists')->with(1)->willReturn(true);
        $sequence->expects($this->once())->method('offsetSet')->with(1, $newValue);
        $mergeKey = $this->createStub(YamlFlowMappingMergeKey::class);
        $mergeKey->method(PropertyHook::get('mergedCollections'))->willReturn([$sequence]);

        $yamlFlowMapping = new YamlFlowMapping([$mergeKey]);
        $yamlFlowMapping[1] = $newValue; // @phpstan-ignore offsetAssign.valueType

        $this->assertSame([$mergeKey], $yamlFlowMapping->data, 'Setting a merged index should not add a pair.');
    }

    /**
     * @param class-string<YamlFlowSequence|YamlSequence> $class
     */
    #[DataProvider('provideASequenceIsNotAskedForAStringKeyCases')]
    public function testASequenceIsNotAskedForAStringKey(string $class): void
    {
        $sequence = $this->createMock($class);
        $sequence->expects($this->never())->method('offsetExists');
        $sequence->method('getIterator')->willReturn(new \ArrayIterator([]));
        $mergeKey = $this->createStub(YamlFlowMappingMergeKey::class);
        $mergeKey->method(PropertyHook::get('mergedCollections'))->willReturn([$sequence]);

        $format = $this->createStub(FlowCollectionFormat::class);
        new \ReflectionProperty(FlowCollectionFormat::class, 'hasBraces')->setValue($format, true);
        $yamlFlowMapping = new YamlFlowMapping([$mergeKey], format: $format);
        $yamlFlowMapping['new'] = $this->createStub(YamlNode::class); // @phpstan-ignore offsetAssign.valueType

        $this->assertCount(2, $yamlFlowMapping->data, 'A string key no sequence can hold should be added as a pair.');
        $this->assertInstanceOf(YamlFlowMappingKeyValuePair::class, $yamlFlowMapping->data[1]);
    }

    /**
     * @return iterable<string, array{class: class-string<YamlFlowSequence|YamlSequence>}>
     */
    public static function provideASequenceIsNotAskedForAStringKeyCases(): iterable
    {
        yield 'block sequence' => [
            'class' => YamlSequence::class,
        ];

        yield 'flow sequence' => [
            'class' => YamlFlowSequence::class,
        ];
    }

    public function testUnsettingAMergedKeyRemovesItFromTheCollectionItComesFrom(): void
    {
        $collection = $this->createMock(YamlMapping::class);
        $collection->expects($this->once())->method('offsetExists')->with('merged')->willReturn(true);
        $collection->expects($this->once())->method('offsetUnset')->with('merged');
        $mergeKey = $this->createStub(YamlFlowMappingMergeKey::class);
        $mergeKey->method(PropertyHook::get('mergedCollections'))->willReturn([$collection]);

        $yamlFlowMapping = new YamlFlowMapping([$mergeKey]);
        unset($yamlFlowMapping['merged']);

        $this->assertSame([$mergeKey], $yamlFlowMapping->data, 'Unsetting a merged key should keep the merge key.');
    }

    public function testUnsettingAnOwnKeyBehindAMergeKeyRemovesItsPair(): void
    {
        $mergeKey = $this->createStub(YamlFlowMappingMergeKey::class);
        $mergeKey->method(PropertyHook::get('mergedCollections'))->willReturn([]);
        $ownPair = $this->createStub(YamlFlowMappingKeyValuePair::class);
        $ownPair->method(PropertyHook::get('key'))->willReturn('own');

        $format = $this->createStub(FlowCollectionFormat::class);
        new \ReflectionProperty(FlowCollectionFormat::class, 'hasBraces')->setValue($format, true);

        $yamlFlowMapping = new YamlFlowMapping([$mergeKey, $ownPair], format: $format);
        unset($yamlFlowMapping['own']);

        $this->assertSame(
            [$mergeKey],
            $yamlFlowMapping->data,
            'Unsetting an own key behind a merge key should remove its pair.',
        );
    }

    public function testReadingAnUnknownKeyListsTheMergedKeys(): void
    {
        $collection = $this->createStub(YamlMapping::class);
        $collection->method('getIterator')->willReturn(new \ArrayIterator([
            'merged' => $this->createStub(YamlNode::class),
        ]));
        $mergeKey = $this->createStub(YamlFlowMappingMergeKey::class);
        $mergeKey->method(PropertyHook::get('mergedCollections'))->willReturn([$collection]);

        $yamlFlowMapping = new YamlFlowMapping([$mergeKey]);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs('Unknown key "doesnotexist" in YamlFlowMapping with keys merged.');

        $yamlFlowMapping['doesnotexist']; // @phpstan-ignore expr.resultUnused
    }

    public function testUnsettingAnUnknownKeyListsTheMergedKeys(): void
    {
        $collection = $this->createStub(YamlMapping::class);
        $collection->method('getIterator')->willReturn(new \ArrayIterator([
            'merged' => $this->createStub(YamlNode::class),
        ]));
        $mergeKey = $this->createStub(YamlFlowMappingMergeKey::class);
        $mergeKey->method(PropertyHook::get('mergedCollections'))->willReturn([$collection]);

        $yamlFlowMapping = new YamlFlowMapping([$mergeKey]);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs('Unknown key "doesnotexist" in YamlFlowMapping with keys merged.');

        unset($yamlFlowMapping['doesnotexist']);
    }

    public function testADuplicateKeyBehindAMergeKeyThrowsError(): void
    {
        $firstPair = $this->createStub(YamlFlowMappingKeyValuePair::class);
        $firstPair->method(PropertyHook::get('key'))->willReturn('z');
        $mergeKey = $this->createStub(YamlFlowMappingMergeKey::class);
        $lastPair = $this->createStub(YamlFlowMappingKeyValuePair::class);
        $lastPair->method(PropertyHook::get('key'))->willReturn('z');

        $yamlFlowMapping = new YamlFlowMapping([$firstPair, $mergeKey, $lastPair]);

        $this->expectException(ParserException::class);
        $this->expectExceptionMessageIs('Duplicate key "z" detected.');

        isset($yamlFlowMapping['z']); // @phpstan-ignore expr.resultUnused
    }

    public function testADuplicateKeyInFrontOfAMergeKeyThrowsError(): void
    {
        $firstPair = $this->createStub(YamlFlowMappingKeyValuePair::class);
        $firstPair->method(PropertyHook::get('key'))->willReturn('z');
        $secondPair = $this->createStub(YamlFlowMappingKeyValuePair::class);
        $secondPair->method(PropertyHook::get('key'))->willReturn('z');

        $yamlFlowMapping = new YamlFlowMapping([
            $firstPair,
            $secondPair,
            $this->createStub(YamlFlowMappingMergeKey::class),
        ]);

        $this->expectException(ParserException::class);
        $this->expectExceptionMessageIs('Duplicate key "z" detected.');

        isset($yamlFlowMapping['z']); // @phpstan-ignore expr.resultUnused
    }

    public function testASecondMergeKeyThrowsError(): void
    {
        $firstMergeKey = $this->createStub(YamlFlowMappingMergeKey::class);
        $secondMergeKey = $this->createStub(YamlFlowMappingMergeKey::class);

        $yamlFlowMapping = new YamlFlowMapping([$firstMergeKey, $secondMergeKey]);

        $this->expectException(ParserException::class);
        $this->expectExceptionMessageIs(
            'A mapping can hold only one merge key. Use a sequence to merge more than one collection, '
            .'as in `<<: [*a, *b]`.',
        );

        isset($yamlFlowMapping['x']); // @phpstan-ignore expr.resultUnused
    }

    public function testIteratingADuplicateKeyThrowsError(): void
    {
        $firstPair = $this->createStub(YamlFlowMappingKeyValuePair::class);
        $firstPair->method(PropertyHook::get('key'))->willReturn('z');
        $secondPair = $this->createStub(YamlFlowMappingKeyValuePair::class);
        $secondPair->method(PropertyHook::get('key'))->willReturn('z');

        $yamlFlowMapping = new YamlFlowMapping([$firstPair, $secondPair]);

        $this->expectException(ParserException::class);
        $this->expectExceptionMessageIs('Duplicate key "z" detected.');

        iterator_to_array($yamlFlowMapping);
    }

    public function testCountingADuplicateKeyThrowsError(): void
    {
        $firstPair = $this->createStub(YamlFlowMappingKeyValuePair::class);
        $firstPair->method(PropertyHook::get('key'))->willReturn('z');
        $secondPair = $this->createStub(YamlFlowMappingKeyValuePair::class);
        $secondPair->method(PropertyHook::get('key'))->willReturn('z');

        $yamlFlowMapping = new YamlFlowMapping([$firstPair, $secondPair]);

        $this->expectException(ParserException::class);
        $this->expectExceptionMessageIs('Duplicate key "z" detected.');

        \count($yamlFlowMapping); // @phpstan-ignore function.resultUnused
    }

    public function testAMappingThatMergesItselfThrowsError(): void
    {
        $mergeKey = $this->createStub(YamlFlowMappingMergeKey::class);
        $yamlFlowMapping = new YamlFlowMapping([$mergeKey]);
        $mergeKey->method(PropertyHook::get('mergedCollections'))->willReturn([$yamlFlowMapping]);

        $this->expectException(ParserException::class);
        $this->expectExceptionMessageIs('Circular reference detected. The mapping merges itself.');

        iterator_to_array($yamlFlowMapping);
    }

    public function testAMappingCanBeIteratedInsideALoopOverItself(): void
    {
        $value = $this->createStub(YamlNode::class);
        $collection = $this->createStub(YamlMapping::class);
        $collection->method('getIterator')->willReturn(new \ArrayIterator(['merged' => $value]));
        $mergeKey = $this->createStub(YamlFlowMappingMergeKey::class);
        $mergeKey->method(PropertyHook::get('mergedCollections'))->willReturn([$collection]);

        $yamlFlowMapping = new YamlFlowMapping([$mergeKey]);

        $pairs = [];
        foreach ($yamlFlowMapping as $outerKey => $outerValue) {
            foreach ($yamlFlowMapping as $innerKey => $innerValue) {
                $pairs[] = [$outerKey, $innerKey];
            }
        }

        $this->assertSame(
            [['merged', 'merged']],
            $pairs,
            'A nested loop over the same mapping is no circular reference.',
        );
    }

    /**
     * @param list<YamlFlowMappingKeyValuePair> $pairs
     */
    #[DataProvider('provideABracelessMappingGetsBracesWhenItHoldsAnythingButOnePairCases')]
    public function testABracelessMappingGetsBracesWhenItHoldsAnythingButOnePair(array $pairs): void
    {
        $bracedFormat = $this->createStub(FlowCollectionFormat::class);
        $format = $this->createMock(FlowCollectionFormat::class);
        new \ReflectionProperty(FlowCollectionFormat::class, 'hasBraces')->setValue($format, false);
        $format->expects($this->once())->method('asBraced')->willReturn($bracedFormat);

        $yamlFlowMapping = new YamlFlowMapping(
            [$this->createStub(YamlFlowMappingKeyValuePair::class)],
            format: $format,
        );
        $yamlFlowMapping->data = $pairs;

        $this->assertSame(
            $bracedFormat,
            $yamlFlowMapping->format,
            'Without braces, the pairs would read back as one mapping each, and no pair as no mapping at all.',
        );
    }

    /**
     * @return iterable<string, array{pairs: list<YamlFlowMappingKeyValuePair>}>
     */
    public static function provideABracelessMappingGetsBracesWhenItHoldsAnythingButOnePairCases(): iterable
    {
        yield 'two pairs' => ['pairs' => [
            self::createStub(YamlFlowMappingKeyValuePair::class),
            self::createStub(YamlFlowMappingKeyValuePair::class),
        ]];

        yield 'no pair' => [
            'pairs' => [],
        ];
    }

    public function testAMappingBuiltInCodeLeavesItsParentUnchanged(): void
    {
        $parent = $this->createStub(YamlNode::class);
        new \ReflectionProperty(YamlNode::class, 'parent')->setValue($parent, null);

        $yamlFlowMapping = new YamlFlowMapping(format: new FlowCollectionFormat()->asBraceless(), parent: $parent);

        $this->assertTrue($yamlFlowMapping->format->hasBraces, 'An empty mapping should get braces.');
        $this->assertFalse($parent->wasChanged, 'Fitting the format should not mark the parent as changed.');
    }

    #[DataProvider('provideTheBracesAreKeptAsTheyAreCases')]
    public function testTheBracesAreKeptAsTheyAre(bool $hasBraces, int $pairCount): void
    {
        $format = $this->createMock(FlowCollectionFormat::class);
        new \ReflectionProperty(FlowCollectionFormat::class, 'hasBraces')->setValue($format, $hasBraces);
        $format->expects($this->never())->method('asBraced');

        $yamlFlowMapping = new YamlFlowMapping(format: $format, yaml: $this->createStub(YamlReference::class));
        $yamlFlowMapping->data = array_fill(0, $pairCount, $this->createStub(YamlFlowMappingKeyValuePair::class));

        $this->assertSame($format, $yamlFlowMapping->format, 'The format should be kept as it is.');
    }

    /**
     * @return iterable<string, array{hasBraces: bool, pairCount: int}>
     */
    public static function provideTheBracesAreKeptAsTheyAreCases(): iterable
    {
        yield 'single pair without braces' => [
            'hasBraces' => false,
            'pairCount' => 1,
        ];

        yield 'two pairs with braces' => [
            'hasBraces' => true,
            'pairCount' => 2,
        ];
    }

    public function testSettingTheDataMakesTheNodeTheParentOfEveryEntry(): void
    {
        $format = $this->createStub(FlowCollectionFormat::class);
        new \ReflectionProperty(FlowCollectionFormat::class, 'hasBraces')->setValue($format, true);
        $node = new YamlFlowMapping(format: $format);
        $entry = $this->createStub(YamlFlowMappingKeyValuePair::class);

        $node->data = [$entry];

        $this->assertSame($node, $entry->parent, 'The node should become the parent of every new entry.');
    }

    /**
     * @param list<?int> $order
     * @param list<bool> $expectedChanged
     */
    #[DataProvider('provideAnEntryThatMovesNextToABraceOrAwayFromOneIsMarkedAsChangedCases')]
    public function testAnEntryThatMovesNextToABraceOrAwayFromOneIsMarkedAsChanged(
        array $order,
        array $expectedChanged,
    ): void {
        $entries = [
            $this->createStub(YamlFlowMappingKeyValuePair::class),
            $this->createStub(YamlFlowMappingKeyValuePair::class),
            $this->createStub(YamlFlowMappingKeyValuePair::class),
        ];
        $newEntry = $this->createStub(YamlFlowMappingKeyValuePair::class);
        $node = new YamlFlowMapping($entries);

        $node->data = array_map(
            static fn (?int $index): YamlFlowMappingKeyValuePair => $index === null ? $newEntry : $entries[$index],
            $order,
        );

        $this->assertSame(
            $expectedChanged,
            array_map(static fn (YamlFlowMappingKeyValuePair $entry): bool => $entry->wasChanged, $entries),
            'Only an entry that moves next to a brace or away from one should be marked as changed.',
        );
    }

    /**
     * @return iterable<string, array{order: list<?int>, expectedChanged: list<bool>}>
     */
    public static function provideAnEntryThatMovesNextToABraceOrAwayFromOneIsMarkedAsChangedCases(): iterable
    {
        yield 'same order' => [
            'order' => [0, 1, 2],
            'expectedChanged' => [false, false, false],
        ];

        yield 'first entry removed' => [
            'order' => [1, 2],
            'expectedChanged' => [false, true, false],
        ];

        yield 'middle entry removed' => [
            'order' => [0, 2],
            'expectedChanged' => [false, false, false],
        ];

        yield 'last entry removed' => [
            'order' => [0, 1],
            'expectedChanged' => [false, true, false],
        ];

        yield 'entry inserted in front' => [
            'order' => [null, 0, 1, 2],
            'expectedChanged' => [true, false, false],
        ];

        yield 'entry appended' => [
            'order' => [0, 1, 2, null],
            'expectedChanged' => [false, false, true],
        ];

        yield 'first and last entry swapped' => [
            'order' => [2, 1, 0],
            'expectedChanged' => [true, false, true],
        ];
    }

    public function testAnAppendedValueGetsItsNewEntryAsParent(): void
    {
        $format = $this->createStub(FlowCollectionFormat::class);
        new \ReflectionProperty(FlowCollectionFormat::class, 'hasBraces')->setValue($format, true);
        $node = new YamlFlowMapping(format: $format);
        $value = $this->createStub(YamlNode::class);

        $node['a'] = $value; // @phpstan-ignore offsetAssign.valueType

        $this->assertSame($node->data[0], $value->parent, 'The value should get the new entry as its parent.');
        $this->assertInstanceOf(YamlFlowMappingKeyValuePair::class, $value->parent);
    }

    /**
     * @param class-string<YamlNode<mixed>> $parentClass
     */
    #[DataProvider('provideABracelessMappingMovedOutOfAFlowSequenceGetsBracesCases')]
    public function testABracelessMappingMovedOutOfAFlowSequenceGetsBraces(string $parentClass): void
    {
        $parent = $this->createStub($parentClass);
        new \ReflectionProperty(YamlNode::class, 'parent')->setValue($parent, null);
        $bracedFormat = $this->createStub(FlowCollectionFormat::class);
        $format = $this->createMock(FlowCollectionFormat::class);
        new \ReflectionProperty(FlowCollectionFormat::class, 'hasBraces')->setValue($format, false);
        $format->expects($this->once())->method('asBraced')->willReturn($bracedFormat);

        $yamlFlowMapping = new YamlFlowMapping(
            [$this->createStub(YamlFlowMappingKeyValuePair::class)],
            format: $format,
        );
        new \ReflectionProperty(YamlNode::class, 'parent')->setValue($yamlFlowMapping, $parent);
        new \ReflectionMethod($yamlFlowMapping, 'onParentChanged')->invoke($yamlFlowMapping);

        $this->assertSame(
            $bracedFormat,
            $yamlFlowMapping->format,
            'Only an entry of a flow sequence can hold a mapping without braces.',
        );
        $this->assertTrue($yamlFlowMapping->wasChanged, 'A mapping that gets braces is changed.');
    }

    /**
     * @return iterable<string, array{parentClass: class-string<YamlNode<mixed>>}>
     */
    public static function provideABracelessMappingMovedOutOfAFlowSequenceGetsBracesCases(): iterable
    {
        yield 'block mapping' => [
            'parentClass' => YamlMappingKeyValuePair::class,
        ];

        yield 'block sequence' => [
            'parentClass' => YamlSequenceItem::class,
        ];

        yield 'flow mapping' => [
            'parentClass' => YamlFlowMappingKeyValuePair::class,
        ];

        yield 'document' => [
            'parentClass' => YamlDocument::class,
        ];
    }

    public function testABracelessMappingMovedIntoAnotherFlowSequenceKeepsItsFormat(): void
    {
        $item = $this->createStub(YamlFlowSequenceItem::class);
        new \ReflectionProperty(YamlNode::class, 'parent')->setValue($item, null);
        $format = $this->createMock(FlowCollectionFormat::class);
        new \ReflectionProperty(FlowCollectionFormat::class, 'hasBraces')->setValue($format, false);
        $format->expects($this->never())->method('asBraced');

        $yamlFlowMapping = new YamlFlowMapping(
            [$this->createStub(YamlFlowMappingKeyValuePair::class)],
            format: $format,
        );
        new \ReflectionProperty(YamlNode::class, 'parent')->setValue($yamlFlowMapping, $item);
        new \ReflectionMethod($yamlFlowMapping, 'onParentChanged')->invoke($yamlFlowMapping);

        $this->assertSame($format, $yamlFlowMapping->format, 'An entry of a flow sequence reads `[a: b]` back.');
        $this->assertFalse($yamlFlowMapping->wasChanged, 'A mapping that keeps its format is not changed.');
    }

    public function testABracedMappingKeepsItsFormatWhenItMoves(): void
    {
        $pair = $this->createStub(YamlMappingKeyValuePair::class);
        new \ReflectionProperty(YamlNode::class, 'parent')->setValue($pair, null);
        $format = $this->createMock(FlowCollectionFormat::class);
        new \ReflectionProperty(FlowCollectionFormat::class, 'hasBraces')->setValue($format, true);
        $format->expects($this->never())->method('asBraced');

        $yamlFlowMapping = new YamlFlowMapping(format: $format);
        new \ReflectionProperty(YamlNode::class, 'parent')->setValue($yamlFlowMapping, $pair);
        new \ReflectionMethod($yamlFlowMapping, 'onParentChanged')->invoke($yamlFlowMapping);

        $this->assertSame($format, $yamlFlowMapping->format, 'A mapping with braces fits below every parent.');
        $this->assertFalse($yamlFlowMapping->wasChanged, 'A mapping that keeps its format is not changed.');
    }

    public function testAFormatOfAnotherClassThrows(): void
    {
        $node = new YamlFlowMapping(
            format: $this->createStub(FlowCollectionFormat::class),
            yaml: $this->createStub(YamlReference::class),
        );

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs('YamlFlowMapping format must be a FlowCollectionFormat.');

        $node->format = new \stdClass();
    }

    public function testAnAliasKeyIsLookedUpAgainOnEveryAccess(): void
    {
        $referencedKey = 'x';
        $pair = $this->createStub(YamlFlowMappingKeyValuePair::class);
        $pair->method(PropertyHook::get('key'))->willReturnCallback(
            static function () use (&$referencedKey): string {
                return $referencedKey;
            },
        );
        $pair->method(PropertyHook::get('keyAlias'))->willReturn($this->createStub(YamlAlias::class));
        $mapping = new YamlFlowMapping([$pair], format: $this->createStub(FlowCollectionFormat::class));

        $this->assertTrue(isset($mapping['x']), 'The key should be the key the alias references.');

        $referencedKey = 'y';

        $this->assertTrue(isset($mapping['y']), 'An edit of the node behind the alias should change the key.');
        $this->assertFalse($mapping->offsetExists('x'), 'The old key should be gone.');
    }

    public function testAnAliasKeyThatBecomesADuplicateThrowsError(): void
    {
        $referencedKey = 'x';
        $plainPair = $this->createStub(YamlFlowMappingKeyValuePair::class);
        $plainPair->method(PropertyHook::get('key'))->willReturn('a');
        $aliasPair = $this->createStub(YamlFlowMappingKeyValuePair::class);
        $aliasPair->method(PropertyHook::get('key'))->willReturnCallback(
            static function () use (&$referencedKey): string {
                return $referencedKey;
            },
        );
        $aliasPair->method(PropertyHook::get('keyAlias'))->willReturn($this->createStub(YamlAlias::class));
        $mapping = new YamlFlowMapping(
            [$plainPair, $aliasPair],
            format: $this->createStub(FlowCollectionFormat::class),
        );
        isset($mapping['x']); // @phpstan-ignore expr.resultUnused

        $referencedKey = 'a';

        $this->expectException(ParserException::class);
        $this->expectExceptionMessageIs('Duplicate key "a" detected.');

        isset($mapping['a']); // @phpstan-ignore expr.resultUnused
    }
}
