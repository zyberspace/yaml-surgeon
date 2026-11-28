<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\Runtime\PropertyHook;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Enum\StringType;
use YamlSurgeon\Format\BlockCollectionFormat;
use YamlSurgeon\Format\FlowCollectionFormat;
use YamlSurgeon\Format\FlowMappingKeyValuePairFormat;
use YamlSurgeon\Format\FlowSequenceItemFormat;
use YamlSurgeon\Format\MappingKeyValuePairFormat;
use YamlSurgeon\Format\SequenceItemFormat;
use YamlSurgeon\Format\StringFormat;
use YamlSurgeon\Node\Anchor;
use YamlSurgeon\Node\LineComment;
use YamlSurgeon\Node\Tag;
use YamlSurgeon\Node\TrailingComment;
use YamlSurgeon\Node\YamlAlias;
use YamlSurgeon\Node\YamlFlowMapping;
use YamlSurgeon\Node\YamlFlowMappingKeyValuePair;
use YamlSurgeon\Node\YamlFlowMappingMergeKey;
use YamlSurgeon\Node\YamlFlowSequence;
use YamlSurgeon\Node\YamlFlowSequenceItem;
use YamlSurgeon\Node\YamlMapping;
use YamlSurgeon\Node\YamlMappingKeyValuePair;
use YamlSurgeon\Node\YamlMappingMergeKey;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlSequence;
use YamlSurgeon\Node\YamlSequenceItem;
use YamlSurgeon\Node\YamlString;
use YamlSurgeon\NodeConverter;

/**
 * @internal
 */
#[CoversClass(NodeConverter::class)]
#[UsesClass(Anchor::class)]
#[UsesClass(LineComment::class)]
#[UsesClass(TrailingComment::class)]
#[UsesClass(BlockCollectionFormat::class)]
#[UsesClass(FlowCollectionFormat::class)]
#[UsesClass(FlowMappingKeyValuePairFormat::class)]
#[UsesClass(FlowSequenceItemFormat::class)]
#[UsesClass(YamlFlowMapping::class)]
#[UsesClass(YamlFlowMappingKeyValuePair::class)]
#[UsesClass(YamlFlowMappingMergeKey::class)]
#[UsesClass(YamlFlowSequence::class)]
#[UsesClass(YamlFlowSequenceItem::class)]
#[UsesClass(YamlMapping::class)]
#[UsesClass(YamlMappingKeyValuePair::class)]
#[UsesClass(YamlMappingMergeKey::class)]
#[UsesClass(YamlSequence::class)]
#[UsesClass(YamlSequenceItem::class)]
#[UsesClass(MappingKeyValuePairFormat::class)]
#[UsesClass(SequenceItemFormat::class)]
#[UsesClass(StringFormat::class)]
#[UsesClass(YamlString::class)]
final class NodeConverterTest extends TestCase
{
    public function testABlockMappingIsConvertedWithItsPairsInOrder(): void
    {
        $first = $this->createStub(YamlNode::class);
        $second = $this->createStub(YamlNode::class);
        $mapping = new YamlMapping([
            new YamlMappingKeyValuePair('a', $first),
            new YamlMappingKeyValuePair(1, $second),
        ], format: $this->createStub(BlockCollectionFormat::class));

        $yamlFlowMapping = new NodeConverter()->blockMappingToFlowMapping($mapping);

        $this->assertSame(
            ['a' => $first, 1 => $second],
            iterator_to_array($yamlFlowMapping),
            'The flow mapping should hold the same keys and values in the same order.',
        );
        $this->assertSame($yamlFlowMapping->data[0], $first->parent, 'A value should move into its new pair.');
        $this->assertSame($yamlFlowMapping, $yamlFlowMapping->data[1]->parent, 'A pair should belong to the mapping.');
    }

    public function testAMappingConvertedToFlowStyleIsWrittenInThePlainestSpellingThereIs(): void
    {
        $mapping = new YamlMapping([
            new YamlMappingKeyValuePair('a', $this->createStub(YamlNode::class)),
            new YamlMappingKeyValuePair('b', $this->createStub(YamlNode::class)),
        ], format: $this->createStub(BlockCollectionFormat::class));

        $yamlFlowMapping = new NodeConverter()->blockMappingToFlowMapping($mapping);

        $this->assertSame(
            get_object_vars(new FlowCollectionFormat()),
            get_object_vars($yamlFlowMapping->format),
            'The mapping should get braces and nothing else.',
        );
        $this->assertSame(
            get_object_vars(new FlowMappingKeyValuePairFormat()),
            get_object_vars($yamlFlowMapping->data[0]->format),
            'The first pair follows no comma, so it should need no space.',
        );
        $this->assertSame(
            get_object_vars(new FlowMappingKeyValuePairFormat()),
            get_object_vars($yamlFlowMapping->data[1]->format),
            'Every pair behind it should keep the default format, which writes one space behind a comma.',
        );
    }

