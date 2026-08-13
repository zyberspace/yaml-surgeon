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
     *     0: array<int, string>,
     *     1: array<array<string, array{start: int, length: int, indent: int}>>
     * }>
     */
    public static function provideParseBlocksCreatesCorrectBlockObjectsCases(): iterable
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

        yield 'Flow style endings can have the same intent as the block starting line' => [
            [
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
            [
                ['  flow_sequence_indented: [\n      23, 27, 28\n    ]\n' => ['start' => 0, 'length' => 51, 'indent' => 2]],
                ['  flow_sequence_same_intent: [\n    23, 27, 28\n  ]\n' => ['start' => 51, 'length' => 50, 'indent' => 2]],
                ['  flow_sequence_same_intent_with_comment: [\n    23, 27, 28\n  ] # Foo\n' => ['start' => 101, 'length' => 69, 'indent' => 2]],
                ['  flow_mapping_indented: {\n      foo: bar\n    }\n' => ['start' => 170, 'length' => 48, 'indent' => 2]],
                ['  flow_mapping_same_intent: {\n    foo: bar\n  }\n' => ['start' => 218, 'length' => 47, 'indent' => 2]],
                ['  flow_mapping_same_intent_with_comment: {\n    foo: bar\n  } # Foo\n' => ['start' => 265, 'length' => 66, 'indent' => 2]],
            ],
        ];

        yield 'Sequence entries with the same indent as the mapping key above them belong to that key' => [
            [
                "containers:\n",
                "- name: nginx\n",
                "  image: nginx\n",
                "- name: foo\n",
                "other: 1\n",
            ],
            [
                ['containers:\n- name: nginx\n  image: nginx\n- name: foo\n' => ['start' => 0, 'length' => 53, 'indent' => 0]],
                ['other: 1\n' => ['start' => 53, 'length' => 9, 'indent' => 0]],
            ],
        ];

        yield 'Sequence entries with the same indent as a sequence entry block start a new block' => [
            [
                "- name: a\n",
                "  image: b\n",
                "- name: c\n",
            ],
            [
                ['- name: a\n  image: b\n' => ['start' => 0, 'length' => 21, 'indent' => 0]],
                ['- name: c\n' => ['start' => 21, 'length' => 10, 'indent' => 0]],
            ],
        ];

        yield 'A dash that is not followed by whitespace is no sequence entry' => [
            [
                "a: 1\n",
                "-1\n",
                "-foo\n",
            ],
            [
                ['a: 1\n' => ['start' => 0, 'length' => 5, 'indent' => 0]],
                ['-1\n' => ['start' => 5, 'length' => 3, 'indent' => 0]],
                ['-foo\n' => ['start' => 8, 'length' => 5, 'indent' => 0]],
            ],
        ];

        yield 'A dash without a value is a sequence entry, at the end of a line as well as at the end of the yaml' => [
            [
                "n:\n",
                "-\n",
                "m:\n",
                '-',
            ],
            [
                ['n:\n-\n' => ['start' => 0, 'length' => 5, 'indent' => 0]],
                ['m:\n-' => ['start' => 5, 'length' => 4, 'indent' => 0]],
            ],
        ];

        yield 'A sequence entry with a smaller indent than the block starts a new block' => [
            [
                "    a:\n",
                "  - x\n",
            ],
            [
                ['    a:\n' => ['start' => 0, 'length' => 7, 'indent' => 4]],
                ['  - x\n' => ['start' => 7, 'length' => 6, 'indent' => 2]],
            ],
        ];

        yield 'Comment lines in front of a sequence entry stay in the block of the key above it' => [
            [
                "n:\n",
                "# c\n",
                "- a\n",
            ],
            [
                ['n:\n# c\n- a\n' => ['start' => 0, 'length' => 11, 'indent' => 0]],
            ],
        ];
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
