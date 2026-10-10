<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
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
use YamlSurgeon\Node\Comment;
use YamlSurgeon\Node\Tag;
use YamlSurgeon\Node\YamlDocument;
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
#[UsesClass(Comment::class)]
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
        $mapping = new YamlMapping($this->createStub(BlockCollectionFormat::class), [
            new YamlMappingKeyValuePair(
                new MappingKeyValuePairFormat(StringType::PLAIN, '', '', ' '),
                'a',
                $first,
                null,
            ),
            new YamlMappingKeyValuePair(
                new MappingKeyValuePairFormat(StringType::PLAIN, '', '', ' '),
                1,
                $second,
                null,
            ),
        ], null);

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
        $mapping = new YamlMapping($this->createStub(BlockCollectionFormat::class), [
            new YamlMappingKeyValuePair(
                new MappingKeyValuePairFormat(StringType::PLAIN, '', '', ' '),
                'a',
                $this->createStub(YamlNode::class),
                null,
            ),
            new YamlMappingKeyValuePair(
                new MappingKeyValuePairFormat(StringType::PLAIN, '', '', ' '),
                'b',
                $this->createStub(YamlNode::class),
                null,
            ),
        ], null);

        $yamlFlowMapping = new NodeConverter()->blockMappingToFlowMapping($mapping);

        $this->assertEquals(
            new FlowCollectionFormat(true, false, '', ''),
            $yamlFlowMapping->format,
            'The mapping should get braces and nothing else.',
        );
        $this->assertEquals(
            new FlowMappingKeyValuePairFormat(StringType::PLAIN, '', '', '', ' ', ''),
            $yamlFlowMapping->data[0]->format,
            'The first pair follows no comma, so it should need no space.',
        );
        $this->assertEquals(
            new FlowMappingKeyValuePairFormat(StringType::PLAIN, '', ' ', '', ' ', ''),
            $yamlFlowMapping->data[1]->format,
            'Every pair behind it should be separated by a single space.',
        );
    }

    public function testAMappingWithOnePairConvertedToFlowStyleHasBraces(): void
    {
        $mapping = new YamlMapping(
            $this->createStub(BlockCollectionFormat::class),
            [new YamlMappingKeyValuePair(
                new MappingKeyValuePairFormat(StringType::PLAIN, '', '', ' '),
                'a',
                $this->createStub(YamlNode::class),
                null,
            )],
            null,
        );

        $yamlFlowMapping = new NodeConverter()->blockMappingToFlowMapping($mapping);

        $this->assertTrue(
            $yamlFlowMapping->format->hasBraces,
            'Only a mapping inside a flow sequence can do without braces, and only one the parser read there.',
        );
    }

    public function testAMappingConvertedToFlowStyleKeepsItsCommentsAnchorAndTag(): void
    {
        $lineComment = new Comment('line', 1, 0, []);
        $trailingComment = new Comment('trailing', 1, 0, []);
        $closingComment = new Comment('closing', 1, 0, []);
        $anchor = new Anchor('x', ' ');
        $tag = $this->createStub(Tag::class);
        $mapping = new YamlMapping(
            $this->createStub(BlockCollectionFormat::class),
            [],
            null,
            null,
            $lineComment,
            $trailingComment,
            $closingComment,
        );
        $mapping->possibleAnchors = ['x', 'y'];
        new \ReflectionObject($mapping)->getProperty('anchor')->setRawValue($mapping, $anchor);
        new \ReflectionObject($mapping)->getProperty('tag')->setRawValue($mapping, $tag);

        $yamlFlowMapping = new NodeConverter()->blockMappingToFlowMapping($mapping);

        $this->assertSame($lineComment, $yamlFlowMapping->lineComment, 'The line comment should move along.');
        $this->assertSame($trailingComment, $yamlFlowMapping->trailingComment, 'The trailing comment should too.');
        $this->assertSame($closingComment, $yamlFlowMapping->closingComment, 'The closing comment should too.');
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
        $lineComment = new Comment('line', 1, 0, []);
        $trailingComment = new Comment('trailing', 1, 0, []);
        $keyTag = $this->createStub(Tag::class);
        $mapping = new YamlMapping($this->createStub(BlockCollectionFormat::class), [
            new YamlMappingKeyValuePair(
                new MappingKeyValuePairFormat(StringType::PLAIN, '', '', ' '),
                'a',
                $this->createStub(YamlNode::class),
                null,
                null,
                $lineComment,
                $trailingComment,
                $keyTag,
            ),
        ], null);

        $pair = new NodeConverter()->blockMappingToFlowMapping($mapping)->data[0];

        $this->assertInstanceOf(YamlFlowMappingKeyValuePair::class, $pair);
        $this->assertSame($lineComment, $pair->lineComment, 'The line comment should move along.');
        $this->assertSame($trailingComment, $pair->trailingComment, 'The trailing comment should move along.');
        $this->assertSame($keyTag, $pair->keyTag, 'The tag of the key should move along.');
    }

    public function testABlockMergeKeyIsConvertedWithItsComments(): void
    {
        $value = $this->createStub(YamlNode::class);
        $lineComment = new Comment('line', 1, 0, []);
        $trailingComment = new Comment('trailing', 1, 0, []);
        $mapping = new YamlMapping($this->createStub(BlockCollectionFormat::class), [
            new YamlMappingMergeKey(
                new MappingKeyValuePairFormat(StringType::PLAIN, '', '', ' '),
                $value,
                null,
                null,
                $lineComment,
                $trailingComment,
            ),
            new YamlMappingKeyValuePair(
                new MappingKeyValuePairFormat(StringType::PLAIN, '', '', ' '),
                'a',
                $this->createStub(YamlNode::class),
                null,
            ),
        ], null);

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
        $mapping = new YamlMapping($this->createStub(BlockCollectionFormat::class), [
            new YamlMappingKeyValuePair(
                new MappingKeyValuePairFormat(StringType::PLAIN, '', '', ' '),
                'm',
                new YamlMapping($this->createStub(BlockCollectionFormat::class), [], null),
                null,
            ),
            new YamlMappingKeyValuePair(
                new MappingKeyValuePairFormat(StringType::PLAIN, '', '', ' '),
                's',
                new YamlSequence($this->createStub(BlockCollectionFormat::class), [], null),
                null,
            ),
        ], null);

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

    public function testConvertingAnAnchoredBlockMappingMakesTheDocumentFindTheAnchorAgain(): void
    {
        $document = $this->createMock(YamlDocument::class);
        $document->expects($this->once())->method('forgetAnchors')->with('x');
        $pair = $this->createStub(YamlMappingKeyValuePair::class);
        new \ReflectionProperty(YamlNode::class, 'parent')->setValue($pair, $document);
        $mapping = new YamlMapping($this->createStub(BlockCollectionFormat::class), [], $pair);
        new \ReflectionObject($mapping)->getProperty('anchor')->setRawValue($mapping, new Anchor('x', ' '));

        new NodeConverter()->blockMappingToFlowMapping($mapping);
    }

    public function testConvertingABlockMappingWithoutAnAnchorLeavesTheDocumentAlone(): void
    {
        $document = $this->createMock(YamlDocument::class);
        $document->expects($this->never())->method('forgetAnchors');

        new NodeConverter()->blockMappingToFlowMapping(
            new YamlMapping($this->createStub(BlockCollectionFormat::class), [], $document),
        );
    }

    public function testABlockSequenceIsConvertedWithItsItemsInOrder(): void
    {
        $first = $this->createStub(YamlNode::class);
        $second = $this->createStub(YamlNode::class);
        $sequence = new YamlSequence(
            $this->createStub(BlockCollectionFormat::class),
            [new YamlSequenceItem(new SequenceItemFormat('', ' '), $first, null), new YamlSequenceItem(
                new SequenceItemFormat('', ' '),
                $second,
                null,
            )],
            null,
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
        $sequence = new YamlSequence($this->createStub(BlockCollectionFormat::class), [
            new YamlSequenceItem(new SequenceItemFormat('', ' '), $this->createStub(YamlNode::class), null),
            new YamlSequenceItem(new SequenceItemFormat('', ' '), $this->createStub(YamlNode::class), null),
        ], null);

        $yamlFlowSequence = new NodeConverter()->blockSequenceToFlowSequence($sequence);

        $this->assertEquals(
            new FlowCollectionFormat(true, false, '', ''),
            $yamlFlowSequence->format,
            'The sequence should get brackets and nothing else.',
        );
        $this->assertEquals(
            new FlowSequenceItemFormat('', '', ''),
            $yamlFlowSequence->data[0]->format,
            'The first item follows no comma, so it should need no space.',
        );
        $this->assertEquals(
            new FlowSequenceItemFormat('', ' ', ''),
            $yamlFlowSequence->data[1]->format,
            'Every item behind it should be separated by a single space.',
        );
    }

    public function testASequenceConvertedToFlowStyleKeepsItsCommentsAnchorAndTag(): void
    {
        $lineComment = new Comment('line', 1, 0, []);
        $trailingComment = new Comment('trailing', 1, 0, []);
        $closingComment = new Comment('closing', 1, 0, []);
        $anchor = new Anchor('x', ' ');
        $tag = $this->createStub(Tag::class);
        $sequence = new YamlSequence(
            $this->createStub(BlockCollectionFormat::class),
            [],
            null,
            null,
            $lineComment,
            $trailingComment,
            $closingComment,
        );
        $sequence->possibleAnchors = ['x', 'y'];
        new \ReflectionObject($sequence)->getProperty('anchor')->setRawValue($sequence, $anchor);
        new \ReflectionObject($sequence)->getProperty('tag')->setRawValue($sequence, $tag);

        $yamlFlowSequence = new NodeConverter()->blockSequenceToFlowSequence($sequence);

        $this->assertSame($lineComment, $yamlFlowSequence->lineComment, 'The line comment should move along.');
        $this->assertSame($trailingComment, $yamlFlowSequence->trailingComment, 'The trailing comment should too.');
        $this->assertSame($closingComment, $yamlFlowSequence->closingComment, 'The closing comment should too.');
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
        $lineComment = new Comment('line', 1, 0, []);
        $trailingComment = new Comment('trailing', 1, 0, []);
        $sequence = new YamlSequence($this->createStub(BlockCollectionFormat::class), [
            new YamlSequenceItem(
                new SequenceItemFormat('', ' '),
                $this->createStub(YamlNode::class),
                null,
                null,
                $lineComment,
                $trailingComment,
            ),
        ], null);

        $item = new NodeConverter()->blockSequenceToFlowSequence($sequence)->data[0];

        $this->assertSame($lineComment, $item->lineComment, 'The line comment should move along.');
        $this->assertSame($trailingComment, $item->trailingComment, 'The trailing comment should move along.');
    }

    public function testTheBlockCollectionsBelowAConvertedSequenceAreConvertedToo(): void
    {
        $sequence = new YamlSequence($this->createStub(BlockCollectionFormat::class), [
            new YamlSequenceItem(
                new SequenceItemFormat('', ' '),
                new YamlMapping($this->createStub(BlockCollectionFormat::class), [], null),
                null,
            ),
            new YamlSequenceItem(
                new SequenceItemFormat('', ' '),
                new YamlSequence($this->createStub(BlockCollectionFormat::class), [], null),
                null,
            ),
        ], null);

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

    public function testConvertingAnAnchoredBlockSequenceMakesTheDocumentFindTheAnchorAgain(): void
    {
        $document = $this->createMock(YamlDocument::class);
        $document->expects($this->once())->method('forgetAnchors')->with('x');
        $pair = $this->createStub(YamlMappingKeyValuePair::class);
        new \ReflectionProperty(YamlNode::class, 'parent')->setValue($pair, $document);
        $sequence = new YamlSequence($this->createStub(BlockCollectionFormat::class), [], $pair);
        new \ReflectionObject($sequence)->getProperty('anchor')->setRawValue($sequence, new Anchor('x', ' '));

        new NodeConverter()->blockSequenceToFlowSequence($sequence);
    }

    public function testConvertingABlockSequenceWithoutAnAnchorLeavesTheDocumentAlone(): void
    {
        $document = $this->createMock(YamlDocument::class);
        $document->expects($this->never())->method('forgetAnchors');

        new NodeConverter()->blockSequenceToFlowSequence(
            new YamlSequence($this->createStub(BlockCollectionFormat::class), [], $document),
        );
    }

    public function testAFlowMappingIsConvertedWithItsPairsInOrder(): void
    {
        $first = $this->createStub(YamlNode::class);
        $second = $this->createStub(YamlNode::class);
        $pairFormat = new FlowMappingKeyValuePairFormat(StringType::PLAIN, '', '', '', ' ', '');
        $flowMapping = new YamlFlowMapping($this->createStub(FlowCollectionFormat::class), [
            new YamlFlowMappingKeyValuePair($pairFormat, 'a', $first, null),
            new YamlFlowMappingKeyValuePair($pairFormat, 1, $second, null),
        ], null);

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
        $lineComment = new Comment('line', 1, 0, []);
        $trailingComment = new Comment('trailing', 1, 0, []);
        $closingComment = new Comment('closing', 1, 0, []);
        $anchor = new Anchor('x', ' ');
        $tag = $this->createStub(Tag::class);
        $flowMapping = new YamlFlowMapping(
            $this->createStub(FlowCollectionFormat::class),
            [],
            null,
            null,
            $lineComment,
            $trailingComment,
            $closingComment,
        );
        $flowMapping->possibleAnchors = ['x', 'y'];
        new \ReflectionObject($flowMapping)->getProperty('anchor')->setRawValue($flowMapping, $anchor);
        new \ReflectionObject($flowMapping)->getProperty('tag')->setRawValue($flowMapping, $tag);

        $yamlMapping = new NodeConverter()->flowMappingToBlockMapping($flowMapping);

        $this->assertSame($lineComment, $yamlMapping->lineComment, 'The line comment should move along.');
        $this->assertSame($trailingComment, $yamlMapping->trailingComment, 'The trailing comment should too.');
        $this->assertSame($closingComment, $yamlMapping->closingComment, 'The closing comment should too.');
        $this->assertSame($anchor, $yamlMapping->anchor, 'The anchor should move along.');
        $this->assertSame($tag, $yamlMapping->tag, 'The tag should move along.');
        $this->assertSame(['x', 'y'], $yamlMapping->possibleAnchors, 'The anchors below should still be found.');
    }

    public function testAPairConvertedToBlockStyleKeepsItsCommentsAndKeyTag(): void
    {
        $lineComment = new Comment('line', 1, 0, []);
        $trailingComment = new Comment('trailing', 1, 0, []);
        $keyTag = $this->createStub(Tag::class);
        $flowMapping = new YamlFlowMapping($this->createStub(FlowCollectionFormat::class), [
            new YamlFlowMappingKeyValuePair(
                new FlowMappingKeyValuePairFormat(StringType::PLAIN, '', '', '', ' ', ''),
                'a',
                $this->createStub(YamlNode::class),
                null,
                null,
                $lineComment,
                $trailingComment,
                $keyTag,
            ),
        ], null);

        $pair = new NodeConverter()->flowMappingToBlockMapping($flowMapping)->data[0];

        $this->assertInstanceOf(YamlMappingKeyValuePair::class, $pair);
        $this->assertSame($lineComment, $pair->lineComment, 'The line comment should move along.');
        $this->assertSame($trailingComment, $pair->trailingComment, 'The trailing comment should move along.');
        $this->assertSame($keyTag, $pair->keyTag, 'The tag of the key should move along.');
    }

    public function testAFlowMergeKeyIsConvertedWithItsComments(): void
    {
        $value = $this->createStub(YamlNode::class);
        $lineComment = new Comment('line', 1, 0, []);
        $trailingComment = new Comment('trailing', 1, 0, []);
        $format = new FlowMappingKeyValuePairFormat(StringType::PLAIN, '', '', '', ' ', '');
        $flowMapping = new YamlFlowMapping($this->createStub(FlowCollectionFormat::class), [
            new YamlFlowMappingMergeKey($format, $value, null, null, $lineComment, $trailingComment),
            new YamlFlowMappingKeyValuePair($format, 'a', $this->createStub(YamlNode::class), null),
        ], null);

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
        $collectionFormat = $this->createStub(FlowCollectionFormat::class);
        $pairFormat = new FlowMappingKeyValuePairFormat(StringType::PLAIN, '', '', '', ' ', '');
        $flowMapping = new YamlFlowMapping($collectionFormat, [
            new YamlFlowMappingKeyValuePair($pairFormat, 'm', new YamlFlowMapping($collectionFormat, [], null), null),
            new YamlFlowMappingKeyValuePair($pairFormat, 's', new YamlFlowSequence($collectionFormat, [], null), null),
        ], null);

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
        $flowMapping = new YamlFlowMapping($this->createStub(FlowCollectionFormat::class), [
            new YamlFlowMappingKeyValuePair(
                new FlowMappingKeyValuePairFormat(StringType::PLAIN, '', '', '', ' ', ''),
                's',
                $nestedSequence,
                null,
            ),
        ], null);

        $yamlMapping = new NodeConverter()->flowMappingToBlockMapping($flowMapping, false);

        $this->assertSame($nestedSequence, $yamlMapping['s'], 'A block mapping can hold a flow sequence as it is.');
    }

    public function testConvertingAnAnchoredFlowMappingMakesTheDocumentFindTheAnchorAgain(): void
    {
        $document = $this->createMock(YamlDocument::class);
        $document->expects($this->once())->method('forgetAnchors')->with('x');
        $pair = $this->createStub(YamlMappingKeyValuePair::class);
        new \ReflectionProperty(YamlNode::class, 'parent')->setValue($pair, $document);
        $flowMapping = new YamlFlowMapping($this->createStub(FlowCollectionFormat::class), [], $pair);
        new \ReflectionObject($flowMapping)->getProperty('anchor')->setRawValue($flowMapping, new Anchor('x', ' '));

        new NodeConverter()->flowMappingToBlockMapping($flowMapping);
    }

    public function testConvertingAFlowMappingWithoutAnAnchorLeavesTheDocumentAlone(): void
    {
        $document = $this->createMock(YamlDocument::class);
        $document->expects($this->never())->method('forgetAnchors');

        new NodeConverter()->flowMappingToBlockMapping(
            new YamlFlowMapping($this->createStub(FlowCollectionFormat::class), [], $document),
        );
    }

    public function testAFlowSequenceIsConvertedWithItsItemsInOrder(): void
    {
        $first = $this->createStub(YamlNode::class);
        $second = $this->createStub(YamlNode::class);
        $itemFormat = $this->createStub(FlowSequenceItemFormat::class);
        $flowSequence = new YamlFlowSequence($this->createStub(FlowCollectionFormat::class), [
            new YamlFlowSequenceItem($itemFormat, $first, null),
            new YamlFlowSequenceItem($itemFormat, $second, null),
        ], null);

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
        $lineComment = new Comment('line', 1, 0, []);
        $trailingComment = new Comment('trailing', 1, 0, []);
        $closingComment = new Comment('closing', 1, 0, []);
        $anchor = new Anchor('x', ' ');
        $tag = $this->createStub(Tag::class);
        $flowSequence = new YamlFlowSequence(
            $this->createStub(FlowCollectionFormat::class),
            [],
            null,
            null,
            $lineComment,
            $trailingComment,
            $closingComment,
        );
        $flowSequence->possibleAnchors = ['x', 'y'];
        new \ReflectionObject($flowSequence)->getProperty('anchor')->setRawValue($flowSequence, $anchor);
        new \ReflectionObject($flowSequence)->getProperty('tag')->setRawValue($flowSequence, $tag);

        $yamlSequence = new NodeConverter()->flowSequenceToBlockSequence($flowSequence);

        $this->assertSame($lineComment, $yamlSequence->lineComment, 'The line comment should move along.');
        $this->assertSame($trailingComment, $yamlSequence->trailingComment, 'The trailing comment should too.');
        $this->assertSame($closingComment, $yamlSequence->closingComment, 'The closing comment should too.');
        $this->assertSame($anchor, $yamlSequence->anchor, 'The anchor should move along.');
        $this->assertSame($tag, $yamlSequence->tag, 'The tag should move along.');
        $this->assertSame(['x', 'y'], $yamlSequence->possibleAnchors, 'The anchors below should still be found.');
    }

    public function testAnItemConvertedToBlockStyleKeepsItsComments(): void
    {
        $lineComment = new Comment('line', 1, 0, []);
        $trailingComment = new Comment('trailing', 1, 0, []);
        $flowSequence = new YamlFlowSequence($this->createStub(FlowCollectionFormat::class), [
            new YamlFlowSequenceItem(
                $this->createStub(FlowSequenceItemFormat::class),
                $this->createStub(YamlNode::class),
                null,
                null,
                $lineComment,
                $trailingComment,
            ),
        ], null);

        $item = new NodeConverter()->flowSequenceToBlockSequence($flowSequence)->data[0];

        $this->assertSame($lineComment, $item->lineComment, 'The line comment should move along.');
        $this->assertSame($trailingComment, $item->trailingComment, 'The trailing comment should move along.');
    }

    public function testTheFlowCollectionsBelowAConvertedSequenceAreConvertedByDefault(): void
    {
        $collectionFormat = $this->createStub(FlowCollectionFormat::class);
        $itemFormat = $this->createStub(FlowSequenceItemFormat::class);
        $flowSequence = new YamlFlowSequence($collectionFormat, [
            new YamlFlowSequenceItem($itemFormat, new YamlFlowMapping($collectionFormat, [], null), null),
            new YamlFlowSequenceItem($itemFormat, new YamlFlowSequence($collectionFormat, [], null), null),
        ], null);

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
        $flowSequence = new YamlFlowSequence($this->createStub(FlowCollectionFormat::class), [
            new YamlFlowSequenceItem($this->createStub(FlowSequenceItemFormat::class), $nestedSequence, null),
        ], null);

        $yamlSequence = new NodeConverter()->flowSequenceToBlockSequence($flowSequence, false);

        $this->assertSame($nestedSequence, $yamlSequence[0], 'A block sequence can hold a flow sequence as it is.');
    }

    public function testConvertingAnAnchoredFlowSequenceMakesTheDocumentFindTheAnchorAgain(): void
    {
        $document = $this->createMock(YamlDocument::class);
        $document->expects($this->once())->method('forgetAnchors')->with('x');
        $pair = $this->createStub(YamlMappingKeyValuePair::class);
        new \ReflectionProperty(YamlNode::class, 'parent')->setValue($pair, $document);
        $flowSequence = new YamlFlowSequence($this->createStub(FlowCollectionFormat::class), [], $pair);
        new \ReflectionObject($flowSequence)->getProperty('anchor')->setRawValue($flowSequence, new Anchor('x', ' '));

        new NodeConverter()->flowSequenceToBlockSequence($flowSequence);
    }

    public function testConvertingAFlowSequenceWithoutAnAnchorLeavesTheDocumentAlone(): void
    {
        $document = $this->createMock(YamlDocument::class);
        $document->expects($this->never())->method('forgetAnchors');

        new NodeConverter()->flowSequenceToBlockSequence(
            new YamlFlowSequence($this->createStub(FlowCollectionFormat::class), [], $document),
        );
    }

    public function testAKeyConvertedToFlowStyleKeepsItsQuotingAndGetsTheQuotesFlowStyleNeeds(): void
    {
        $mapping = new YamlMapping($this->createStub(BlockCollectionFormat::class), [
            new YamlMappingKeyValuePair(
                new MappingKeyValuePairFormat(StringType::DOUBLE_QUOTED, '', '', ' '),
                'a',
                $this->createStub(YamlNode::class),
                null,
            ),
            new YamlMappingKeyValuePair(
                new MappingKeyValuePairFormat(StringType::PLAIN, '', '', ' '),
                'b, c',
                $this->createStub(YamlNode::class),
                null,
            ),
        ], null);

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
        $flowMapping = new YamlFlowMapping($this->createStub(FlowCollectionFormat::class), [
            new YamlFlowMappingKeyValuePair(
                new FlowMappingKeyValuePairFormat(StringType::SINGLE_QUOTED, '', '', '', ' ', ''),
                'a',
                $this->createStub(YamlNode::class),
                null,
            ),
        ], null);

        $mapping = new NodeConverter()->flowMappingToBlockMapping($flowMapping);

        $this->assertSame(
            StringType::SINGLE_QUOTED,
            $mapping->data[0]->format->keyType,
            'A quoted key should stay quoted in block style.',
        );
    }
}
