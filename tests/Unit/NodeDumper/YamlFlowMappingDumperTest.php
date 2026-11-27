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
use YamlSurgeon\Format\FlowMappingKeyValuePairFormat;
use YamlSurgeon\Node\LineComment;
use YamlSurgeon\Node\TrailingComment;
use YamlSurgeon\Node\YamlFlowMapping;
use YamlSurgeon\Node\YamlFlowMappingKeyValuePair;
use YamlSurgeon\Node\YamlMapping;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\NodeDumper\NodeDumperCollection;
use YamlSurgeon\NodeDumper\NodeDumperInterface;
use YamlSurgeon\NodeDumper\YamlFlowMappingDumper;
use YamlSurgeon\YamlDataHolder;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversClass(YamlFlowMappingDumper::class)]
#[UsesClass(DumpOptions::class)]
#[UsesClass(FlowCollectionFormat::class)]
#[UsesClass(FlowMappingKeyValuePairFormat::class)]
#[UsesClass(YamlDataHolder::class)]
#[UsesClass(YamlReference::class)]
final class YamlFlowMappingDumperTest extends TestCase
{
    public function testWillDump(): void
    {
        $this->assertSame(YamlFlowMapping::class, new YamlFlowMappingDumper()->willDump());
    }

    public function testDumpCopiesAnUnchangedMappingFromItsSource(): void
    {
        $yaml = $this->createMock(YamlReference::class);
        new \ReflectionProperty(YamlReference::class, 'start')->setValue($yaml, 0);
        $yaml->expects($this->once())->method('lines')->willReturn(["{a: 1,\n", "b: 2} # c\n"]);

        $mapping = $this->createStub(YamlFlowMapping::class);
        $reflection = new \ReflectionObject($mapping);
        $reflection->getProperty('yaml')->setValue($mapping, $yaml);
        $reflection->getProperty('originalParent')->setValue($mapping, null);

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->never())->method('getDumper');

