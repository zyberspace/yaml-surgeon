<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\BlockParser;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\Exception;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\BlockParser\Block;
use YamlSurgeon\BlockParser\BlockCollection;
use YamlSurgeon\BlockParser\BlockParser;
use YamlSurgeon\YamlDataHolder;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversClass(BlockParser::class)]
#[UsesClass(Block::class)]
#[UsesClass(BlockCollection::class)]
#[UsesClass(YamlReference::class)]
final class BlockParserTest extends TestCase
{
    /**
     * @return iterable<string, array{
     *     0: array<int, string>,
     *     1: array<array<string, array{start: int, length: int, indent: int}>>
     * }>
     */
    public static function provideBlockData(): iterable
    {
        yield 'Example from docblock' => [
            [
                "foo: bar\n",
                "fuz: baz\n",
                "deep:\n",
                "  dup: 1\n",
                "nothing: 2\n",
            ],
            [
                ['foo: bar\n' => ['start' => 0, 'length' => 9, 'indent' => 0]],
                ['fuz: baz\n' => ['start' => 9, 'length' => 9, 'indent' => 0]],
                ['deep:\n  dup: 1\n' => ['start' => 18, 'length' => 15, 'indent' => 0]],
                ['nothing: 2\n' => ['start' => 33, 'length' => 11, 'indent' => 0]],
            ],
        ];

        yield 'Deep nesting with multiple levels' => [
            [
                "level1:\n",
                "  level2:\n",
                "    level3:\n",
                "      value: deep\n",
                "  backToLevel2: true\n",
                "backToLevel1: false\n",
            ],
            [
                ['level1:\n  level2:\n    level3:\n      value: deep\n  backToLevel2: true\n' => ['start' => 0, 'length' => 69, 'indent' => 0]],
                ['backToLevel1: false\n' => ['start' => 69, 'length' => 20, 'indent' => 0]],
            ],
        ];

        yield 'Empty lines and comments between blocks must be skipped and added to the next block' => [
            [
                "first: 1\n",
                "\n",
                "# Comment line\n",
                "second: 2\n",
                "# Top level comment in nested block\n",
                "  nested: value\n",
                "    \n",
                "third: 3\n",
                "  # Comment with whitespace in front\n",
                "fourth: 4\n",
            ],
            [
                ['first: 1\n' => ['start' => 0, 'length' => 9, 'indent' => 0]],
                ['\n# Comment line\nsecond: 2\n# Top level comment in nested block\n  nested: value\n' => ['start' => 9, 'length' => 78, 'indent' => 0]],
                ['    \nthird: 3\n' => ['start' => 87, 'length' => 14, 'indent' => 0]],
                ['  # Comment with whitespace in front\nfourth: 4\n' => ['start' => 101, 'length' => 47, 'indent' => 0]],
            ],
        ];

        yield 'Indent can be any length of spaces, not just 2' => [
            [
                "first:\n",
                "    second:\n",
                "      third:\n",
                "          fourth: 4\n",
                "    fifth:\n",
                "        sixth:\n",
                "eighth: 8\n",
            ],
            [
                ['first:\n    second:\n      third:\n          fourth: 4\n    fifth:\n        sixth:\n' => ['start' => 0, 'length' => 78, 'indent' => 0]],
                ['eighth: 8\n' => ['start' => 78, 'length' => 10, 'indent' => 0]],
            ],
        ];

        yield 'When the whole block is indented, intention value must not be 0 but the actual indent of the whole block' => [
            [
                "      first:\n",
                "        second:\n",
                "          third:\n",
                "            fourth: 4\n",
            ],
            [
                ['      first:\n        second:\n          third:\n            fourth: 4\n' => ['start' => 0, 'length' => 68, 'indent' => 6]],
            ],
        ];
    }

    /**
     * @param array<int, string>                                                $blocksContent
     * @param array<array<string, array{start: int, length: int, indent: int}>> $expectedBlocks
     *
     * @throws Exception
     */
    #[DataProvider('provideBlockData')]
    public function testParseBlocksCreatesCorrectBlockObjects(array $blocksContent, array $expectedBlocks): void
    {
        // Mock YamlDataHolder
        $yaml = $this->createMock(YamlDataHolder::class);
        $yaml->expects($this->never())->method('seekAndRead');
        $yaml->expects($this->once())->method('seek')->with(0);
        $yaml->expects($this->never())->method('read');
        $yaml->expects($this->exactly(\count($blocksContent) + 1))->method('readLine')
            // Last call has to return false to represent the end of stream
            ->willReturnOnConsecutiveCalls(...[...$blocksContent, false])
        ;

        // Parse blocks
        $blocks = new BlockParser()->parseBlocks(new YamlReference($yaml));

        // Check if the number of blocks is correct
        $this->assertCount(\count($expectedBlocks), $blocks, \sprintf(
            'Block parser should return exactly %s blocks',
            \count($expectedBlocks),
        ));

        // Check each block
        foreach ($expectedBlocks as $expectedIndex => $expectedBlock) {
            \assert(!empty($expectedBlock));
            [
                'start' => $expectedStart,
                'length' => $expectedLength,
                'indent' => $expectedIndent,
            ] = reset($expectedBlock);
            $blockContent = key($expectedBlock);

            $this->assertSame($expectedStart, $blocks[$expectedIndex]->start, $this->createMessage(
                $expectedIndex + 1,
                $blockContent,
                'Start',
                $expectedStart,
            ));
            $this->assertSame($expectedLength, $blocks[$expectedIndex]->length, $this->createMessage(
                $expectedIndex + 1,
                $blockContent,
                'Length',
                $expectedLength,
            ));
            $this->assertSame($expectedIndent, $blocks[$expectedIndex]->indent, $this->createMessage(
                $expectedIndex + 1,
                $blockContent,
                'Indent',
                $expectedIndent,
            ));
        }
    }

    public function testsParseBlocksSeeksToStartPosition(): void
    {
        $yaml = $this->createMock(YamlDataHolder::class);
        $yaml->expects($this->once())->method('seek')->with(5);

        new BlockParser()->parseBlocks(new YamlReference($yaml, 5));
    }

    public function testParseBlocksStopsOnEndPosition(): void
    {
        $yaml = $this->createMock(YamlDataHolder::class);
        $yaml->expects($this->once())->method('seek')->with(5);
        $yaml->expects($this->exactly(2))->method('readLine')->willReturnOnConsecutiveCalls(
            "  dup: 1\n",
            "  doop: 2\n",
            // No `false` here because we stop before the end of the YAML file
        );

        $blocks = new BlockParser()->parseBlocks(new YamlReference($yaml, 5, 19));
        $this->assertSame(2, \count($blocks), 'Block parser should return exactly 2 blocks');
    }

    public function testParseBlockStopsOnYamlEnd(): void
    {
        $yaml = $this->createMock(YamlDataHolder::class);
        $yaml->expects($this->exactly(6))->method('readLine')->willReturnOnConsecutiveCalls(
            "foo: bar\n",
            "fuz: baz\n",
            "deep:\n",
            "  dup: 1\n",
            "nothing: 2\n",
            false,
        );

        new BlockParser()->parseBlocks(new YamlReference($yaml, length: 1_000_000));
    }

    private function createMessage(int $blockNumber, string $blockContent, string $type, int $expected): string
    {
        return \sprintf(
            'Block %s (%s): %s should be %s',
            $blockNumber,
            $blockContent,
            $type,
            $expected,
        );
    }
}
