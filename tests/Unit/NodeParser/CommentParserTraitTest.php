<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\NodeParser;

use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Node\LineComment;
use YamlSurgeon\Node\TrailingComment;
use YamlSurgeon\NodeParser\CommentParserTrait;
use YamlSurgeon\YamlDataHolder;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversTrait(CommentParserTrait::class)]
#[UsesClass(LineComment::class)]
#[UsesClass(TrailingComment::class)]
#[UsesClass(ParserException::class)]
#[UsesClass(YamlDataHolder::class)]
#[UsesClass(YamlReference::class)]
final class CommentParserTraitTest extends TestCase
{
    use CreateYamlTrait;

    /**
     * @param array{
     *     text: string,
     *     isAtLineStart: bool,
     *     indentation: int,
     *     leadingSpaces: int,
     *     blankLines: array<int, int>,
     * } $expectedComment
     */
    #[DataProvider('provideStripLineCommentsCases')]
    public function testStripLineComments(string $yaml, string $expectedContent, ?array $expectedComment): void
    {
        $parser = new class {
            use CommentParserTrait;

            /**
             * @return array{0: YamlReference, 1: null|LineComment}
             */
            public function strip(YamlReference $yaml): array
            {
                return $this->stripLineComments($yaml);
            }
        };

        [$content, $comment] = $parser->strip($this->createYaml($yaml, setLength: true));

        $this->assertSame($expectedContent, (string) $content, 'The content region should start at the first content line.');

        if ($expectedComment === null) {
            $this->assertNull($comment, 'There is no comment in front of the content.');

            return;
        }

        $this->assertInstanceOf(LineComment::class, $comment, 'The comment lines should be read into a comment.');
        $this->assertSame($expectedComment['text'], $comment->text, 'The comment content should be read.');
        $this->assertSame(
            $expectedComment['isAtLineStart'],
            $comment->isAtLineStart,
            'A comment should be at the start of its line only when the line below is indented.',
        );
        $this->assertSame(
            $expectedComment['indentation'],
            $comment->indentation,
            'The indentation should count from the line below the comment.',
        );
        $this->assertSame(
            $expectedComment['leadingSpaces'],
            $comment->leadingSpaces,
            'The spaces behind the number sign should be read.',
        );
        $this->assertSame(
            $expectedComment['blankLines'],
            $comment->blankLines,
            'The blank lines between and behind the comment lines should be read.',
        );
    }

