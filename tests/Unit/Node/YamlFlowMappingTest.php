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
use YamlSurgeon\Node\Comment;
use YamlSurgeon\Node\YamlFlowMapping;
use YamlSurgeon\Node\YamlFlowMappingKeyValuePair;
use YamlSurgeon\Node\YamlNode;

/**
 * @internal
 */
#[CoversClass(YamlFlowMapping::class)]
#[UsesClass(Comment::class)]
#[UsesClass(ParserException::class)]
#[UsesClass(YamlFlowMappingKeyValuePair::class)]
#[UsesClass(FlowMappingKeyValuePairFormat::class)]
final class YamlFlowMappingTest extends TestCase
{
    public function testValidDataGetsAccepted(): void
    {
        $keyValuePairs = [
            $this->createStub(YamlFlowMappingKeyValuePair::class),
            $this->createStub(YamlFlowMappingKeyValuePair::class),
            $this->createStub(YamlFlowMappingKeyValuePair::class),
        ];

        $yamlFlowMapping1 = new YamlFlowMapping($this->createStub(FlowCollectionFormat::class), $keyValuePairs, null);
        $this->assertSame($keyValuePairs, $yamlFlowMapping1->data);

        $yamlFlowMapping2 = new YamlFlowMapping($this->createStub(FlowCollectionFormat::class), [], null);
        $this->assertSame([], $yamlFlowMapping2->data);
    }

