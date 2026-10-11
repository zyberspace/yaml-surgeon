<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\NodeDumper;

use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Node\YamlDocument;
use YamlSurgeon\Node\YamlMapping;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlSequence;
use YamlSurgeon\Node\YamlSequenceItem;
use YamlSurgeon\Node\YamlString;
use YamlSurgeon\NodeDumper\CopyFromSourceTrait;
use YamlSurgeon\YamlDataHolder;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversTrait(CopyFromSourceTrait::class)]
#[UsesClass(YamlDataHolder::class)]
#[UsesClass(YamlReference::class)]
final class CopyFromSourceTraitTest extends TestCase
{
    /**
     * @param array{0: int, 1: int}      $mappingRegion
     * @param null|array{0: int, 1: int} $nodeRegion
     * @param list<string>               $expectedLines
     */
    #[DataProvider('provideCopySourceCases')]
    public function testCopySource(
        string $yaml,
        array $mappingRegion,
        ?array $nodeRegion,
        int $indent,
        int $column,
        array $expectedLines,
    ): void {
        $dataHolder = new YamlDataHolder($yaml);

        $mapping = $this->createStub(YamlMapping::class);
        $reflection = new \ReflectionObject($mapping);
        $reflection->getProperty('yaml')->setValue($mapping, new YamlReference($dataHolder, ...$mappingRegion));
        $reflection->getProperty('originalParent')->setValue($mapping, null);

        $node = $mapping;
        if ($nodeRegion !== null) {
            $node = $this->createStub(YamlString::class);
            $reflection = new \ReflectionObject($node);
            $reflection->getProperty('yaml')->setValue($node, new YamlReference($dataHolder, ...$nodeRegion));
            $reflection->getProperty('originalParent')->setValue($node, $mapping);
        }

        $copier = new class {
            use CopyFromSourceTrait;

            /**
             * @param YamlNode<mixed> $node
             *
             * @return list<string>
             */
            public function copy(YamlNode $node, int $indent, int $column): array
            {
                return iterator_to_array($this->copyFromSource($node, $indent, $column), false);
            }
        };

        $this->assertSame(
            $expectedLines,
            $copier->copy($node, $indent, $column),
            'The node should be copied line by line, moved to its indentation and placement.',
        );
    }