    /**
     * @return iterable<string, array{
     *     yaml: string,
     *     expectedContent: string,
     *     expectedComment: null|array{
     *         text: string,
     *         isAtLineStart: bool,
     *         indentation: int,
     *         leadingSpaces: int,
     *         blankLines: array<int, int>,
     *     },
     * }>
     */
    public static function provideStripLineCommentsCases(): iterable
    {
        yield 'no comment at all' => [
            'yaml' => <<<'YAML'
                foo: bar

                YAML,
            'expectedContent' => "foo: bar\n",
            'expectedComment' => null,
        ];

        yield 'a single comment line' => [
            'yaml' => <<<'YAML'
                # A comment
                foo: bar

                YAML,
            'expectedContent' => "foo: bar\n",
            'expectedComment' => [
                'text' => 'A comment',
                'isAtLineStart' => false,
                'indentation' => 0,
                'leadingSpaces' => 1,
                'blankLines' => [],
            ],
        ];

        yield 'several comment lines are joined' => [
            'yaml' => <<<'YAML'
                # First
                # Second
                foo: bar

                YAML,
            'expectedContent' => "foo: bar\n",
            'expectedComment' => [
                'text' => "First\nSecond",
                'isAtLineStart' => false,
                'indentation' => 0,
                'leadingSpaces' => 1,
                'blankLines' => [],
            ],
        ];

        yield 'the spaces in front of the first \'#\' sign count, and each line keeps its extra leading spaces' => [
            'yaml' => <<<'YAML'
                #First
                  #   Second
                foo: bar

                YAML,
            'expectedContent' => "foo: bar\n",
            'expectedComment' => [
                'text' => "First\n   Second",
                'isAtLineStart' => false,
                'indentation' => 0,
                'leadingSpaces' => 0,
                'blankLines' => [],
            ],
        ];

        yield 'the leading spaces are counted on the line with the fewest' => [
            'yaml' => <<<'YAML'
                # defaults:
                #   pool: 5
                foo: bar

                YAML,
            'expectedContent' => "foo: bar\n",
            'expectedComment' => [
                'text' => "defaults:\n  pool: 5",
                'isAtLineStart' => false,
                'indentation' => 0,
                'leadingSpaces' => 1,
                'blankLines' => [],
            ],
        ];

        yield 'a comment line without text does not count towards the leading spaces' => [
            'yaml' => "#   a\n#\n#  \n#  b\nfoo: bar\n",
            'expectedContent' => "foo: bar\n",
            'expectedComment' => [
                'text' => " a\n\n\nb",
                'isAtLineStart' => false,
                'indentation' => 0,
                'leadingSpaces' => 2,
                'blankLines' => [],
            ],
        ];

        yield 'a comment at the indentation of the line below' => [
            'yaml' => <<<'YAML'
                  # A comment
                  foo: bar

                YAML,
            'expectedContent' => "  foo: bar\n",
            'expectedComment' => [
                'text' => 'A comment',
                'isAtLineStart' => false,
                'indentation' => 0,
                'leadingSpaces' => 1,
                'blankLines' => [],
            ],
        ];

        yield 'a comment needs no space behind the number sign' => [
            'yaml' => <<<'YAML'
                #A comment
                foo: bar

                YAML,
            'expectedContent' => "foo: bar\n",
            'expectedComment' => [
                'text' => 'A comment',
                'isAtLineStart' => false,
                'indentation' => 0,
                'leadingSpaces' => 0,
                'blankLines' => [],
            ],
        ];

        yield 'the spaces behind the number sign are counted' => [
            'yaml' => <<<'YAML'
                #   A comment
                foo: bar

                YAML,
            'expectedContent' => "foo: bar\n",
            'expectedComment' => [
                'text' => 'A comment',
                'isAtLineStart' => false,
                'indentation' => 0,
                'leadingSpaces' => 3,
                'blankLines' => [],
            ],
        ];

        yield 'a comment without content' => [
            'yaml' => <<<'YAML'
                #
                foo: bar

                YAML,
            'expectedContent' => "foo: bar\n",
            'expectedComment' => [
                'text' => '',
                'isAtLineStart' => false,
                'indentation' => 0,
                'leadingSpaces' => 0,
                'blankLines' => [],
            ],
        ];

        yield 'blank lines are skipped but not read as a comment' => [
            'yaml' => <<<'YAML'


                foo: bar

                YAML,
            'expectedContent' => "foo: bar\n",
            'expectedComment' => null,
        ];

        yield 'the blank lines behind the comment lines are kept, the ones in front are not' => [
            'yaml' => <<<'YAML'

                # A comment

                foo: bar

                YAML,
            'expectedContent' => "foo: bar\n",
            'expectedComment' => [
                'text' => 'A comment',
                'isAtLineStart' => false,
                'indentation' => 0,
                'leadingSpaces' => 1,
                'blankLines' => [1 => 1],
            ],
        ];

        yield 'the blank lines between the comment lines are kept' => [
            'yaml' => "# a\n\n# b\n  \n\n# c\nfoo: bar\n",
            'expectedContent' => "foo: bar\n",
            'expectedComment' => [
                'text' => "a\nb\nc",
                'isAtLineStart' => false,
                'indentation' => 0,
                'leadingSpaces' => 1,
                'blankLines' => [1 => 1, 2 => 2],
            ],
        ];

        yield 'a line of only whitespace is a blank line' => [
            'yaml' => "   \nfoo: bar\n",
            'expectedContent' => "foo: bar\n",
            'expectedComment' => null,
        ];

        yield 'a region of only comments leaves no content' => [
            'yaml' => "# A comment\n",
            'expectedContent' => '',
            'expectedComment' => [
                'text' => 'A comment',
                'isAtLineStart' => false,
                'indentation' => 0,
                'leadingSpaces' => 1,
                'blankLines' => [],
            ],
        ];

        yield 'a comment indented deeper than the line below' => [
            'yaml' => "    # c\n  foo: bar\n",
            'expectedContent' => "  foo: bar\n",
            'expectedComment' => [
                'text' => 'c',
                'isAtLineStart' => false,
                'indentation' => 2,
                'leadingSpaces' => 1,
                'blankLines' => [],
            ],
        ];

        yield 'a comment indented less than the line below' => [
            'yaml' => " # c\n  foo: bar\n",
            'expectedContent' => "  foo: bar\n",
            'expectedComment' => [
                'text' => 'c',
                'isAtLineStart' => false,
                'indentation' => -1,
                'leadingSpaces' => 1,
                'blankLines' => [],
            ],
        ];

        yield 'a comment at the start of the line over an indented line' => [
            'yaml' => "# c\n foo: bar\n",
            'expectedContent' => " foo: bar\n",
            'expectedComment' => [
                'text' => 'c',
                'isAtLineStart' => true,
                'indentation' => 0,
                'leadingSpaces' => 1,
                'blankLines' => [],
            ],
        ];

        yield 'a region of indented comments counts from the start of the line' => [
            'yaml' => "  # c\n",
            'expectedContent' => '',
            'expectedComment' => [
                'text' => 'c',
                'isAtLineStart' => false,
                'indentation' => 2,
                'leadingSpaces' => 1,
                'blankLines' => [],
            ],
        ];

        yield 'a region of comments that ends in spaces counts from those spaces' => [
            'yaml' => "  # c\n    ",
            'expectedContent' => '',
            'expectedComment' => [
                'text' => 'c',
                'isAtLineStart' => false,
                'indentation' => -2,
                'leadingSpaces' => 1,
                'blankLines' => [],
            ],
        ];

        yield 'a region of comments that ends in a comment line without a line break' => [
            'yaml' => '  # c',
            'expectedContent' => '',
            'expectedComment' => [
                'text' => 'c',
                'isAtLineStart' => false,
                'indentation' => 2,
                'leadingSpaces' => 1,
                'blankLines' => [],
            ],
        ];

        yield 'an empty region' => [
            'yaml' => '',
            'expectedContent' => '',
            'expectedComment' => null,
        ];

        yield 'a number sign behind content is no comment line' => [
            'yaml' => "foo: bar # A comment\n",
            'expectedContent' => "foo: bar # A comment\n",
            'expectedComment' => null,
        ];

        yield 'comment lines below the content stay in the content' => [
            'yaml' => <<<'YAML'
                foo:
                # A comment
                  bar: 1

                YAML,
            'expectedContent' => "foo:\n# A comment\n  bar: 1\n",
            'expectedComment' => null,
        ];
    }