    /**
     * @param array<mixed> $data
     */
    #[DataProvider('provideInvalidDataThrowsErrorCases')]
    public function testInvalidDataThrowsError(mixed $data): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'YamlFlowMapping data must be a non-associative array of YamlFlowMappingKeyValuePair elements.',
        );

        // @phpstan-ignore argument.type
        new YamlFlowMapping($this->createStub(FlowCollectionFormat::class), $data, null);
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

        yield 'no key value pairs at all' => ['data' => ['foo', 'bar']];

        yield 'one element that is not a key value pair' => ['data' => [
            self::createStub(YamlFlowMappingKeyValuePair::class),
            'foo',
            self::createStub(YamlFlowMappingKeyValuePair::class),
        ]];

        yield 'the value instead of the key value pair' => ['data' => [self::createStub(YamlNode::class)]];
    }

    public function testReplacingTheDataWithSomethingThatIsNoArrayThrowsError(): void
    {
        $yamlFlowMapping = new YamlFlowMapping($this->createStub(FlowCollectionFormat::class), [], null);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'YamlFlowMapping data must be a non-associative array of YamlFlowMappingKeyValuePair elements.',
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

        $yamlFlowMapping1 = new YamlFlowMapping($this->createStub(FlowCollectionFormat::class), [], null);
        $this->assertSame([], $yamlFlowMapping1->data);
        $this->assertFalse($yamlFlowMapping1->wasChanged, 'Data should not be marked as changed after node initiation.');
        $yamlFlowMapping1->data = $keyValuePairs;
        $this->assertSame($keyValuePairs, $yamlFlowMapping1->data);
        $this->assertTrue($yamlFlowMapping1->wasChanged, 'Data should be marked as changed after node initiation.');

        $yamlFlowMapping2 = new YamlFlowMapping($this->createStub(FlowCollectionFormat::class), $keyValuePairs, null);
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
        $yamlFlowMapping = new YamlFlowMapping($this->createStub(FlowCollectionFormat::class), [], null);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'YamlFlowMapping data must be a non-associative array of YamlFlowMappingKeyValuePair elements.',
        );

        $yamlFlowMapping->data = $data;
    }

    public function testUpdatingDataResetsKeyToIndexMap(): void
    {
        $fooKeyValuePair = $this->createMock(YamlFlowMappingKeyValuePair::class);
        $fooKeyValuePair->expects($this->once())->method(PropertyHook::get('key'))->willReturn('foo');
        $barKeyValuePair = $this->createMock(YamlFlowMappingKeyValuePair::class);
        $barKeyValuePair->expects($this->once())->method(PropertyHook::get('key'))->willReturn('bar');

        $yamlFlowMappingReflection = new \ReflectionClass(YamlFlowMapping::class);
        $keyToIndexMapReflection = $yamlFlowMappingReflection->getProperty('keyToIndexMap');

        $yamlFlowMapping = new YamlFlowMapping($this->createStub(FlowCollectionFormat::class), [
            $fooKeyValuePair,
            $barKeyValuePair,
        ], null);
        isset($yamlFlowMapping['foo']); // @phpstan-ignore expr.resultUnused
        $this->assertSame(['foo' => 0, 'bar' => 1], $keyToIndexMapReflection->getValue($yamlFlowMapping));

        $yamlFlowMapping->data = [$fooKeyValuePair];
        $this->assertNull($keyToIndexMapReflection->getValue($yamlFlowMapping));
    }

    public function testMethodMarkKeyToIndexMapAsOutdatedResetsKeyToIndexMap(): void
    {
        $fooKeyValuePair = $this->createMock(YamlFlowMappingKeyValuePair::class);
        $fooKeyValuePair->expects($this->once())->method(PropertyHook::get('key'))->willReturn('foo');
        $barKeyValuePair = $this->createMock(YamlFlowMappingKeyValuePair::class);
        $barKeyValuePair->expects($this->once())->method(PropertyHook::get('key'))->willReturn('bar');

        $yamlFlowMappingReflection = new \ReflectionClass(YamlFlowMapping::class);
        $keyToIndexMapReflection = $yamlFlowMappingReflection->getProperty('keyToIndexMap');

        $yamlFlowMapping = new YamlFlowMapping($this->createStub(FlowCollectionFormat::class), [
            $fooKeyValuePair,
            $barKeyValuePair,
        ], null);

        $this->assertNull($keyToIndexMapReflection->getValue($yamlFlowMapping));

        isset($yamlFlowMapping['foo']); // @phpstan-ignore expr.resultUnused
        $this->assertSame(['foo' => 0, 'bar' => 1], $keyToIndexMapReflection->getValue($yamlFlowMapping));

        $yamlFlowMapping->markKeyToIndexMapAsOutdated();
        $this->assertNull($keyToIndexMapReflection->getValue($yamlFlowMapping));
    }

    public function testOffsetExistsBuildsKeyToIndexMap(): void
    {
        $fooKeyValuePair = $this->createMock(YamlFlowMappingKeyValuePair::class);
        $fooKeyValuePair->expects($this->once())->method(PropertyHook::get('key'))->willReturn('foo');
        $barKeyValuePair = $this->createMock(YamlFlowMappingKeyValuePair::class);
        $barKeyValuePair->expects($this->once())->method(PropertyHook::get('key'))->willReturn('bar');

        $yamlFlowMappingReflection = new \ReflectionClass(YamlFlowMapping::class);
        $keyToIndexMapReflection = $yamlFlowMappingReflection->getProperty('keyToIndexMap');

        $yamlFlowMapping = new YamlFlowMapping($this->createStub(FlowCollectionFormat::class), [
            $fooKeyValuePair,
            $barKeyValuePair,
        ], null);

        $this->assertNull($keyToIndexMapReflection->getValue($yamlFlowMapping));

        $this->assertArrayHasKey('foo', $yamlFlowMapping); // @phpstan-ignore argument.type
        $this->assertArrayHasKey('bar', $yamlFlowMapping); // @phpstan-ignore argument.type
        $this->assertArrayNotHasKey('doesnotexist', $yamlFlowMapping); // @phpstan-ignore argument.type
        $this->assertSame(['foo' => 0, 'bar' => 1], $keyToIndexMapReflection->getValue($yamlFlowMapping));
    }

    public function testDuplicateKeysThrowError(): void
    {
        $firstKeyValuePair = $this->createStub(YamlFlowMappingKeyValuePair::class);
        $firstKeyValuePair->method(PropertyHook::get('key'))->willReturn('foo');
        $secondKeyValuePair = $this->createStub(YamlFlowMappingKeyValuePair::class);
        $secondKeyValuePair->method(PropertyHook::get('key'))->willReturn('foo');

        $yamlFlowMapping = new YamlFlowMapping($this->createStub(FlowCollectionFormat::class), [
            $firstKeyValuePair,
            $secondKeyValuePair,
        ], null);

        $this->expectException(ParserException::class);
        $this->expectExceptionMessage('Duplicate key "foo" detected.');

        isset($yamlFlowMapping['foo']); // @phpstan-ignore expr.resultUnused
    }

    public function testOffsetExistsThrowsErrorOnWrongOffsetType(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('YamlFlowMapping keys have to be either integers or strings.');

        $yamlFlowMapping = new YamlFlowMapping($this->createStub(FlowCollectionFormat::class), [], null);
        $yamlFlowMapping[56.3]; // @phpstan-ignore expr.resultUnused,  offsetAccess.notFound
    }

    public function testOffsetGetThrowsErrorOnInvalidOffset(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown key "doesnotexist" in YamlFlowMapping with keys foo, bar.');

        $fooKeyValuePair = $this->createMock(YamlFlowMappingKeyValuePair::class);
        $fooKeyValuePair->expects($this->once())->method(PropertyHook::get('key'))->willReturn('foo');
        $barKeyValuePair = $this->createMock(YamlFlowMappingKeyValuePair::class);
        $barKeyValuePair->expects($this->once())->method(PropertyHook::get('key'))->willReturn('bar');

        $yamlFlowMapping = new YamlFlowMapping($this->createStub(FlowCollectionFormat::class), [
            $fooKeyValuePair,
            $barKeyValuePair,
        ], null);

        $yamlFlowMapping['doesnotexist']; // @phpstan-ignore expr.resultUnused
    }

    public function testOffsetGetReturnsCorrectEntry(): void
    {
        $fooValue = $this->createStub(YamlNode::class);
        $fooKeyValuePair = $this->createMock(YamlFlowMappingKeyValuePair::class);
        $fooKeyValuePair->expects($this->once())->method(PropertyHook::get('key'))->willReturn('foo');
        $fooKeyValuePair->expects($this->once())->method(PropertyHook::get('value'))->willReturn($fooValue);

        $barValue = $this->createStub(YamlNode::class);
        $barKeyValuePair = $this->createMock(YamlFlowMappingKeyValuePair::class);
        $barKeyValuePair->expects($this->once())->method(PropertyHook::get('key'))->willReturn('bar');
        $barKeyValuePair->expects($this->once())->method(PropertyHook::get('value'))->willReturn($barValue);

        $yamlFlowMapping = new YamlFlowMapping($this->createStub(FlowCollectionFormat::class), [
            $fooKeyValuePair,
            $barKeyValuePair,
        ], null);

        $this->assertSame($fooValue, $yamlFlowMapping['foo']);
        $this->assertSame($barValue, $yamlFlowMapping['bar']);
    }

    public function testAddingArrayValueViaShorthandThrowsError(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('YamlFlowMapping requires setting a key when adding new key value pairs.');

        $yamlFlowMapping = new YamlFlowMapping($this->createStub(FlowCollectionFormat::class), [], null);
        $yamlFlowMapping[] = $this->createStub(YamlNode::class); // @phpstan-ignore offsetAssign.valueType
    }

    public function testValueHasToBeAYamlNodeInstance(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('YamlFlowMapping only allows YamlNodes as value.');

        $yamlFlowMapping = new YamlFlowMapping($this->createStub(FlowCollectionFormat::class), [], null);
        $yamlFlowMapping['foo'] = 'bar'; // @phpstan-ignore offsetAssign.valueType
    }

    public function testOffsetSetUpdatesExistingValue(): void
    {
        $fooValue = $this->createStub(YamlNode::class);
        $fooKeyValuePair = $this->createMock(YamlFlowMappingKeyValuePair::class);
        $fooKeyValuePair->expects($this->once())->method(PropertyHook::get('key'))->willReturn('foo');
        $fooKeyValuePair->expects($this->never())->method(PropertyHook::set('key'));
        $fooKeyValuePair->expects($this->exactly(2))->method(PropertyHook::get('value'))->willReturn($fooValue);
        $fooKeyValuePair->expects($this->never())->method(PropertyHook::set('value'));

        $barValue1 = $this->createStub(YamlNode::class);
        $barValue2 = $this->createStub(YamlNode::class);
        $barKeyValuePair = $this->createMock(YamlFlowMappingKeyValuePair::class);
        $barKeyValuePair->expects($this->once())->method(PropertyHook::get('key'))->willReturn('bar');
        $barKeyValuePair->expects($this->never())->method(PropertyHook::set('key'));
        $barKeyValuePair->expects($this->exactly(2))->method(PropertyHook::get('value'))->willReturnOnConsecutiveCalls(
            $barValue1,
            $barValue2,
        );
        $barKeyValuePair->expects($this->once())->method(PropertyHook::set('value'))->with($barValue2);

        $yamlFlowMapping = new YamlFlowMapping($this->createStub(FlowCollectionFormat::class), [
            $fooKeyValuePair,
            $barKeyValuePair,
        ], null);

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
        $fooKeyValuePair->expects($this->exactly(2))->method(PropertyHook::get('key'))->willReturn('foo');
        $fooKeyValuePair->expects($this->never())->method(PropertyHook::set('key'));
        $fooKeyValuePair->expects($this->exactly(2))->method(PropertyHook::get('value'))->willReturn($fooValue);
        $fooKeyValuePair->expects($this->never())->method(PropertyHook::set('value'));

        $barValue = $this->createStub(YamlNode::class);
        $barKeyValuePair = $this->createMock(YamlFlowMappingKeyValuePair::class);
        $barKeyValuePair->expects($this->exactly(2))->method(PropertyHook::get('key'))->willReturn('bar');
        $barKeyValuePair->expects($this->never())->method(PropertyHook::set('key'));
        $barKeyValuePair->expects($this->exactly(2))->method(PropertyHook::get('value'))->willReturn($barValue);
        $barKeyValuePair->expects($this->never())->method(PropertyHook::set('value'));

        $newValue = $this->createStub(YamlNode::class);

        $yamlFlowMapping = new YamlFlowMapping($this->createStub(FlowCollectionFormat::class), [
            $fooKeyValuePair,
            $barKeyValuePair,
        ], null);

        $this->assertCount(2, $yamlFlowMapping->data);
        $this->assertSame($fooValue, $yamlFlowMapping['foo']);
        $this->assertSame($barValue, $yamlFlowMapping['bar']);
        $this->assertArrayNotHasKey('anewkey', $yamlFlowMapping); // @phpstan-ignore argument.type

        $yamlFlowMapping['anewkey'] = $newValue; // @phpstan-ignore offsetAssign.valueType

        $this->assertCount(3, $yamlFlowMapping->data);
        $this->assertInstanceOf(YamlFlowMappingKeyValuePair::class, $yamlFlowMapping->data[2]);
        $this->assertSame($fooValue, $yamlFlowMapping['foo']);
        $this->assertSame($barValue, $yamlFlowMapping['bar']);
        $this->assertArrayHasKey('anewkey', $yamlFlowMapping); // @phpstan-ignore argument.type
        $this->assertSame($yamlFlowMapping['anewkey'], $newValue);
    }

    public function testRemovingInvalidOffsetThrowsError(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown key "doesnotexist" in YamlFlowMapping with keys foo, bar.');

        $fooKeyValuePair = $this->createMock(YamlFlowMappingKeyValuePair::class);
        $fooKeyValuePair->expects($this->once())->method(PropertyHook::get('key'))->willReturn('foo');
        $barKeyValuePair = $this->createMock(YamlFlowMappingKeyValuePair::class);
        $barKeyValuePair->expects($this->once())->method(PropertyHook::get('key'))->willReturn('bar');

        $yamlFlowMapping = new YamlFlowMapping($this->createStub(FlowCollectionFormat::class), [
            $fooKeyValuePair,
            $barKeyValuePair,
        ], null);

        unset($yamlFlowMapping['doesnotexist']);
    }

    public function testUnsetRemovesCorrectKeyValuePair(): void
    {
        $fooKeyValuePair = $this->createMock(YamlFlowMappingKeyValuePair::class);
        $fooKeyValuePair->expects($this->exactly(2))->method(PropertyHook::get('key'))->willReturn('foo');
        $barKeyValuePair = $this->createMock(YamlFlowMappingKeyValuePair::class);
        $barKeyValuePair->expects($this->once())->method(PropertyHook::get('key'))->willReturn('bar');
        $anotherKeyValuePair = $this->createMock(YamlFlowMappingKeyValuePair::class);
        $anotherKeyValuePair->expects($this->exactly(2))->method(PropertyHook::get('key'))->willReturn('another');

        $yamlFlowMapping = new YamlFlowMapping($this->createStub(FlowCollectionFormat::class), [
            $fooKeyValuePair,
            $barKeyValuePair,
            $anotherKeyValuePair,
        ], null);

        $this->assertCount(3, $yamlFlowMapping);
        $this->assertArrayHasKey('foo', $yamlFlowMapping); // @phpstan-ignore argument.type
        $this->assertArrayHasKey('bar', $yamlFlowMapping); // @phpstan-ignore argument.type
        $this->assertArrayHasKey('another', $yamlFlowMapping); // @phpstan-ignore argument.type

        unset($yamlFlowMapping['bar']);

        $this->assertCount(2, $yamlFlowMapping);
        $this->assertArrayHasKey('foo', $yamlFlowMapping); // @phpstan-ignore argument.type
        $this->assertArrayHasKey('another', $yamlFlowMapping); // @phpstan-ignore argument.type
        $this->assertArrayNotHasKey('bar', $yamlFlowMapping); // @phpstan-ignore argument.type
    }

    public function testCount(): void
    {
        $yamlFlowMapping = new YamlFlowMapping($this->createStub(FlowCollectionFormat::class), [], null);

        $this->assertCount(0, $yamlFlowMapping);
        $this->assertCount(0, $yamlFlowMapping->data);

        $yamlFlowMapping['foo'] = $this->createStub(YamlNode::class); // @phpstan-ignore offsetAssign.valueType
        $yamlFlowMapping['bar'] = $this->createStub(YamlNode::class); // @phpstan-ignore offsetAssign.valueType

        $this->assertCount(2, $yamlFlowMapping);
        $this->assertCount(2, $yamlFlowMapping->data);
    }

    public function testIterator(): void
    {
        $yamlFlowMapping = new YamlFlowMapping($this->createStub(FlowCollectionFormat::class), [], null);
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

        $node = new YamlFlowMapping($format, [], $parent);

        $this->assertSame($format, $node->format, 'The node should keep the format it was parsed with.');
        $this->assertFalse($node->wasChanged, 'A freshly parsed node is not changed.');

        $node->format = $newFormat;

        $this->assertSame($newFormat, $node->format, 'The node should carry the format it was given.');
        $this->assertTrue($node->wasChanged, 'Changing the format marks the node as changed.');
        $this->assertTrue($parent->wasChanged, 'Changing the format marks the parent as changed too.');
    }

    public function testAClosingCommentIsKeptWithoutMarkingTheNodeAsChanged(): void
    {
        $closingComment = new Comment('done', 1, 1);

        $node = new YamlFlowMapping(
            $this->createStub(FlowCollectionFormat::class),
            [],
            null,
            null,
            null,
            null,
            $closingComment,
        );

        $this->assertSame(
            $closingComment,
            $node->closingComment,
            'The node should keep the closing comment it was parsed with.',
        );
        $this->assertSame($node, $closingComment->parent, 'The closing comment should know the node holding it.');
        $this->assertFalse($node->wasChanged, 'A freshly parsed node is not changed.');
    }

    public function testSettingAClosingCommentMarksTheNodeAsChanged(): void
    {
        $closingComment = new Comment('done', 1, 1);

        $node = new YamlFlowMapping($this->createStub(FlowCollectionFormat::class), [], null);
        $this->assertNull($node->closingComment, 'A collection without a closing comment carries none.');

        $node->closingComment = $closingComment;

        $this->assertSame($closingComment, $node->closingComment, 'The node should carry the comment it was given.');
        $this->assertSame($node, $closingComment->parent, 'The closing comment should know the node holding it.');
        $this->assertTrue($node->wasChanged, 'Setting a closing comment marks the node as changed.');
    }

    public function testAClosingCommentCanBeRemoved(): void
    {
        $closingComment = new Comment('done', 1, 1);

        $node = new YamlFlowMapping(
            $this->createStub(FlowCollectionFormat::class),
            [],
            null,
            null,
            null,
            null,
            $closingComment,
        );

        $node->closingComment = null;

        $this->assertNull($node->closingComment, 'The closing comment should be gone.');
        $this->assertTrue($node->wasChanged, 'Removing the closing comment marks the node as changed.');
    }

    public function testEditingTheClosingCommentMarksTheNodeAsChanged(): void
    {
        $closingComment = new Comment('done', 1, 1);

        $node = new YamlFlowMapping(
            $this->createStub(FlowCollectionFormat::class),
            [],
            null,
            null,
            null,
            null,
            $closingComment,
        );

        $closingComment->comment = 'not done after all';

        $this->assertTrue($node->wasChanged, 'Editing the closing comment bubbles up into the node holding it.');
    }

    public function testAnAppendedPairIsWrittenInThePlainestSpellingThereIs(): void
    {
        $yamlFlowMapping = new YamlFlowMapping($this->createStub(FlowCollectionFormat::class), [], null);

        $yamlFlowMapping['a'] = $this->createStub(YamlNode::class); // @phpstan-ignore offsetAssign.valueType
        $yamlFlowMapping['b'] = $this->createStub(YamlNode::class); // @phpstan-ignore offsetAssign.valueType

        $this->assertSame(
            StringType::PLAIN,
            $yamlFlowMapping->data[0]->format->keyType,
            'An added key is written without quotes, so its colon can not be glued on.',
        );
        $this->assertSame(
            '',
            $yamlFlowMapping->data[0]->format->whitespaceBefore,
            'The first pair of a collection follows no comma, so it needs no space.',
        );
        $this->assertSame(
            ' ',
            $yamlFlowMapping->data[1]->format->whitespaceBefore,
            'Every pair behind it is separated by a single space.',
        );
        $this->assertSame(
            ' ',
            $yamlFlowMapping->data[1]->format->whitespaceAfterColon,
            'And its value is separated from the colon by one as well.',
        );
        $this->assertSame(
            '',
            $yamlFlowMapping->data[1]->format->whitespaceBeforeColon,
            'Nothing sits between the key and the colon.',
        );
    }

    public function testDataOnlyIsItsKeysWithThePlainDataOfTheirValues(): void
    {
        $fooValue = $this->createMock(YamlNode::class);
        $fooValue->expects($this->once())->method(PropertyHook::get('dataOnly'))->willReturn('bar');
        $fooKeyValuePair = $this->createMock(YamlFlowMappingKeyValuePair::class);
        $fooKeyValuePair->expects($this->once())->method(PropertyHook::get('key'))->willReturn('foo');
        $fooKeyValuePair->expects($this->once())->method(PropertyHook::get('value'))->willReturn($fooValue);

        $nestedValue = $this->createMock(YamlNode::class);
        $nestedValue->expects($this->once())->method(PropertyHook::get('dataOnly'))->willReturn(['deep' => true]);
        $nestedKeyValuePair = $this->createMock(YamlFlowMappingKeyValuePair::class);
        $nestedKeyValuePair->expects($this->once())->method(PropertyHook::get('key'))->willReturn(39);
        $nestedKeyValuePair->expects($this->once())->method(PropertyHook::get('value'))->willReturn($nestedValue);

        $format = $this->createStub(FlowCollectionFormat::class);
        $yamlFlowMapping = new YamlFlowMapping($format, [$fooKeyValuePair, $nestedKeyValuePair], null);

        $this->assertSame(
            ['foo' => 'bar', 39 => ['deep' => true]],
            $yamlFlowMapping->dataOnly,
            'The pairs should come out keyed and in order, with an integer key kept an integer.',
        );
    }
}