    public function testAMappingWithOnePairConvertedToFlowStyleHasBraces(): void
    {
        $mapping = new YamlMapping(
            [new YamlMappingKeyValuePair('a', $this->createStub(YamlNode::class))],
            format: $this->createStub(BlockCollectionFormat::class),
        );

        $yamlFlowMapping = new NodeConverter()->blockMappingToFlowMapping($mapping);

        $this->assertTrue(
            $yamlFlowMapping->format->hasBraces,
            'Only a mapping inside a flow sequence can do without braces, and only one the parser read there.',
        );
    }

    public function testAMappingConvertedToFlowStyleKeepsItsCommentsAnchorAndTag(): void
    {
        $lineComment = new LineComment('line')->withLeadingSpaces(0);
        $trailingComment = new TrailingComment('trailing')->withLeadingSpaces(0);
        $anchor = new Anchor('x');
        $tag = $this->createStub(Tag::class);
        $mapping = new YamlMapping(
            format: $this->createStub(BlockCollectionFormat::class),
            lineComment: $lineComment,
            trailingComment: $trailingComment,
        );
        $mapping->possibleAnchors = ['x', 'y'];
        new \ReflectionObject($mapping)->getProperty('anchor')->setRawValue($mapping, $anchor);
        new \ReflectionObject($mapping)->getProperty('tag')->setRawValue($mapping, $tag);

        $yamlFlowMapping = new NodeConverter()->blockMappingToFlowMapping($mapping);

        $this->assertSame($lineComment, $yamlFlowMapping->lineComment, 'The line comment should move along.');
        $this->assertSame($trailingComment, $yamlFlowMapping->trailingComment, 'The trailing comment should too.');
        $this->assertNull($yamlFlowMapping->closingComment, 'A block collection has no closing comment to pass on.');
        $this->assertSame($anchor, $yamlFlowMapping->anchor, 'The anchor should move along.');
        $this->assertSame($tag, $yamlFlowMapping->tag, 'The tag should move along.');
        $this->assertSame(
            ['x', 'y'],
            $yamlFlowMapping->possibleAnchors,
            'The anchors below the mapping should still be found.',
        );
    }

    public function testAPairConvertedToFlowStyleKeepsItsCommentsAndKeyTag(): void
    {
        $lineComment = new LineComment('line')->withLeadingSpaces(0);
        $trailingComment = new TrailingComment('trailing')->withLeadingSpaces(0);
        $keyTag = $this->createStub(Tag::class);
        $mapping = new YamlMapping([
            new YamlMappingKeyValuePair(
                'a',
                $this->createStub(YamlNode::class),
                lineComment: $lineComment,
                trailingComment: $trailingComment,
                keyTag: $keyTag,
            ),
        ], format: $this->createStub(BlockCollectionFormat::class));

        $pair = new NodeConverter()->blockMappingToFlowMapping($mapping)->data[0];

        $this->assertInstanceOf(YamlFlowMappingKeyValuePair::class, $pair);
        $this->assertSame($lineComment, $pair->lineComment, 'The line comment should move along.');
        $this->assertSame($trailingComment, $pair->trailingComment, 'The trailing comment should move along.');
        $this->assertSame($keyTag, $pair->keyTag, 'The tag of the key should move along.');
    }

    public function testABlockMergeKeyIsConvertedWithItsComments(): void
    {
        $value = $this->createStub(YamlNode::class);
        $lineComment = new LineComment('line')->withLeadingSpaces(0);
        $trailingComment = new TrailingComment('trailing')->withLeadingSpaces(0);
        $mapping = new YamlMapping([
            new YamlMappingMergeKey($value, lineComment: $lineComment, trailingComment: $trailingComment),
            new YamlMappingKeyValuePair('a', $this->createStub(YamlNode::class)),
        ], format: $this->createStub(BlockCollectionFormat::class));

        $yamlFlowMapping = new NodeConverter()->blockMappingToFlowMapping($mapping);
        $mergeKey = $yamlFlowMapping->data[0];

        $this->assertInstanceOf(
            YamlFlowMappingKeyValuePair::class,
            $yamlFlowMapping->data[1],
            'A pair behind the merge key should be converted too.',
        );
        $this->assertInstanceOf(YamlFlowMappingMergeKey::class, $mergeKey);
        $this->assertSame($value, $mergeKey->value, 'The merge key should merge the same value.');
        $this->assertSame($mergeKey, $value->parent, 'The value should move into the new merge key.');
        $this->assertSame($lineComment, $mergeKey->lineComment, 'The line comment should move along.');
        $this->assertSame($trailingComment, $mergeKey->trailingComment, 'The trailing comment should move along.');
    }

