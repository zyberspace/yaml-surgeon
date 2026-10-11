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

        // The number of blocks has to match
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
        yield 'a block scalar header behind a tag opens a body, the way a bare header does' => [
            'blocksContent' => [
                "a: !Foo |\n",
                "  # only\n",
                "b: 2\n",
            ],
            'expectedBlocks' => [
                ['a: !Foo |\n  # only\n' => ['start' => 0, 'length' => 19, 'indent' => 0]],
                ['b: 2\n' => ['start' => 19, 'length' => 5, 'indent' => 0]],
            ],
        ];

        yield 'a block scalar header behind an anchor opens a body as well' => [
            'blocksContent' => [
                "a: &base |+\n",
                "  x\n",
                "\n",
                "b: 2\n",
            ],
            'expectedBlocks' => [
                ['a: &base |+\n  x\n\n' => ['start' => 0, 'length' => 17, 'indent' => 0]],
                ['b: 2\n' => ['start' => 17, 'length' => 5, 'indent' => 0]],
            ],
        ];

        yield 'a quoted scalar spanning lines behind a tag keeps its continuation' => [
            'blocksContent' => [
                "a: !Foo \"b\n",
                "c\"\n",
                "d: 2\n",
            ],
            'expectedBlocks' => [
                ['a: !Foo "b\nc"\n' => ['start' => 0, 'length' => 14, 'indent' => 0]],
                ['d: 2\n' => ['start' => 14, 'length' => 5, 'indent' => 0]],
            ],
        ];

        yield 'a quoted scalar spanning lines behind an anchor keeps its continuation' => [
            'blocksContent' => [
                "a: &base \"b\n",
                "c\"\n",
                "d: 2\n",
            ],
            'expectedBlocks' => [
                ['a: &base "b\nc"\n' => ['start' => 0, 'length' => 15, 'indent' => 0]],
                ['d: 2\n' => ['start' => 15, 'length' => 5, 'indent' => 0]],
            ],
        ];

        yield 'a quote inside a tag name opens nothing' => [
            'blocksContent' => [
                "a: !Foo\"b\n",
                "d: 2\n",
            ],
            'expectedBlocks' => [
                ['a: !Foo"b\n' => ['start' => 0, 'length' => 10, 'indent' => 0]],
                ['d: 2\n' => ['start' => 10, 'length' => 5, 'indent' => 0]],
            ],
        ];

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

        yield 'A comment line below a trailing comment continues it and stays in its block' => [
            'blocksContent' => [
                "first: 1   # A comment\n",
                "           # continued\n",
                "           # continued again\n",
                "second: 2\n",
            ],
            'expectedBlocks' => [
                ['first: 1   # A comment\n           # continued\n           # continued again\n' => ['start' => 0, 'length' => 75, 'indent' => 0]],
                ['second: 2\n' => ['start' => 75, 'length' => 10, 'indent' => 0]],
            ],
        ];

        yield 'A comment line in another column than the trailing comment above opens the next block' => [
            'blocksContent' => [
                "first: 1   # A comment\n",
                "  # not aligned\n",
                "second: 2\n",
            ],
            'expectedBlocks' => [
                ['first: 1   # A comment\n' => ['start' => 0, 'length' => 23, 'indent' => 0]],
                ['  # not aligned\nsecond: 2\n' => ['start' => 23, 'length' => 26, 'indent' => 0]],
            ],
        ];

        yield 'A blank line ends a trailing comment, so the aligned line below opens the next block' => [
            'blocksContent' => [
                "first: 1   # A comment\n",
                "\n",
                "           # no longer part of it\n",
                "second: 2\n",
            ],
            'expectedBlocks' => [
                ['first: 1   # A comment\n' => ['start' => 0, 'length' => 23, 'indent' => 0]],
                ['\n           # no longer part of it\nsecond: 2\n' => ['start' => 23, 'length' => 45, 'indent' => 0]],
            ],
        ];

        yield 'A comment line below a line without a trailing comment opens the next block' => [
            'blocksContent' => [
                "first: 1\n",
                "        # a comment\n",
                "second: 2\n",
            ],
            'expectedBlocks' => [
                ['first: 1\n' => ['start' => 0, 'length' => 9, 'indent' => 0]],
                ['        # a comment\nsecond: 2\n' => ['start' => 9, 'length' => 30, 'indent' => 0]],
            ],
        ];

        yield 'A number sign inside a quoted value opens no trailing comment to continue' => [
            'blocksContent' => [
                "first: 'a # b'\n",
                "          # aligned with the quoted number sign\n",
                "second: 2\n",
            ],
            'expectedBlocks' => [
                ["first: 'a # b'\n" => ['start' => 0, 'length' => 15, 'indent' => 0]],
                ['          # aligned with the quoted number sign\nsecond: 2\n' => ['start' => 15, 'length' => 58, 'indent' => 0]],
            ],
        ];

        yield 'An apostrophe inside a double quoted scalar closes nothing' => [
            'blocksContent' => [
                "first: \"no'a # b\" # a comment\n",
                "                  # continued\n",
                "second: 2\n",
            ],
            'expectedBlocks' => [
                ["first: \"no'a # b\" # a comment\n                  # continued\n" => ['start' => 0, 'length' => 60, 'indent' => 0]],
                ['second: 2\n' => ['start' => 60, 'length' => 10, 'indent' => 0]],
            ],
        ];

        yield 'A double quote inside a single quoted scalar closes nothing' => [
            'blocksContent' => [
                "first: 'no\"a # b' # a comment\n",
                "                  # continued\n",
                "second: 2\n",
            ],
            'expectedBlocks' => [
                ["first: 'no\"a # b' # a comment\n                  # continued\n" => ['start' => 0, 'length' => 60, 'indent' => 0]],
                ['second: 2\n' => ['start' => 60, 'length' => 10, 'indent' => 0]],
            ],
        ];

        yield 'An apostrophe in a plain scalar opens no quoted scalar' => [
            'blocksContent' => [
                "first: it's # a comment\n",
                "            # continued\n",
                "second: 2\n",
            ],
            'expectedBlocks' => [
                ["first: it's # a comment\n            # continued\n" => ['start' => 0, 'length' => 48, 'indent' => 0]],
                ['second: 2\n' => ['start' => 48, 'length' => 10, 'indent' => 0]],
            ],
        ];

        yield 'A quoted key opening the line counts as a quote as well' => [
            'blocksContent' => [
                "'a # b': 1\n",
                "   # aligned with the quoted number sign\n",
                "second: 2\n",
            ],
            'expectedBlocks' => [
                ["'a # b': 1\n" => ['start' => 0, 'length' => 11, 'indent' => 0]],
                ['   # aligned with the quoted number sign\nsecond: 2\n' => ['start' => 11, 'length' => 51, 'indent' => 0]],
            ],
        ];

        yield 'The trailing comment behind a quoted number sign is the one that continues' => [
            'blocksContent' => [
                "first: 'a # b' # a comment\n",
                "               # continued\n",
                "second: 2\n",
            ],
            'expectedBlocks' => [
                ["first: 'a # b' # a comment\n               # continued\n" => ['start' => 0, 'length' => 54, 'indent' => 0]],
                ['second: 2\n' => ['start' => 54, 'length' => 10, 'indent' => 0]],
            ],
        ];

        yield 'A double quoted number sign is skipped the same way' => [
            'blocksContent' => [
                "first: \"a # b\" # a comment\n",
                "               # continued\n",
                "second: 2\n",
            ],
            'expectedBlocks' => [
                ["first: \"a # b\" # a comment\n               # continued\n" => ['start' => 0, 'length' => 54, 'indent' => 0]],
                ['second: 2\n' => ['start' => 54, 'length' => 10, 'indent' => 0]],
            ],
        ];

        yield 'A backslash escaped double quote does not close the quoted scalar' => [
            'blocksContent' => [
                "first: \"a\\\" # b\"\n",
                "            # aligned with the quoted number sign\n",
                "second: 2\n",
            ],
            'expectedBlocks' => [
                ["first: \"a\\\" # b\"\n" => ['start' => 0, 'length' => 17, 'indent' => 0]],
                ['            # aligned with the quoted number sign\nsecond: 2\n' => ['start' => 17, 'length' => 60, 'indent' => 0]],
            ],
        ];

        yield 'A doubled single quote does not close the quoted scalar' => [
            'blocksContent' => [
                "first: 'it''s # b'\n",
                "              # aligned with the quoted number sign\n",
                "second: 2\n",
            ],
            'expectedBlocks' => [
                ["first: 'it''s # b'\n" => ['start' => 0, 'length' => 19, 'indent' => 0]],
                ['              # aligned with the quoted number sign\nsecond: 2\n' => ['start' => 19, 'length' => 62, 'indent' => 0]],
            ],
        ];

        yield 'A quote behind the number sign is no reason to give up' => [
            'blocksContent' => [
                "first: 1 # it's fine\n",
                "         # continued\n",
                "second: 2\n",
            ],
            'expectedBlocks' => [
                ["first: 1 # it's fine\n         # continued\n" => ['start' => 0, 'length' => 42, 'indent' => 0]],
                ['second: 2\n' => ['start' => 42, 'length' => 10, 'indent' => 0]],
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

        yield 'A comment line continues the first trailing comment of the line above it' => [
            'blocksContent' => [
                "a: v # one # two\n",
                "     # continues the first one\n",
                "b: 2\n",
            ],
            'expectedBlocks' => [
                [
                    "a: v # one # two\n     # continues the first one\n" => [
                        'start' => 0,
                        'length' => 48,
                        'indent' => 0,
                    ],
                ],
                ["b: 2\n" => ['start' => 48, 'length' => 5, 'indent' => 0]],
            ],
        ];

        yield 'A "#" sign glued to a plain scalar opens no trailing comment' => [
            'blocksContent' => [
                "a: v#w # one\n",
                "       # continues it\n",
                "b: 2\n",
            ],
            'expectedBlocks' => [
                ["a: v#w # one\n       # continues it\n" => ['start' => 0, 'length' => 35, 'indent' => 0]],
                ["b: 2\n" => ['start' => 35, 'length' => 5, 'indent' => 0]],
            ],
        ];

        yield 'A quote that opens no node leaves the lines below it alone' => [
            'blocksContent' => [
                "a: b 'c\n",
                "d: 2\n",
            ],
            'expectedBlocks' => [
                ["a: b 'c\n" => ['start' => 0, 'length' => 8, 'indent' => 0]],
                ["d: 2\n" => ['start' => 8, 'length' => 5, 'indent' => 0]],
            ],
        ];

        yield 'A quoted scalar keeps its continuation lines down to the indentation of its own block' => [
            'blocksContent' => [
                "indented: \"foo\n",
                "  bar\"\n",
                "same_indent: 'foo\n",
                "bar'\n",
                "blank_and_comment: \"foo\n",
                "\n",
                "# no comment\n",
                "bar\"\n",
                "after: 2\n",
            ],
            'expectedBlocks' => [
                ["indented: \"foo\n  bar\"\n" => ['start' => 0, 'length' => 22, 'indent' => 0]],
                ["same_indent: 'foo\nbar'\n" => ['start' => 22, 'length' => 23, 'indent' => 0]],
                [
                    "blank_and_comment: \"foo\n\n# no comment\nbar\"\n" => [
                        'start' => 45,
                        'length' => 43,
                        'indent' => 0,
                    ],
                ],
                ["after: 2\n" => ['start' => 88, 'length' => 9, 'indent' => 0]],
            ],
        ];

        yield 'A blank line inside a plain scalar spanning lines stays with the block that opened it' => [
            'blocksContent' => [
                "a: foo\n",
                "\n",
                "  bar\n",
                "b: 2\n",
            ],
            'expectedBlocks' => [
                ["a: foo\n\n  bar\n" => ['start' => 0, 'length' => 14, 'indent' => 0]],
                ["b: 2\n" => ['start' => 14, 'length' => 5, 'indent' => 0]],
            ],
        ];

        yield 'A quoted scalar does not reach a line that is indented less than its own block' => [
            'blocksContent' => [
                "  a: \"foo\n",
                "bar\"\n",
            ],
            'expectedBlocks' => [
                ["  a: \"foo\n" => ['start' => 0, 'length' => 10, 'indent' => 2]],
                ["bar\"\n" => ['start' => 10, 'length' => 5, 'indent' => 0]],
            ],
        ];

        yield 'A quote inside a block scalar body is ordinary text' => [
            'blocksContent' => [
                "body: |\n",
                "  \"foo\n",
                "after: 2\n",
            ],
            'expectedBlocks' => [
                ["body: |\n  \"foo\n" => ['start' => 0, 'length' => 15, 'indent' => 0]],
                ["after: 2\n" => ['start' => 15, 'length' => 9, 'indent' => 0]],
            ],
        ];

        yield 'A bracket inside a block scalar body opens no flow collection' => [
            'blocksContent' => [
                "body: |\n",
                "  [y\n",
                "after: 2\n",
            ],
            'expectedBlocks' => [
                ["body: |\n  [y\n" => ['start' => 0, 'length' => 13, 'indent' => 0]],
                ["after: 2\n" => ['start' => 13, 'length' => 9, 'indent' => 0]],
            ],
        ];

        yield 'A bracket inside a quoted scalar spanning lines opens no flow collection' => [
            'blocksContent' => [
                "a: \"x\n",
                "  [y, #z]\"\n",
                "after: 2\n",
            ],
            'expectedBlocks' => [
                ["a: \"x\n  [y, #z]\"\n" => ['start' => 0, 'length' => 17, 'indent' => 0]],
                ["after: 2\n" => ['start' => 17, 'length' => 9, 'indent' => 0]],
            ],
        ];

        yield 'A flow collection keeps its continuation lines whatever their indentation' => [
            'blocksContent' => [
                "zero_indent: [\n",
                "1,\n",
                "]\n",
                "brace: {\n",
                "a: 1,\n",
                "}\n",
                "after: 2\n",
            ],
            'expectedBlocks' => [
                ['zero_indent: [\n1,\n]\n' => ['start' => 0, 'length' => 20, 'indent' => 0]],
                ['brace: {\na: 1,\n}\n' => ['start' => 20, 'length' => 17, 'indent' => 0]],
                ['after: 2\n' => ['start' => 37, 'length' => 9, 'indent' => 0]],
            ],
        ];

        yield 'A closing bracket inside a quoted scalar does not close the flow collection' => [
            'blocksContent' => [
                "quoted: [\"x]\n",
                "y\"]\n",
                "after: 2\n",
            ],
            'expectedBlocks' => [
                ['quoted: ["x]\ny"]\n' => ['start' => 0, 'length' => 17, 'indent' => 0]],
                ['after: 2\n' => ['start' => 17, 'length' => 9, 'indent' => 0]],
            ],
        ];

        yield 'A bracket that opens no flow collection leaves the indentation rule alone' => [
            'blocksContent' => [
                "scalar: b [c\n",
                "glued: foo[1]\n",
                "after: 2\n",
            ],
            'expectedBlocks' => [
                ['scalar: b [c\n' => ['start' => 0, 'length' => 13, 'indent' => 0]],
                ['glued: foo[1]\n' => ['start' => 13, 'length' => 14, 'indent' => 0]],
                ['after: 2\n' => ['start' => 27, 'length' => 9, 'indent' => 0]],
            ],
        ];

        yield 'Blank and comment-only lines inside a flow collection stay inside it' => [
            'blocksContent' => [
                "flow: [\n",
                "\n",
                "  1,\n",
                "  # about the entry below\n",
                "  2,\n",
                "]\n",
                "after: 2\n",
            ],
            'expectedBlocks' => [
                ['flow: [\n\n  1,\n  # about the entry below\n  2,\n]\n' => ['start' => 0, 'length' => 47, 'indent' => 0]],
                ['after: 2\n' => ['start' => 47, 'length' => 9, 'indent' => 0]],
            ],
        ];

        yield 'A flow collection nested inside another one is only closed by its own bracket' => [
            'blocksContent' => [
                "flow: [\n",
                "  [1,\n",
                "   2],\n",
                "]\n",
                "after: 2\n",
            ],
            'expectedBlocks' => [
                ['flow: [\n  [1,\n   2],\n]\n' => ['start' => 0, 'length' => 23, 'indent' => 0]],
                ['after: 2\n' => ['start' => 23, 'length' => 9, 'indent' => 0]],
            ],
        ];

        yield 'A line that opens and closes both bracket kinds still closes the collection around it' => [
            'blocksContent' => [
                "flow: [\n",
                "  [1], {a: 2}]\n",
                "after: 3\n",
            ],
            'expectedBlocks' => [
                ['flow: [\n  [1], {a: 2}]\n' => ['start' => 0, 'length' => 23, 'indent' => 0]],
                ['after: 3\n' => ['start' => 23, 'length' => 9, 'indent' => 0]],
            ],
        ];

        yield 'A line that holds both bracket kinds opens a flow collection' => [
            'blocksContent' => [
                "flow: [{a: 1},\n",
                "{b: 2}]\n",
                "after: 3\n",
            ],
            'expectedBlocks' => [
                ['flow: [{a: 1},\n{b: 2}]\n' => ['start' => 0, 'length' => 23, 'indent' => 0]],
                ['after: 3\n' => ['start' => 23, 'length' => 9, 'indent' => 0]],
            ],
        ];

        yield 'A blank line inside a flow collection that nothing follows still belongs to it' => [
            'blocksContent' => [
                "flow: [\n",
                "  1,\n",
                "\n",
            ],
            'expectedBlocks' => [
                ['flow: [\n  1,\n\n' => ['start' => 0, 'length' => 14, 'indent' => 0]],
            ],
        ];

        yield 'An unclosed flow collection swallows everything behind it' => [
            'blocksContent' => [
                "flow: [\n",
                "1,\n",
                "after: 2\n",
            ],
            'expectedBlocks' => [
                ['flow: [\n1,\nafter: 2\n' => ['start' => 0, 'length' => 20, 'indent' => 0]],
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

        yield 'A quote inside a comment line at the start of its line opens no quoted scalar' => [
            'blocksContent' => [
                "a: x\n",
                "# by ','\n",
                "b: 1\n",
            ],
            'expectedBlocks' => [
                ["a: x\n" => ['start' => 0, 'length' => 5, 'indent' => 0]],
                ["# by ','\nb: 1\n" => ['start' => 5, 'length' => 14, 'indent' => 0]],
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

        yield 'A block scalar body keeps a comment-only line' => [
            'blocksContent' => [
                "a: |\n",
                "  # only\n",
                "b: 2\n",
            ],
            'expectedBlocks' => [
                ['a: |\n  # only\n' => ['start' => 0, 'length' => 14, 'indent' => 0]],
                ['b: 2\n' => ['start' => 14, 'length' => 5, 'indent' => 0]],
            ],
        ];

        yield 'A block scalar body that ends the region keeps its comment-only line' => [
            'blocksContent' => [
                "a: |\n",
                "  # only\n",
            ],
            'expectedBlocks' => [
                ['a: |\n  # only\n' => ['start' => 0, 'length' => 14, 'indent' => 0]],
            ],
        ];

        yield 'Blank lines below a block scalar body stay with it' => [
            'blocksContent' => [
                "a: |+\n",
                "  x\n",
                "\n",
                "b: 2\n",
            ],
            'expectedBlocks' => [
                ['a: |+\n  x\n\n' => ['start' => 0, 'length' => 11, 'indent' => 0]],
                ['b: 2\n' => ['start' => 11, 'length' => 5, 'indent' => 0]],
            ],
        ];

        yield 'A block scalar nested in a block keeps the blank line below its body' => [
            'blocksContent' => [
                "a:\n",
                "  b: |+\n",
                "    x\n",
                "\n",
                "c: 2\n",
            ],
            'expectedBlocks' => [
                ['a:\n  b: |+\n    x\n\n' => ['start' => 0, 'length' => 18, 'indent' => 0]],
                ['c: 2\n' => ['start' => 18, 'length' => 5, 'indent' => 0]],
            ],
        ];

        yield 'A comment line at the block scalar header indent ends its body' => [
            'blocksContent' => [
                "a: |\n",
                "  x\n",
                "# c\n",
                "b: 2\n",
            ],
            'expectedBlocks' => [
                ['a: |\n  x\n' => ['start' => 0, 'length' => 9, 'indent' => 0]],
                ['# c\nb: 2\n' => ['start' => 9, 'length' => 9, 'indent' => 0]],
            ],
        ];

        yield 'A comment line at the block scalar header indent ends a body without content' => [
            'blocksContent' => [
                "a: |\n",
                "# c\n",
                "b: 2\n",
            ],
            'expectedBlocks' => [
                ['a: |\n' => ['start' => 0, 'length' => 5, 'indent' => 0]],
                ['# c\nb: 2\n' => ['start' => 5, 'length' => 9, 'indent' => 0]],
            ],
        ];

        yield 'A comment line indented less than the block scalar body ends it' => [
            'blocksContent' => [
                "a: |\n",
                "    x\n",
                "  # c\n",
                "b: 2\n",
            ],
            'expectedBlocks' => [
                ['a: |\n    x\n' => ['start' => 0, 'length' => 11, 'indent' => 0]],
                ['  # c\nb: 2\n' => ['start' => 11, 'length' => 11, 'indent' => 0]],
            ],
        ];

        yield 'A comment line at the indentation of the block scalar body stays in it' => [
            'blocksContent' => [
                "a: |\n",
                "    x\n",
                "    # c\n",
                "b: 2\n",
            ],
            'expectedBlocks' => [
                ['a: |\n    x\n    # c\n' => ['start' => 0, 'length' => 19, 'indent' => 0]],
                ['b: 2\n' => ['start' => 19, 'length' => 5, 'indent' => 0]],
            ],
        ];

        yield 'A blank line below the comment line that ends a block scalar body joins the next block' => [
            'blocksContent' => [
                "a: |\n",
                "  x\n",
                "# c\n",
                "\n",
                "b: 2\n",
            ],
            'expectedBlocks' => [
                ['a: |\n  x\n' => ['start' => 0, 'length' => 9, 'indent' => 0]],
                ['# c\n\nb: 2\n' => ['start' => 9, 'length' => 10, 'indent' => 0]],
            ],
        ];

        yield 'A plain scalar that merely ends in an indicator opens no block scalar body' => [
            'blocksContent' => [
                "a: b |\n",
                "# c\n",
                "c: 2\n",
            ],
            'expectedBlocks' => [
                ['a: b |\n' => ['start' => 0, 'length' => 7, 'indent' => 0]],
                ['# c\nc: 2\n' => ['start' => 7, 'length' => 9, 'indent' => 0]],
            ],
        ];

        yield 'A trailing comment is cut off the line before it is tested for a block scalar header' => [
            'blocksContent' => [
                "a: |  # A comment\n",
                "  # body\n",
                "b: 2\n",
            ],
            'expectedBlocks' => [
                ['a: |  # A comment\n  # body\n' => ['start' => 0, 'length' => 27, 'indent' => 0]],
                ['b: 2\n' => ['start' => 27, 'length' => 5, 'indent' => 0]],
            ],
        ];

        yield 'A block scalar body ends at the next line of the header own indentation' => [
            'blocksContent' => [
                "a: |+\n",
                "  x\n",
                "b: 2\n",
                "\n",
                "c: 3\n",
            ],
            'expectedBlocks' => [
                ['a: |+\n  x\n' => ['start' => 0, 'length' => 10, 'indent' => 0]],
                ['b: 2\n' => ['start' => 10, 'length' => 5, 'indent' => 0]],
                ['\nc: 3\n' => ['start' => 15, 'length' => 6, 'indent' => 0]],
            ],
        ];

        yield 'A block sequence entry opens a block scalar body as well' => [
            'blocksContent' => [
                "- |+\n",
                "  x\n",
                "\n",
                "- y\n",
            ],
            'expectedBlocks' => [
                ['- |+\n  x\n\n' => ['start' => 0, 'length' => 10, 'indent' => 0]],
                ['- y\n' => ['start' => 10, 'length' => 4, 'indent' => 0]],
            ],
        ];

        yield 'Blank lines behind a clipped block scalar body join the next block' => [
            'blocksContent' => [
                "a: |\n",
                "  x\n",
                "\n",
                "\n",
                "b: 2\n",
            ],
            'expectedBlocks' => [
                ['a: |\n  x\n' => ['start' => 0, 'length' => 9, 'indent' => 0]],
                ['\n\nb: 2\n' => ['start' => 9, 'length' => 7, 'indent' => 0]],
            ],
        ];

        yield 'A blank line behind a stripped block scalar body nested in a block joins the next block' => [
            'blocksContent' => [
                "a:\n",
                "  b: >-\n",
                "    x\n",
                "\n",
                "c: 2\n",
            ],
            'expectedBlocks' => [
                ['a:\n  b: >-\n    x\n' => ['start' => 0, 'length' => 17, 'indent' => 0]],
                ['\nc: 2\n' => ['start' => 17, 'length' => 6, 'indent' => 0]],
            ],
        ];

        yield 'A blank line between two body lines stays in the body' => [
            'blocksContent' => [
                "a: |\n",
                "  x\n",
                "\n",
                "  y\n",
                "\n",
                "b: 2\n",
            ],
            'expectedBlocks' => [
                ['a: |\n  x\n\n  y\n' => ['start' => 0, 'length' => 14, 'indent' => 0]],
                ['\nb: 2\n' => ['start' => 14, 'length' => 6, 'indent' => 0]],
            ],
        ];

        yield 'A blank line in front of a comment-only body line stays in the body' => [
            'blocksContent' => [
                "a: |\n",
                "  x\n",
                "\n",
                "  # y\n",
                "b: 2\n",
            ],
            'expectedBlocks' => [
                ['a: |\n  x\n\n  # y\n' => ['start' => 0, 'length' => 16, 'indent' => 0]],
                ['b: 2\n' => ['start' => 16, 'length' => 5, 'indent' => 0]],
            ],
        ];

        yield 'A blank line in front of a comment line that ends the body joins the next block' => [
            'blocksContent' => [
                "a: |\n",
                "  x\n",
                "\n",
                "# c\n",
                "b: 2\n",
            ],
            'expectedBlocks' => [
                ['a: |\n  x\n' => ['start' => 0, 'length' => 9, 'indent' => 0]],
                ['\n# c\nb: 2\n' => ['start' => 9, 'length' => 10, 'indent' => 0]],
            ],
        ];

        yield 'A blank line in front of the first body line stays in the body' => [
            'blocksContent' => [
                "a: |\n",
                "\n",
                "  x\n",
                "b: 2\n",
            ],
            'expectedBlocks' => [
                ['a: |\n\n  x\n' => ['start' => 0, 'length' => 10, 'indent' => 0]],
                ['b: 2\n' => ['start' => 10, 'length' => 5, 'indent' => 0]],
            ],
        ];

        yield 'A body of blank lines only joins the next block' => [
            'blocksContent' => [
                "a: |\n",
                "\n",
                "b: 2\n",
            ],
            'expectedBlocks' => [
                ['a: |\n' => ['start' => 0, 'length' => 5, 'indent' => 0]],
                ['\nb: 2\n' => ['start' => 5, 'length' => 6, 'indent' => 0]],
            ],
        ];

        yield 'A line of spaces past the body indentation is content and stays in the body' => [
            'blocksContent' => [
                "a: |\n",
                "  x\n",
                "   \n",
                "\n",
                "b: 2\n",
            ],
            'expectedBlocks' => [
                ['a: |\n  x\n   \n' => ['start' => 0, 'length' => 13, 'indent' => 0]],
                ['\nb: 2\n' => ['start' => 13, 'length' => 6, 'indent' => 0]],
            ],
        ];

        yield 'A line of spaces at the body indentation is a blank line and joins the next block' => [
            'blocksContent' => [
                "a: |\n",
                "  x\n",
                "  \n",
                "b: 2\n",
            ],
            'expectedBlocks' => [
                ['a: |\n  x\n' => ['start' => 0, 'length' => 9, 'indent' => 0]],
                ['  \nb: 2\n' => ['start' => 9, 'length' => 8, 'indent' => 0]],
            ],
        ];

        yield 'A line of spaces past the indentation indicator is content and stays in the body' => [
            'blocksContent' => [
                "a: |2\n",
                "    x\n",
                "   \n",
                "b: 2\n",
            ],
            'expectedBlocks' => [
                ['a: |2\n    x\n   \n' => ['start' => 0, 'length' => 16, 'indent' => 0]],
                ['b: 2\n' => ['start' => 16, 'length' => 5, 'indent' => 0]],
            ],
        ];

        yield 'A line of spaces at the indentation indicator is a blank line and joins the next block' => [
            'blocksContent' => [
                "a: |-2\n",
                "    x\n",
                "  \n",
                "b: 2\n",
            ],
            'expectedBlocks' => [
                ['a: |-2\n    x\n' => ['start' => 0, 'length' => 13, 'indent' => 0]],
                ['  \nb: 2\n' => ['start' => 13, 'length' => 8, 'indent' => 0]],
            ],
        ];

        yield 'An indentation indicator of zero takes the indentation from the first body line' => [
            'blocksContent' => [
                "a: |0\n",
                "    x\n",
                "   \n",
                "b: 2\n",
            ],
            'expectedBlocks' => [
                ['a: |0\n    x\n' => ['start' => 0, 'length' => 12, 'indent' => 0]],
                ['   \nb: 2\n' => ['start' => 12, 'length' => 9, 'indent' => 0]],
            ],
        ];

        yield 'A bracket behind a sequence indicator opens a flow collection' => [
            'blocksContent' => [
                "- [1,\n",
                "2]\n",
                "b: 1\n",
            ],
            'expectedBlocks' => [
                ["- [1,\n2]\n" => ['start' => 0, 'length' => 9, 'indent' => 0]],
                ["b: 1\n" => ['start' => 9, 'length' => 5, 'indent' => 0]],
            ],
        ];

        yield 'A bracket opening the line opens a flow collection' => [
            'blocksContent' => [
                "[1,\n",
                "2]\n",
                "b: 1\n",
            ],
            'expectedBlocks' => [
                ["[1,\n2]\n" => ['start' => 0, 'length' => 7, 'indent' => 0]],
                ["b: 1\n" => ['start' => 7, 'length' => 5, 'indent' => 0]],
            ],
        ];

        yield 'A bracket glued to a mapping colon opens no flow collection' => [
            'blocksContent' => [
                "a:[1\n",
                "b: 1\n",
            ],
            'expectedBlocks' => [
                ["a:[1\n" => ['start' => 0, 'length' => 5, 'indent' => 0]],
                ["b: 1\n" => ['start' => 5, 'length' => 5, 'indent' => 0]],
            ],
        ];

        yield 'A bracket glued to the colon of a quoted key opens a flow collection, as in JSON' => [
            'blocksContent' => [
                "\"a\":[1,\n",
                "2]\n",
                "b: 1\n",
            ],
            'expectedBlocks' => [
                ["\"a\":[1,\n2]\n" => ['start' => 0, 'length' => 11, 'indent' => 0]],
                ["b: 1\n" => ['start' => 11, 'length' => 5, 'indent' => 0]],
            ],
        ];

        yield 'A bracket glued to the colon of a quoted key and a space opens one as well' => [
            'blocksContent' => [
                "\"a\" :{\"b\":1,\n",
                "\"c\":2}\n",
                "d: 1\n",
            ],
            'expectedBlocks' => [
                ["\"a\" :{\"b\":1,\n\"c\":2}\n" => ['start' => 0, 'length' => 20, 'indent' => 0]],
                ["d: 1\n" => ['start' => 20, 'length' => 5, 'indent' => 0]],
            ],
        ];

        yield 'A bracket glued to a plain scalar behind a quoted scalar opens no flow collection' => [
            'blocksContent' => [
                "\"a\"x[1\n",
                "b: 1\n",
            ],
            'expectedBlocks' => [
                ["\"a\"x[1\n" => ['start' => 0, 'length' => 7, 'indent' => 0]],
                ["b: 1\n" => ['start' => 7, 'length' => 5, 'indent' => 0]],
            ],
        ];

        yield 'A bracket glued to a colon behind a quoted scalar and more text opens none either' => [
            'blocksContent' => [
                "\"a\"x:[1\n",
                "b: 1\n",
            ],
            'expectedBlocks' => [
                ["\"a\"x:[1\n" => ['start' => 0, 'length' => 8, 'indent' => 0]],
                ["b: 1\n" => ['start' => 8, 'length' => 5, 'indent' => 0]],
            ],
        ];

        yield 'A stray closer outside a flow collection changes nothing' => [
            'blocksContent' => [
                "a: x]\n",
                "b: [\n",
                "1]\n",
                "c: 1\n",
            ],
            'expectedBlocks' => [
                ["a: x]\n" => ['start' => 0, 'length' => 6, 'indent' => 0]],
                ["b: [\n1]\n" => ['start' => 6, 'length' => 8, 'indent' => 0]],
                ["c: 1\n" => ['start' => 14, 'length' => 5, 'indent' => 0]],
            ],
        ];

        yield 'A bracket inside a trailing comment opens no flow collection' => [
            'blocksContent' => [
                "a: 1 # [c\n",
                "b: 1\n",
            ],
            'expectedBlocks' => [
                ["a: 1 # [c\n" => ['start' => 0, 'length' => 10, 'indent' => 0]],
                ["b: 1\n" => ['start' => 10, 'length' => 5, 'indent' => 0]],
            ],
        ];

        yield 'Inside a flow collection every bracket counts, even one behind a plain scalar' => [
            'blocksContent' => [
                "a: [x [y]\n",
                "z]\n",
                "b: 1\n",
            ],
            'expectedBlocks' => [
                ["a: [x [y]\nz]\n" => ['start' => 0, 'length' => 13, 'indent' => 0]],
                ["b: 1\n" => ['start' => 13, 'length' => 5, 'indent' => 0]],
            ],
        ];

        yield 'Inside a flow collection a comment opens behind a comma as well' => [
            'blocksContent' => [
                "a: [1,#c ]\n",
                "2]\n",
                "b: 1\n",
            ],
            'expectedBlocks' => [
                ["a: [1,#c ]\n2]\n" => ['start' => 0, 'length' => 14, 'indent' => 0]],
                ["b: 1\n" => ['start' => 14, 'length' => 5, 'indent' => 0]],
            ],
        ];

        yield 'Outside a flow collection a "#" sign behind a comma opens no trailing comment' => [
            'blocksContent' => [
                "a: x,#c\n",
                "     #d\n",
                "b: 1\n",
            ],
            'expectedBlocks' => [
                ["a: x,#c\n" => ['start' => 0, 'length' => 8, 'indent' => 0]],
                ["     #d\nb: 1\n" => ['start' => 8, 'length' => 13, 'indent' => 0]],
            ],
        ];

        yield 'A flow indicator outside a flow collection starts no node' => [
            'blocksContent' => [
                "- r: a[ \"b]\n",
                "- p: 2\n",
                "a: x, [b\n",
                "c: x, \"d\n",
                "e: 1\n",
            ],
            'expectedBlocks' => [
                ["- r: a[ \"b]\n" => ['start' => 0, 'length' => 12, 'indent' => 0]],
                ["- p: 2\n" => ['start' => 12, 'length' => 7, 'indent' => 0]],
                ["a: x, [b\n" => ['start' => 19, 'length' => 9, 'indent' => 0]],
                ["c: x, \"d\n" => ['start' => 28, 'length' => 9, 'indent' => 0]],
                ["e: 1\n" => ['start' => 37, 'length' => 5, 'indent' => 0]],
            ],
        ];

        yield 'A quote opening a continuation line of a plain scalar opens no quoted scalar' => [
            'blocksContent' => [
                "n: x\n",
                "  'y\n",
                "m: y\n",
            ],
            'expectedBlocks' => [
                ["n: x\n  'y\n" => ['start' => 0, 'length' => 10, 'indent' => 0]],
                ["m: y\n" => ['start' => 10, 'length' => 5, 'indent' => 0]],
            ],
        ];

        yield 'A quote behind a comma on a continuation line opens none either' => [
            'blocksContent' => [
                "- n: x\n",
                "    j(', ').\n",
                "- n: y\n",
            ],
            'expectedBlocks' => [
                ["- n: x\n    j(', ').\n" => ['start' => 0, 'length' => 20, 'indent' => 0]],
                ["- n: y\n" => ['start' => 20, 'length' => 7, 'indent' => 0]],
            ],
        ];

        yield 'A bracket on a continuation line of a plain scalar opens no flow collection' => [
            'blocksContent' => [
                "n: x\n",
                "  [y\n",
                "m: 1\n",
            ],
            'expectedBlocks' => [
                ["n: x\n  [y\n" => ['start' => 0, 'length' => 10, 'indent' => 0]],
                ["m: 1\n" => ['start' => 10, 'length' => 5, 'indent' => 0]],
            ],
        ];

        yield 'Every continuation line counts from the key in front of the plain scalar' => [
            'blocksContent' => [
                "n: x\n",
                "  y\n",
                "  'z\n",
                "m: 1\n",
            ],
            'expectedBlocks' => [
                ["n: x\n  y\n  'z\n" => ['start' => 0, 'length' => 14, 'indent' => 0]],
                ["m: 1\n" => ['start' => 14, 'length' => 5, 'indent' => 0]],
            ],
        ];

        yield 'A blank line inside a plain scalar keeps its next line a continuation line' => [
            'blocksContent' => [
                "n: x\n",
                "\n",
                "  'y\n",
                "m: 1\n",
            ],
            'expectedBlocks' => [
                ["n: x\n\n  'y\n" => ['start' => 0, 'length' => 11, 'indent' => 0]],
                ["m: 1\n" => ['start' => 11, 'length' => 5, 'indent' => 0]],
            ],
        ];

        yield 'An anchor in front of a plain scalar leaves the key the column to pass' => [
            'blocksContent' => [
                "n: &a x\n",
                "  'y\n",
                "m: 1\n",
            ],
            'expectedBlocks' => [
                ["n: &a x\n  'y\n" => ['start' => 0, 'length' => 13, 'indent' => 0]],
                ["m: 1\n" => ['start' => 13, 'length' => 5, 'indent' => 0]],
            ],
        ];

        yield 'A plain scalar that opens its line continues on a line of the same indentation' => [
            'blocksContent' => [
                "k:\n",
                "  x\n",
                "  'y\n",
                "m: 1\n",
            ],
            'expectedBlocks' => [
                ["k:\n  x\n  'y\n" => ['start' => 0, 'length' => 12, 'indent' => 0]],
                ["m: 1\n" => ['start' => 12, 'length' => 5, 'indent' => 0]],
            ],
        ];

        yield 'A plain scalar behind a sequence indicator continues on a line indented past the indicator' => [
            'blocksContent' => [
                "- x\n",
                "  'y\n",
                "- z\n",
            ],
            'expectedBlocks' => [
                ["- x\n  'y\n" => ['start' => 0, 'length' => 9, 'indent' => 0]],
                ["- z\n" => ['start' => 9, 'length' => 4, 'indent' => 0]],
            ],
        ];

        yield 'A line indented as far as the key in front of a plain scalar continues nothing' => [
            'blocksContent' => [
                "- n: x\n",
                "  \"c\n",
                "d\"\n",
                "- z\n",
            ],
            'expectedBlocks' => [
                ["- n: x\n  \"c\nd\"\n" => ['start' => 0, 'length' => 15, 'indent' => 0]],
                ["- z\n" => ['start' => 15, 'length' => 4, 'indent' => 0]],
            ],
        ];

        yield 'A line indented one column further continues the plain scalar' => [
            'blocksContent' => [
                "- n: x\n",
                "   \"c\n",
                "- z\n",
            ],
            'expectedBlocks' => [
                ["- n: x\n   \"c\n" => ['start' => 0, 'length' => 13, 'indent' => 0]],
                ["- z\n" => ['start' => 13, 'length' => 4, 'indent' => 0]],
            ],
        ];

        yield 'The last of two sequence indicators is the column to pass' => [
            'blocksContent' => [
                "- - x\n",
                "  \"y\n",
                "z\"\n",
                "- w\n",
            ],
            'expectedBlocks' => [
                ["- - x\n  \"y\nz\"\n" => ['start' => 0, 'length' => 14, 'indent' => 0]],
                ["- w\n" => ['start' => 14, 'length' => 4, 'indent' => 0]],
            ],
        ];

        yield 'A dash glued to a plain scalar is no sequence indicator to pass' => [
            'blocksContent' => [
                "-x\n",
                "  \"y\n",
                "z\"\n",
                "a: 1\n",
            ],
            'expectedBlocks' => [
                ["-x\n  \"y\n" => ['start' => 0, 'length' => 8, 'indent' => 0]],
                ["z\"\n" => ['start' => 8, 'length' => 3, 'indent' => 0]],
                ["a: 1\n" => ['start' => 11, 'length' => 5, 'indent' => 0]],
            ],
        ];

        yield 'A quote behind a colon inside a comment line opens no quoted scalar' => [
            'blocksContent' => [
                "a: 1\n",
                "# b: \"c\n",
                "d: 2\n",
            ],
            'expectedBlocks' => [
                ["a: 1\n" => ['start' => 0, 'length' => 5, 'indent' => 0]],
                ["# b: \"c\nd: 2\n" => ['start' => 5, 'length' => 13, 'indent' => 0]],
            ],
        ];

        yield 'A line indented less than a plain scalar that opens its line continues nothing' => [
            'blocksContent' => [
                "k:\n",
                "  x\n",
                " \"y\n",
                "z\"\n",
                "m: 1\n",
            ],
            'expectedBlocks' => [
                ["k:\n  x\n \"y\nz\"\n" => ['start' => 0, 'length' => 14, 'indent' => 0]],
                ["m: 1\n" => ['start' => 14, 'length' => 5, 'indent' => 0]],
            ],
        ];

        yield 'A colon glued to the text behind it stays part of the plain scalar' => [
            'blocksContent' => [
                "k: a:b\n",
                "  \"c\n",
                "d\"\n",
                "e: 1\n",
            ],
            'expectedBlocks' => [
                ["k: a:b\n  \"c\n" => ['start' => 0, 'length' => 12, 'indent' => 0]],
                ["d\"\n" => ['start' => 12, 'length' => 3, 'indent' => 0]],
                ["e: 1\n" => ['start' => 15, 'length' => 5, 'indent' => 0]],
            ],
        ];

        yield 'A line ending in an indicator, a property, a quoted scalar or a collection ends no plain scalar' => [
            'blocksContent' => [
                "-\n",
                "  \"x\n",
                "y\"\n",
                "k:\n",
                "  \"x\n",
                "y\"\n",
                "a: &b\n",
                "  \"x\n",
                "y\"\n",
                "c: !t\n",
                "  \"x\n",
                "y\"\n",
                "d: \"e\"\n",
                "  \"x\n",
                "y\"\n",
                "f: [g]\n",
                "  \"x\n",
                "y\"\n",
                "h: 1\n",
            ],
            'expectedBlocks' => [
                ["-\n  \"x\ny\"\n" => ['start' => 0, 'length' => 10, 'indent' => 0]],
                ["k:\n  \"x\ny\"\n" => ['start' => 10, 'length' => 11, 'indent' => 0]],
                ["a: &b\n  \"x\ny\"\n" => ['start' => 21, 'length' => 14, 'indent' => 0]],
                ["c: !t\n  \"x\ny\"\n" => ['start' => 35, 'length' => 14, 'indent' => 0]],
                ["d: \"e\"\n  \"x\ny\"\n" => ['start' => 49, 'length' => 15, 'indent' => 0]],
                ["f: [g]\n  \"x\ny\"\n" => ['start' => 64, 'length' => 15, 'indent' => 0]],
                ["h: 1\n" => ['start' => 79, 'length' => 5, 'indent' => 0]],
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

        yield 'The trailing comment of the first line counts its column from the first line indent too' => [
            'blocksContent' => [
                "k: v # c\n",
                "       # d\n",
                "  l: w\n",
            ],
            'firstLineIndent' => 2,
            'expectedBlocks' => [
                ['start' => 0, 'length' => 20, 'indent' => 2],
                ['start' => 20, 'length' => 7, 'indent' => 2],
            ],
        ];

        yield 'The trailing comment of a following line counts its column from the start of its line' => [
            'blocksContent' => [
                "k: v\n",
                "  l: w # c\n",
                "       # d\n",
                "  m: x\n",
            ],
            'firstLineIndent' => 2,
            'expectedBlocks' => [
                ['start' => 0, 'length' => 5, 'indent' => 2],
                ['start' => 5, 'length' => 22, 'indent' => 2],
                ['start' => 27, 'length' => 7, 'indent' => 2],
            ],
        ];

        yield 'A block scalar header with a comment on the first line still opens a body' => [
            'blocksContent' => [
                "k: |+ # c\n",
                "    body\n",
                "\n",
                "  l: w\n",
            ],
            'firstLineIndent' => 2,
            'expectedBlocks' => [
                ['start' => 0, 'length' => 20, 'indent' => 2],
                ['start' => 20, 'length' => 7, 'indent' => 2],
            ],
        ];

        yield 'A block scalar header in column -1 keeps a comment line in column 0 in its body' => [
            'blocksContent' => [
                "|\n",
                "# c\n",
                "x\n",
            ],
            'firstLineIndent' => -1,
            'expectedBlocks' => [
                ['start' => 0, 'length' => 8, 'indent' => -1],
            ],
        ];

        yield 'A block scalar header in column -1 ends its body at a comment line indented less than the body' => [
            'blocksContent' => [
                "|\n",
                "  x\n",
                "\n",
                "# c\n",
            ],
            'firstLineIndent' => -1,
            'expectedBlocks' => [
                ['start' => 0, 'length' => 6, 'indent' => -1],
            ],
        ];

        yield 'The plain scalar of the first line counts its column from the first line indent too' => [
            'blocksContent' => [
                "- n: x\n",
                "    \"y\n",
                "  z\"\n",
            ],
            'firstLineIndent' => 2,
            'expectedBlocks' => [
                ['start' => 0, 'length' => 19, 'indent' => 2],
            ],
        ];
    }

    /**
     * @param string[]   $blocksContent
     * @param string[][] $expectedPossibleAnchors
     *
     * @throws Exception
     */
    #[DataProvider('provideParseBlocksCollectsPossibleAnchorsCases')]
    public function testParseBlocksCollectsPossibleAnchors(array $blocksContent, array $expectedPossibleAnchors): void
    {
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

        $blocks = new BlockParser()->parseBlocks($yaml);

        $this->assertCount(\count($expectedPossibleAnchors), $blocks, \sprintf(
            'Block parser should return exactly %s blocks',
            \count($expectedPossibleAnchors),
        ));

        foreach ($expectedPossibleAnchors as $index => $expected) {
            $this->assertSame($expected, $blocks[$index]->possibleAnchors, \sprintf(
                'Block %s should carry the anchor candidates %s',
                $index + 1,
                '['.implode(', ', $expected).']',
            ));
        }
    }

    /**
     * @return iterable<string, array{blocksContent: string[], expectedPossibleAnchors: string[][]}>
     */
    public static function provideParseBlocksCollectsPossibleAnchorsCases(): iterable
    {
        yield 'an anchor behind a mapping colon' => [
            'blocksContent' => ["foo: &base bar\n"],
            'expectedPossibleAnchors' => [['base']],
        ];

        yield 'an anchor behind a sequence indicator' => [
            'blocksContent' => ["- &base bar\n"],
            'expectedPossibleAnchors' => [['base']],
        ];

        yield 'an anchor that opens its line' => [
            'blocksContent' => ["&base\n", "foo: bar\n"],
            'expectedPossibleAnchors' => [['base'], []],
        ];

        yield 'anchors inside a flow collection' => [
            'blocksContent' => ["foo: [&one 1, &two 2]\n"],
            'expectedPossibleAnchors' => [['one', 'two']],
        ];

        yield 'an anchor inside a flow mapping' => [
            'blocksContent' => ["foo: {k: &base 1}\n"],
            'expectedPossibleAnchors' => [['base']],
        ];

        yield 'a name ending at a flow indicator' => [
            'blocksContent' => ["foo: [&base 1]\n"],
            'expectedPossibleAnchors' => [['base']],
        ];

        yield 'the same name twice in one block is listed once' => [
            'blocksContent' => ["foo: [&base 1, &base 2]\n"],
            'expectedPossibleAnchors' => [['base']],
        ];

        yield 'a nested block hands its candidates to the block holding it' => [
            'blocksContent' => ["deep:\n", "  foo: &base bar\n", "other: 1\n"],
            'expectedPossibleAnchors' => [['base'], []],
        ];

        yield 'an anchor behind a tag is still discovered' => [
            'blocksContent' => ["foo: !Foo &base bar\n"],
            'expectedPossibleAnchors' => [['base']],
        ];

        yield 'a tag behind an anchor is skipped whole' => [
            'blocksContent' => ["foo: &base !Foo bar\n"],
            'expectedPossibleAnchors' => [['base']],
        ];

        yield 'an "&" inside a tag name is no candidate' => [
            'blocksContent' => ["foo: !Foo&base bar\n"],
            'expectedPossibleAnchors' => [[]],
        ];

        yield 'an "&" that opens no node is no candidate' => [
            'blocksContent' => ["foo: bar &base baz\n"],
            'expectedPossibleAnchors' => [[]],
        ];

        yield 'an "&" glued to a key is no candidate' => [
            'blocksContent' => ["foo&base: bar\n"],
            'expectedPossibleAnchors' => [[]],
        ];

        yield 'an "&" in a URL is no candidate' => [
            'blocksContent' => ["foo: http://h/?p=1&base=2\n"],
            'expectedPossibleAnchors' => [[]],
        ];

        yield 'a lone "&" names nothing' => [
            'blocksContent' => ["foo: &\n"],
            'expectedPossibleAnchors' => [[]],
        ];

        yield 'an "&" inside a quoted scalar is no candidate' => [
            'blocksContent' => ["foo: \"&base bar\"\n"],
            'expectedPossibleAnchors' => [[]],
        ];

        yield 'an "&" inside a quoted scalar spanning lines is no candidate' => [
            'blocksContent' => ["foo: \"bar\n", "  &base baz\"\n"],
            'expectedPossibleAnchors' => [[]],
        ];

        yield 'an "&" inside a trailing comment is no candidate' => [
            'blocksContent' => ["foo: bar # &base\n"],
            'expectedPossibleAnchors' => [[]],
        ];

        yield 'an "&" inside a comment line is no candidate' => [
            'blocksContent' => ["  # &base\n", "foo: bar\n"],
            'expectedPossibleAnchors' => [[]],
        ];

        yield 'an "&" inside a block scalar body is ordinary text' => [
            'blocksContent' => ["foo: |\n", "  &base bar\n", "other: 1\n"],
            'expectedPossibleAnchors' => [[], []],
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
