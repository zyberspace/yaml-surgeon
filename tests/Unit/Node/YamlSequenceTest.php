<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\Node;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\Runtime\PropertyHook;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Format\BlockCollectionFormat;
use YamlSurgeon\Format\SequenceItemFormat;
use YamlSurgeon\Node\Comment;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlSequence;
use YamlSurgeon\Node\YamlSequenceItem;

/**
 * @internal
 */
#[CoversClass(YamlSequence::class)]
#[UsesClass(Comment::class)]
#[UsesClass(YamlSequenceItem::class)]
#[UsesClass(SequenceItemFormat::class)]
final class YamlSequenceTest extends TestCase
{
    public function testValidDataGetsAccepted(): void
    {
        $items = [
            $this->createStub(YamlSequenceItem::class),
            $this->createStub(YamlSequenceItem::class),
        ];

        $yamlSequence1 = new YamlSequence($items, format: $this->createStub(BlockCollectionFormat::class));
        $this->assertSame($items, $yamlSequence1->data, 'The items should be kept in the order they were passed in.');

        $yamlSequence2 = new YamlSequence(format: $this->createStub(BlockCollectionFormat::class));
        $this->assertSame([], $yamlSequence2->data, 'An empty sequence should be accepted.');
    }

    #[DataProvider('provideInvalidDataThrowsErrorCases')]
    public function testInvalidDataThrowsError(mixed $data): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'YamlSequence data must be a non-associative array of YamlSequenceItem elements.',
        );

        // @phpstan-ignore argument.type
        new YamlSequence($data, format: $this->createStub(BlockCollectionFormat::class));
    }

    /**
     * @return iterable<string, array{data: mixed}>
     */
    public static function provideInvalidDataThrowsErrorCases(): iterable
    {
        yield 'no array' => ['data' => 'A string'];

        yield 'no indexed array' => ['data' => [
            'foo' => self::createStub(YamlSequenceItem::class),
        ]];

        yield 'no list' => ['data' => [
            2 => self::createStub(YamlSequenceItem::class),
        ]];

        yield 'no sequence items at all' => ['data' => ['foo', 'bar']];

        yield 'one element that is not a sequence item' => ['data' => [
            self::createStub(YamlSequenceItem::class),
            'foo',
            self::createStub(YamlSequenceItem::class),
        ]];

        yield 'the value instead of the sequence item' => ['data' => [self::createStub(YamlNode::class)]];
    }

    public function testUpdatingDataMarksNodeAsChanged(): void
    {
        $yamlSequence = new YamlSequence(
            [$this->createStub(YamlSequenceItem::class)],
            format: $this->createStub(BlockCollectionFormat::class),
        );

        $this->assertFalse($yamlSequence->wasChanged, 'A freshly parsed sequence is not changed.');

        $yamlSequence->data = [$this->createStub(YamlSequenceItem::class)];

        $this->assertTrue($yamlSequence->wasChanged, 'Replacing the data should mark the sequence as changed.');
    }

    public function testOffsetExistsChecksTheIndex(): void
    {
        $yamlSequence = new YamlSequence([
            $this->createStub(YamlSequenceItem::class),
            $this->createStub(YamlSequenceItem::class),
        ], format: $this->createStub(BlockCollectionFormat::class));

        $this->assertTrue(isset($yamlSequence[0]), 'The first item should be found at index 0.');
        $this->assertTrue(isset($yamlSequence[1]), 'The second item should be found at index 1.');
        $this->assertFalse(isset($yamlSequence[2]), 'An index behind the last item should not be found.');
        $this->assertFalse(isset($yamlSequence[-1]), 'A negative index should not be found.');
    }

    public function testOffsetExistsThrowsErrorOnWrongOffsetType(): void
    {
        $yamlSequence = new YamlSequence(
            [$this->createStub(YamlSequenceItem::class)],
            format: $this->createStub(BlockCollectionFormat::class),
        );

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('YamlSequence indexes have to be integers.');

        isset($yamlSequence['foo']); // @phpstan-ignore expr.resultUnused, isset.offset
    }

    public function testOffsetGetReturnsTheValueOfTheItem(): void
    {
        $value1 = $this->createStub(YamlNode::class);
        $item1 = $this->createMock(YamlSequenceItem::class);
        $item1->expects($this->once())->method(PropertyHook::get('value'))->willReturn($value1);

        $value2 = $this->createStub(YamlNode::class);
        $item2 = $this->createMock(YamlSequenceItem::class);
        $item2->expects($this->once())->method(PropertyHook::get('value'))->willReturn($value2);

        $yamlSequence = new YamlSequence([$item1, $item2], format: $this->createStub(BlockCollectionFormat::class));

        $this->assertSame($value1, $yamlSequence[0], 'Index 0 should return the value of the first item.');
        $this->assertSame($value2, $yamlSequence[1], 'Index 1 should return the value of the second item.');
    }

    public function testOffsetGetThrowsErrorOnUnknownIndex(): void
    {
        $yamlSequence = new YamlSequence([
            $this->createStub(YamlSequenceItem::class),
            $this->createStub(YamlSequenceItem::class),
        ], format: $this->createStub(BlockCollectionFormat::class));

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown index 2 in YamlSequence with 2 items.');

        $yamlSequence[2]; // @phpstan-ignore expr.resultUnused
    }

    public function testOffsetSetUpdatesExistingValue(): void
    {
        $value1 = $this->createStub(YamlNode::class);
        $item1 = $this->createMock(YamlSequenceItem::class);
        $item1->expects($this->once())->method(PropertyHook::get('value'))->willReturn($value1);
        $item1->expects($this->never())->method(PropertyHook::set('value'));

        $value2 = $this->createStub(YamlNode::class);
        $newValue = $this->createStub(YamlNode::class);
        $item2 = $this->createMock(YamlSequenceItem::class);
        $item2->expects($this->exactly(2))->method(PropertyHook::get('value'))->willReturnOnConsecutiveCalls(
            $value2,
            $newValue,
        );
        $item2->expects($this->once())->method(PropertyHook::set('value'))->with($newValue);

        $yamlSequence = new YamlSequence([$item1, $item2], format: $this->createStub(BlockCollectionFormat::class));
        $this->assertSame($value2, $yamlSequence[1], 'Index 1 should return the value of the second item.');

        $yamlSequence[1] = $newValue; // @phpstan-ignore offsetAssign.valueType

        $this->assertSame($newValue, $yamlSequence[1], 'Index 1 should return the new value.');
        $this->assertSame($value1, $yamlSequence[0], 'The first item should be untouched.');
        $this->assertCount(2, $yamlSequence, 'Updating a value should not add an item.');
    }

    public function testOffsetSetAppendsANewItemOnANullOffset(): void
    {
        $value = $this->createStub(YamlNode::class);
        $item = $this->createMock(YamlSequenceItem::class);
        $item->expects($this->once())->method(PropertyHook::get('value'))->willReturn($value);

        $newValue = $this->createStub(YamlNode::class);

        $yamlSequence = new YamlSequence([$item], format: $this->createStub(BlockCollectionFormat::class));
        $yamlSequence[] = $newValue; // @phpstan-ignore offsetAssign.valueType

        $this->assertCount(2, $yamlSequence, 'Appending should add exactly one item.');
        $this->assertSame($value, $yamlSequence[0], 'The existing item should keep its index.');
        $this->assertSame($newValue, $yamlSequence[1], 'The appended value should be found behind the last item.');
        $this->assertTrue($yamlSequence->wasChanged, 'Appending an item should mark the sequence as changed.');
    }

    public function testOffsetSetThrowsErrorOnUnknownIndex(): void
    {
        $yamlSequence = new YamlSequence(
            [$this->createStub(YamlSequenceItem::class)],
            format: $this->createStub(BlockCollectionFormat::class),
        );

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown index 1 in YamlSequence with 1 items.');

        $yamlSequence[1] = $this->createStub(YamlNode::class); // @phpstan-ignore offsetAssign.valueType
    }

    public function testValueHasToBeAYamlNodeInstance(): void
    {
        $yamlSequence = new YamlSequence(format: $this->createStub(BlockCollectionFormat::class));

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('YamlSequence only allows YamlNodes as value.');

        $yamlSequence[] = 'foo'; // @phpstan-ignore offsetAssign.valueType
    }

    public function testOffsetUnsetThrowsErrorOnUnknownIndex(): void
    {
        $yamlSequence = new YamlSequence(
            [$this->createStub(YamlSequenceItem::class)],
            format: $this->createStub(BlockCollectionFormat::class),
        );

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown index 3 in YamlSequence with 1 items.');

        unset($yamlSequence[3]);
    }

    public function testOffsetUnsetRemovesTheItemAndKeepsTheIndexesAList(): void
    {
        $item1 = $this->createStub(YamlSequenceItem::class);
        $value2 = $this->createStub(YamlNode::class);
        $item2 = $this->createMock(YamlSequenceItem::class);
        $item2->expects($this->once())->method(PropertyHook::get('value'))->willReturn($value2);

        $yamlSequence = new YamlSequence([$item1, $item2], format: $this->createStub(BlockCollectionFormat::class));

        unset($yamlSequence[0]);

        $this->assertCount(1, $yamlSequence, 'Removing an item should leave the sequence with one item.');
        $this->assertSame([$item2], $yamlSequence->data, 'The remaining item should have moved up to index 0.');
        $this->assertSame($value2, $yamlSequence[0], 'Index 0 should return the value of the remaining item.');
    }

    public function testCount(): void
    {
        $yamlSequence1 = new YamlSequence(format: $this->createStub(BlockCollectionFormat::class));
        $this->assertCount(0, $yamlSequence1, 'An empty sequence should count zero items.');

        $yamlSequence2 = new YamlSequence([
            $this->createStub(YamlSequenceItem::class),
            $this->createStub(YamlSequenceItem::class),
            $this->createStub(YamlSequenceItem::class),
        ], format: $this->createStub(BlockCollectionFormat::class));
        $this->assertCount(3, $yamlSequence2, 'A sequence should count each of its items.');
    }

    public function testIteratorYieldsTheValuesInOrder(): void
    {
        $value1 = $this->createStub(YamlNode::class);
        $item1 = $this->createMock(YamlSequenceItem::class);
        $item1->expects($this->once())->method(PropertyHook::get('value'))->willReturn($value1);

        $value2 = $this->createStub(YamlNode::class);
        $item2 = $this->createMock(YamlSequenceItem::class);
        $item2->expects($this->once())->method(PropertyHook::get('value'))->willReturn($value2);

        $yamlSequence = new YamlSequence([$item1, $item2], format: $this->createStub(BlockCollectionFormat::class));

        $iterated = [];
        foreach ($yamlSequence as $index => $value) {
            $iterated[$index] = $value;
        }

        $this->assertSame([$value1, $value2], $iterated, 'Iterating should yield the values keyed by their index.');
    }

    public function testDataOnlyIsAListOfThePlainDataOfItsValues(): void
    {
        $value1 = $this->createMock(YamlNode::class);
        $value1->expects($this->once())->method(PropertyHook::get('dataOnly'))->willReturn('foo');
        $item1 = $this->createMock(YamlSequenceItem::class);
        $item1->expects($this->once())->method(PropertyHook::get('value'))->willReturn($value1);

        $value2 = $this->createMock(YamlNode::class);
        $value2->expects($this->once())->method(PropertyHook::get('dataOnly'))->willReturn(['bar', 'baz']);
        $item2 = $this->createMock(YamlSequenceItem::class);
        $item2->expects($this->once())->method(PropertyHook::get('value'))->willReturn($value2);

        $yamlSequence = new YamlSequence([$item1, $item2], format: $this->createStub(BlockCollectionFormat::class));

        $this->assertSame(
            ['foo', ['bar', 'baz']],
            $yamlSequence->dataOnly,
            'The values should come out as a list, in order, with a nested value resolved all the way down.',
        );
    }

    public function testChangingTheFormatMarksTheNodeAsChanged(): void
    {
        $format = $this->createStub(BlockCollectionFormat::class);
        $newFormat = $this->createStub(BlockCollectionFormat::class);
        $parent = $this->createStub(YamlNode::class);
        new \ReflectionObject($parent)->getProperty('parent')->setRawValue($parent, null);

        $node = new YamlSequence(format: $format, parent: $parent);

        $this->assertSame($format, $node->format, 'The node should keep the format it was parsed with.');
        $this->assertFalse($node->wasChanged, 'A freshly parsed node is not changed.');

        $node->format = $newFormat;

        $this->assertSame($newFormat, $node->format, 'The node should carry the format it was given.');
        $this->assertTrue($node->wasChanged, 'Changing the format marks the node as changed.');
        $this->assertTrue($parent->wasChanged, 'Changing the format marks the parent as changed too.');
    }

    public function testAClosingCommentIsKeptWithoutMarkingTheNodeAsChanged(): void
    {
        $closingComment = new Comment(comment: 'done', spacesBefore: 0);

        $node = new YamlSequence(
            format: $this->createStub(BlockCollectionFormat::class),
            closingComment: $closingComment,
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
        $closingComment = new Comment(comment: 'done', spacesBefore: 0);

        $node = new YamlSequence(format: $this->createStub(BlockCollectionFormat::class));
        $this->assertNull($node->closingComment, 'A collection without a closing comment carries none.');

        $node->closingComment = $closingComment;

        $this->assertSame($closingComment, $node->closingComment, 'The node should carry the comment it was given.');
        $this->assertSame($node, $closingComment->parent, 'The closing comment should know the node holding it.');
        $this->assertTrue($node->wasChanged, 'Setting a closing comment marks the node as changed.');
    }

    public function testAClosingCommentCanBeRemoved(): void
    {
        $node = new YamlSequence(
            format: $this->createStub(BlockCollectionFormat::class),
            closingComment: new Comment(comment: 'done', spacesBefore: 0),
        );

        $node->closingComment = null;

        $this->assertNull($node->closingComment, 'The closing comment should be gone.');
        $this->assertTrue($node->wasChanged, 'Removing the closing comment marks the node as changed.');
    }

    public function testEditingTheClosingCommentMarksTheNodeAsChanged(): void
    {
        $closingComment = new Comment(comment: 'done', spacesBefore: 0);

        $node = new YamlSequence(
            format: $this->createStub(BlockCollectionFormat::class),
            closingComment: $closingComment,
        );

        $closingComment->comment = 'not done after all';

        $this->assertTrue($node->wasChanged, 'Editing the closing comment bubbles up into the node holding it.');
    }

    public function testSettingTheDataMakesTheNodeTheParentOfEveryEntry(): void
    {
        $node = new YamlSequence(format: $this->createStub(BlockCollectionFormat::class));
        $entry = $this->createStub(YamlSequenceItem::class);

        $node->data = [$entry];

        $this->assertSame($node, $entry->parent, 'The node should become the parent of every new entry.');
    }

    public function testAnAppendedValueGetsItsNewEntryAsParent(): void
    {
        $node = new YamlSequence(format: $this->createStub(BlockCollectionFormat::class));
        $value = $this->createStub(YamlNode::class);

        $node[] = $value; // @phpstan-ignore offsetAssign.valueType

        $this->assertSame($node->data[0], $value->parent, 'The value should get the new entry as its parent.');
        $this->assertInstanceOf(YamlSequenceItem::class, $value->parent);
    }

    public function testAFormatOfAnotherClassThrows(): void
    {
        $node = new YamlSequence(format: $this->createStub(BlockCollectionFormat::class));

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('YamlSequence format must be a BlockCollectionFormat.');

        $node->format = new \stdClass();
    }
}
