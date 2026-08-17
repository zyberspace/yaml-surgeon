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
     * @param array<int, string>                                                $blocksContent
     * @param array<array<string, array{start: int, length: int, indent: int}>> $expectedBlocks
     *
     * @throws Exception
     */
    #[DataProvider('provideParseBlocksCreatesCorrectBlockObjectsCases')]
    public function testParseBlocksCreatesCorrectBlockObjects(array $blocksContent, array $expectedBlocks): void
    {
        // Mock YamlReference
        $yaml = $this->getMockBuilder(YamlReference::class)
            ->setConstructorArgs([
                'yaml' => $this->createStub(YamlDataHolder::class),
                'start' => 0,
                'length' => null,
            ])
            ->onlyMethods(['__toString', 'read', 'lines'])
            ->getMock()
        ;
        $yaml->expects($this->never())->method('__toString');
        $yaml->expects($this->never())->method('read');
        $yaml->expects($this->once())->method('lines')->with(0)->willReturn(new \ArrayIterator($blocksContent));

        // Parse blocks
        $blocks = new BlockParser()->parseBlocks($yaml);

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

    /**
     * @return iterable<string, array{
     *     blocksContent: array<int, string>,
     *     expectedBlocks: array<array<string, array{start: int, length: int, indent: int}>>
     * }>
     */
    public static function provideParseBlocksCreatesCorrectBlockObjectsCases(): iterable
    {
        yield 'Example from docblock' => [
            'blocksContent' => [
                "foo: bar\n",
                "fuz: baz\n",
                "deep:\n",
                "  dup: 1\n",
                "nothing: 2\n",
            ],
            'expectedBlocks' => [
                ['foo: bar\n' => ['start' => 0, 'length' => 9, 'indent' => 0]],
                ['fuz: baz\n' => ['start' => 9, 'length' => 9, 'indent' => 0]],
                ['deep:\n  dup: 1\n' => ['start' => 18, 'length' => 15, 'indent' => 0]],
                ['nothing: 2\n' => ['start' => 33, 'length' => 11, 'indent' => 0]],
            ],
        ];

        yield 'Deep nesting with multiple levels' => [
            'blocksContent' => [
                "level1:\n",
                "  level2:\n",
                "    level3:\n",
                "      value: deep\n",
                "  backToLevel2: true\n",
                "backToLevel1: false\n",
            ],
            'expectedBlocks' => [
                ['level1:\n  level2:\n    level3:\n      value: deep\n  backToLevel2: true\n' => ['start' => 0, 'length' => 69, 'indent' => 0]],
                ['backToLevel1: false\n' => ['start' => 69, 'length' => 20, 'indent' => 0]],
            ],
        ];

        yield 'Empty lines and comments between blocks must be skipped and added to the next block' => [
            'blocksContent' => [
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
            'expectedBlocks' => [
                ['first: 1\n' => ['start' => 0, 'length' => 9, 'indent' => 0]],
                ['\n# Comment line\nsecond: 2\n# Top level comment in nested block\n  nested: value\n' => ['start' => 9, 'length' => 78, 'indent' => 0]],
                ['    \nthird: 3\n' => ['start' => 87, 'length' => 14, 'indent' => 0]],
                ['  # Comment with whitespace in front\nfourth: 4\n' => ['start' => 101, 'length' => 47, 'indent' => 0]],
            ],
        ];

        yield 'Indent can be any length of spaces, not just 2' => [
            'blocksContent' => [
                "first:\n",
                "    second:\n",
                "      third:\n",
                "          fourth: 4\n",
                "    fifth:\n",
                "        sixth:\n",
                "eighth: 8\n",
            ],
            'expectedBlocks' => [
                ['first:\n    second:\n      third:\n          fourth: 4\n    fifth:\n        sixth:\n' => ['start' => 0, 'length' => 78, 'indent' => 0]],
                ['eighth: 8\n' => ['start' => 78, 'length' => 10, 'indent' => 0]],
            ],
        ];

        yield 'When the whole block is indented, intention value must not be 0 but the actual indent of the whole block' => [
            'blocksContent' => [
                "      first:\n",
                "        second:\n",
                "          third:\n",
                "            fourth: 4\n",
            ],
            'expectedBlocks' => [
                ['      first:\n        second:\n          third:\n            fourth: 4\n' => ['start' => 0, 'length' => 68, 'indent' => 6]],
            ],
        ];

        yield 'Flow style endings can have the same intent as the block starting line' => [
            'blocksContent' => [
                "  flow_sequence_indented: [\n",
                "      23, 27, 28\n",
                "    ]\n",
                "  flow_sequence_same_intent: [\n",
                "    23, 27, 28\n",
                "  ]\n",
                "  flow_sequence_same_intent_with_comment: [\n",
                "    23, 27, 28\n",
                "  ] # Foo\n",
                "  flow_mapping_indented: {\n",
                "      foo: bar\n",
                "    }\n",
                "  flow_mapping_same_intent: {\n",
                "    foo: bar\n",
                "  }\n",
                "  flow_mapping_same_intent_with_comment: {\n",
                "    foo: bar\n",
                "  } # Foo\n",
            ],
            'expectedBlocks' => [
                ['  flow_sequence_indented: [\n      23, 27, 28\n    ]\n' => ['start' => 0, 'length' => 51, 'indent' => 2]],
                ['  flow_sequence_same_intent: [\n    23, 27, 28\n  ]\n' => ['start' => 51, 'length' => 50, 'indent' => 2]],
                ['  flow_sequence_same_intent_with_comment: [\n    23, 27, 28\n  ] # Foo\n' => ['start' => 101, 'length' => 69, 'indent' => 2]],
                ['  flow_mapping_indented: {\n      foo: bar\n    }\n' => ['start' => 170, 'length' => 48, 'indent' => 2]],
                ['  flow_mapping_same_intent: {\n    foo: bar\n  }\n' => ['start' => 218, 'length' => 47, 'indent' => 2]],
                ['  flow_mapping_same_intent_with_comment: {\n    foo: bar\n  } # Foo\n' => ['start' => 265, 'length' => 66, 'indent' => 2]],
            ],
        ];

        yield 'Sequence entries with the same indent as the mapping key above them belong to that key' => [
            'blocksContent' => [
                "containers:\n",
                "- name: nginx\n",
                "  image: nginx\n",
                "- name: foo\n",
                "other: 1\n",
            ],
            'expectedBlocks' => [
                ['containers:\n- name: nginx\n  image: nginx\n- name: foo\n' => ['start' => 0, 'length' => 53, 'indent' => 0]],
                ['other: 1\n' => ['start' => 53, 'length' => 9, 'indent' => 0]],
            ],
        ];

        yield 'Sequence entries with the same indent as a sequence entry block start a new block' => [
            'blocksContent' => [
                "- name: a\n",
                "  image: b\n",
                "- name: c\n",
            ],
            'expectedBlocks' => [
                ['- name: a\n  image: b\n' => ['start' => 0, 'length' => 21, 'indent' => 0]],
                ['- name: c\n' => ['start' => 21, 'length' => 10, 'indent' => 0]],
            ],
        ];

        yield 'A dash that is not followed by whitespace is no sequence entry' => [
            'blocksContent' => [
                "a: 1\n",
                "-1\n",
                "-foo\n",
            ],
            'expectedBlocks' => [
                ['a: 1\n' => ['start' => 0, 'length' => 5, 'indent' => 0]],
                ['-1\n' => ['start' => 5, 'length' => 3, 'indent' => 0]],
                ['-foo\n' => ['start' => 8, 'length' => 5, 'indent' => 0]],
            ],
        ];

        yield 'A dash without a value is a sequence entry, at the end of a line as well as at the end of the yaml' => [
            'blocksContent' => [
                "n:\n",
                "-\n",
                "m:\n",
                '-',
            ],
            'expectedBlocks' => [
                ['n:\n-\n' => ['start' => 0, 'length' => 5, 'indent' => 0]],
                ['m:\n-' => ['start' => 5, 'length' => 4, 'indent' => 0]],
            ],
        ];

        yield 'A sequence entry with a smaller indent than the block starts a new block' => [
            'blocksContent' => [
                "    a:\n",
                "  - x\n",
            ],
            'expectedBlocks' => [
                ['    a:\n' => ['start' => 0, 'length' => 7, 'indent' => 4]],
                ['  - x\n' => ['start' => 7, 'length' => 6, 'indent' => 2]],
            ],
        ];

        yield 'Comment lines in front of a sequence entry stay in the block of the key above it' => [
            'blocksContent' => [
                "n:\n",
                "# c\n",
                "- a\n",
            ],
            'expectedBlocks' => [
                ['n:\n# c\n- a\n' => ['start' => 0, 'length' => 11, 'indent' => 0]],
            ],
        ];

        yield 'A comment line needs no space behind the number sign to count as a comment line' => [
            'blocksContent' => [
                "#foo\n",
                "#\n",
                "a: 1\n",
            ],
            'expectedBlocks' => [
                ['#foo\n#\na: 1\n' => ['start' => 0, 'length' => 12, 'indent' => 0]],
            ],
        ];

        yield 'A last line of only whitespace without a line break belongs to no block' => [
            'blocksContent' => [
                "a: 1\n",
                '  ',
            ],
            'expectedBlocks' => [
                ['a: 1\n' => ['start' => 0, 'length' => 5, 'indent' => 0]],
            ],
        ];
    }

    /**
     * @param array<int, string>                                 $blocksContent
     * @param array<array{start: int, length: int, indent: int}> $expectedBlocks
     *
     * @throws Exception
     */
    #[DataProvider('provideParseBlocksAddsTheFirstLineIndentToTheFirstLineOnlyCases')]
    public function testParseBlocksAddsTheFirstLineIndentToTheFirstLineOnly(
        array $blocksContent,
        int $firstLineIndent,
        array $expectedBlocks,
    ): void {
        // Mock YamlReference
        $yaml = $this->getMockBuilder(YamlReference::class)
            ->setConstructorArgs([
                'yaml' => $this->createStub(YamlDataHolder::class),
                'start' => 0,
                'length' => null,
            ])
            ->onlyMethods(['__toString', 'read', 'lines'])
            ->getMock()
        ;
        $yaml->expects($this->never())->method('__toString');
        $yaml->expects($this->never())->method('read');
        $yaml->expects($this->once())->method('lines')->with(0)->willReturn(new \ArrayIterator($blocksContent));

        // Parse blocks
        $blocks = new BlockParser()->parseBlocks($yaml, $firstLineIndent);

        $this->assertCount(
            \count($expectedBlocks),
            $blocks,
            \sprintf('The block parser should return exactly %s blocks.', \count($expectedBlocks)),
        );

        foreach ($expectedBlocks as $index => $expectedBlock) {
            $this->assertSame(
                $expectedBlock['start'],
                $blocks[$index]->start,
                \sprintf('Block %s should start at %s.', $index, $expectedBlock['start']),
            );
            $this->assertSame(
                $expectedBlock['length'],
                $blocks[$index]->length,
                \sprintf('Block %s should be %s bytes long.', $index, $expectedBlock['length']),
            );
            $this->assertSame(
                $expectedBlock['indent'],
                $blocks[$index]->indent,
                \sprintf('Block %s should have an indent of %s.', $index, $expectedBlock['indent']),
            );
        }
    }

    /**
     * @return iterable<string, array{
     *     blocksContent: array<int, string>,
     *     firstLineIndent: int,
     *     expectedBlocks: array<array{start: int, length: int, indent: int}>
     * }>
     */
    public static function provideParseBlocksAddsTheFirstLineIndentToTheFirstLineOnlyCases(): iterable
    {
        yield 'The de-indented first line of a sequence item keeps its siblings apart' => [
            'blocksContent' => [
                "name: first\n",
                "  type: second\n",
            ],
            'firstLineIndent' => 2,
            'expectedBlocks' => [
                ['start' => 0, 'length' => 12, 'indent' => 2],
                ['start' => 12, 'length' => 15, 'indent' => 2],
            ],
        ];

        yield 'The same lines fold into one block without a first line indent' => [
            'blocksContent' => [
                "name: first\n",
                "  type: second\n",
            ],
            'firstLineIndent' => 0,
            'expectedBlocks' => [
                ['start' => 0, 'length' => 27, 'indent' => 0],
            ],
        ];

        yield 'A following line at the start of its line keeps its own indent' => [
            'blocksContent' => [
                "a: 1\n",
                "b: 2\n",
            ],
            'firstLineIndent' => 2,
            'expectedBlocks' => [
                ['start' => 0, 'length' => 5, 'indent' => 2],
                ['start' => 5, 'length' => 5, 'indent' => 0],
            ],
        ];

        yield 'A deeper following line still folds into the first line' => [
            'blocksContent' => [
                "a: 1\n",
                "    b: 2\n",
            ],
            'firstLineIndent' => 2,
            'expectedBlocks' => [
                ['start' => 0, 'length' => 14, 'indent' => 2],
            ],
        ];

        yield 'A comment as the first line consumes the first line indent' => [
            'blocksContent' => [
                "# c\n",
                "  a: 1\n",
            ],
            'firstLineIndent' => 2,
            'expectedBlocks' => [
                ['start' => 0, 'length' => 11, 'indent' => 2],
            ],
        ];
    }

    /**
     * @throws Exception
     */
    public function testParseBlocksLocksEachBlockWhenTheNextOneStarts(): void
    {
        // Mock YamlReference
        $yaml = $this->getMockBuilder(YamlReference::class)
            ->setConstructorArgs([
                'yaml' => $this->createStub(YamlDataHolder::class),
                'start' => 0,
                'length' => null,
            ])
            ->onlyMethods(['__toString', 'read', 'lines'])
            ->getMock()
        ;
        $yaml->expects($this->never())->method('__toString');
        $yaml->expects($this->never())->method('read');
        $yaml->expects($this->once())->method('lines')->with(0)->willReturn(new \ArrayIterator([
            "foo: bar\n",
            "fuz: baz\n",
        ]));

        // Parse blocks
        $blocks = new BlockParser()->parseBlocks($yaml);

        $this->assertTrue($blocks[0]->locked, 'A block should be locked once the next block starts.');
        $this->assertFalse($blocks[1]->locked, 'The last block should still be unlocked when parsing is done.');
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