    public function testTheBlockCollectionsBelowAConvertedMappingAreConvertedToo(): void
    {
        $mapping = new YamlMapping([
            new YamlMappingKeyValuePair('m', new YamlMapping(format: $this->createStub(BlockCollectionFormat::class))),
            new YamlMappingKeyValuePair(
                's',
                new YamlSequence(format: $this->createStub(BlockCollectionFormat::class)),
            ),
        ], format: $this->createStub(BlockCollectionFormat::class));

        $yamlFlowMapping = new NodeConverter()->blockMappingToFlowMapping($mapping);

        $this->assertInstanceOf(
            YamlFlowMapping::class,
            $yamlFlowMapping['m'],
            'A flow mapping can not hold a block mapping.',
        );
        $this->assertInstanceOf(
            YamlFlowSequence::class,
            $yamlFlowMapping['s'],
            'A flow mapping can not hold a block sequence.',
        );
    }

    public function testABlockSequenceIsConvertedWithItsItemsInOrder(): void
    {
        $first = $this->createStub(YamlNode::class);
        $second = $this->createStub(YamlNode::class);
        $sequence = new YamlSequence(
            [new YamlSequenceItem($first), new YamlSequenceItem($second)],
            format: $this->createStub(BlockCollectionFormat::class),
        );

        $yamlFlowSequence = new NodeConverter()->blockSequenceToFlowSequence($sequence);

        $this->assertSame(
            [$first, $second],
            iterator_to_array($yamlFlowSequence),
            'The flow sequence should hold the same values in the same order.',
        );
        $this->assertSame($yamlFlowSequence->data[0], $first->parent, 'A value should move into its new item.');
        $this->assertSame(
            $yamlFlowSequence,
            $yamlFlowSequence->data[1]->parent,
            'An item should belong to the sequence.',
        );
    }

    public function testASequenceConvertedToFlowStyleIsWrittenInThePlainestSpellingThereIs(): void
    {
        $sequence = new YamlSequence([
            new YamlSequenceItem($this->createStub(YamlNode::class)),
            new YamlSequenceItem($this->createStub(YamlNode::class)),
        ], format: $this->createStub(BlockCollectionFormat::class));

        $yamlFlowSequence = new NodeConverter()->blockSequenceToFlowSequence($sequence);

        $this->assertSame(
            get_object_vars(new FlowCollectionFormat()),
            get_object_vars($yamlFlowSequence->format),
            'The sequence should get brackets and nothing else.',
        );
        $this->assertSame(
            get_object_vars(new FlowSequenceItemFormat()),
            get_object_vars($yamlFlowSequence->data[0]->format),
            'The first item follows no comma, so it should need no space.',
        );
        $this->assertSame(
            get_object_vars(new FlowSequenceItemFormat()),
            get_object_vars($yamlFlowSequence->data[1]->format),
            'Every item behind it should keep the default format, which writes one space behind a comma.',
        );
    }

    public function testASequenceConvertedToFlowStyleKeepsItsCommentsAnchorAndTag(): void
    {
        $lineComment = new LineComment('line')->withLeadingSpaces(0);
        $trailingComment = new TrailingComment('trailing')->withLeadingSpaces(0);
        $anchor = new Anchor('x');
        $tag = $this->createStub(Tag::class);
        $sequence = new YamlSequence(
            format: $this->createStub(BlockCollectionFormat::class),
            lineComment: $lineComment,
            trailingComment: $trailingComment,
        );
        $sequence->possibleAnchors = ['x', 'y'];
        new \ReflectionObject($sequence)->getProperty('anchor')->setRawValue($sequence, $anchor);
        new \ReflectionObject($sequence)->getProperty('tag')->setRawValue($sequence, $tag);

        $yamlFlowSequence = new NodeConverter()->blockSequenceToFlowSequence($sequence);

        $this->assertSame($lineComment, $yamlFlowSequence->lineComment, 'The line comment should move along.');
        $this->assertSame($trailingComment, $yamlFlowSequence->trailingComment, 'The trailing comment should too.');
        $this->assertNull($yamlFlowSequence->closingComment, 'A block collection has no closing comment to pass on.');
        $this->assertSame($anchor, $yamlFlowSequence->anchor, 'The anchor should move along.');
        $this->assertSame($tag, $yamlFlowSequence->tag, 'The tag should move along.');
        $this->assertSame(
            ['x', 'y'],
            $yamlFlowSequence->possibleAnchors,
            'The anchors below the sequence should still be found.',
        );
    }

    public function testAnItemConvertedToFlowStyleKeepsItsComments(): void
    {
        $lineComment = new LineComment('line')->withLeadingSpaces(0);
        $trailingComment = new TrailingComment('trailing')->withLeadingSpaces(0);
        $sequence = new YamlSequence([
            new YamlSequenceItem(
                $this->createStub(YamlNode::class),
                lineComment: $lineComment,
                trailingComment: $trailingComment,
            ),
        ], format: $this->createStub(BlockCollectionFormat::class));

        $item = new NodeConverter()->blockSequenceToFlowSequence($sequence)->data[0];

        $this->assertSame($lineComment, $item->lineComment, 'The line comment should move along.');
        $this->assertSame($trailingComment, $item->trailingComment, 'The trailing comment should move along.');
    }