    public function testStripLineCommentsCountsFromTheGivenIndentationWithoutALineBelow(): void
    {
        $parser = new class {
            use CommentParserTrait;

            /**
             * @return array{0: YamlReference, 1: null|LineComment}
             */
            public function strip(YamlReference $yaml): array
            {
                return $this->stripLineComments($yaml, indentationBelow: 4);
            }
        };

        [$content, $commentWithoutLineBelow] = $parser->strip($this->createYaml("  # c\n", setLength: true));
        [, $commentWithLineBelow] = $parser->strip($this->createYaml("  # c\n  foo\n", setLength: true));

        $this->assertSame('', (string) $content, 'The comment lines should be cut off.');
        $this->assertSame(
            -2,
            $commentWithoutLineBelow?->indentation,
            'Without a line below, the comment should count from the given indentation.',
        );
        $this->assertSame(
            0,
            $commentWithLineBelow?->indentation,
            'The line below the comment should win over the given indentation.',
        );
    }

    /**
     * @param array<int, int> $expectedBlankLines
     */
    #[DataProvider('provideStripLineCommentsKeepsTheBlankLinesInFrontOnlyWhenAskedCases')]
    public function testStripLineCommentsKeepsTheBlankLinesInFrontOnlyWhenAsked(
        bool $keepBlankLinesInFront,
        array $expectedBlankLines,
    ): void {
        $parser = new class {
            use CommentParserTrait;

            /**
             * @return array{0: YamlReference, 1: null|LineComment}
             */
            public function strip(YamlReference $yaml, bool $keepBlankLinesInFront): array
            {
                return $this->stripLineComments($yaml, $keepBlankLinesInFront);
            }
        };

        [$content, $comment] = $parser->strip(
            $this->createYaml("\n  \n# c\n\nfoo\n", setLength: true),
            $keepBlankLinesInFront,
        );

        $this->assertSame("foo\n", (string) $content, 'The blank lines should be cut off with the comment lines.');
        $this->assertInstanceOf(LineComment::class, $comment, 'The comment lines should be read into a comment.');
        $this->assertSame(
            $expectedBlankLines,
            $comment->blankLines,
            'The comment should hold the blank lines in front of its first line only when asked to.',
        );
    }

