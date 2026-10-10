<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\NodeDumper;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\Runtime\PropertyHook;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Enum\LineBreak;
use YamlSurgeon\Exception\DumperException;
use YamlSurgeon\Format\FlowCollectionFormat;
use YamlSurgeon\Node\Comment;
use YamlSurgeon\Node\YamlFlowSequence;
use YamlSurgeon\Node\YamlFlowSequenceItem;
use YamlSurgeon\Node\YamlMapping;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\NodeDumper\NodeDumperCollection;
use YamlSurgeon\NodeDumper\NodeDumperInterface;
use YamlSurgeon\NodeDumper\YamlFlowSequenceDumper;
use YamlSurgeon\YamlDataHolder;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversClass(YamlFlowSequenceDumper::class)]
#[UsesClass(FlowCollectionFormat::class)]
#[UsesClass(YamlDataHolder::class)]
#[UsesClass(YamlReference::class)]
final class YamlFlowSequenceDumperTest extends TestCase
{
    public function testWillDump(): void
    {
        $this->assertSame(YamlFlowSequence::class, new YamlFlowSequenceDumper()->willDump());
    }

    public function testDumpCopiesAnUnchangedSequenceFromItsSource(): void
    {
        $yaml = $this->createMock(YamlReference::class);
        new \ReflectionProperty(YamlReference::class, 'start')->setValue($yaml, 0);
        $yaml->expects($this->once())->method('lines')->willReturn(["[1,\n", "2] # c\n"]);

        $sequence = $this->createStub(YamlFlowSequence::class);
        $reflection = new \ReflectionObject($sequence);
        $reflection->getProperty('yaml')->setValue($sequence, $yaml);
        $reflection->getProperty('originalParent')->setValue($sequence, null);

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->never())->method('getDumper');