    public function testTheBlockCollectionsBelowAConvertedSequenceAreConvertedToo(): void
    {
        $sequence = new YamlSequence([
            new YamlSequenceItem(new YamlMapping(format: $this->createStub(BlockCollectionFormat::class))),
            new YamlSequenceItem(new YamlSequence(format: $this->createStub(BlockCollectionFormat::class))),
        ], format: $this->createStub(BlockCollectionFormat::class));

        $yamlFlowSequence = new NodeConverter()->blockSequenceToFlowSequence($sequence);

        $this->assertInstanceOf(
            YamlFlowMapping::class,
            $yamlFlowSequence[0],
            'A flow sequence can not hold a block mapping.',
        );
        $this->assertInstanceOf(
            YamlFlowSequence::class,
            $yamlFlowSequence[1],
            'A flow sequence can not hold a block sequence.',
        );
    }

    public function testAFlowMappingIsConvertedWithItsPairsInOrder(): void
    {
        $first = $this->createStub(YamlNode::class);
        $second = $this->createStub(YamlNode::class);
        $pairFormat = new FlowMappingKeyValuePairFormat();
        $flowMapping = new YamlFlowMapping([
            new YamlFlowMappingKeyValuePair('a', $first, format: $pairFormat),
            new YamlFlowMappingKeyValuePair(1, $second, format: $pairFormat),
        ]);

        $yamlMapping = new NodeConverter()->flowMappingToBlockMapping($flowMapping);

        $this->assertSame(
            ['a' => $first, 1 => $second],
            iterator_to_array($yamlMapping),
            'The block mapping should hold the same keys and values in the same order.',
        );
        $this->assertSame($yamlMapping->data[0], $first->parent, 'A value should move into its new pair.');
        $this->assertSame($yamlMapping, $yamlMapping->data[1]->parent, 'A pair should belong to the mapping.');
    }

    public function testAMappingConvertedToBlockStyleKeepsItsCommentsAnchorAndTag(): void
    {
        $lineComment = new LineComment('line')->withLeadingSpaces(0);
        $trailingComment = new TrailingComment('trailing')->withLeadingSpaces(0);
        $anchor = new Anchor('x');
        $tag = $this->createStub(Tag::class);
        $flowMapping = new YamlFlowMapping(
            lineComment: $lineComment,
            trailingComment: $trailingComment,
        );
        $flowMapping->possibleAnchors = ['x', 'y'];
        new \ReflectionObject($flowMapping)->getProperty('anchor')->setRawValue($flowMapping, $anchor);
        new \ReflectionObject($flowMapping)->getProperty('tag')->setRawValue($flowMapping, $tag);

        $yamlMapping = new NodeConverter()->flowMappingToBlockMapping($flowMapping);

        $this->assertSame($lineComment, $yamlMapping->lineComment, 'The line comment should move along.');
        $this->assertSame($trailingComment, $yamlMapping->trailingComment, 'The trailing comment should too.');
        $this->assertSame($anchor, $yamlMapping->anchor, 'The anchor should move along.');
        $this->assertSame($tag, $yamlMapping->tag, 'The tag should move along.');
        $this->assertSame(['x', 'y'], $yamlMapping->possibleAnchors, 'The anchors below should still be found.');
    }

    #[DataProvider('provideTheClosingCommentOfAMappingConvertedToBlockStyleTrailsTheLastValueCases')]
    public function testTheClosingCommentOfAMappingConvertedToBlockStyleTrailsTheLastValue(
        ?TrailingComment $trailingComment,
        TrailingComment $expectedComment,
    ): void {
        $first = $this->createMock(YamlNode::class);
        $first->expects($this->never())->method(PropertyHook::set('trailingComment'));
        $last = $this->createMock(YamlNode::class);
        new \ReflectionObject($last)->getProperty('trailingComment')->setRawValue($last, $trailingComment);
        $last->expects($this->once())
            ->method(PropertyHook::set('trailingComment'))
            ->with($this->equalTo($expectedComment))
        ;
        $pairFormat = new FlowMappingKeyValuePairFormat();
        $flowMapping = new YamlFlowMapping(
            [
                new YamlFlowMappingKeyValuePair('a', $first, format: $pairFormat),
                new YamlFlowMappingKeyValuePair('b', $last, format: $pairFormat),
            ],
            closingComment: new LineComment('closing')
                ->withIndentation(2)
                ->withLeadingSpaces(0)
                ->withBlankLines([1 => 1]),
        );

        new NodeConverter()->flowMappingToBlockMapping($flowMapping);
    }

    /**
     * @return iterable<string, array{trailingComment: null|TrailingComment, expectedComment: TrailingComment}>
     */
    public static function provideTheClosingCommentOfAMappingConvertedToBlockStyleTrailsTheLastValueCases(): iterable
    {
        yield 'last value without a trailing comment' => [
            'trailingComment' => null,
            'expectedComment' => new TrailingComment('closing')->withLeadingSpaces(0),
        ];

        yield 'last value with a trailing comment' => [
            'trailingComment' => new TrailingComment('trailing')->withSpacesBefore(2),
            'expectedComment' => new TrailingComment("trailing\nclosing")->withSpacesBefore(2),
        ];
    }

