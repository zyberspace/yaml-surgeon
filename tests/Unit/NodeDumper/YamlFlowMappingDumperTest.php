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
#[UsesClass(FlowCollectionFormat::class)]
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
                new YamlFlowMappingDumper()->setNodeDumpers($nodeDumpers)->dump($mapping, false, LineBreak::LF, 2),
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
        $reflection->getProperty('format')->setRawValue($mapping, new FlowCollectionFormat(true, false, '', ''));
        $reflection->getProperty('data')->setRawValue($mapping, [$pair]);

        $pairDumper = $this->createMock(NodeDumperInterface::class);
        $pairDumper->expects($this->once())
            ->method('dump')
            ->with($pair, $forceRecreate, LineBreak::LF, 0, true)
            ->willReturn(['a: 1'])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($pair::class)->willReturn($pairDumper);

        $this->assertSame(
            ['{', 'a: 1', '}'],
            iterator_to_array(
                new YamlFlowMappingDumper()->setNodeDumpers($nodeDumpers)->dump($mapping, $forceRecreate),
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
        yield 'changed' => ['forceRecreate' => false, 'wasChanged' => true];

        yield 'forced' => ['forceRecreate' => true, 'wasChanged' => false];
    }

    /**
     * @param list<string> $expectedChunks
     */
    #[DataProvider('provideDumpWritesThePairsBetweenTheBracesCases')]
    public function testDumpWritesThePairsBetweenTheBraces(FlowCollectionFormat $format, array $expectedChunks): void
    {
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

        $pairDumper = $this->createMock(NodeDumperInterface::class);
        $pairDumper->expects($this->exactly(2))
            ->method('dump')
            ->willReturnMap([
                [$first, false, LineBreak::CRLF, 4, true, ['a: 1']],
                [$second, false, LineBreak::CRLF, 4, true, [' b: 2']],
            ])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->exactly(2))->method('getDumper')->with($first::class)->willReturn($pairDumper);

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(
                new YamlFlowMappingDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($mapping, false, LineBreak::CRLF, 4, true),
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
            'format' => new FlowCollectionFormat(true, false, '', ''),
            'expectedChunks' => ['{', 'a: 1', ',', ' b: 2', '}'],
        ];

        yield 'comma behind the last pair and padding in front of the closer' => [
            'format' => new FlowCollectionFormat(true, true, '', ' '),
            'expectedChunks' => ['{', 'a: 1', ',', ' b: 2', ',', ' }'],
        ];

        yield 'closer on a line of its own' => [
            'format' => new FlowCollectionFormat(true, false, '', "\n  "),
            'expectedChunks' => ['{', 'a: 1', ',', ' b: 2', "\n  }"],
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
        $reflection->getProperty('format')->setRawValue($mapping, new FlowCollectionFormat(false, false, '', ''));
        $reflection->getProperty('data')->setRawValue($mapping, [$pair]);

        $pairDumper = $this->createMock(NodeDumperInterface::class);
        $pairDumper->expects($this->once())->method('dump')->willReturn(['a: 1']);

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($pair::class)->willReturn($pairDumper);

        $this->assertSame(
            ['a: 1'],
            iterator_to_array(new YamlFlowMappingDumper()->setNodeDumpers($nodeDumpers)->dump($mapping, false), false),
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
        $reflection->getProperty('format')->setRawValue($mapping, new FlowCollectionFormat(true, false, '', '   '));
        $reflection->getProperty('data')->setRawValue($mapping, []);

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->never())->method('getDumper');

        $this->assertSame(
            ['{', '   }'],
            iterator_to_array(new YamlFlowMappingDumper()->setNodeDumpers($nodeDumpers)->dump($mapping, false), false),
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
        $reflection->getProperty('format')->setRawValue($mapping, new FlowCollectionFormat(true, false, '', "\n    "));
        $reflection->getProperty('data')->setRawValue($mapping, []);

        $this->assertSame(
            ['{', "\n      }"],
            iterator_to_array(
                new YamlFlowMappingDumper()
                    ->setNodeDumpers($this->createStub(NodeDumperCollection::class))
                    ->dump($mapping, false, LineBreak::LF, 4, true),
                false,
            ),
            'A mapping moved from column two to column four should move the closer on its own line by two columns.',
        );
    }

    public function testDumpThrowsWithoutNodeDumpers(): void
    {
        $mapping = $this->createStub(YamlFlowMapping::class);
        new \ReflectionProperty(YamlNode::class, 'yaml')->setValue($mapping, null);

        $this->expectException(DumperException::class);
        $this->expectExceptionMessage('YamlFlowMappingDumper requires the node dumper collection to be set.');

        iterator_to_array(new YamlFlowMappingDumper()->dump($mapping, false), false);
    }

    #[DataProvider('provideDumpThrowsForACommentCases')]
    public function testDumpThrowsForAComment(string $property): void
    {
        $mapping = $this->createStub(YamlFlowMapping::class);
        $reflection = new \ReflectionObject($mapping);
        $reflection->getProperty('yaml')->setValue($mapping, null);
        $reflection->getProperty('lineComment')->setRawValue($mapping, null);
        $reflection->getProperty('trailingComment')->setRawValue($mapping, null);
        $reflection->getProperty('closingComment')->setRawValue($mapping, null);
        $reflection->getProperty($property)->setRawValue($mapping, $this->createStub(Comment::class));

        $this->expectException(DumperException::class);
        $this->expectExceptionMessage('Not implemented.');

        iterator_to_array(
            new YamlFlowMappingDumper()
                ->setNodeDumpers($this->createStub(NodeDumperCollection::class))
                ->dump($mapping, false),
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

        $pair = $this->createStub(YamlFlowMappingKeyValuePair::class);
        $pair->method(PropertyHook::get('value'))->willReturn($value);

        $mapping = $this->createStub(YamlFlowMapping::class);
        $reflection = new \ReflectionObject($mapping);
        $reflection->getProperty('yaml')->setValue($mapping, null);
        $reflection->getProperty('lineComment')->setRawValue($mapping, null);
        $reflection->getProperty('trailingComment')->setRawValue($mapping, null);
        $reflection->getProperty('closingComment')->setRawValue($mapping, null);
        $reflection->getProperty('data')->setRawValue($mapping, [$pair]);

        $this->expectException(DumperException::class);
        $this->expectExceptionMessage('Not implemented.');

        iterator_to_array(
            new YamlFlowMappingDumper()
                ->setNodeDumpers($this->createStub(NodeDumperCollection::class))
                ->dump($mapping, false),
            false,
        );
    }
}