        $this->assertSame(
            ["  [1,\n", "  2] # c\n"],
            iterator_to_array(
                new YamlFlowSequenceDumper()->setNodeDumpers($nodeDumpers)->dump($sequence, false, LineBreak::LF, 2),
                false,
            ),
            'An unchanged sequence should be copied from its source, moved to its indentation.',
        );
    }

    #[DataProvider('provideDumpRegeneratesAChangedOrForcedSequenceCases')]
    public function testDumpRegeneratesAChangedOrForcedSequence(bool $forceRecreate, bool $wasChanged): void
    {
        $yaml = $this->createMock(YamlReference::class);
        $yaml->expects($this->never())->method('lines');

        $value = $this->createStub(YamlNode::class);
        new \ReflectionProperty(YamlNode::class, 'trailingComment')->setRawValue($value, null);

        $item = $this->createStub(YamlFlowSequenceItem::class);
        $item->method(PropertyHook::get('value'))->willReturn($value);

        $sequence = $this->createStub(YamlFlowSequence::class);
        $reflection = new \ReflectionObject($sequence);
        $reflection->getProperty('yaml')->setValue($sequence, $yaml);
        $reflection->getProperty('originalParent')->setValue($sequence, null);
        $reflection->getProperty('wasChanged')->setValue($sequence, $wasChanged);
        $reflection->getProperty('lineComment')->setRawValue($sequence, null);
        $reflection->getProperty('trailingComment')->setRawValue($sequence, null);
        $reflection->getProperty('closingComment')->setRawValue($sequence, null);
        $reflection->getProperty('format')->setRawValue($sequence, new FlowCollectionFormat(true, false, '', ''));
        $reflection->getProperty('data')->setRawValue($sequence, [$item]);

        $itemDumper = $this->createMock(NodeDumperInterface::class);
        $itemDumper->expects($this->once())
            ->method('dump')
            ->with($item, $forceRecreate, LineBreak::LF, 0, true)
            ->willReturn(['1'])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($item::class)->willReturn($itemDumper);

        $this->assertSame(
            ['[', '1', ']'],
            iterator_to_array(
                new YamlFlowSequenceDumper()->setNodeDumpers($nodeDumpers)->dump($sequence, $forceRecreate),
                false,
            ),
            'A changed sequence, or any sequence in a forced dump, should be regenerated instead of copied.',
        );
    }

    /**
     * @return iterable<string, array{forceRecreate: bool, wasChanged: bool}>
     */
    public static function provideDumpRegeneratesAChangedOrForcedSequenceCases(): iterable
    {
        yield 'changed' => ['forceRecreate' => false, 'wasChanged' => true];

        yield 'forced' => ['forceRecreate' => true, 'wasChanged' => false];
    }

    /**
     * @param list<string> $expectedChunks
     */
    #[DataProvider('provideDumpWritesTheItemsBetweenTheBracketsCases')]
    public function testDumpWritesTheItemsBetweenTheBrackets(FlowCollectionFormat $format, array $expectedChunks): void
    {
        $value = $this->createStub(YamlNode::class);
        new \ReflectionProperty(YamlNode::class, 'trailingComment')->setRawValue($value, null);

        $first = $this->createStub(YamlFlowSequenceItem::class);
        $first->method(PropertyHook::get('value'))->willReturn($value);
        $second = $this->createStub(YamlFlowSequenceItem::class);
        $second->method(PropertyHook::get('value'))->willReturn($value);

        $sequence = $this->createStub(YamlFlowSequence::class);
        $reflection = new \ReflectionObject($sequence);
        $reflection->getProperty('yaml')->setValue($sequence, null);
        $reflection->getProperty('lineComment')->setRawValue($sequence, null);
        $reflection->getProperty('trailingComment')->setRawValue($sequence, null);
        $reflection->getProperty('closingComment')->setRawValue($sequence, null);
        $reflection->getProperty('format')->setRawValue($sequence, $format);
        $reflection->getProperty('data')->setRawValue($sequence, [$first, $second]);

        $itemDumper = $this->createMock(NodeDumperInterface::class);
        $itemDumper->expects($this->exactly(2))
            ->method('dump')
            ->willReturnMap([
                [$first, false, LineBreak::CRLF, 4, true, ['1']],
                [$second, false, LineBreak::CRLF, 4, true, [' 2']],
            ])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->exactly(2))->method('getDumper')->with($first::class)->willReturn($itemDumper);

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(
                new YamlFlowSequenceDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($sequence, false, LineBreak::CRLF, 4, true),
                false,
            ),
            'The items should be written between the brackets, with a comma between two of them.',
        );
    }

    /**
     * @return iterable<string, array{format: FlowCollectionFormat, expectedChunks: list<string>}>
     */
    public static function provideDumpWritesTheItemsBetweenTheBracketsCases(): iterable
    {
        yield 'no comma behind the last item' => [
            'format' => new FlowCollectionFormat(true, false, '', ''),
            'expectedChunks' => ['[', '1', ',', ' 2', ']'],
        ];

        yield 'comma behind the last item and padding in front of the closer' => [
            'format' => new FlowCollectionFormat(true, true, '', ' '),
            'expectedChunks' => ['[', '1', ',', ' 2', ',', ' ]'],
        ];

        yield 'closer on a line of its own' => [
            'format' => new FlowCollectionFormat(true, false, '', "\n  "),
            'expectedChunks' => ['[', '1', ',', ' 2', "\n  ]"],
        ];
    }

    public function testDumpWritesAnEmptySequenceWithItsPadding(): void
    {
        $sequence = $this->createStub(YamlFlowSequence::class);
        $reflection = new \ReflectionObject($sequence);
        $reflection->getProperty('yaml')->setValue($sequence, null);
        $reflection->getProperty('lineComment')->setRawValue($sequence, null);
        $reflection->getProperty('trailingComment')->setRawValue($sequence, null);
        $reflection->getProperty('closingComment')->setRawValue($sequence, null);
        $reflection->getProperty('format')->setRawValue($sequence, new FlowCollectionFormat(true, false, '', '   '));
        $reflection->getProperty('data')->setRawValue($sequence, []);

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->never())->method('getDumper');

        $this->assertSame(
            ['[', '   ]'],
            iterator_to_array(
                new YamlFlowSequenceDumper()->setNodeDumpers($nodeDumpers)->dump($sequence, false),
                false,
            ),
            'An empty sequence should keep the padding between its brackets.',
        );
    }

    public function testDumpMovesTheCloserByAsManyColumnsAsTheNearestBlockCollection(): void
    {
        $dataHolder = new YamlDataHolder(<<<'YAML'
            x:
              k: [
                ]

            YAML);

        $mapping = $this->createStub(YamlMapping::class);
        $reflection = new \ReflectionObject($mapping);
        $reflection->getProperty('yaml')->setValue($mapping, new YamlReference($dataHolder, 3, 13));
        $reflection->getProperty('originalParent')->setValue($mapping, null);

        $sequence = $this->createStub(YamlFlowSequence::class);
        $reflection = new \ReflectionObject($sequence);
        $reflection->getProperty('yaml')->setValue($sequence, new YamlReference($dataHolder, 8, 7));
        $reflection->getProperty('originalParent')->setValue($sequence, $mapping);
        $reflection->getProperty('wasChanged')->setValue($sequence, true);
        $reflection->getProperty('lineComment')->setRawValue($sequence, null);
        $reflection->getProperty('trailingComment')->setRawValue($sequence, null);
        $reflection->getProperty('closingComment')->setRawValue($sequence, null);
        $reflection->getProperty('format')->setRawValue($sequence, new FlowCollectionFormat(true, false, '', "\n    "));
        $reflection->getProperty('data')->setRawValue($sequence, []);

        $this->assertSame(
            ['[', "\n      ]"],
            iterator_to_array(
                new YamlFlowSequenceDumper()
                    ->setNodeDumpers($this->createStub(NodeDumperCollection::class))
                    ->dump($sequence, false, LineBreak::LF, 4, true),
                false,
            ),
            'A mapping moved from column two to column four should move the closer on its own line by two columns.',
        );
    }

    public function testDumpThrowsWithoutNodeDumpers(): void
    {
        $sequence = $this->createStub(YamlFlowSequence::class);
        new \ReflectionProperty(YamlNode::class, 'yaml')->setValue($sequence, null);

        $this->expectException(DumperException::class);
        $this->expectExceptionMessage('YamlFlowSequenceDumper requires the node dumper collection to be set.');

        iterator_to_array(new YamlFlowSequenceDumper()->dump($sequence, false), false);
    }

    #[DataProvider('provideDumpThrowsForACommentCases')]
    public function testDumpThrowsForAComment(string $property): void
    {
        $sequence = $this->createStub(YamlFlowSequence::class);
        $reflection = new \ReflectionObject($sequence);
        $reflection->getProperty('yaml')->setValue($sequence, null);
        $reflection->getProperty('lineComment')->setRawValue($sequence, null);
        $reflection->getProperty('trailingComment')->setRawValue($sequence, null);
        $reflection->getProperty('closingComment')->setRawValue($sequence, null);
        $reflection->getProperty($property)->setRawValue($sequence, $this->createStub(Comment::class));

        $this->expectException(DumperException::class);
        $this->expectExceptionMessage('Not implemented.');

        iterator_to_array(
            new YamlFlowSequenceDumper()
                ->setNodeDumpers($this->createStub(NodeDumperCollection::class))
                ->dump($sequence, false),
            false,
        );
    }

    /**
     * @return iterable<string, array{property: string}>
     */
    public static function provideDumpThrowsForACommentCases(): iterable
    {
        yield 'line comment' => ['property' => 'lineComment'];

        yield 'trailing comment' => ['property' => 'trailingComment'];

        yield 'closing comment' => ['property' => 'closingComment'];
    }

    public function testDumpThrowsForACommentBehindAComma(): void
    {
        $comment = $this->createStub(Comment::class);
        $value = $this->createStub(YamlNode::class);
        new \ReflectionProperty(YamlNode::class, 'trailingComment')->setRawValue($value, $comment);

        $item = $this->createStub(YamlFlowSequenceItem::class);
        $item->method(PropertyHook::get('value'))->willReturn($value);

        $sequence = $this->createStub(YamlFlowSequence::class);
        $reflection = new \ReflectionObject($sequence);
        $reflection->getProperty('yaml')->setValue($sequence, null);
        $reflection->getProperty('lineComment')->setRawValue($sequence, null);
        $reflection->getProperty('trailingComment')->setRawValue($sequence, null);
        $reflection->getProperty('closingComment')->setRawValue($sequence, null);
        $reflection->getProperty('data')->setRawValue($sequence, [$item]);

        $this->expectException(DumperException::class);
        $this->expectExceptionMessage('Not implemented.');

        iterator_to_array(
            new YamlFlowSequenceDumper()
                ->setNodeDumpers($this->createStub(NodeDumperCollection::class))
                ->dump($sequence, false),
            false,
        );
    }
}