    public function testAMappingWithoutPairsCanNotTakeItsClosingCommentToBlockStyle(): void
    {
        $flowMapping = new YamlFlowMapping(closingComment: new LineComment('closing'));

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'A flow mapping without entries has no place for its closing comment in block style.',
        );

        new NodeConverter()->flowMappingToBlockMapping($flowMapping);
    }

    public function testAPairConvertedToBlockStyleKeepsItsCommentsAndKeyTag(): void
    {
        $lineComment = new LineComment('line')->withLeadingSpaces(0);
        $trailingComment = new TrailingComment('trailing')->withLeadingSpaces(0);
        $keyTag = $this->createStub(Tag::class);
        $flowMapping = new YamlFlowMapping([
            new YamlFlowMappingKeyValuePair(
                'a',
                $this->createStub(YamlNode::class),
                lineComment: $lineComment,
                trailingComment: $trailingComment,
                keyTag: $keyTag,
            ),
        ]);

        $pair = new NodeConverter()->flowMappingToBlockMapping($flowMapping)->data[0];

        $this->assertInstanceOf(YamlMappingKeyValuePair::class, $pair);
        $this->assertSame($lineComment, $pair->lineComment, 'The line comment should move along.');
        $this->assertSame($trailingComment, $pair->trailingComment, 'The trailing comment should move along.');
        $this->assertSame($keyTag, $pair->keyTag, 'The tag of the key should move along.');
    }

    public function testAFlowMergeKeyIsConvertedWithItsComments(): void
    {
        $value = $this->createStub(YamlNode::class);
        $lineComment = new LineComment('line')->withLeadingSpaces(0);
        $trailingComment = new TrailingComment('trailing')->withLeadingSpaces(0);
        $format = new FlowMappingKeyValuePairFormat();
        $flowMapping = new YamlFlowMapping([
            new YamlFlowMappingMergeKey(
                $value,
                format: $format,
                lineComment: $lineComment,
                trailingComment: $trailingComment,
            ),
            new YamlFlowMappingKeyValuePair('a', $this->createStub(YamlNode::class), format: $format),
        ]);

        $yamlMapping = new NodeConverter()->flowMappingToBlockMapping($flowMapping);
        $mergeKey = $yamlMapping->data[0];

        $this->assertInstanceOf(
            YamlMappingKeyValuePair::class,
            $yamlMapping->data[1],
            'A pair behind the merge key should be converted too.',
        );
        $this->assertInstanceOf(YamlMappingMergeKey::class, $mergeKey);
        $this->assertSame($value, $mergeKey->value, 'The merge key should merge the same value.');
        $this->assertSame($mergeKey, $value->parent, 'The value should move into the new merge key.');
        $this->assertSame($lineComment, $mergeKey->lineComment, 'The line comment should move along.');
        $this->assertSame($trailingComment, $mergeKey->trailingComment, 'The trailing comment should move along.');
    }

    public function testTheFlowCollectionsBelowAConvertedMappingAreConvertedByDefault(): void
    {
        $pairFormat = new FlowMappingKeyValuePairFormat();
        $flowMapping = new YamlFlowMapping([
            new YamlFlowMappingKeyValuePair('m', new YamlFlowMapping(), format: $pairFormat),
            new YamlFlowMappingKeyValuePair('s', new YamlFlowSequence(), format: $pairFormat),
        ]);

        $yamlMapping = new NodeConverter()->flowMappingToBlockMapping($flowMapping);

        $this->assertInstanceOf(
            YamlMapping::class,
            $yamlMapping['m'],
            'A flow mapping below should become a block one.',
        );
        $this->assertInstanceOf(
            YamlSequence::class,
            $yamlMapping['s'],
            'A flow sequence below should become a block one.',
        );
    }

    public function testTheFlowCollectionsBelowAConvertedMappingStayWithoutADeepConversion(): void
    {
        $nestedSequence = $this->createStub(YamlFlowSequence::class);
        $flowMapping = new YamlFlowMapping([
            new YamlFlowMappingKeyValuePair('s', $nestedSequence),
        ]);

        $yamlMapping = new NodeConverter()->flowMappingToBlockMapping($flowMapping, false);

        $this->assertSame($nestedSequence, $yamlMapping['s'], 'A block mapping can hold a flow sequence as it is.');
    }

    public function testAFlowSequenceIsConvertedWithItsItemsInOrder(): void
    {
        $first = $this->createStub(YamlNode::class);
        $second = $this->createStub(YamlNode::class);
        $itemFormat = $this->createStub(FlowSequenceItemFormat::class);
        $flowSequence = new YamlFlowSequence([
            new YamlFlowSequenceItem($first, format: $itemFormat),
            new YamlFlowSequenceItem($second, format: $itemFormat),
        ]);

        $yamlSequence = new NodeConverter()->flowSequenceToBlockSequence($flowSequence);

        $this->assertSame(
            [$first, $second],
            iterator_to_array($yamlSequence),
            'The block sequence should hold the same values in the same order.',
        );
        $this->assertSame($yamlSequence->data[0], $first->parent, 'A value should move into its new item.');
        $this->assertSame($yamlSequence, $yamlSequence->data[1]->parent, 'An item should belong to the sequence.');
    }

    public function testASequenceConvertedToBlockStyleKeepsItsCommentsAnchorAndTag(): void
    {
        $lineComment = new LineComment('line')->withLeadingSpaces(0);
        $trailingComment = new TrailingComment('trailing')->withLeadingSpaces(0);
        $anchor = new Anchor('x');
        $tag = $this->createStub(Tag::class);
        $flowSequence = new YamlFlowSequence(
            lineComment: $lineComment,
            trailingComment: $trailingComment,
        );
        $flowSequence->possibleAnchors = ['x', 'y'];
        new \ReflectionObject($flowSequence)->getProperty('anchor')->setRawValue($flowSequence, $anchor);
        new \ReflectionObject($flowSequence)->getProperty('tag')->setRawValue($flowSequence, $tag);

        $yamlSequence = new NodeConverter()->flowSequenceToBlockSequence($flowSequence);

        $this->assertSame($lineComment, $yamlSequence->lineComment, 'The line comment should move along.');
        $this->assertSame($trailingComment, $yamlSequence->trailingComment, 'The trailing comment should too.');
        $this->assertSame($anchor, $yamlSequence->anchor, 'The anchor should move along.');
        $this->assertSame($tag, $yamlSequence->tag, 'The tag should move along.');
        $this->assertSame(['x', 'y'], $yamlSequence->possibleAnchors, 'The anchors below should still be found.');
    }

    #[DataProvider('provideTheClosingCommentOfASequenceConvertedToBlockStyleTrailsTheLastValueCases')]
    public function testTheClosingCommentOfASequenceConvertedToBlockStyleTrailsTheLastValue(
        ?TrailingComment $trailingComment,
        TrailingComment $expectedComment,
    ): void {
        $first = $this->createMock(YamlNode::class);
        $first->expects($this->never())->method(PropertyHook::set('trailingComment'));
        $last = $this->createMock(YamlNode::class);
        new \ReflectionObject($last)->getProperty('trailingComment')->setRawValue($last, $trailingComment);
        $last->expects($this->once())
            ->method(PropertyHook::set('trailingComment'))
            ->with($this->equalTo($expectedComment))
        ;
        $itemFormat = $this->createStub(FlowSequenceItemFormat::class);
        $flowSequence = new YamlFlowSequence(
            [
                new YamlFlowSequenceItem($first, format: $itemFormat),
                new YamlFlowSequenceItem($last, format: $itemFormat),
            ],
            closingComment: new LineComment('closing')
                ->withIndentation(2)
                ->withLeadingSpaces(0)
                ->withBlankLines([1 => 1]),
        );

        new NodeConverter()->flowSequenceToBlockSequence($flowSequence);
    }

    /**
     * @return iterable<string, array{trailingComment: null|TrailingComment, expectedComment: TrailingComment}>
     */
    public static function provideTheClosingCommentOfASequenceConvertedToBlockStyleTrailsTheLastValueCases(): iterable
    {
        yield 'last value without a trailing comment' => [
            'trailingComment' => null,
            'expectedComment' => new TrailingComment('closing')->withLeadingSpaces(0),
        ];

        yield 'last value with a trailing comment' => [
            'trailingComment' => new TrailingComment('trailing')->withSpacesBefore(2),
            'expectedComment' => new TrailingComment("trailing\nclosing")->withSpacesBefore(2),
        ];
    }

    public function testASequenceWithoutItemsCanNotTakeItsClosingCommentToBlockStyle(): void
    {
        $flowSequence = new YamlFlowSequence(closingComment: new LineComment('closing'));

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'A flow sequence without entries has no place for its closing comment in block style.',
        );

        new NodeConverter()->flowSequenceToBlockSequence($flowSequence);
    }

    public function testAnItemConvertedToBlockStyleKeepsItsComments(): void
    {
        $lineComment = new LineComment('line')->withLeadingSpaces(0);
        $trailingComment = new TrailingComment('trailing')->withLeadingSpaces(0);
        $flowSequence = new YamlFlowSequence([
            new YamlFlowSequenceItem(
                $this->createStub(YamlNode::class),
                format: $this->createStub(FlowSequenceItemFormat::class),
                lineComment: $lineComment,
                trailingComment: $trailingComment,
            ),
        ]);

        $item = new NodeConverter()->flowSequenceToBlockSequence($flowSequence)->data[0];

        $this->assertSame($lineComment, $item->lineComment, 'The line comment should move along.');
        $this->assertSame($trailingComment, $item->trailingComment, 'The trailing comment should move along.');
    }

    public function testTheFlowCollectionsBelowAConvertedSequenceAreConvertedByDefault(): void
    {
        $itemFormat = $this->createStub(FlowSequenceItemFormat::class);
        $flowSequence = new YamlFlowSequence([
            new YamlFlowSequenceItem(new YamlFlowMapping(), format: $itemFormat),
            new YamlFlowSequenceItem(new YamlFlowSequence(), format: $itemFormat),
        ]);

        $yamlSequence = new NodeConverter()->flowSequenceToBlockSequence($flowSequence);

        $this->assertInstanceOf(
            YamlMapping::class,
            $yamlSequence[0],
            'A flow mapping below should become a block one.',
        );
        $this->assertInstanceOf(
            YamlSequence::class,
            $yamlSequence[1],
            'A flow sequence below should become a block one.',
        );
    }

    public function testTheFlowCollectionsBelowAConvertedSequenceStayWithoutADeepConversion(): void
    {
        $nestedSequence = $this->createStub(YamlFlowSequence::class);
        $flowSequence = new YamlFlowSequence([
            new YamlFlowSequenceItem($nestedSequence, format: $this->createStub(FlowSequenceItemFormat::class)),
        ]);

        $yamlSequence = new NodeConverter()->flowSequenceToBlockSequence($flowSequence, false);

        $this->assertSame($nestedSequence, $yamlSequence[0], 'A block sequence can hold a flow sequence as it is.');
    }

    public function testAKeyConvertedToFlowStyleKeepsItsQuotingAndGetsTheQuotesFlowStyleNeeds(): void
    {
        $mapping = new YamlMapping([
            new YamlMappingKeyValuePair(
                'a',
                $this->createStub(YamlNode::class),
                format: new MappingKeyValuePairFormat()->withKeyType(StringType::DOUBLE_QUOTED),
            ),
            new YamlMappingKeyValuePair('b, c', $this->createStub(YamlNode::class)),
        ], format: $this->createStub(BlockCollectionFormat::class));

        $flowMapping = new NodeConverter()->blockMappingToFlowMapping($mapping);

        $this->assertSame(
            [StringType::DOUBLE_QUOTED, StringType::SINGLE_QUOTED],
            array_map(
                static fn (
                    YamlFlowMappingKeyValuePair|YamlFlowMappingMergeKey $pair,
                ): StringType => $pair->format->keyType,
                $flowMapping->data,
            ),
            'A quoted key should stay quoted, and a plain key with a comma needs quotes in flow style.',
        );
    }

    public function testAKeyConvertedToBlockStyleKeepsItsQuoting(): void
    {
        $flowMapping = new YamlFlowMapping([
            new YamlFlowMappingKeyValuePair(
                'a',
                $this->createStub(YamlNode::class),
                format: new FlowMappingKeyValuePairFormat()->withKeyType(StringType::SINGLE_QUOTED),
            ),
        ]);

        $mapping = new NodeConverter()->flowMappingToBlockMapping($flowMapping);

        $this->assertSame(
            StringType::SINGLE_QUOTED,
            $mapping->data[0]->format->keyType,
            'A quoted key should stay quoted in block style.',
        );
    }

    public function testAnAliasAsKeyStaysAnAliasInFlowStyle(): void
    {
        $keyAlias = $this->createMock(YamlAlias::class);
        $keyAlias->expects($this->never())->method(PropertyHook::get('dataOnly'));
        $mapping = new YamlMapping([
            new YamlMappingKeyValuePair($keyAlias, $this->createStub(YamlNode::class)),
        ], format: $this->createStub(BlockCollectionFormat::class));

        $pair = new NodeConverter()->blockMappingToFlowMapping($mapping)->data[0];

        $this->assertInstanceOf(YamlFlowMappingKeyValuePair::class, $pair);
        $this->assertSame($keyAlias, $pair->keyAlias, 'The alias should stay in place of the key.');
        $this->assertSame($pair, $keyAlias->parent, 'The alias should move into the new pair.');
    }

    public function testAnAliasAsKeyStaysAnAliasInBlockStyle(): void
    {
        $keyAlias = $this->createMock(YamlAlias::class);
        $keyAlias->expects($this->never())->method(PropertyHook::get('dataOnly'));
        $flowMapping = new YamlFlowMapping([
            new YamlFlowMappingKeyValuePair($keyAlias, $this->createStub(YamlNode::class)),
        ]);

        $pair = new NodeConverter()->flowMappingToBlockMapping($flowMapping)->data[0];

        $this->assertInstanceOf(YamlMappingKeyValuePair::class, $pair);
        $this->assertSame($keyAlias, $pair->keyAlias, 'The alias should stay in place of the key.');
        $this->assertSame($pair, $keyAlias->parent, 'The alias should move into the new pair.');
    }

    public function testAKeyAnchorCanNotBeConvertedToBlockStyle(): void
    {
        $flowMapping = new YamlFlowMapping([
            new YamlFlowMappingKeyValuePair('b', $this->createStub(YamlNode::class), keyAnchor: new Anchor('a')),
        ]);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'A block mapping key can not carry an anchor. Remove the anchor "&a" of the key "b" first.',
        );

        new NodeConverter()->flowMappingToBlockMapping($flowMapping);
    }

    public function testAKeyAnchorBelowAConvertedMappingCanNotBeConvertedToBlockStyle(): void
    {
        $nestedMapping = new YamlFlowMapping([
            new YamlFlowMappingKeyValuePair('b', $this->createStub(YamlNode::class), keyAnchor: new Anchor('a')),
        ]);
        $flowMapping = new YamlFlowMapping([
            new YamlFlowMappingKeyValuePair('m', $nestedMapping),
        ]);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'A block mapping key can not carry an anchor. Remove the anchor "&a" of the key "b" first.',
        );

        new NodeConverter()->flowMappingToBlockMapping($flowMapping);
    }

    public function testAKeyAnchorBelowAConvertedSequenceCanNotBeConvertedToBlockStyle(): void
    {
        $nestedMapping = new YamlFlowMapping([
            new YamlFlowMappingKeyValuePair('b', $this->createStub(YamlNode::class), keyAnchor: new Anchor('a')),
        ]);
        $flowSequence = new YamlFlowSequence([new YamlFlowSequenceItem($nestedMapping)]);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'A block mapping key can not carry an anchor. Remove the anchor "&a" of the key "b" first.',
        );

        new NodeConverter()->flowSequenceToBlockSequence($flowSequence);
    }

    public function testAKeyAnchorBelowStaysWithoutADeepConversion(): void
    {
        $nestedMapping = new YamlFlowMapping([
            new YamlFlowMappingKeyValuePair('b', $this->createStub(YamlNode::class), keyAnchor: new Anchor('a')),
        ]);
        $flowMapping = new YamlFlowMapping([
            new YamlFlowMappingKeyValuePair('m', $nestedMapping),
            new YamlFlowMappingKeyValuePair('s', $this->createStub(YamlNode::class)),
        ]);
        $flowSequence = new YamlFlowSequence([
            new YamlFlowSequenceItem($nestedMapping),
            new YamlFlowSequenceItem($this->createStub(YamlNode::class)),
        ]);

        $this->assertSame(
            $nestedMapping,
            new NodeConverter()->flowMappingToBlockMapping($flowMapping, false)['m'],
            'A flow mapping that stays in flow style keeps the anchor of its key.',
        );
        $this->assertSame(
            $nestedMapping,
            new NodeConverter()->flowSequenceToBlockSequence($flowSequence, false)[0],
            'A flow mapping that stays in flow style keeps the anchor of its key, below a sequence as well.',
        );
    }

    public function testARefusedConversionMovesNoValue(): void
    {
        $value = $this->createStub(YamlNode::class);
        $pair = new YamlFlowMappingKeyValuePair('a', $value);
        $pair->adoptChild($value);
        $flowMapping = new YamlFlowMapping([
            $pair,
            new YamlFlowMappingKeyValuePair('b', $this->createStub(YamlNode::class), keyAnchor: new Anchor('a')),
        ]);

        try {
            new NodeConverter()->flowMappingToBlockMapping($flowMapping);
            $this->fail('A key anchor should refuse the conversion.');
        } catch (\InvalidArgumentException) {
        }

        $this->assertSame($pair, $value->parent, 'A refused conversion should leave every value where it was.');
    }

    public function testARefusedConversionMovesNoValueInFrontOfACollectionBelow(): void
    {
        $nestedMapping = new YamlFlowMapping([
            new YamlFlowMappingKeyValuePair('b', $this->createStub(YamlNode::class), keyAnchor: new Anchor('a')),
        ]);
        $mappingValue = $this->createStub(YamlNode::class);
        $pair = new YamlFlowMappingKeyValuePair('a', $mappingValue);
        $pair->adoptChild($mappingValue);
        $flowMapping = new YamlFlowMapping([$pair, new YamlFlowMappingKeyValuePair('m', $nestedMapping)]);
        $sequenceValue = $this->createStub(YamlNode::class);
        $item = new YamlFlowSequenceItem($sequenceValue);
        $item->adoptChild($sequenceValue);
        $flowSequence = new YamlFlowSequence([$item, new YamlFlowSequenceItem($nestedMapping)]);

        try {
            new NodeConverter()->flowMappingToBlockMapping($flowMapping);
            $this->fail('A key anchor below the mapping should refuse the conversion.');
        } catch (\InvalidArgumentException) {
        }

        try {
            new NodeConverter()->flowSequenceToBlockSequence($flowSequence);
            $this->fail('A key anchor below the sequence should refuse the conversion.');
        } catch (\InvalidArgumentException) {
        }

        $this->assertSame($pair, $mappingValue->parent, 'A refused conversion should leave every value of the mapping.');
        $this->assertSame($item, $sequenceValue->parent, 'A refused conversion should leave every value of the sequence.');
    }
}