        $this->assertSame(
            ["  {a: 1,\n", "  b: 2} # c\n"],
            iterator_to_array(
                new YamlFlowMappingDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($mapping, new DumpOptions(), 2),
                false,
            ),
            'An unchanged mapping should be copied from its source, moved to its indentation.',
        );
    }

    #[DataProvider('provideDumpRegeneratesAChangedOrForcedMappingCases')]
    public function testDumpRegeneratesAChangedOrForcedMapping(bool $forceRecreate, bool $wasChanged): void
    {
        $yaml = $this->createMock(YamlReference::class);
        $yaml->expects($this->never())->method('lines');

        $value = $this->createStub(YamlNode::class);
        new \ReflectionProperty(YamlNode::class, 'trailingComment')->setRawValue($value, null);

        $pair = $this->createStub(YamlFlowMappingKeyValuePair::class);
        $pair->method(PropertyHook::get('value'))->willReturn($value);

        $mapping = $this->createStub(YamlFlowMapping::class);
        $reflection = new \ReflectionObject($mapping);
        $reflection->getProperty('yaml')->setValue($mapping, $yaml);
        $reflection->getProperty('originalParent')->setValue($mapping, null);
        $reflection->getProperty('wasChanged')->setValue($mapping, $wasChanged);
        $reflection->getProperty('lineComment')->setRawValue($mapping, null);
        $reflection->getProperty('trailingComment')->setRawValue($mapping, null);
        $reflection->getProperty('closingComment')->setRawValue($mapping, null);
        $reflection->getProperty('format')->setRawValue($mapping, new FlowCollectionFormat());
        $reflection->getProperty('data')->setRawValue($mapping, [$pair]);
        new \ReflectionProperty(YamlFlowMappingKeyValuePair::class, 'parent')->setValue($pair, $mapping);

        $pairDumper = $this->createMock(NodeDumperInterface::class);
        $pairDumper->expects($this->once())
            ->method('dump')
            ->with($pair, new DumpOptions(forceRecreate: $forceRecreate), 0, 1)
            ->willReturn(['a: 1'])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($pair::class)->willReturn($pairDumper);

        $this->assertSame(
            ['{', 'a: 1', '}'],
            iterator_to_array(
                new YamlFlowMappingDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($mapping, new DumpOptions(forceRecreate: $forceRecreate)),
                false,
            ),
            'A changed mapping, or any mapping in a forced dump, should be regenerated instead of copied.',
        );
    }

    /**
     * @return iterable<string, array{forceRecreate: bool, wasChanged: bool}>
     */
    public static function provideDumpRegeneratesAChangedOrForcedMappingCases(): iterable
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
    #[DataProvider('provideDumpWritesThePairsBetweenTheBracesCases')]
    public function testDumpWritesThePairsBetweenTheBraces(FlowCollectionFormat $format, array $expectedChunks): void
    {
        $options = new DumpOptions();

        $value = $this->createStub(YamlNode::class);
        new \ReflectionProperty(YamlNode::class, 'trailingComment')->setRawValue($value, null);

        $first = $this->createStub(YamlFlowMappingKeyValuePair::class);
        $first->method(PropertyHook::get('value'))->willReturn($value);
        $second = $this->createStub(YamlFlowMappingKeyValuePair::class);
        $second->method(PropertyHook::get('value'))->willReturn($value);

        $mapping = $this->createStub(YamlFlowMapping::class);
        $reflection = new \ReflectionObject($mapping);
        $reflection->getProperty('yaml')->setValue($mapping, null);
        $reflection->getProperty('lineComment')->setRawValue($mapping, null);
        $reflection->getProperty('trailingComment')->setRawValue($mapping, null);
        $reflection->getProperty('closingComment')->setRawValue($mapping, null);
        $reflection->getProperty('format')->setRawValue($mapping, $format);
        $reflection->getProperty('data')->setRawValue($mapping, [$first, $second]);
        new \ReflectionProperty(YamlFlowMappingKeyValuePair::class, 'parent')->setValue($first, $mapping);
        new \ReflectionProperty(YamlFlowMappingKeyValuePair::class, 'parent')->setValue($second, $mapping);

        $pairDumper = $this->createMock(NodeDumperInterface::class);
        $pairDumper->expects($this->exactly(2))
            ->method('dump')
            ->willReturnMap([
                [$first, $options, 4, 8, ['a: 1']],
                [$second, $options, 4, 13, [' b: 2']],
            ])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->exactly(2))->method('getDumper')->with($first::class)->willReturn($pairDumper);

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(
                new YamlFlowMappingDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($mapping, $options, 4, 7),
                false,
            ),
            'The pairs should be written between the braces, with a comma between two of them.',
        );
    }

    /**
     * @return iterable<string, array{format: FlowCollectionFormat, expectedChunks: list<string>}>
     */
    public static function provideDumpWritesThePairsBetweenTheBracesCases(): iterable
    {
        yield 'no comma behind the last pair' => [
            'format' => new FlowCollectionFormat(),
            'expectedChunks' => ['{', 'a: 1', ',', ' b: 2', '}'],
        ];

        yield 'comma behind the last pair and padding in front of the closer' => [
            'format' => new FlowCollectionFormat()->withHasTrailingComma(true)->withSpacesBeforeCloser(1),
            'expectedChunks' => ['{', 'a: 1', ',', ' b: 2', ',', ' }'],
        ];

        yield 'closer on a line of its own' => [
            'format' => new FlowCollectionFormat()->withLineBreaksBeforeCloser(1),
            'expectedChunks' => ['{', 'a: 1', ',', ' b: 2', "\n    }"],
        ];
    }

    public function testDumpWritesASinglePairWithoutBraces(): void
    {
        $value = $this->createStub(YamlNode::class);
        new \ReflectionProperty(YamlNode::class, 'trailingComment')->setRawValue($value, null);

        $pair = $this->createStub(YamlFlowMappingKeyValuePair::class);
        $pair->method(PropertyHook::get('value'))->willReturn($value);

        $mapping = $this->createStub(YamlFlowMapping::class);
        $reflection = new \ReflectionObject($mapping);
        $reflection->getProperty('yaml')->setValue($mapping, null);
        $reflection->getProperty('lineComment')->setRawValue($mapping, null);
        $reflection->getProperty('trailingComment')->setRawValue($mapping, null);
        $reflection->getProperty('closingComment')->setRawValue($mapping, null);
        $reflection->getProperty('format')->setRawValue($mapping, new FlowCollectionFormat()->asBraceless());
        $reflection->getProperty('data')->setRawValue($mapping, [$pair]);
        new \ReflectionProperty(YamlFlowMappingKeyValuePair::class, 'parent')->setValue($pair, $mapping);

        $pairDumper = $this->createMock(NodeDumperInterface::class);
        $pairDumper->expects($this->once())->method('dump')->willReturn(['a: 1']);

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($pair::class)->willReturn($pairDumper);

        $this->assertSame(
            ['a: 1'],
            iterator_to_array(
                new YamlFlowMappingDumper()->setNodeDumpers($nodeDumpers)->dump($mapping, new DumpOptions()),
                false,
            ),
            'The single pair of `[a: 1]` should be written without braces, which belong to the sequence around it.',
        );
    }

    public function testDumpWritesAnEmptyMappingWithItsPadding(): void
    {
        $mapping = $this->createStub(YamlFlowMapping::class);
        $reflection = new \ReflectionObject($mapping);
        $reflection->getProperty('yaml')->setValue($mapping, null);
        $reflection->getProperty('lineComment')->setRawValue($mapping, null);
        $reflection->getProperty('trailingComment')->setRawValue($mapping, null);
        $reflection->getProperty('closingComment')->setRawValue($mapping, null);
        $reflection->getProperty('format')->setRawValue(
            $mapping,
            new FlowCollectionFormat()->withSpacesBeforeCloser(3),
        );
        $reflection->getProperty('data')->setRawValue($mapping, []);

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->never())->method('getDumper');

        $this->assertSame(
            ['{', '   }'],
            iterator_to_array(
                new YamlFlowMappingDumper()->setNodeDumpers($nodeDumpers)->dump($mapping, new DumpOptions()),
                false,
            ),
            'An empty mapping should keep the padding between its braces.',
        );
    }

    public function testDumpMovesTheCloserByAsManyColumnsAsTheNearestBlockCollection(): void
    {
        $dataHolder = new YamlDataHolder(<<<'YAML'
            x:
              k: {
                }

            YAML);

        $blockMapping = $this->createStub(YamlMapping::class);
        $reflection = new \ReflectionObject($blockMapping);
        $reflection->getProperty('yaml')->setValue($blockMapping, new YamlReference($dataHolder, 3, 13));
        $reflection->getProperty('originalParent')->setValue($blockMapping, null);

        $mapping = $this->createStub(YamlFlowMapping::class);
        $reflection = new \ReflectionObject($mapping);
        $reflection->getProperty('yaml')->setValue($mapping, new YamlReference($dataHolder, 8, 7));
        $reflection->getProperty('originalParent')->setValue($mapping, $blockMapping);
        $reflection->getProperty('wasChanged')->setValue($mapping, true);
        $reflection->getProperty('lineComment')->setRawValue($mapping, null);
        $reflection->getProperty('trailingComment')->setRawValue($mapping, null);
        $reflection->getProperty('closingComment')->setRawValue($mapping, null);
        $reflection->getProperty('format')->setRawValue(
            $mapping,
            new FlowCollectionFormat()->withLineBreaksBeforeCloser(1)->withSpacesBeforeCloser(2),
        );
        $reflection->getProperty('data')->setRawValue($mapping, []);

        $this->assertSame(
            ['{', "\n      }"],
            iterator_to_array(
                new YamlFlowMappingDumper()
                    ->setNodeDumpers($this->createStub(NodeDumperCollection::class))
                    ->dump($mapping, new DumpOptions(), 4, 7),
                false,
            ),
            'The closer on its own line should keep its distance to the key when the mapping moves.',
        );
    }

    public function testDumpMovesTheCloserBehindTheClosingCommentByAsManyColumnsAsTheNearestBlockCollection(): void
    {
        $dataHolder = new YamlDataHolder(<<<'YAML'
            x:
              k: {
                # c
                }

            YAML);

        $parent = $this->createStub(YamlMapping::class);
        $reflection = new \ReflectionObject($parent);
        $reflection->getProperty('yaml')->setValue($parent, new YamlReference($dataHolder, 3, 21));
        $reflection->getProperty('originalParent')->setValue($parent, null);

        $closingComment = $this->createStub(LineComment::class);
        $reflection = new \ReflectionClass(LineComment::class);
        $reflection->getProperty('text')->setRawValue($closingComment, 'c');
        $reflection->getProperty('indentation')->setRawValue($closingComment, 0);
        $reflection->getProperty('leadingSpaces')->setRawValue($closingComment, 1);

        $mapping = $this->createStub(YamlFlowMapping::class);
        $reflection = new \ReflectionObject($mapping);
        $reflection->getProperty('yaml')->setValue($mapping, new YamlReference($dataHolder, 8, 15));
        $reflection->getProperty('originalParent')->setValue($mapping, $parent);
        $reflection->getProperty('wasChanged')->setValue($mapping, true);
        $reflection->getProperty('closingComment')->setRawValue($mapping, $closingComment);
        $reflection->getProperty('format')->setRawValue(
            $mapping,
            new FlowCollectionFormat()
                ->withLineBreaksBeforeClosingComment(1)
                ->withLineBreaksBeforeCloser(1)
                ->withSpacesBeforeCloser(2),
        );
        $reflection->getProperty('data')->setRawValue($mapping, []);

        $this->assertSame(
            ['{', "\n      # c\n", '      }'],
            iterator_to_array(
                new YamlFlowMappingDumper()
                    ->setNodeDumpers($this->createStub(NodeDumperCollection::class))
                    ->dump($mapping, new DumpOptions(), 4, 7),
                false,
            ),
            'The closing comment and the closer should keep their distance to the key when the mapping moves.',
        );
    }

    /**
     * @param list<string> $pairChunks
     * @param list<string> $expectedChunks
     */
    #[DataProvider('provideDumpWritesTheGapsInFrontOfTheCloserCases')]
    public function testDumpWritesTheGapsInFrontOfTheCloser(
        FlowCollectionFormat $format,
        bool $isValueEndingInItsComment,
        bool $hasClosingComment,
        array $pairChunks,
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

        $source = $this->createStub(YamlReference::class);
        $source->method('__toString')->willReturn('1 # c');

        $value = $this->createStub(YamlNode::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('trailingComment')->setRawValue(
            $value,
            $isValueEndingInItsComment ? $trailingComment : null,
        );
        $reflection->getProperty('yaml')->setValue($value, $source);
        $reflection->getProperty('wasChanged')->setValue($value, false);

        $pair = $this->createStub(YamlFlowMappingKeyValuePair::class);
        new \ReflectionProperty(YamlFlowMappingKeyValuePair::class, 'format')->setRawValue(
            $pair,
            new FlowMappingKeyValuePairFormat(),
        );
        $pair->method(PropertyHook::get('value'))->willReturn($value);

        $mapping = $this->createStub(YamlFlowMapping::class);
        $reflection = new \ReflectionObject($mapping);
        $reflection->getProperty('yaml')->setValue($mapping, null);
        $reflection->getProperty('closingComment')->setRawValue($mapping, $hasClosingComment ? $closingComment : null);
        $reflection->getProperty('format')->setRawValue($mapping, $format);
        $reflection->getProperty('data')->setRawValue($mapping, [$pair]);
        new \ReflectionProperty(YamlFlowMappingKeyValuePair::class, 'parent')->setValue($pair, $mapping);

        $pairDumper = $this->createStub(NodeDumperInterface::class);
        $pairDumper->method('dump')->willReturn($pairChunks);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($pairDumper);

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(
                new YamlFlowMappingDumper()->setNodeDumpers($nodeDumpers)->dump($mapping, new DumpOptions(), 2, 3),
                false,
            ),
            'The closing comment and the closer should stand where the format puts them, on a line of their own '
                .'behind a comment.',
        );
    }

    /**
     * @return iterable<string, array{
     *     format: FlowCollectionFormat,
     *     isValueEndingInItsComment: bool,
     *     hasClosingComment: bool,
     *     pairChunks: list<string>,
     *     expectedChunks: list<string>,
     * }>
     */
    public static function provideDumpWritesTheGapsInFrontOfTheCloserCases(): iterable
    {
        $case = [
            'format' => new FlowCollectionFormat(),
            'isValueEndingInItsComment' => false,
            'hasClosingComment' => false,
            'pairChunks' => ['a: 1'],
        ];
        $emptyLastPair = [...$case, 'pairChunks' => ["a: &x\n# v\n"]];

        yield 'closer behind the last pair with the usual spacing' => [
            ...$case,
            'expectedChunks' => ['{', 'a: 1', '}'],
        ];

        yield 'closer behind the last pair with negative spaces' => [
            ...$case,
            'format' => new FlowCollectionFormat()->withSpacesBeforeCloser(-2),
            'expectedChunks' => ['{', 'a: 1', '}'],
        ];

        yield 'closer below a copied value that ends in its comment' => [
            ...$case,
            'isValueEndingInItsComment' => true,
            'pairChunks' => ['a: 1 # c'],
            'expectedChunks' => ['{', 'a: 1 # c', "\n  }"],
        ];

        yield 'closer behind the trailing comma of a copied value that ends in its comment' => [
            ...$case,
            'format' => new FlowCollectionFormat()->withHasTrailingComma(true),
            'isValueEndingInItsComment' => true,
            'pairChunks' => ['a: 1 # c', "\n  "],
            'expectedChunks' => ['{', 'a: 1 # c', "\n  ", ',', '}'],
        ];

        yield 'closer below the comment line of an empty last pair' => [
            ...$emptyLastPair,
            'expectedChunks' => ['{', "a: &x\n# v\n", '  }'],
        ];

        yield 'closer below the comment line of an empty last pair, one line break on record' => [
            ...$emptyLastPair,
            'format' => new FlowCollectionFormat()->withLineBreaksBeforeCloser(1),
            'expectedChunks' => ['{', "a: &x\n# v\n", '  }'],
        ];

        yield 'closer below a blank line behind the comment line of an empty last pair' => [
            ...$emptyLastPair,
            'format' => new FlowCollectionFormat()->withLineBreaksBeforeCloser(2),
            'expectedChunks' => ['{', "a: &x\n# v\n", "\n  }"],
        ];

        yield 'closing comment below the comment line of an empty last pair' => [
            ...$emptyLastPair,
            'format' => new FlowCollectionFormat()->withLineBreaksBeforeCloser(1),
            'hasClosingComment' => true,
            'expectedChunks' => ['{', "a: &x\n# v\n", "  # end\n", '  }'],
        ];

        yield 'closing comment below the comment line of an empty last pair, one line break on record' => [
            ...$emptyLastPair,
            'format' => new FlowCollectionFormat()
                ->withLineBreaksBeforeClosingComment(1)
                ->withLineBreaksBeforeCloser(1),
            'hasClosingComment' => true,
            'expectedChunks' => ['{', "a: &x\n# v\n", "  # end\n", '  }'],
        ];

        yield 'closing comment below a blank line behind the comment line of an empty last pair' => [
            ...$emptyLastPair,
            'format' => new FlowCollectionFormat()
                ->withLineBreaksBeforeClosingComment(2)
                ->withLineBreaksBeforeCloser(1),
            'hasClosingComment' => true,
            'expectedChunks' => ['{', "a: &x\n# v\n", "\n  # end\n", '  }'],
        ];

        yield 'closer right behind the closing comment' => [
            ...$case,
            'hasClosingComment' => true,
            'expectedChunks' => ['{', 'a: 1', "\n  # end\n", '  }'],
        ];

        yield 'closer below a blank line behind the closing comment' => [
            ...$case,
            'format' => new FlowCollectionFormat()->withLineBreaksBeforeCloser(2),
            'hasClosingComment' => true,
            'expectedChunks' => ['{', 'a: 1', "\n  # end\n", "\n  }"],
        ];

        yield 'closing comment and closer left of the first column' => [
            ...$case,
            'format' => new FlowCollectionFormat()->withLineBreaksBeforeCloser(1)->withSpacesBeforeCloser(-5),
            'hasClosingComment' => true,
            'expectedChunks' => ['{', 'a: 1', "\n# end\n", '}'],
        ];
    }

    public function testDumpThrowsWithoutNodeDumpers(): void
    {
        $mapping = $this->createStub(YamlFlowMapping::class);
        new \ReflectionProperty(YamlNode::class, 'yaml')->setValue($mapping, null);

        $this->expectException(DumperException::class);
        $this->expectExceptionMessage('YamlFlowMappingDumper requires the node dumper collection to be set.');

        iterator_to_array(new YamlFlowMappingDumper()->dump($mapping, new DumpOptions()), false);
    }

    public function testDumpLeavesItsOwnCommentsToItsEntry(): void
    {
        $mapping = $this->createStub(YamlFlowMapping::class);
        $reflection = new \ReflectionObject($mapping);
        $reflection->getProperty('yaml')->setValue($mapping, null);
        $reflection->getProperty('lineComment')->setRawValue($mapping, $this->createStub(LineComment::class));
        $reflection->getProperty('trailingComment')->setRawValue($mapping, $this->createStub(TrailingComment::class));
        $reflection->getProperty('closingComment')->setRawValue($mapping, null);
        $reflection->getProperty('format')->setRawValue($mapping, new FlowCollectionFormat());
        $reflection->getProperty('data')->setRawValue($mapping, []);

        $this->assertSame(
            ['{', '}'],
            iterator_to_array(
                new YamlFlowMappingDumper()
                    ->setNodeDumpers($this->createStub(NodeDumperCollection::class))
                    ->dump($mapping, new DumpOptions()),
                false,
            ),
            'The entry or the document that holds the mapping should write the comments around it.',
        );
    }

    /**
     * @param list<string> $secondChunks
     * @param list<string> $expectedChunks
     */
    #[DataProvider('provideDumpWritesTheCommentBehindTheCommaOfAPairCases')]
    public function testDumpWritesTheCommentBehindTheCommaOfAPair(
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

        $first = $this->createStub(YamlFlowMappingKeyValuePair::class);
        new \ReflectionProperty(YamlFlowMappingKeyValuePair::class, 'format')->setRawValue(
            $first,
            new FlowMappingKeyValuePairFormat(),
        );
        $first->method(PropertyHook::get('value'))->willReturn($firstValue);
        $second = $this->createStub(YamlFlowMappingKeyValuePair::class);
        $second->method(PropertyHook::get('value'))->willReturn($secondValue);

        $mapping = $this->createStub(YamlFlowMapping::class);
        $reflection = new \ReflectionObject($mapping);
        $reflection->getProperty('yaml')->setValue($mapping, null);
        $reflection->getProperty('closingComment')->setRawValue($mapping, null);
        $reflection->getProperty('format')->setRawValue(
            $mapping,
            new FlowCollectionFormat()->withIndentation(4)->withHasTrailingComma($hasTrailingComma),
        );
        $reflection->getProperty('data')->setRawValue($mapping, [$first, $second]);
        new \ReflectionProperty(YamlFlowMappingKeyValuePair::class, 'parent')->setValue($first, $mapping);
        new \ReflectionProperty(YamlFlowMappingKeyValuePair::class, 'parent')->setValue($second, $mapping);

        $pairDumper = $this->createMock(NodeDumperInterface::class);
        $pairDumper->expects($this->exactly(2))
            ->method('dump')
            ->willReturnMap([
                [$first, $options, 2, 4, ['a: 1']],
                [$second, $options, 2, 6, $secondChunks],
            ])
        ;

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($pairDumper);

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(
                new YamlFlowMappingDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($mapping, $options, 2, 3),
                false,
            ),
            'The comment behind the comma should end the line, so the next pair should start on a line of its own.',
        );
    }

    /**
     * @return iterable<string, array{hasTrailingComma: bool, secondChunks: list<string>, expectedChunks: list<string>}>
     */
    public static function provideDumpWritesTheCommentBehindTheCommaOfAPairCases(): iterable
    {
        yield 'next pair on a line of its own' => [
            'hasTrailingComma' => false,
            'secondChunks' => ["\n    b: 2"],
            'expectedChunks' => ['{', 'a: 1', ',', " # c\n          # d", "\n    b: 2", '}'],
        ];

        yield 'next pair on the line of the comma' => [
            'hasTrailingComma' => false,
            'secondChunks' => ['', ' b:', ' 2'],
            'expectedChunks' => ['{', 'a: 1', ',', " # c\n          # d", '', "\n      b:", ' 2', '}'],
        ];

        yield 'comma behind the last pair' => [
            'hasTrailingComma' => true,
            'secondChunks' => ["\n    b: 2"],
            'expectedChunks' => ['{', 'a: 1', ',', " # c\n          # d", "\n    b: 2", ',', '}'],
        ];
    }

    /**
     * @param list<string> $expectedChunks
     */
    #[DataProvider('provideDumpWritesTheCommentOfTheLastPairCases')]
    public function testDumpWritesTheCommentOfTheLastPair(bool $hasTrailingComma, array $expectedChunks): void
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

        $pair = $this->createStub(YamlFlowMappingKeyValuePair::class);
        new \ReflectionProperty(YamlFlowMappingKeyValuePair::class, 'format')->setRawValue(
            $pair,
            new FlowMappingKeyValuePairFormat(),
        );
        $pair->method(PropertyHook::get('value'))->willReturn($value);

        $mapping = $this->createStub(YamlFlowMapping::class);
        $reflection = new \ReflectionObject($mapping);
        $reflection->getProperty('yaml')->setValue($mapping, null);
        $reflection->getProperty('closingComment')->setRawValue($mapping, null);
        $reflection->getProperty('format')->setRawValue(
            $mapping,
            new FlowCollectionFormat()->withHasTrailingComma($hasTrailingComma),
        );
        $reflection->getProperty('data')->setRawValue($mapping, [$pair]);
        new \ReflectionProperty(YamlFlowMappingKeyValuePair::class, 'parent')->setValue($pair, $mapping);

        $pairDumper = $this->createMock(NodeDumperInterface::class);
        $pairDumper->expects($this->once())
            ->method('dump')
            ->with($pair, new DumpOptions(), 2, 4)
            ->willReturn(['a: 1'])
        ;

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($pairDumper);

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(
                new YamlFlowMappingDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($mapping, new DumpOptions(), 2, 3),
                false,
            ),
            'The comment of the last pair should end the line, so the closer should start the next one.',
        );
    }

    /**
     * @return iterable<string, array{hasTrailingComma: bool, expectedChunks: list<string>}>
     */
    public static function provideDumpWritesTheCommentOfTheLastPairCases(): iterable
    {
        yield 'behind the comma' => [
            'hasTrailingComma' => true,
            'expectedChunks' => ['{', 'a: 1', ',', ' # c', "\n  }"],
        ];

        yield 'behind the pair' => [
            'hasTrailingComma' => false,
            'expectedChunks' => ['{', 'a: 1', ' # c', "\n  }"],
        ];
    }

    /**
     * @param list<string> $firstChunks
     * @param list<string> $secondChunks
     * @param list<string> $expectedChunks
     */
    #[DataProvider('provideDumpKeepsTheCommentLinesOfAPairOffTheLineOfACommaCases')]
    public function testDumpKeepsTheCommentLinesOfAPairOffTheLineOfAComma(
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

        $first = $this->createStub(YamlFlowMappingKeyValuePair::class);
        new \ReflectionProperty(YamlFlowMappingKeyValuePair::class, 'format')->setRawValue(
            $first,
            new FlowMappingKeyValuePairFormat()->withLineBreaksBeforeComma($lineBreaksBeforeComma),
        );
        $first->method(PropertyHook::get('value'))->willReturn($firstValue);
        $second = $this->createStub(YamlFlowMappingKeyValuePair::class);
        $second->method(PropertyHook::get('value'))->willReturn($secondValue);

        $mapping = $this->createStub(YamlFlowMapping::class);
        $reflection = new \ReflectionObject($mapping);
        $reflection->getProperty('yaml')->setValue($mapping, null);
        $reflection->getProperty('closingComment')->setRawValue($mapping, null);
        $reflection->getProperty('format')->setRawValue($mapping, new FlowCollectionFormat());
        $reflection->getProperty('data')->setRawValue($mapping, [$first, $second]);
        new \ReflectionProperty(YamlFlowMappingKeyValuePair::class, 'parent')->setValue($first, $mapping);
        new \ReflectionProperty(YamlFlowMappingKeyValuePair::class, 'parent')->setValue($second, $mapping);

        $pairDumper = $this->createStub(NodeDumperInterface::class);
        $pairDumper->method('dump')->willReturnMap([
            [$first, $options, 0, 1, $firstChunks],
            [$second, $options, 0, $secondColumn, $secondChunks],
        ]);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($pairDumper);

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(
                new YamlFlowMappingDumper()->setNodeDumpers($nodeDumpers)->dump($mapping, $options),
                false,
            ),
            'The comment lines of a pair should start a new line behind a comma, unless the pair in front ends in a '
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
    public static function provideDumpKeepsTheCommentLinesOfAPairOffTheLineOfACommaCases(): iterable
    {
        yield 'comma behind a value' => [
            'lineBreaksBeforeComma' => 0,
            'firstChunks' => ['a: 1'],
            'secondColumn' => 6,
            'secondChunks' => [" # d\n b: 2"],
            'expectedChunks' => ['{', 'a: 1', ',', "\n  # d\n b: 2", '}'],
        ];

        yield 'comma behind a comment' => [
            'lineBreaksBeforeComma' => 1,
            'firstChunks' => ['a: 1', ' # c', "\n"],
            'secondColumn' => 1,
            'secondChunks' => [" # d\n b: 2"],
            'expectedChunks' => ['{', 'a: 1', ' # c', "\n", ',', " # d\n b: 2", '}'],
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

        $pair = $this->createStub(YamlFlowMappingKeyValuePair::class);
        $pair->method(PropertyHook::get('value'))->willReturn($value);

        $mapping = $this->createStub(YamlFlowMapping::class);
        $reflection = new \ReflectionObject($mapping);
        $reflection->getProperty('yaml')->setValue($mapping, null);
        $reflection->getProperty('closingComment')->setRawValue($mapping, $closingComment);
        $reflection->getProperty('format')->setRawValue(
            $mapping,
            new FlowCollectionFormat()
                ->withHasTrailingComma($hasTrailingComma)
                ->withLineBreaksBeforeClosingComment($lineBreaksBeforeClosingComment)
                ->withLineBreaksBeforeCloser(1),
        );
        $reflection->getProperty('data')->setRawValue($mapping, $hasItem ? [$pair] : []);

        $pairDumper = $this->createStub(NodeDumperInterface::class);
        $pairDumper->method('dump')->willReturn(['a: 1']);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($pairDumper);

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(
                new YamlFlowMappingDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($mapping, new DumpOptions(), 2),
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
            'expectedChunks' => ['{', " # c\n", '  }'],
        ];

        yield 'behind a pair' => [
            'hasItem' => true,
            'hasTrailingComma' => false,
            'lineBreaksBeforeClosingComment' => 0,
            'expectedChunks' => ['{', 'a: 1', "\n # c\n", '  }'],
        ];

        yield 'behind a comma' => [
            'hasItem' => true,
            'hasTrailingComma' => true,
            'lineBreaksBeforeClosingComment' => 0,
            'expectedChunks' => ['{', 'a: 1', ',', "\n # c\n", '  }'],
        ];

        yield 'on a line of its own' => [
            'hasItem' => true,
            'hasTrailingComma' => true,
            'lineBreaksBeforeClosingComment' => 1,
            'expectedChunks' => ['{', 'a: 1', ',', "\n # c\n", '  }'],
        ];
    }
}