    /**
     * @return iterable<string, array{
     *     yaml: string,
     *     mappingRegion: array{0: int, 1: int},
     *     nodeRegion: null|array{0: int, 1: int},
     *     indent: int,
     *     column: int,
     *     expectedLines: list<string>,
     * }>
     */
    public static function provideCopySourceCases(): iterable
    {
        yield 'value where it was' => [
            'yaml' => "a:\n  b: x\n",
            'mappingRegion' => [3, 7],
            'nodeRegion' => [8, 2],
            'indent' => 2,
            'column' => 5,
            'expectedLines' => ["x\n"],
        ];

        yield 'value moved right' => [
            'yaml' => <<<'YAML'
                a:
                  b: |
                    x

                    y

                YAML,
            'mappingRegion' => [3, 23],
            'nodeRegion' => [8, 18],
            'indent' => 4,
            'column' => 7,
            'expectedLines' => ["|\n", "      x\n", "\n", "      y\n"],
        ];

        yield 'value moved one column left' => [
            'yaml' => "a:\n  b: |\n    x\n",
            'mappingRegion' => [3, 13],
            'nodeRegion' => [8, 8],
            'indent' => 1,
            'column' => 4,
            'expectedLines' => ["|\n", "   x\n"],
        ];

        yield 'value moved left' => [
            'yaml' => "a:\n  b: |\n    x\n \n    y\n",
            'mappingRegion' => [3, 24],
            'nodeRegion' => [8, 19],
            'indent' => 0,
            'column' => 3,
            'expectedLines' => ["|\n", "  x\n", "\n", "  y\n"],
        ];

        yield 'whitespace-only line moved right' => [
            'yaml' => "a:\n  b: |\n    x\n \n",
            'mappingRegion' => [3, 15],
            'nodeRegion' => [8, 10],
            'indent' => 3,
            'column' => 6,
            'expectedLines' => ["|\n", "     x\n", "  \n"],
        ];

        yield 'empty line with a carriage return moved right' => [
            'yaml' => "a:\r\n  b: |\r\n    x\r\n\r\n    y\r\n",
            'mappingRegion' => [4, 26],
            'nodeRegion' => [9, 21],
            'indent' => 3,
            'column' => 6,
            'expectedLines' => ["|\r\n", "     x\r\n", "\r\n", "     y\r\n"],
        ];

        yield 'value from the middle of a line starting a line' => [
            'yaml' => "a:\n  b: x\n",
            'mappingRegion' => [3, 7],
            'nodeRegion' => [8, 2],
            'indent' => 2,
            'column' => 0,
            'expectedLines' => ["  x\n"],
        ];

        yield 'trailing comment of a value behind a longer key' => [
            'yaml' => <<<'YAML'
                a:
                  b: x # c
                       # d

                YAML,
            'mappingRegion' => [3, 22],
            'nodeRegion' => [8, 17],
            'indent' => 2,
            'column' => 7,
            'expectedLines' => ["x # c\n", "         # d\n"],
        ];

        yield 'trailing comment of a value from the middle of a line starting a line' => [
            'yaml' => <<<'YAML'
                a:
                  b: x # c
                       # d

                YAML,
            'mappingRegion' => [3, 22],
            'nodeRegion' => [8, 17],
            'indent' => 2,
            'column' => 0,
            'expectedLines' => ["  x # c\n", "    # d\n"],
        ];

        yield 'trailing comment of a value from the start of a line written behind a key' => [
            'yaml' => <<<'YAML'
                a:
                  b:
                    x # c
                      # d

                YAML,
            'mappingRegion' => [3, 27],
            'nodeRegion' => [8, 22],
            'indent' => 2,
            'column' => 5,
            'expectedLines' => ["x # c\n", "       # d\n"],
        ];

        yield 'trailing comment of a value from the start of a line moved right' => [
            'yaml' => <<<'YAML'
                a:
                  b:
                    x # c
                      # d

                YAML,
            'mappingRegion' => [3, 27],
            'nodeRegion' => [8, 22],
            'indent' => 4,
            'column' => 0,
            'expectedLines' => ["      x # c\n", "        # d\n"],
        ];

        yield "comment line below a continued comment in the column of another '#' sign" => [
            'yaml' => <<<'YAML'
                a:
                  b: x # c # e
                       # d
                           # f

                YAML,
            'mappingRegion' => [3, 41],
            'nodeRegion' => [8, 36],
            'indent' => 2,
            'column' => 7,
            'expectedLines' => ["x # c # e\n", "         # d\n", "           # f\n"],
        ];

        yield 'comment line in another column than the trailing comment' => [
            'yaml' => <<<'YAML'
                a:
                  b: x # c
                      # d

                YAML,
            'mappingRegion' => [3, 21],
            'nodeRegion' => [8, 16],
            'indent' => 2,
            'column' => 7,
            'expectedLines' => ["x # c\n", "      # d\n"],
        ];

        yield 'comment line below a line that ends the trailing comment' => [
            'yaml' => <<<'YAML'
                a:
                  b: x # c
                       z
                       # d

                YAML,
            'mappingRegion' => [3, 31],
            'nodeRegion' => [8, 26],
            'indent' => 2,
            'column' => 7,
            'expectedLines' => ["x # c\n", "       z\n", "       # d\n"],
        ];

        yield 'comment line below a first line without a trailing comment' => [
            'yaml' => <<<'YAML'
                a:
                  b: x
                    # d

                YAML,
            'mappingRegion' => [3, 15],
            'nodeRegion' => [8, 10],
            'indent' => 2,
            'column' => 7,
            'expectedLines' => ["x\n", "    # d\n"],
        ];

        yield 'comment line in the column the value starts at' => [
            'yaml' => <<<'YAML'
                a:
                  b: x #
                     # d

                YAML,
            'mappingRegion' => [3, 18],
            'nodeRegion' => [8, 13],
            'indent' => 2,
            'column' => 7,
            'expectedLines' => ["x #\n", "     # d\n"],
        ];

        yield 'collection from the start of a line written behind an indicator' => [
            'yaml' => <<<'YAML'
                a:
                  b: x
                  c: y

                YAML,
            'mappingRegion' => [3, 14],
            'nodeRegion' => null,
            'indent' => 2,
            'column' => 2,
            'expectedLines' => ["b: x\n", "  c: y\n"],
        ];

        yield 'entry after a blank line moved right' => [
            'yaml' => <<<'YAML'
                a:
                  b: x

                  c: y

                YAML,
            'mappingRegion' => [3, 15],
            'nodeRegion' => [10, 8],
            'indent' => 4,
            'column' => 0,
            'expectedLines' => ["\n", "    c: y\n"],
        ];

        yield 'collection behind comment lines moved right' => [
            'yaml' => <<<'YAML'
                a:
                # c

                  b: x

                YAML,
            'mappingRegion' => [3, 12],
            'nodeRegion' => null,
            'indent' => 4,
            'column' => 0,
            'expectedLines' => ["  # c\n", "\n", "    b: x\n"],
        ];

        yield 'collection of comment lines only' => [
            'yaml' => "a:\n# c\n",
            'mappingRegion' => [3, 4],
            'nodeRegion' => null,
            'indent' => 2,
            'column' => 0,
            'expectedLines' => ["  # c\n"],
        ];
    }

