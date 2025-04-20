<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\BlockParser;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\Exception;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\BlockParser\BlockParser;
use YamlSurgeon\YamlDataHolder;

/**
 * @internal
 */
final class BlockParserTest extends TestCase
{
    /**
     * @return iterable<string, array{
     *     0: array<string>,
     *     1: array<array{start: int, length: int, indention: int}>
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
                ['foo: bar\n' => ['start' => 0, 'length' => 9, 'indention' => 0]],
                ['fuz: baz\n' => ['start' => 9, 'length' => 9, 'indention' => 0]],
                ['deep:\n  dup: 1\n' => ['start' => 18, 'length' => 15, 'indention' => 0]],
                ['nothing: 2\n' => ['start' => 33, 'length' => 11, 'indention' => 0]],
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
                ['level1:\n  level2:\n    level3:\n      value: deep\n  backToLevel2: true\n' => ['start' => 0, 'length' => 69, 'indention' => 0]],
                ['backToLevel1: false\n' => ['start' => 69, 'length' => 20, 'indention' => 0]],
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
                ['first: 1\n' => ['start' => 0, 'length' => 9, 'indention' => 0]],
                ['\n# Comment line\nsecond: 2\n# Top level comment in nested block\n  nested: value\n' => ['start' => 9, 'length' => 78, 'indention' => 0]],
                ['    \nthird: 3\n' => ['start' => 87, 'length' => 14, 'indention' => 0]],
                ['  # Comment with whitespace in front\nfourth: 4\n' => ['start' => 101, 'length' => 47, 'indention' => 0]],
            ],
        ];

        yield 'Indention level can be any length of spaces, not just 2' => [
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
                ['first:\n    second:\n      third:\n          fourth: 4\n    fifth:\n        sixth:\n' => ['start' => 0, 'length' => 78, 'indention' => 0]],
                ['eighth: 8\n' => ['start' => 78, 'length' => 10, 'indention' => 0]],
            ],
        ];

        yield 'When the whole block is indented, intention value must not be 0 but the actual indention of the whole block' => [
            [
                "      first:\n",
                "        second:\n",
                "          third:\n",
                "            fourth: 4\n",
            ],
            [
                ['      first:\n        second:\n          third:\n            fourth: 4\n' => ['start' => 0, 'length' => 68, 'indention' => 6]],
            ],
        ];
    }

    /**
     * @param array<string>                                         $blocksContent
     * @param array<array{start: int, length: int, indention: int}> $expectedBlocks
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

        // Start parsing
        $parser = new BlockParser();
        $blocks = $parser->parseBlocks($yaml);

        // Check if the number of blocks is correct
        $this->assertCount(\count($expectedBlocks), $blocks, \sprintf(
            'Block parser should return exactly %s blocks',
            \count($expectedBlocks),
        ));

        // Check each block
        foreach ($expectedBlocks as $expectedIndex => $expectedBlock) {
            [
                'start' => $expectedStart,
                'length' => $expectedLength,
                'indention' => $expectedIndention,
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
            $this->assertSame($expectedIndention, $blocks[$expectedIndex]->indention, $this->createMessage(
                $expectedIndex + 1,
                $blockContent,
                'Indention',
                $expectedIndention,
            ));
        }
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