    /**
     * @return iterable<string, array{keepBlankLinesInFront: bool, expectedBlankLines: array<int, int>}>
     */
    public static function provideStripLineCommentsKeepsTheBlankLinesInFrontOnlyWhenAskedCases(): iterable
    {
        yield 'blank lines kept by the comment' => [
            'keepBlankLinesInFront' => true,
            'expectedBlankLines' => [0 => 2, 1 => 1],
        ];

        yield 'blank lines read by the entry' => [
            'keepBlankLinesInFront' => false,
            'expectedBlankLines' => [1 => 1],
        ];
    }

    #[DataProvider('provideReadBlankLinesInFrontCases')]
    public function testReadBlankLinesInFront(string $yaml, string $expectedBlankLines): void
    {
        $parser = new class {
            use CommentParserTrait;

            public function read(YamlReference $yaml): string
            {
                return $this->readBlankLinesInFront($yaml);
            }
        };

        $this->assertSame(
            $expectedBlankLines,
            $parser->read($this->createYaml($yaml, setLength: true)),
            'The blank lines in front of the first line that is not blank should be returned.',
        );
    }

    /**
     * @return iterable<string, array{yaml: string, expectedBlankLines: string}>
     */
    public static function provideReadBlankLinesInFrontCases(): iterable
    {
        yield 'no blank line' => [
            'yaml' => "a: 1\n",
            'expectedBlankLines' => '',
        ];

        yield 'blank lines in front of a comment' => [
            'yaml' => "\n  \n# c\n\na: 1\n",
            'expectedBlankLines' => "\n  \n",
        ];

        yield 'carriage returns' => [
            'yaml' => "\r\n\r\na: 1\r\n",
            'expectedBlankLines' => "\r\n\r\n",
        ];

        yield 'spaces without a line break' => [
            'yaml' => "\n  ",
            'expectedBlankLines' => "\n",
        ];

        yield 'an empty YAML string' => [
            'yaml' => '',
            'expectedBlankLines' => '',
        ];
    }

    public function testStripLineCommentKeepsAnUnboundedRegionUnbounded(): void
    {
        $parser = new class {
            use CommentParserTrait;

            /**
             * @return array{0: YamlReference, 1: null|LineComment}
             */
            public function strip(YamlReference $yaml): array
            {
                return $this->stripLineComments($yaml);
            }
        };

        [$content] = $parser->strip($this->createYaml(<<<'YAML'
            # A comment
            foo: bar

            YAML));

        $this->assertNull($content->length, 'A region without a length keeps reading to the end of the file.');
        $this->assertSame("foo: bar\n", (string) $content, 'The content region should still start at the content.');
    }

    public function testStripLineCommentStaysInsideARegionThatIsAWindowIntoALargerDocument(): void
    {
        $parser = new class {
            use CommentParserTrait;

            /**
             * @return array{0: YamlReference, 1: null|LineComment}
             */
            public function strip(YamlReference $yaml): array
            {
                return $this->stripLineComments($yaml);
            }
        };

        // The window covers "# A comment\nb: 2\n" of a document that has bytes on both sides of it
        $yaml = new YamlReference(
            new YamlDataHolder(<<<'YAML'
                a: 1
                # A comment
                b: 2
                c: 3

                YAML),
            start: 5,
            length: 17,
        );

        [$content] = $parser->strip($yaml);

        $this->assertSame(17, $content->start, 'The content region should start at the line behind the comment.');
        $this->assertSame(5, $content->length, 'The content region should end where the window ends.');
        $this->assertSame("b: 2\n", (string) $content, 'The lines behind the window are none of the region\'s business.');
    }