    public function testCopySourceCountsTheColumnOfACollectionBehindIndicators(): void
    {
        $dataHolder = new YamlDataHolder(<<<'YAML'
            - - a: 1
                b: 2

            YAML);

        $outerItem = $this->createStub(YamlSequenceItem::class);
        $reflection = new \ReflectionObject($outerItem);
        $reflection->getProperty('yaml')->setValue($outerItem, new YamlReference($dataHolder, 0, 18));
        $reflection->getProperty('originalParent')->setValue($outerItem, null);

        $innerSequence = $this->createStub(YamlSequence::class);
        $reflection = new \ReflectionObject($innerSequence);
        $reflection->getProperty('yaml')->setValue($innerSequence, new YamlReference($dataHolder, 2, 16));
        $reflection->getProperty('originalParent')->setValue($innerSequence, $outerItem);

        $innerItem = $this->createStub(YamlSequenceItem::class);
        $reflection = new \ReflectionObject($innerItem);
        $reflection->getProperty('yaml')->setValue($innerItem, new YamlReference($dataHolder, 2, 16));
        $reflection->getProperty('originalParent')->setValue($innerItem, $innerSequence);

        $mapping = $this->createStub(YamlMapping::class);
        $reflection = new \ReflectionObject($mapping);
        $reflection->getProperty('yaml')->setValue($mapping, new YamlReference($dataHolder, 4, 14));
        $reflection->getProperty('originalParent')->setValue($mapping, $innerItem);

        $copier = new class {
            use CopyFromSourceTrait;

            /**
             * @param YamlNode<mixed> $node
             *
             * @return list<string>
             */
            public function copy(YamlNode $node, int $indent, int $column): array
            {
                return iterator_to_array($this->copyFromSource($node, $indent, $column), false);
            }
        };

        $this->assertSame(
            ["  a: 1\n", "  b: 2\n"],
            $copier->copy($mapping, 2, 0),
            'A collection behind two indicators sat at column four, so its lines should move two columns left.',
        );
    }

