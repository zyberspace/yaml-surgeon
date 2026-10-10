<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\Node;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\Runtime\PropertyHook;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Format\FlowCollectionFormat;
use YamlSurgeon\Format\FlowSequenceItemFormat;
use YamlSurgeon\Node\Comment;
use YamlSurgeon\Node\YamlFlowSequence;
use YamlSurgeon\Node\YamlFlowSequenceItem;
use YamlSurgeon\Node\YamlNode;

/**
 * @internal
 */
#[CoversClass(YamlFlowSequence::class)]
#[UsesClass(Comment::class)]
#[UsesClass(YamlFlowSequenceItem::class)]
#[UsesClass(FlowSequenceItemFormat::class)]
final class YamlFlowSequenceTest extends TestCase
{
    public function testValidDataGetsAccepted(): void
    {
        $items = [
            $this->createStub(YamlFlowSequenceItem::class),
            $this->createStub(YamlFlowSequenceItem::class),
        ];

        $yamlFlowSequence1 = new YamlFlowSequence($this->createStub(FlowCollectionFormat::class), $items, null);
        $this->assertSame($items, $yamlFlowSequence1->data, 'The items should be kept in the order they were passed in.');

        $yamlFlowSequence2 = new YamlFlowSequence($this->createStub(FlowCollectionFormat::class), [], null);
        $this->assertSame([], $yamlFlowSequence2->data, 'An empty sequence should be accepted.');
    }