    public function testStripLineCommentReturnsTheSameReferenceWhenThereIsNothingToStrip(): void
    {
        $parser = new class {
            use CommentParserTrait;

            /**
             * @return array{0: YamlReference, 1: null|LineComment}
             */
            public function strip(YamlReference $yaml): array
            {
                return $this->stripLineComments($yaml);
            }
        };

        $yaml = $this->createYaml("foo: bar\n", setLength: true);
        [$content] = $parser->strip($yaml);

        $this->assertSame($yaml, $content, 'A region without leading comments is handed back untouched.');
    }

    /**
     * @param array{text: string, spacesBefore: int, leadingSpaces: int} $expectedComment
     */
    #[DataProvider('provideStripTrailingCommentCases')]
    public function testStripTrailingComment(string $yaml, string $expectedContent, ?array $expectedComment): void
    {
        $parser = new class {
            use CommentParserTrait;

            /**
             * @return array{0: YamlReference, 1: null|TrailingComment}
             */
            public function strip(YamlReference $yaml): array
            {
                return $this->stripTrailingComment($yaml);
            }
        };

        [$content, $comment] = $parser->strip($this->createYaml($yaml, setLength: true));

        $this->assertSame($expectedContent, (string) $content, 'The content should end in front of the comment.');

        if ($expectedComment === null) {
            $this->assertNull($comment, 'There is no trailing comment behind the content.');

            return;
        }

        $this->assertInstanceOf(
            TrailingComment::class,
            $comment,
            'The trailing comment should be read into a comment.',
        );
        $this->assertSame($expectedComment['text'], $comment->text, 'The comment content should be read.');
        $this->assertSame(
            $expectedComment['spacesBefore'],
            $comment->spacesBefore,
            'The spaces in front of the number sign should be read.',
        );
        $this->assertSame(
            $expectedComment['leadingSpaces'],
            $comment->leadingSpaces,
            'The spaces behind the number sign should be read.',
        );
    }