    public function testCopySourceCountsTheColumnBehindTheLastLineBreakInFrontOfTheNode(): void
    {
        $dataHolder = new YamlDataHolder(<<<'YAML'
            # c
            -   a: 1
                b: 2

            YAML);

        $item = $this->createStub(YamlSequenceItem::class);
        $reflection = new \ReflectionObject($item);
        $reflection->getProperty('yaml')->setValue($item, new YamlReference($dataHolder, 0, 26));
        $reflection->getProperty('originalParent')->setValue($item, null);

        $mapping = $this->createStub(YamlMapping::class);
        $reflection = new \ReflectionObject($mapping);
        $reflection->getProperty('yaml')->setValue($mapping, new YamlReference($dataHolder, 8, 18));
        $reflection->getProperty('originalParent')->setValue($mapping, $item);

        $copier = new class {
            use CopyFromSourceTrait;

            /**
             * @param YamlNode<mixed> $node
             *
             * @return list<string>
             */
            public function copy(YamlNode $node, int $indent, int $column): array
            {
                return iterator_to_array($this->copyFromSource($node, $indent, $column), false);
            }
        };

        $this->assertSame(
            ["a: 1\n", "  b: 2\n"],
            $copier->copy($mapping, 2, 2),
            'The comment line in front of the indicator should not count towards the column of the collection.',
        );
    }

    public function testCopySourceMovesANodeOutsideAnyCollectionFromColumnZero(): void
    {
        $dataHolder = new YamlDataHolder(<<<'YAML'
            foo
              bar

            YAML);

        $document = $this->createStub(YamlDocument::class);
        new \ReflectionProperty(YamlNode::class, 'originalParent')->setValue($document, null);

        $node = $this->createStub(YamlString::class);
        $reflection = new \ReflectionObject($node);
        $reflection->getProperty('yaml')->setValue($node, new YamlReference($dataHolder, 0, 10));
        $reflection->getProperty('originalParent')->setValue($node, $document);

        $copier = new class {
            use CopyFromSourceTrait;

            /**
             * @param YamlNode<mixed> $node
             *
             * @return list<string>
             */
            public function copy(YamlNode $node, int $indent, int $column): array
            {
                return iterator_to_array($this->copyFromSource($node, $indent, $column), false);
            }
        };

        $this->assertSame(
            ["  foo\n", "    bar\n"],
            $copier->copy($node, 2, 0),
            'A node outside any block collection sat at column zero.',
        );
    }

    #[DataProvider('provideMoveIndentationCases')]
    public function testMoveIndentation(string $whitespace, int $shift, string $expectedWhitespace): void
    {
        $mover = new class {
            use CopyFromSourceTrait;

            public function move(string $whitespace, int $shift): string
            {
                return $this->moveIndentation($whitespace, $shift);
            }
        };

        $this->assertSame(
            $expectedWhitespace,
            $mover->move($whitespace, $shift),
            'Only the indentation of the line the whitespace ends on should move.',
        );
    }

    /**
     * @return iterable<string, array{whitespace: string, shift: int, expectedWhitespace: string}>
     */
    public static function provideMoveIndentationCases(): iterable
    {
        yield 'no line break' => ['whitespace' => '  ', 'shift' => 2, 'expectedWhitespace' => '  '];

        yield 'not moved' => ['whitespace' => "\n  ", 'shift' => 0, 'expectedWhitespace' => "\n  "];

        yield 'moved right' => ['whitespace' => "\n  ", 'shift' => 2, 'expectedWhitespace' => "\n    "];

        yield 'moved left' => ['whitespace' => "\n    ", 'shift' => -2, 'expectedWhitespace' => "\n  "];

        yield 'moved further left than the indentation' => [
            'whitespace' => "\n  ",
            'shift' => -4,
            'expectedWhitespace' => "\n",
        ];

        yield 'line break without indentation moved right' => [
            'whitespace' => "\n",
            'shift' => 2,
            'expectedWhitespace' => "\n  ",
        ];

        yield 'blank line in front moved right' => [
            'whitespace' => " \n  \n  ",
            'shift' => 2,
            'expectedWhitespace' => " \n  \n    ",
        ];

        yield 'carriage return and line feed moved right' => [
            'whitespace' => "\r\n  ",
            'shift' => 2,
            'expectedWhitespace' => "\r\n    ",
        ];
    }
}
