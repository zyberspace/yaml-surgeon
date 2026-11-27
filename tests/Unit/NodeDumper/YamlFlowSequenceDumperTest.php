<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\NodeDumper;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\Runtime\PropertyHook;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\DumpOptions;
use YamlSurgeon\Exception\DumperException;
use YamlSurgeon\Format\FlowCollectionFormat;
use YamlSurgeon\Format\FlowSequenceItemFormat;
use YamlSurgeon\Node\LineComment;
use YamlSurgeon\Node\TrailingComment;
use YamlSurgeon\Node\YamlFlowMapping;
use YamlSurgeon\Node\YamlFlowMappingKeyValuePair;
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
#[UsesClass(DumpOptions::class)]
#[UsesClass(FlowCollectionFormat::class)]
#[UsesClass(FlowSequenceItemFormat::class)]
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
                new YamlFlowSequenceDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($sequence, new DumpOptions(), 2),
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
        $reflection->getProperty('format')->setRawValue($sequence, new FlowCollectionFormat());
        $reflection->getProperty('data')->setRawValue($sequence, [$item]);
        new \ReflectionProperty(YamlFlowSequenceItem::class, 'parent')->setValue($item, $sequence);

        $itemDumper = $this->createMock(NodeDumperInterface::class);
        $itemDumper->expects($this->once())
            ->method('dump')
            ->with($item, new DumpOptions(forceRecreate: $forceRecreate), 0, 1)
            ->willReturn(['1'])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($item::class)->willReturn($itemDumper);

        $this->assertSame(
            ['[', '1', ']'],
            iterator_to_array(
                new YamlFlowSequenceDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($sequence, new DumpOptions(forceRecreate: $forceRecreate)),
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
        yield 'changed' => [
            'forceRecreate' => false,
            'wasChanged' => true,
        ];

        yield 'forced' => [
            'forceRecreate' => true,
            'wasChanged' => false,
        ];
    }

    /**
     * @param list<string> $expectedChunks
     */
    #[DataProvider('provideDumpWritesTheItemsBetweenTheBracketsCases')]
    public function testDumpWritesTheItemsBetweenTheBrackets(FlowCollectionFormat $format, array $expectedChunks): void
    {
        $options = new DumpOptions();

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
        new \ReflectionProperty(YamlFlowSequenceItem::class, 'parent')->setValue($first, $sequence);
        new \ReflectionProperty(YamlFlowSequenceItem::class, 'parent')->setValue($second, $sequence);

        $itemDumper = $this->createMock(NodeDumperInterface::class);
        $itemDumper->expects($this->exactly(2))
            ->method('dump')
            ->willReturnMap([
                [$first, $options, 4, 8, ['1']],
                [$second, $options, 4, 10, [' 2']],
            ])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->exactly(2))->method('getDumper')->with($first::class)->willReturn($itemDumper);

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(
                new YamlFlowSequenceDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($sequence, $options, 4, 7),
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
            'format' => new FlowCollectionFormat(),
            'expectedChunks' => ['[', '1', ',', ' 2', ']'],
        ];

        yield 'comma behind the last item and padding in front of the closer' => [
            'format' => new FlowCollectionFormat()->withHasTrailingComma(true)->withSpacesBeforeCloser(1),
            'expectedChunks' => ['[', '1', ',', ' 2', ',', ' ]'],
        ];

        yield 'closer on a line of its own' => [
            'format' => new FlowCollectionFormat()->withLineBreaksBeforeCloser(1),
            'expectedChunks' => ['[', '1', ',', ' 2', "\n    ]"],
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
        $reflection->getProperty('format')->setRawValue(
            $sequence,
            new FlowCollectionFormat()->withSpacesBeforeCloser(3),
        );
        $reflection->getProperty('data')->setRawValue($sequence, []);

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->never())->method('getDumper');

        $this->assertSame(
            ['[', '   ]'],
            iterator_to_array(
                new YamlFlowSequenceDumper()->setNodeDumpers($nodeDumpers)->dump($sequence, new DumpOptions()),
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
        $reflection->getProperty('format')->setRawValue(
            $sequence,
            new FlowCollectionFormat()->withLineBreaksBeforeCloser(1)->withSpacesBeforeCloser(2),
        );
        $reflection->getProperty('data')->setRawValue($sequence, []);

        $this->assertSame(
            ['[', "\n      ]"],
            iterator_to_array(
                new YamlFlowSequenceDumper()
                    ->setNodeDumpers($this->createStub(NodeDumperCollection::class))
                    ->dump($sequence, new DumpOptions(), 4, 7),
                false,
            ),
            'The closer on its own line should keep its distance to the key when the mapping moves.',
        );
    }

    public function testDumpMovesTheCloserBehindTheClosingCommentByAsManyColumnsAsTheNearestBlockCollection(): void
    {
        $dataHolder = new YamlDataHolder(<<<'YAML'
            x:
              k: [
                # c
                ]

            YAML);

        $mapping = $this->createStub(YamlMapping::class);
        $reflection = new \ReflectionObject($mapping);
        $reflection->getProperty('yaml')->setValue($mapping, new YamlReference($dataHolder, 3, 21));
        $reflection->getProperty('originalParent')->setValue($mapping, null);

        $closingComment = $this->createStub(LineComment::class);
        $reflection = new \ReflectionClass(LineComment::class);
        $reflection->getProperty('text')->setRawValue($closingComment, 'c');
        $reflection->getProperty('indentation')->setRawValue($closingComment, 0);
        $reflection->getProperty('leadingSpaces')->setRawValue($closingComment, 1);

        $sequence = $this->createStub(YamlFlowSequence::class);
        $reflection = new \ReflectionObject($sequence);
        $reflection->getProperty('yaml')->setValue($sequence, new YamlReference($dataHolder, 8, 15));
        $reflection->getProperty('originalParent')->setValue($sequence, $mapping);
        $reflection->getProperty('wasChanged')->setValue($sequence, true);
        $reflection->getProperty('closingComment')->setRawValue($sequence, $closingComment);
        $reflection->getProperty('format')->setRawValue(
            $sequence,
            new FlowCollectionFormat()
                ->withLineBreaksBeforeClosingComment(1)
                ->withLineBreaksBeforeCloser(1)
                ->withSpacesBeforeCloser(2),
        );
        $reflection->getProperty('data')->setRawValue($sequence, []);

        $this->assertSame(
            ['[', "\n      # c\n", '      ]'],
            iterator_to_array(
                new YamlFlowSequenceDumper()
                    ->setNodeDumpers($this->createStub(NodeDumperCollection::class))
                    ->dump($sequence, new DumpOptions(), 4, 7),
                false,
            ),
            'The closing comment and the closer should keep their distance to the key when the mapping moves.',
        );
    }

    /**
     * @param list<string> $itemChunks
     * @param list<string> $expectedChunks
     */
    #[DataProvider('provideDumpWritesTheGapsInFrontOfTheCloserCases')]
    public function testDumpWritesTheGapsInFrontOfTheCloser(
        FlowCollectionFormat $format,
        FlowSequenceItemFormat $itemFormat,
        string $valueKind,
        bool $hasClosingComment,
        array $itemChunks,
        array $expectedChunks,
    ): void {
        $trailingComment = $this->createStub(TrailingComment::class);
        $reflection = new \ReflectionClass(TrailingComment::class);
        $reflection->getProperty('text')->setRawValue($trailingComment, 'c');
        $reflection->getProperty('spacesBefore')->setRawValue($trailingComment, 1);
        $reflection->getProperty('leadingSpaces')->setRawValue($trailingComment, 1);

        $closingComment = $this->createStub(LineComment::class);
        $reflection = new \ReflectionClass(LineComment::class);
        $reflection->getProperty('text')->setRawValue($closingComment, 'end');
        $reflection->getProperty('indentation')->setRawValue($closingComment, 0);
        $reflection->getProperty('leadingSpaces')->setRawValue($closingComment, 1);

        $value = match ($valueKind) {
            'scalar' => $this->createStub(YamlNode::class),
            'copied value ending in its comment' => $this->createStub(YamlNode::class),
            default => $this->createStub(YamlFlowMapping::class),
        };
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('trailingComment')->setRawValue(
            $value,
            $valueKind === 'copied value ending in its comment' ? $trailingComment : null,
        );
        $source = $this->createStub(YamlReference::class);
        $source->method('__toString')->willReturn('1 # c');
        $reflection->getProperty('yaml')->setValue($value, $source);
        $reflection->getProperty('wasChanged')->setValue($value, false);
        if ($value instanceof YamlFlowMapping) {
            $pairValue = $this->createStub(YamlNode::class);
            new \ReflectionProperty(YamlNode::class, 'trailingComment')->setRawValue($pairValue, $trailingComment);

            $pair = $this->createStub(YamlFlowMappingKeyValuePair::class);
            $pair->method(PropertyHook::get('value'))->willReturn($pairValue);

            $reflection->getProperty('format')->setRawValue(
                $value,
                $valueKind === 'mapping with braces'
                    ? new FlowCollectionFormat()
                    : new FlowCollectionFormat()->asBraceless(),
            );
            $reflection->getProperty('data')->setRawValue($value, $valueKind === 'empty mapping' ? [] : [$pair]);
        }

        $item = $this->createStub(YamlFlowSequenceItem::class);
        new \ReflectionProperty(YamlFlowSequenceItem::class, 'format')->setRawValue($item, $itemFormat);
        $item->method(PropertyHook::get('value'))->willReturn($value);

        $sequence = $this->createStub(YamlFlowSequence::class);
        $reflection = new \ReflectionObject($sequence);
        $reflection->getProperty('yaml')->setValue($sequence, null);
        $reflection->getProperty('closingComment')->setRawValue($sequence, $hasClosingComment ? $closingComment : null);
        $reflection->getProperty('format')->setRawValue($sequence, $format);
        $reflection->getProperty('data')->setRawValue($sequence, [$item]);
        new \ReflectionProperty(YamlFlowSequenceItem::class, 'parent')->setValue($item, $sequence);

        $itemDumper = $this->createStub(NodeDumperInterface::class);
        $itemDumper->method('dump')->willReturn($itemChunks);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($itemDumper);

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(
                new YamlFlowSequenceDumper()->setNodeDumpers($nodeDumpers)->dump($sequence, new DumpOptions(), 2, 3),
                false,
            ),
            'The closing comment and the closer should stand where the format puts them, on a line of their own '
                .'behind a comment.',
        );
    }

    /**
     * @return iterable<string, array{
     *     format: FlowCollectionFormat,
     *     itemFormat: FlowSequenceItemFormat,
     *     valueKind: string,
     *     hasClosingComment: bool,
     *     itemChunks: list<string>,
     *     expectedChunks: list<string>,
     * }>
     */
    public static function provideDumpWritesTheGapsInFrontOfTheCloserCases(): iterable
    {
        $case = [
            'format' => new FlowCollectionFormat(),
            'itemFormat' => new FlowSequenceItemFormat(),
            'valueKind' => 'scalar',
            'hasClosingComment' => false,
            'itemChunks' => ['1'],
        ];
        $emptyLastItem = [...$case, 'itemChunks' => ["&a\n# v\n"]];

        yield 'closer behind the last item with the usual spacing' => [
            ...$case,
            'expectedChunks' => ['[', '1', ']'],
        ];

        yield 'closer behind the last item with negative spaces' => [
            ...$case,
            'format' => new FlowCollectionFormat()->withSpacesBeforeCloser(-2),
            'expectedChunks' => ['[', '1', ']'],
        ];

        yield 'closer below a copied value that ends in its comment' => [
            ...$case,
            'valueKind' => 'copied value ending in its comment',
            'itemChunks' => ['1 # c'],
            'expectedChunks' => ['[', '1 # c', "\n  ]"],
        ];

        yield 'closer behind the trailing comma of a copied value that ends in its comment' => [
            ...$case,
            'format' => new FlowCollectionFormat()->withHasTrailingComma(true),
            'valueKind' => 'copied value ending in its comment',
            'itemChunks' => ['1 # c', "\n  "],
            'expectedChunks' => ['[', '1 # c', "\n  ", ',', ']'],
        ];

        yield 'closer below a mapping without braces whose pair ends in a comment' => [
            ...$case,
            'valueKind' => 'mapping without braces',
            'itemChunks' => ['a: 1 # c'],
            'expectedChunks' => ['[', 'a: 1 # c', "\n  ]"],
        ];

        yield 'closer behind an empty mapping without braces' => [
            ...$case,
            'valueKind' => 'empty mapping',
            'itemChunks' => ['{}'],
            'expectedChunks' => ['[', '{}', ']'],
        ];

        yield 'closer behind a mapping with braces' => [
            ...$case,
            'valueKind' => 'mapping with braces',
            'itemChunks' => ['{a: 1}'],
            'expectedChunks' => ['[', '{a: 1}', ']'],
        ];

        yield 'closer below the comment line of an empty last item' => [
            ...$emptyLastItem,
            'expectedChunks' => ['[', "&a\n# v\n", '  ]'],
        ];

        yield 'closer below the comment line of an empty last item, one line break on record' => [
            ...$emptyLastItem,
            'format' => new FlowCollectionFormat()->withLineBreaksBeforeCloser(1),
            'expectedChunks' => ['[', "&a\n# v\n", '  ]'],
        ];

        yield 'closer below a blank line behind the comment line of an empty last item' => [
            ...$emptyLastItem,
            'format' => new FlowCollectionFormat()->withLineBreaksBeforeCloser(2),
            'expectedChunks' => ['[', "&a\n# v\n", "\n  ]"],
        ];

        yield 'closing comment below the comment line of an empty last item' => [
            ...$emptyLastItem,
            'format' => new FlowCollectionFormat()->withLineBreaksBeforeCloser(1),
            'hasClosingComment' => true,
            'expectedChunks' => ['[', "&a\n# v\n", "  # end\n", '  ]'],
        ];

        yield 'closing comment below the comment line of an empty last item, one line break on record' => [
            ...$emptyLastItem,
            'format' => new FlowCollectionFormat()
                ->withLineBreaksBeforeClosingComment(1)
                ->withLineBreaksBeforeCloser(1),
            'hasClosingComment' => true,
            'expectedChunks' => ['[', "&a\n# v\n", "  # end\n", '  ]'],
        ];

        yield 'closing comment below a blank line behind the comment line of an empty last item' => [
            ...$emptyLastItem,
            'format' => new FlowCollectionFormat()
                ->withLineBreaksBeforeClosingComment(2)
                ->withLineBreaksBeforeCloser(1),
            'hasClosingComment' => true,
            'expectedChunks' => ['[', "&a\n# v\n", "\n  # end\n", '  ]'],
        ];

        yield 'closer right behind the closing comment' => [
            ...$case,
            'hasClosingComment' => true,
            'expectedChunks' => ['[', '1', "\n  # end\n", '  ]'],
        ];

        yield 'closer below a blank line behind the closing comment' => [
            ...$case,
            'format' => new FlowCollectionFormat()->withLineBreaksBeforeCloser(2),
            'hasClosingComment' => true,
            'expectedChunks' => ['[', '1', "\n  # end\n", "\n  ]"],
        ];

        yield 'closing comment and closer left of the first column' => [
            ...$case,
            'format' => new FlowCollectionFormat()->withLineBreaksBeforeCloser(1)->withSpacesBeforeCloser(-5),
            'hasClosingComment' => true,
            'expectedChunks' => ['[', '1', "\n# end\n", ']'],
        ];
    }

    public function testDumpThrowsWithoutNodeDumpers(): void
    {
        $sequence = $this->createStub(YamlFlowSequence::class);
        new \ReflectionProperty(YamlNode::class, 'yaml')->setValue($sequence, null);

        $this->expectException(DumperException::class);
        $this->expectExceptionMessage('YamlFlowSequenceDumper requires the node dumper collection to be set.');

        iterator_to_array(new YamlFlowSequenceDumper()->dump($sequence, new DumpOptions()), false);
    }

    public function testDumpLeavesItsOwnCommentsToItsEntry(): void
    {
        $sequence = $this->createStub(YamlFlowSequence::class);
        $reflection = new \ReflectionObject($sequence);
        $reflection->getProperty('yaml')->setValue($sequence, null);
        $reflection->getProperty('lineComment')->setRawValue($sequence, $this->createStub(LineComment::class));
        $reflection->getProperty('trailingComment')->setRawValue($sequence, $this->createStub(TrailingComment::class));
        $reflection->getProperty('closingComment')->setRawValue($sequence, null);
        $reflection->getProperty('format')->setRawValue($sequence, new FlowCollectionFormat());
        $reflection->getProperty('data')->setRawValue($sequence, []);

        $this->assertSame(
            ['[', ']'],
            iterator_to_array(
                new YamlFlowSequenceDumper()
                    ->setNodeDumpers($this->createStub(NodeDumperCollection::class))
                    ->dump($sequence, new DumpOptions()),
                false,
            ),
            'The entry or the document that holds the sequence should write the comments around it.',
        );
    }

    /**
     * @param list<string> $secondChunks
     * @param list<string> $expectedChunks
     */
    #[DataProvider('provideDumpWritesTheCommentBehindTheCommaOfAnItemCases')]
    public function testDumpWritesTheCommentBehindTheCommaOfAnItem(
        bool $hasTrailingComma,
        array $secondChunks,
        array $expectedChunks,
    ): void {
        $options = new DumpOptions();

        $comment = $this->createStub(TrailingComment::class);
        $reflection = new \ReflectionClass(TrailingComment::class);
        $reflection->getProperty('text')->setRawValue($comment, "c\nd");
        $reflection->getProperty('spacesBefore')->setRawValue($comment, 1);
        $reflection->getProperty('leadingSpaces')->setRawValue($comment, 1);

        $firstValue = $this->createStub(YamlNode::class);
        $reflection = new \ReflectionObject($firstValue);
        $reflection->getProperty('yaml')->setValue($firstValue, null);
        $reflection->getProperty('trailingComment')->setRawValue($firstValue, $comment);

        $secondValue = $this->createStub(YamlNode::class);
        new \ReflectionProperty(YamlNode::class, 'trailingComment')->setRawValue($secondValue, null);

        $first = $this->createStub(YamlFlowSequenceItem::class);
        new \ReflectionProperty(YamlFlowSequenceItem::class, 'format')->setRawValue(
            $first,
            new FlowSequenceItemFormat(),
        );
        $first->method(PropertyHook::get('value'))->willReturn($firstValue);
        $second = $this->createStub(YamlFlowSequenceItem::class);
        $second->method(PropertyHook::get('value'))->willReturn($secondValue);

        $sequence = $this->createStub(YamlFlowSequence::class);
        $reflection = new \ReflectionObject($sequence);
        $reflection->getProperty('yaml')->setValue($sequence, null);
        $reflection->getProperty('closingComment')->setRawValue($sequence, null);
        $reflection->getProperty('format')->setRawValue(
            $sequence,
            new FlowCollectionFormat()->withIndentation(4)->withHasTrailingComma($hasTrailingComma),
        );
        $reflection->getProperty('data')->setRawValue($sequence, [$first, $second]);
        new \ReflectionProperty(YamlFlowSequenceItem::class, 'parent')->setValue($first, $sequence);
        new \ReflectionProperty(YamlFlowSequenceItem::class, 'parent')->setValue($second, $sequence);

        $itemDumper = $this->createMock(NodeDumperInterface::class);
        $itemDumper->expects($this->exactly(2))
            ->method('dump')
            ->willReturnMap([
                [$first, $options, 2, 4, ['1']],
                [$second, $options, 2, 6, $secondChunks],
            ])
        ;

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($itemDumper);

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(
                new YamlFlowSequenceDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($sequence, $options, 2, 3),
                false,
            ),
            'The comment behind the comma should end the line, so the next item should start on a line of its own.',
        );
    }

    /**
     * @return iterable<string, array{hasTrailingComma: bool, secondChunks: list<string>, expectedChunks: list<string>}>
     */
    public static function provideDumpWritesTheCommentBehindTheCommaOfAnItemCases(): iterable
    {
        yield 'next item on a line of its own' => [
            'hasTrailingComma' => false,
            'secondChunks' => ["\n    2"],
            'expectedChunks' => ['[', '1', ',', " # c\n       # d", "\n    2", ']'],
        ];

        yield 'next item on the line of the comma' => [
            'hasTrailingComma' => false,
            'secondChunks' => ['', ' 2'],
            'expectedChunks' => ['[', '1', ',', " # c\n       # d", '', "\n      2", ']'],
        ];

        yield 'next item without any chunk' => [
            'hasTrailingComma' => true,
            'secondChunks' => [''],
            'expectedChunks' => ['[', '1', ',', " # c\n       # d", '', "\n      ", ',', ']'],
        ];
    }

    /**
     * @param list<string> $expectedChunks
     */
    #[DataProvider('provideDumpWritesTheCommentOfTheLastItemCases')]
    public function testDumpWritesTheCommentOfTheLastItem(bool $hasTrailingComma, array $expectedChunks): void
    {
        $comment = $this->createStub(TrailingComment::class);
        $reflection = new \ReflectionClass(TrailingComment::class);
        $reflection->getProperty('text')->setRawValue($comment, 'c');
        $reflection->getProperty('spacesBefore')->setRawValue($comment, 1);
        $reflection->getProperty('leadingSpaces')->setRawValue($comment, 1);

        $value = $this->createStub(YamlNode::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('yaml')->setValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, $comment);

        $item = $this->createStub(YamlFlowSequenceItem::class);
        new \ReflectionProperty(YamlFlowSequenceItem::class, 'format')->setRawValue(
            $item,
            new FlowSequenceItemFormat(),
        );
        $item->method(PropertyHook::get('value'))->willReturn($value);

        $sequence = $this->createStub(YamlFlowSequence::class);
        $reflection = new \ReflectionObject($sequence);
        $reflection->getProperty('yaml')->setValue($sequence, null);
        $reflection->getProperty('closingComment')->setRawValue($sequence, null);
        $reflection->getProperty('format')->setRawValue(
            $sequence,
            new FlowCollectionFormat()->withHasTrailingComma($hasTrailingComma),
        );
        $reflection->getProperty('data')->setRawValue($sequence, [$item]);
        new \ReflectionProperty(YamlFlowSequenceItem::class, 'parent')->setValue($item, $sequence);

        $itemDumper = $this->createMock(NodeDumperInterface::class);
        $itemDumper->expects($this->once())
            ->method('dump')
            ->with($item, new DumpOptions(), 2, 4)
            ->willReturn(['1'])
        ;

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($itemDumper);

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(
                new YamlFlowSequenceDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($sequence, new DumpOptions(), 2, 3),
                false,
            ),
            'The comment of the last item should end the line, so the closer should start the next one.',
        );
    }

    /**
     * @return iterable<string, array{hasTrailingComma: bool, expectedChunks: list<string>}>
     */
    public static function provideDumpWritesTheCommentOfTheLastItemCases(): iterable
    {
        yield 'behind the comma' => [
            'hasTrailingComma' => true,
            'expectedChunks' => ['[', '1', ',', ' # c', "\n  ]"],
        ];

        yield 'behind the item' => [
            'hasTrailingComma' => false,
            'expectedChunks' => ['[', '1', ' # c', "\n  ]"],
        ];
    }

    /**
     * @param list<string> $firstChunks
     * @param list<string> $secondChunks
     * @param list<string> $expectedChunks
     */
    #[DataProvider('provideDumpKeepsTheCommentLinesOfAnItemOffTheLineOfACommaCases')]
    public function testDumpKeepsTheCommentLinesOfAnItemOffTheLineOfAComma(
        int $lineBreaksBeforeComma,
        array $firstChunks,
        int $secondColumn,
        array $secondChunks,
        array $expectedChunks,
    ): void {
        $options = new DumpOptions();

        $comment = $this->createStub(TrailingComment::class);
        $reflection = new \ReflectionClass(TrailingComment::class);
        $reflection->getProperty('text')->setRawValue($comment, 'c');
        $reflection->getProperty('spacesBefore')->setRawValue($comment, 1);
        $reflection->getProperty('leadingSpaces')->setRawValue($comment, 1);

        $firstValue = $this->createStub(YamlNode::class);
        $reflection = new \ReflectionObject($firstValue);
        $reflection->getProperty('yaml')->setValue($firstValue, null);
        $reflection->getProperty('trailingComment')->setRawValue(
            $firstValue,
            $lineBreaksBeforeComma === 0 ? null : $comment,
        );

        $secondValue = $this->createStub(YamlNode::class);
        new \ReflectionProperty(YamlNode::class, 'trailingComment')->setRawValue($secondValue, null);

        $first = $this->createStub(YamlFlowSequenceItem::class);
        new \ReflectionProperty(YamlFlowSequenceItem::class, 'format')->setRawValue(
            $first,
            new FlowSequenceItemFormat()->withLineBreaksBeforeComma($lineBreaksBeforeComma),
        );
        new \ReflectionProperty(YamlFlowSequenceItem::class, 'parent')->setValue($first, null);
        $first->method(PropertyHook::get('value'))->willReturn($firstValue);
        $second = $this->createStub(YamlFlowSequenceItem::class);
        $second->method(PropertyHook::get('value'))->willReturn($secondValue);

        $sequence = $this->createStub(YamlFlowSequence::class);
        $reflection = new \ReflectionObject($sequence);
        $reflection->getProperty('yaml')->setValue($sequence, null);
        $reflection->getProperty('closingComment')->setRawValue($sequence, null);
        $reflection->getProperty('format')->setRawValue($sequence, new FlowCollectionFormat());
        $reflection->getProperty('data')->setRawValue($sequence, [$first, $second]);
        new \ReflectionProperty(YamlFlowSequenceItem::class, 'parent')->setValue($first, $sequence);
        new \ReflectionProperty(YamlFlowSequenceItem::class, 'parent')->setValue($second, $sequence);

        $itemDumper = $this->createStub(NodeDumperInterface::class);
        $itemDumper->method('dump')->willReturnMap([
            [$first, $options, 0, 1, $firstChunks],
            [$second, $options, 0, $secondColumn, $secondChunks],
        ]);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($itemDumper);

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(
                new YamlFlowSequenceDumper()->setNodeDumpers($nodeDumpers)->dump($sequence, $options),
                false,
            ),
            'The comment lines of an item should start a new line behind a comma, unless the item in front ends in a '
            .'comment.',
        );
    }

    /**
     * @return iterable<string, array{
     *     lineBreaksBeforeComma: int,
     *     firstChunks: list<string>,
     *     secondColumn: int,
     *     secondChunks: list<string>,
     *     expectedChunks: list<string>,
     * }>
     */
    public static function provideDumpKeepsTheCommentLinesOfAnItemOffTheLineOfACommaCases(): iterable
    {
        yield 'comma behind a value' => [
            'lineBreaksBeforeComma' => 0,
            'firstChunks' => ['1'],
            'secondColumn' => 3,
            'secondChunks' => [" # d\n 2"],
            'expectedChunks' => ['[', '1', ',', "\n  # d\n 2", ']'],
        ];

        yield 'comma behind a comment' => [
            'lineBreaksBeforeComma' => 1,
            'firstChunks' => ['1', ' # c', "\n"],
            'secondColumn' => 1,
            'secondChunks' => [" # d\n 2"],
            'expectedChunks' => ['[', '1', ' # c', "\n", ',', " # d\n 2", ']'],
        ];
    }

    /**
     * @param list<string> $expectedChunks
     */
    #[DataProvider('provideDumpWritesTheClosingCommentCases')]
    public function testDumpWritesTheClosingComment(
        bool $hasItem,
        bool $hasTrailingComma,
        int $lineBreaksBeforeClosingComment,
        array $expectedChunks,
    ): void {
        $closingComment = $this->createStub(LineComment::class);
        $reflection = new \ReflectionClass(LineComment::class);
        $reflection->getProperty('text')->setRawValue($closingComment, 'c');
        $reflection->getProperty('indentation')->setRawValue($closingComment, -1);
        $reflection->getProperty('leadingSpaces')->setRawValue($closingComment, 1);

        $value = $this->createStub(YamlNode::class);
        new \ReflectionProperty(YamlNode::class, 'trailingComment')->setRawValue($value, null);

        $item = $this->createStub(YamlFlowSequenceItem::class);
        $item->method(PropertyHook::get('value'))->willReturn($value);

        $sequence = $this->createStub(YamlFlowSequence::class);
        $reflection = new \ReflectionObject($sequence);
        $reflection->getProperty('yaml')->setValue($sequence, null);
        $reflection->getProperty('closingComment')->setRawValue($sequence, $closingComment);
        $reflection->getProperty('format')->setRawValue(
            $sequence,
            new FlowCollectionFormat()
                ->withHasTrailingComma($hasTrailingComma)
                ->withLineBreaksBeforeClosingComment($lineBreaksBeforeClosingComment)
                ->withLineBreaksBeforeCloser(1),
        );
        $reflection->getProperty('data')->setRawValue($sequence, $hasItem ? [$item] : []);

        $itemDumper = $this->createStub(NodeDumperInterface::class);
        $itemDumper->method('dump')->willReturn(['1']);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($itemDumper);

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(
                new YamlFlowSequenceDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($sequence, new DumpOptions(), 2),
                false,
            ),
            'The closing comment should start a line of its own at its indentation, unless it can stand behind the '
                .'opener.',
        );
    }

    /**
     * @return iterable<string, array{
     *     hasItem: bool,
     *     hasTrailingComma: bool,
     *     lineBreaksBeforeClosingComment: int,
     *     expectedChunks: list<string>,
     * }>
     */
    public static function provideDumpWritesTheClosingCommentCases(): iterable
    {
        yield 'behind the opener' => [
            'hasItem' => false,
            'hasTrailingComma' => false,
            'lineBreaksBeforeClosingComment' => 0,
            'expectedChunks' => ['[', " # c\n", '  ]'],
        ];

        yield 'behind an item' => [
            'hasItem' => true,
            'hasTrailingComma' => false,
            'lineBreaksBeforeClosingComment' => 0,
            'expectedChunks' => ['[', '1', "\n # c\n", '  ]'],
        ];

        yield 'behind a comma' => [
            'hasItem' => true,
            'hasTrailingComma' => true,
            'lineBreaksBeforeClosingComment' => 0,
            'expectedChunks' => ['[', '1', ',', "\n # c\n", '  ]'],
        ];

        yield 'on a line of its own' => [
            'hasItem' => true,
            'hasTrailingComma' => true,
            'lineBreaksBeforeClosingComment' => 1,
            'expectedChunks' => ['[', '1', ',', "\n # c\n", '  ]'],
        ];
    }
}