    #[DataProvider('provideInvalidDataThrowsErrorCases')]
    public function testInvalidDataThrowsError(mixed $data): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'YamlFlowSequence data must be a non-associative array of YamlFlowSequenceItem elements.',
        );

        // @phpstan-ignore argument.type
        new YamlFlowSequence($this->createStub(FlowCollectionFormat::class), $data, null);
    }

    /**
     * @return iterable<string, array{data: mixed}>
     */
    public static function provideInvalidDataThrowsErrorCases(): iterable
    {
        yield 'no indexed array' => ['data' => [
            'foo' => self::createStub(YamlFlowSequenceItem::class),
        ]];

        yield 'no list' => ['data' => [
            2 => self::createStub(YamlFlowSequenceItem::class),
        ]];

        yield 'no sequence items at all' => ['data' => ['foo', 'bar']];

        yield 'one element that is not a sequence item' => ['data' => [
            self::createStub(YamlFlowSequenceItem::class),
            'foo',
            self::createStub(YamlFlowSequenceItem::class),
        ]];

        yield 'the value instead of the sequence item' => ['data' => [self::createStub(YamlNode::class)]];
    }

    public function testReplacingTheDataWithSomethingThatIsNoArrayThrowsError(): void
    {
        $yamlFlowSequence = new YamlFlowSequence($this->createStub(FlowCollectionFormat::class), [], null);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'YamlFlowSequence data must be a non-associative array of YamlFlowSequenceItem elements.',
        );

        $yamlFlowSequence->data = 'A string';
    }

    public function testUpdatingDataMarksNodeAsChanged(): void
    {
        $yamlFlowSequence = new YamlFlowSequence($this->createStub(FlowCollectionFormat::class), [$this->createStub(YamlFlowSequenceItem::class)], null);

        $this->assertFalse($yamlFlowSequence->wasChanged, 'A freshly parsed sequence is not changed.');

        $yamlFlowSequence->data = [$this->createStub(YamlFlowSequenceItem::class)];

        $this->assertTrue($yamlFlowSequence->wasChanged, 'Replacing the data should mark the sequence as changed.');
    }

    public function testOffsetExistsChecksTheIndex(): void
    {
        $yamlFlowSequence = new YamlFlowSequence($this->createStub(FlowCollectionFormat::class), [
            $this->createStub(YamlFlowSequenceItem::class),
            $this->createStub(YamlFlowSequenceItem::class),
        ], null);

        $this->assertTrue(isset($yamlFlowSequence[0]), 'The first item should be found at index 0.');
        $this->assertTrue(isset($yamlFlowSequence[1]), 'The second item should be found at index 1.');
        $this->assertFalse(isset($yamlFlowSequence[2]), 'An index behind the last item should not be found.');
        $this->assertFalse(isset($yamlFlowSequence[-1]), 'A negative index should not be found.');
    }

    public function testOffsetExistsThrowsErrorOnWrongOffsetType(): void
    {
        $yamlFlowSequence = new YamlFlowSequence($this->createStub(FlowCollectionFormat::class), [$this->createStub(YamlFlowSequenceItem::class)], null);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('YamlFlowSequence indexes have to be integers.');

        isset($yamlFlowSequence['foo']); // @phpstan-ignore expr.resultUnused, isset.offset
    }

    public function testOffsetGetReturnsTheValueOfTheItem(): void
    {
        $value1 = $this->createStub(YamlNode::class);
        $item1 = $this->createMock(YamlFlowSequenceItem::class);
        $item1->expects($this->once())->method(PropertyHook::get('value'))->willReturn($value1);

        $value2 = $this->createStub(YamlNode::class);
        $item2 = $this->createMock(YamlFlowSequenceItem::class);
        $item2->expects($this->once())->method(PropertyHook::get('value'))->willReturn($value2);

        $yamlFlowSequence = new YamlFlowSequence($this->createStub(FlowCollectionFormat::class), [$item1, $item2], null);

        $this->assertSame($value1, $yamlFlowSequence[0], 'Index 0 should return the value of the first item.');
        $this->assertSame($value2, $yamlFlowSequence[1], 'Index 1 should return the value of the second item.');
    }

    public function testOffsetGetThrowsErrorOnUnknownIndex(): void
    {
        $yamlFlowSequence = new YamlFlowSequence($this->createStub(FlowCollectionFormat::class), [
            $this->createStub(YamlFlowSequenceItem::class),
            $this->createStub(YamlFlowSequenceItem::class),
        ], null);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown index 2 in YamlFlowSequence with 2 items.');

        $yamlFlowSequence[2]; // @phpstan-ignore expr.resultUnused
    }

    public function testOffsetSetUpdatesExistingValue(): void
    {
        $value1 = $this->createStub(YamlNode::class);
        $item1 = $this->createMock(YamlFlowSequenceItem::class);
        $item1->expects($this->once())->method(PropertyHook::get('value'))->willReturn($value1);
        $item1->expects($this->never())->method(PropertyHook::set('value'));

        $value2 = $this->createStub(YamlNode::class);
        $newValue = $this->createStub(YamlNode::class);
        $item2 = $this->createMock(YamlFlowSequenceItem::class);
        $item2->expects($this->exactly(2))->method(PropertyHook::get('value'))->willReturnOnConsecutiveCalls(
            $value2,
            $newValue,
        );
        $item2->expects($this->once())->method(PropertyHook::set('value'))->with($newValue);

        $yamlFlowSequence = new YamlFlowSequence($this->createStub(FlowCollectionFormat::class), [$item1, $item2], null);
        $this->assertSame($value2, $yamlFlowSequence[1], 'Index 1 should return the value of the second item.');

        $yamlFlowSequence[1] = $newValue; // @phpstan-ignore offsetAssign.valueType

        $this->assertSame($newValue, $yamlFlowSequence[1], 'Index 1 should return the new value.');
        $this->assertSame($value1, $yamlFlowSequence[0], 'The first item should be untouched.');
        $this->assertCount(2, $yamlFlowSequence, 'Updating a value should not add an item.');
    }

    public function testOffsetSetAppendsANewItemOnANullOffset(): void
    {
        $value = $this->createStub(YamlNode::class);
        $item = $this->createMock(YamlFlowSequenceItem::class);
        $item->expects($this->once())->method(PropertyHook::get('value'))->willReturn($value);

        $newValue = $this->createStub(YamlNode::class);

        $yamlFlowSequence = new YamlFlowSequence($this->createStub(FlowCollectionFormat::class), [$item], null);
        $yamlFlowSequence[] = $newValue; // @phpstan-ignore offsetAssign.valueType

        $this->assertCount(2, $yamlFlowSequence, 'Appending should add exactly one item.');
        $this->assertSame($value, $yamlFlowSequence[0], 'The existing item should keep its index.');
        $this->assertSame($newValue, $yamlFlowSequence[1], 'The appended value should be found behind the last item.');
        $this->assertTrue($yamlFlowSequence->wasChanged, 'Appending an item should mark the sequence as changed.');
        $this->assertSame(
            ' ',
            $yamlFlowSequence->data[1]->format->whitespaceBefore,
            'An appended entry is separated from the one in front of it by a single space.',
        );
        $this->assertSame(
            '',
            $yamlFlowSequence->data[1]->format->whitespaceAfter,
            'And carries no whitespace of its own behind it.',
        );
    }

    public function testTheFirstAppendedItemNeedsNoSpaceInFrontOfIt(): void
    {
        $yamlFlowSequence = new YamlFlowSequence($this->createStub(FlowCollectionFormat::class), [], null);

        $yamlFlowSequence[] = $this->createStub(YamlNode::class); // @phpstan-ignore offsetAssign.valueType

        $this->assertSame(
            '',
            $yamlFlowSequence->data[0]->format->whitespaceBefore,
            'The first entry of a collection follows no comma, so it needs no space.',
        );
    }

    public function testOffsetSetThrowsErrorOnUnknownIndex(): void
    {
        $yamlFlowSequence = new YamlFlowSequence($this->createStub(FlowCollectionFormat::class), [$this->createStub(YamlFlowSequenceItem::class)], null);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown index 1 in YamlFlowSequence with 1 items.');

        $yamlFlowSequence[1] = $this->createStub(YamlNode::class); // @phpstan-ignore offsetAssign.valueType
    }

    public function testValueHasToBeAYamlNodeInstance(): void
    {
        $yamlFlowSequence = new YamlFlowSequence($this->createStub(FlowCollectionFormat::class), [], null);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('YamlFlowSequence only allows YamlNodes as value.');

        $yamlFlowSequence[] = 'foo'; // @phpstan-ignore offsetAssign.valueType
    }

    public function testOffsetUnsetThrowsErrorOnUnknownIndex(): void
    {
        $yamlFlowSequence = new YamlFlowSequence($this->createStub(FlowCollectionFormat::class), [$this->createStub(YamlFlowSequenceItem::class)], null);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown index 3 in YamlFlowSequence with 1 items.');

        unset($yamlFlowSequence[3]);
    }

    public function testOffsetUnsetRemovesTheItemAndKeepsTheIndexesAList(): void
    {
        $item1 = $this->createStub(YamlFlowSequenceItem::class);
        $value2 = $this->createStub(YamlNode::class);
        $item2 = $this->createMock(YamlFlowSequenceItem::class);
        $item2->expects($this->once())->method(PropertyHook::get('value'))->willReturn($value2);

        $yamlFlowSequence = new YamlFlowSequence($this->createStub(FlowCollectionFormat::class), [$item1, $item2], null);

        unset($yamlFlowSequence[0]);

        $this->assertCount(1, $yamlFlowSequence, 'Removing an item should leave the sequence with one item.');
        $this->assertSame([$item2], $yamlFlowSequence->data, 'The remaining item should have moved up to index 0.');
        $this->assertSame($value2, $yamlFlowSequence[0], 'Index 0 should return the value of the remaining item.');
    }

    public function testCount(): void
    {
        $yamlFlowSequence1 = new YamlFlowSequence($this->createStub(FlowCollectionFormat::class), [], null);
        $this->assertCount(0, $yamlFlowSequence1, 'An empty sequence should count zero items.');

        $yamlFlowSequence2 = new YamlFlowSequence($this->createStub(FlowCollectionFormat::class), [
            $this->createStub(YamlFlowSequenceItem::class),
            $this->createStub(YamlFlowSequenceItem::class),
            $this->createStub(YamlFlowSequenceItem::class),
        ], null);
        $this->assertCount(3, $yamlFlowSequence2, 'A sequence should count each of its items.');
    }

    public function testIteratorYieldsTheValuesInOrder(): void
    {
        $value1 = $this->createStub(YamlNode::class);
        $item1 = $this->createMock(YamlFlowSequenceItem::class);
        $item1->expects($this->once())->method(PropertyHook::get('value'))->willReturn($value1);

        $value2 = $this->createStub(YamlNode::class);
        $item2 = $this->createMock(YamlFlowSequenceItem::class);
        $item2->expects($this->once())->method(PropertyHook::get('value'))->willReturn($value2);

        $yamlFlowSequence = new YamlFlowSequence($this->createStub(FlowCollectionFormat::class), [$item1, $item2], null);

        $iterated = [];
        foreach ($yamlFlowSequence as $index => $value) {
            $iterated[$index] = $value;
        }

        $this->assertSame([$value1, $value2], $iterated, 'Iterating should yield the values keyed by their index.');
    }

    public function testChangingTheFormatMarksTheNodeAsChanged(): void
    {
        $format = $this->createStub(FlowCollectionFormat::class);
        $newFormat = $this->createStub(FlowCollectionFormat::class);
        $parent = $this->createStub(YamlNode::class);
        // The stub skips the constructor, so its own parent has to be initialized before markAsChanged() reads it
        new \ReflectionObject($parent)->getProperty('parent')->setRawValue($parent, null);

        $node = new YamlFlowSequence($format, [], $parent);

        $this->assertSame($format, $node->format, 'The node should keep the format it was parsed with.');
        $this->assertFalse($node->wasChanged, 'A freshly parsed node is not changed.');

        $node->format = $newFormat;

        $this->assertSame($newFormat, $node->format, 'The node should carry the format it was given.');
        $this->assertTrue($node->wasChanged, 'Changing the format marks the node as changed.');
        $this->assertTrue($parent->wasChanged, 'Changing the format marks the parent as changed too.');
    }

    public function testAClosingCommentIsKeptWithoutMarkingTheNodeAsChanged(): void
    {
        $closingComment = new Comment('done', 1, 1, []);

        $node = new YamlFlowSequence(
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
        $closingComment = new Comment('done', 1, 1, []);

        $node = new YamlFlowSequence($this->createStub(FlowCollectionFormat::class), [], null);
        $this->assertNull($node->closingComment, 'A collection without a closing comment carries none.');

        $node->closingComment = $closingComment;

        $this->assertSame($closingComment, $node->closingComment, 'The node should carry the comment it was given.');
        $this->assertSame($node, $closingComment->parent, 'The closing comment should know the node holding it.');
        $this->assertTrue($node->wasChanged, 'Setting a closing comment marks the node as changed.');
    }

    public function testAClosingCommentCanBeRemoved(): void
    {
        $closingComment = new Comment('done', 1, 1, []);

        $node = new YamlFlowSequence(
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
        $closingComment = new Comment('done', 1, 1, []);

        $node = new YamlFlowSequence(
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

    public function testDataOnlyIsAListOfThePlainDataOfItsValues(): void
    {
        $value1 = $this->createMock(YamlNode::class);
        $value1->expects($this->once())->method(PropertyHook::get('dataOnly'))->willReturn('foo');
        $item1 = $this->createMock(YamlFlowSequenceItem::class);
        $item1->expects($this->once())->method(PropertyHook::get('value'))->willReturn($value1);

        $value2 = $this->createMock(YamlNode::class);
        $value2->expects($this->once())->method(PropertyHook::get('dataOnly'))->willReturn(['bar', 'baz']);
        $item2 = $this->createMock(YamlFlowSequenceItem::class);
        $item2->expects($this->once())->method(PropertyHook::get('value'))->willReturn($value2);

        $format = $this->createStub(FlowCollectionFormat::class);
        $yamlFlowSequence = new YamlFlowSequence($format, [$item1, $item2], null);

        $this->assertSame(
            ['foo', ['bar', 'baz']],
            $yamlFlowSequence->dataOnly,
            'The values should come out as a list, in order, with a nested value resolved all the way down.',
        );
    }

    public function testEmptyingTheSequenceDropsItsTrailingComma(): void
    {
        $formatWithoutComma = $this->createStub(FlowCollectionFormat::class);
        $format = $this->createMock(FlowCollectionFormat::class);
        new \ReflectionProperty(FlowCollectionFormat::class, 'hasTrailingComma')->setValue($format, true);
        $format->expects($this->once())->method('withHasTrailingComma')->with(false)->willReturn($formatWithoutComma);

        $yamlFlowSequence = new YamlFlowSequence($format, [$this->createStub(YamlFlowSequenceItem::class)], null);
        $yamlFlowSequence->data = [];

        $this->assertSame(
            $formatWithoutComma,
            $yamlFlowSequence->format,
            'A comma without an item in front of it reads back as an item, so it should be dropped.',
        );
    }

    #[DataProvider('provideTheTrailingCommaIsKeptWhereItFollowsAnItemCases')]
    public function testTheTrailingCommaIsKeptWhereItFollowsAnItem(bool $hasTrailingComma, int $itemCount): void
    {
        $format = $this->createMock(FlowCollectionFormat::class);
        new \ReflectionProperty(FlowCollectionFormat::class, 'hasTrailingComma')->setValue($format, $hasTrailingComma);
        $format->expects($this->never())->method('withHasTrailingComma');

        $yamlFlowSequence = new YamlFlowSequence($format, [], null);
        $yamlFlowSequence->data = array_fill(0, $itemCount, $this->createStub(YamlFlowSequenceItem::class));

        $this->assertSame($format, $yamlFlowSequence->format, 'The format should be kept as it is.');
    }

    /**
     * @return iterable<string, array{hasTrailingComma: bool, itemCount: int}>
     */
    public static function provideTheTrailingCommaIsKeptWhereItFollowsAnItemCases(): iterable
    {
        yield 'comma behind an item' => ['hasTrailingComma' => true, 'itemCount' => 1];

        yield 'empty sequence without a comma' => ['hasTrailingComma' => false, 'itemCount' => 0];
    }

    public function testSettingTheDataMakesTheNodeTheParentOfEveryEntry(): void
    {
        $node = new YamlFlowSequence($this->createStub(FlowCollectionFormat::class), [], null);
        $entry = $this->createStub(YamlFlowSequenceItem::class);

        $node->data = [$entry];

        $this->assertSame($node, $entry->parent, 'The node should become the parent of every new entry.');
    }

    public function testAnAppendedValueGetsItsNewEntryAsParent(): void
    {
        $node = new YamlFlowSequence($this->createStub(FlowCollectionFormat::class), [], null);
        $value = $this->createStub(YamlNode::class);

        $node[] = $value; // @phpstan-ignore offsetAssign.valueType

        $this->assertSame($node->data[0], $value->parent, 'The value should get the new entry as its parent.');
        $this->assertInstanceOf(YamlFlowSequenceItem::class, $value->parent);
    }
}