    /**
     * @return iterable<string, array{
     *     yaml: string,
     *     expectedContent: string,
     *     expectedComment: null|array{text: string, spacesBefore: int, leadingSpaces: int},
     * }>
     */
    public static function provideStripTrailingCommentCases(): iterable
    {
        yield 'no comment at all' => [
            'yaml' => 'bar',
            'expectedContent' => 'bar',
            'expectedComment' => null,
        ];

        yield 'a trailing comment' => [
            'yaml' => "bar # A comment\n",
            'expectedContent' => 'bar',
            'expectedComment' => ['text' => 'A comment', 'spacesBefore' => 1, 'leadingSpaces' => 1],
        ];

        yield 'several spaces in front of the number sign' => [
            'yaml' => 'bar   # A comment',
            'expectedContent' => 'bar',
            'expectedComment' => ['text' => 'A comment', 'spacesBefore' => 3, 'leadingSpaces' => 1],
        ];

        yield 'a comment without content' => [
            'yaml' => 'bar #',
            'expectedContent' => 'bar',
            'expectedComment' => ['text' => '', 'spacesBefore' => 1, 'leadingSpaces' => 0],
        ];

        yield 'no space behind the number sign' => [
            'yaml' => 'bar #A comment',
            'expectedContent' => 'bar',
            'expectedComment' => ['text' => 'A comment', 'spacesBefore' => 1, 'leadingSpaces' => 0],
        ];

        yield 'no space in front of the number sign' => [
            'yaml' => 'bar#baz',
            'expectedContent' => 'bar#baz',
            'expectedComment' => null,
        ];

        yield 'an url fragment' => [
            'yaml' => 'http://example.com/#anchor',
            'expectedContent' => 'http://example.com/#anchor',
            'expectedComment' => null,
        ];

        yield 'a number sign inside a double quoted scalar' => [
            'yaml' => '"a # b"',
            'expectedContent' => '"a # b"',
            'expectedComment' => null,
        ];

        yield 'a number sign inside a single quoted scalar' => [
            'yaml' => "'a # b'",
            'expectedContent' => "'a # b'",
            'expectedComment' => null,
        ];

        yield 'a comment behind a quoted scalar' => [
            'yaml' => '"a # b" # A comment',
            'expectedContent' => '"a # b"',
            'expectedComment' => ['text' => 'A comment', 'spacesBefore' => 1, 'leadingSpaces' => 1],
        ];

        yield 'a comment behind a quoted key' => [
            'yaml' => '"a: b": c # A comment',
            'expectedContent' => '"a: b": c',
            'expectedComment' => ['text' => 'A comment', 'spacesBefore' => 1, 'leadingSpaces' => 1],
        ];

        yield 'an unclosed quote falls back to the space rule' => [
            'yaml' => '"a # b',
            'expectedContent' => '"a',
            'expectedComment' => ['text' => 'b', 'spacesBefore' => 1, 'leadingSpaces' => 1],
        ];

        yield 'a number sign opening the line is no trailing comment' => [
            'yaml' => "# A comment\n",
            'expectedContent' => "# A comment\n",
            'expectedComment' => null,
        ];

        yield 'only the first line is looked at' => [
            'yaml' => <<<'YAML'
                bar
                baz # A comment

                YAML,
            'expectedContent' => "bar\nbaz # A comment\n",
            'expectedComment' => null,
        ];

        yield 'a comment on the first line cuts the following lines off' => [
            'yaml' => <<<'YAML'
                bar # A comment
                baz

                YAML,
            'expectedContent' => 'bar',
            'expectedComment' => ['text' => 'A comment', 'spacesBefore' => 1, 'leadingSpaces' => 1],
        ];

        yield 'a long double-quoted scalar keeps its number signs' => [
            'yaml' => '"'.str_repeat('a # \"', 20_000).'" # A comment',
            'expectedContent' => '"'.str_repeat('a # \"', 20_000).'"',
            'expectedComment' => ['text' => 'A comment', 'spacesBefore' => 1, 'leadingSpaces' => 1],
        ];

        yield 'a long single-quoted scalar keeps its number signs' => [
            'yaml' => "'".str_repeat("a # ''", 20_000)."' # A comment",
            'expectedContent' => "'".str_repeat("a # ''", 20_000)."'",
            'expectedComment' => ['text' => 'A comment', 'spacesBefore' => 1, 'leadingSpaces' => 1],
        ];

        yield 'an empty region' => [
            'yaml' => '',
            'expectedContent' => '',
            'expectedComment' => null,
        ];

        yield 'a space that is followed by content is no comment' => [
            'yaml' => 'a b # A comment',
            'expectedContent' => 'a b',
            'expectedComment' => ['text' => 'A comment', 'spacesBefore' => 1, 'leadingSpaces' => 1],
        ];
    }

    public function testStripTrailingCommentReturnsTheSameReferenceWhenThereIsNothingToStrip(): void
    {
        $parser = new class {
            use CommentParserTrait;

            /**
             * @return array{0: YamlReference, 1: null|TrailingComment}
             */
            public function strip(YamlReference $yaml): array
            {
                return $this->stripTrailingComment($yaml);
            }
        };

        $yaml = $this->createYaml("foo: bar\n", setLength: true);
        [$content] = $parser->strip($yaml);

        $this->assertSame($yaml, $content, 'A region without a trailing comment is handed back untouched.');
    }

    public function testStripTrailingCommentReadsAlignedCommentLinesBelowAsOneComment(): void
    {
        $parser = new class {
            use CommentParserTrait;

            /**
             * @return array{0: YamlReference, 1: null|TrailingComment}
             */
            public function strip(YamlReference $yaml): array
            {
                return $this->stripTrailingComment($yaml);
            }
        };

        [$content, $comment] = $parser->strip($this->createYaml(<<<'YAML'
            bar # First
                #Second
                #   Third

            YAML, setLength: true));

        $this->assertSame('bar', (string) $content, 'The content ends in front of the first comment line.');
        $this->assertInstanceOf(TrailingComment::class, $comment);
        $this->assertSame(" First\nSecond\n   Third", $comment->text, 'Aligned comment lines below should continue the trailing comment.');
        $this->assertSame(1, $comment->spacesBefore, 'The spacing comes from the first comment line.');
        $this->assertSame(0, $comment->leadingSpaces, 'The leading spaces should come from the line with the fewest.');
    }

    public function testStripTrailingCommentMeasuresTheAlignmentFromTheFirstLineColumn(): void
    {
        $parser = new class {
            use CommentParserTrait;

            /**
             * @return array{0: YamlReference, 1: null|TrailingComment}
             */
            public function strip(YamlReference $yaml, int $firstLineColumn = 0): array
            {
                return $this->stripTrailingComment($yaml, $firstLineColumn);
            }
        };

        // The YAML string is the value of `foo: bar   # First`, so its first line begins at column 5
        [, $comment] = $parser->strip($this->createYaml(<<<'YAML'
            bar   # First
                       # Second

            YAML, setLength: true), 5);

        $this->assertInstanceOf(TrailingComment::class, $comment);
        $this->assertSame("First\nSecond", $comment->text, 'The number sign columns line up in the file.');
    }

    public function testStripTrailingCommentStopsAtACommentLineThatIsNotAligned(): void
    {
        $parser = new class {
            use CommentParserTrait;

            /**
             * @return array{0: YamlReference, 1: null|TrailingComment}
             */
            public function strip(YamlReference $yaml): array
            {
                return $this->stripTrailingComment($yaml);
            }
        };

        [, $comment] = $parser->strip($this->createYaml(<<<'YAML'
            bar # First
              # Not aligned
                # Behind the one that ended it

            YAML, setLength: true));

        $this->assertInstanceOf(TrailingComment::class, $comment);
        $this->assertSame('First', $comment->text, 'A comment line in another column ends the run for good.');
    }

    public function testStripTrailingCommentStopsAtAContentLine(): void
    {
        $parser = new class {
            use CommentParserTrait;

            /**
             * @return array{0: YamlReference, 1: null|TrailingComment}
             */
            public function strip(YamlReference $yaml): array
            {
                return $this->stripTrailingComment($yaml);
            }
        };

        [, $comment] = $parser->strip($this->createYaml(<<<'YAML'
            bar # First
                baz

            YAML, setLength: true));

        $this->assertInstanceOf(TrailingComment::class, $comment);
        $this->assertSame('First', $comment->text, 'Content in the aligned column ends the comment.');
    }

    /**
     * The YAML string starts behind a comma or a colon in flow style. A comment on the line of the separator belongs to
     * what stands in front of it, so it is cut off what follows:
     *
     *   {
     *     http: # Port
     *       80, # HTTP
     *     https: 443,
     *   }
     *
     * @param array{text: string, spacesBefore: int, leadingSpaces: int} $expectedComment
     */
    #[DataProvider('provideStripCommentBehindSeparatorCases')]
    public function testStripCommentBehindSeparator(
        string $yaml,
        int $firstLineColumn,
        string $expectedContent,
        ?array $expectedComment,
    ): void {
        $parser = new class {
            use CommentParserTrait;

            /**
             * @return array{0: YamlReference, 1: null|TrailingComment}
             */
            public function strip(YamlReference $yaml, int $firstLineColumn): array
            {
                return $this->stripCommentBehindSeparator($yaml, $firstLineColumn);
            }
        };

        [$content, $comment] = $parser->strip($this->createYaml($yaml, setLength: true), $firstLineColumn);

        $this->assertSame($expectedContent, (string) $content, 'The content should start behind the comment.');

        if ($expectedComment === null) {
            $this->assertNull($comment, 'There is no comment on the line of the comma.');

            return;
        }

        $this->assertInstanceOf(TrailingComment::class, $comment, 'The comment behind the comma should be read.');
        $this->assertSame($expectedComment['text'], $comment->text, 'The comment content should be read.');
        $this->assertSame(
            $expectedComment['spacesBefore'],
            $comment->spacesBefore,
            'The spaces between the separator and the \'#\' sign should be counted.',
        );
        $this->assertSame(
            $expectedComment['leadingSpaces'],
            $comment->leadingSpaces,
            'The spaces between the \'#\' sign and the comment text should be counted.',
        );
    }

    /**
     * @return iterable<string, array{
     *     yaml: string,
     *     firstLineColumn: int,
     *     expectedContent: string,
     *     expectedComment: null|array{text: string, spacesBefore: int, leadingSpaces: int},
     * }>
     */
    public static function provideStripCommentBehindSeparatorCases(): iterable
    {
        yield 'a comment behind the comma' => [
            'yaml' => " #  HTTP\n  443",
            'firstLineColumn' => 5,
            'expectedContent' => "\n  443",
            'expectedComment' => ['text' => 'HTTP', 'spacesBefore' => 1, 'leadingSpaces' => 2],
        ];

        yield 'a comment behind the colon, with the value on the next line' => [
            'yaml' => <<<'YAML'
                 # Port
                    80
                YAML,
            'firstLineColumn' => 7,
            'expectedContent' => "\n    80",
            'expectedComment' => ['text' => 'Port', 'spacesBefore' => 1, 'leadingSpaces' => 1],
        ];

        yield 'a comment continued on a line whose \'#\' sign sits in the same column' => [
            'yaml' => <<<'YAML'
                  # HTTP
                    # web
                  # About 443
                  443
                YAML,
            'firstLineColumn' => 2,
            'expectedContent' => "\n  # About 443\n  443",
            'expectedComment' => ['text' => "HTTP\nweb", 'spacesBefore' => 2, 'leadingSpaces' => 1],
        ];

        yield 'a comment with a CRLF line break' => [
            'yaml' => " # HTTP\r\n  443",
            'firstLineColumn' => 5,
            'expectedContent' => "\r\n  443",
            'expectedComment' => ['text' => 'HTTP', 'spacesBefore' => 1, 'leadingSpaces' => 1],
        ];

        yield 'a comment that ends the YAML string' => [
            'yaml' => ' # HTTP',
            'firstLineColumn' => 5,
            'expectedContent' => '',
            'expectedComment' => ['text' => 'HTTP', 'spacesBefore' => 1, 'leadingSpaces' => 1],
        ];

        yield 'a comment glued to the separator, which is written with one space' => [
            'yaml' => "#HTTP\n  443",
            'firstLineColumn' => 5,
            'expectedContent' => "\n  443",
            'expectedComment' => ['text' => 'HTTP', 'spacesBefore' => 1, 'leadingSpaces' => 0],
        ];

        yield 'an entry on the line of the comma' => [
            'yaml' => ' 443 # HTTPS',
            'firstLineColumn' => 5,
            'expectedContent' => ' 443 # HTTPS',
            'expectedComment' => null,
        ];

        yield 'a comment on a line of its own, which belongs to the next entry' => [
            'yaml' => "\n  # About 443\n  443",
            'firstLineColumn' => 5,
            'expectedContent' => "\n  # About 443\n  443",
            'expectedComment' => null,
        ];
    }

    public function testReadFirstLineColumnOptionDefaultsToZero(): void
    {
        $parser = new class {
            use CommentParserTrait;

            /**
             * @param array<string, mixed> $options
             */
            public function read(array $options): int
            {
                return $this->readFirstLineColumnOption($options);
            }
        };

        $this->assertSame(0, $parser->read([]), 'A region without the option starts at the beginning of its line.');
        $this->assertSame(5, $parser->read([$parser::OPTION_FIRST_LINE_COLUMN => 5]), 'The option should be read.');
    }

    public function testReadFirstLineColumnOptionThrowsOnANonInteger(): void
    {
        $parser = new class {
            use CommentParserTrait;

            /**
             * @param array<string, mixed> $options
             */
            public function read(array $options): int
            {
                return $this->readFirstLineColumnOption($options);
            }
        };

        $this->expectException(ParserException::class);
        $this->expectExceptionMessageIs('Option "firstLineColumn" has to be an integer, string given.');

        $parser->read([$parser::OPTION_FIRST_LINE_COLUMN => 'five']);
    }
}
