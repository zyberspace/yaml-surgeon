<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\NodeParser;

use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\NodeParser\FlowCollectionParserTrait;
use YamlSurgeon\YamlDataHolder;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversTrait(FlowCollectionParserTrait::class)]
#[UsesClass(ParserException::class)]
#[UsesClass(YamlDataHolder::class)]
#[UsesClass(YamlReference::class)]
final class FlowCollectionParserTraitTest extends TestCase
{
    use CreateYamlTrait;

    #[DataProvider('provideFindBracketsCases')]
    public function testFindBrackets(string $yaml, int $expectedOpener, int $expectedCloser): void
    {
        $scanner = new class {
            use FlowCollectionParserTrait;

            /**
             * @return array{0: int, 1: int}
             */
            public function brackets(YamlReference $yaml): array
            {
                return $this->findBrackets($yaml);
            }
        };
        [$opener, $closer] = $scanner->brackets($this->createYaml($yaml, setLength: true));

        $this->assertSame($expectedOpener, $opener, 'The opener should be found where the collection starts.');
        $this->assertSame($expectedCloser, $closer, 'The closer should be the one matching that opener.');
    }

    /**
     * @return iterable<string, array{yaml: string, expectedOpener: int, expectedCloser: int}>
     */
    public static function provideFindBracketsCases(): iterable
    {
        yield 'a flow sequence' => [
            'yaml' => '[1, 2]',
            'expectedOpener' => 0,
            'expectedCloser' => 5,
        ];

        yield 'a flow mapping' => [
            'yaml' => '{a: b}',
            'expectedOpener' => 0,
            'expectedCloser' => 5,
        ];

        yield 'the empty collection' => [
            'yaml' => '[]',
            'expectedOpener' => 0,
            'expectedCloser' => 1,
        ];

        yield 'a nested collection does not close the outer one' => [
            'yaml' => '[[1], 2]',
            'expectedOpener' => 0,
            'expectedCloser' => 7,
        ];

        yield 'a closer inside a double quoted scalar' => [
            'yaml' => '["]", 1]',
            'expectedOpener' => 0,
            'expectedCloser' => 7,
        ];

        yield 'a closer inside a single quoted scalar' => [
            'yaml' => "['}', 1]",
            'expectedOpener' => 0,
            'expectedCloser' => 7,
        ];

        yield 'a region that starts with indentation' => [
            'yaml' => '  [1]',
            'expectedOpener' => 2,
            'expectedCloser' => 4,
        ];

        yield 'anything behind the closer is ignored here' => [
            'yaml' => '[1] junk',
            'expectedOpener' => 0,
            'expectedCloser' => 2,
        ];

        yield 'the walk stops at the first closer' => [
            'yaml' => '[1], [2]',
            'expectedOpener' => 0,
            'expectedCloser' => 2,
        ];
    }

    #[DataProvider('provideFindBracketsThrowsOnAnUnclosedCollectionCases')]
    public function testFindBracketsThrowsOnAnUnclosedCollection(string $yaml, string $expectedMessage): void
    {
        $scanner = new class {
            use FlowCollectionParserTrait;

            /**
             * @return array{0: int, 1: int}
             */
            public function brackets(YamlReference $yaml): array
            {
                return $this->findBrackets($yaml);
            }
        };
        $this->expectException(ParserException::class);
        $this->expectExceptionMessageIs($expectedMessage);

        $scanner->brackets($this->createYaml($yaml, setLength: true));
    }

    /**
     * @return iterable<string, array{yaml: string, expectedMessage: string}>
     */
    public static function provideFindBracketsThrowsOnAnUnclosedCollectionCases(): iterable
    {
        yield 'no closer at all' => [
            'yaml' => '[1, 2',
            'expectedMessage' => <<<'MESSAGE'
                Can not parse flow collection. "[1, 2" is never closed.
                """
                [1, 2"""
                MESSAGE,
        ];

        yield 'a comment swallowing the closer' => [
            'yaml' => '[1 # c, 2]',
            'expectedMessage' => <<<'MESSAGE'
                Can not parse flow collection. "[1 # c, 2]" is never closed.
                """
                [1 # c, 2]"""
                MESSAGE,
        ];

        yield 'no opener at all' => [
            'yaml' => '1, 2',
            'expectedMessage' => <<<'MESSAGE'
                Can not parse flow collection. "1, 2" is never closed.
                """
                1, 2"""
                MESSAGE,
        ];

        yield 'the whitespace around it is not part of the message' => [
            'yaml' => '  [1, 2  ',
            'expectedMessage' => <<<'MESSAGE'
                Can not parse flow collection. "[1, 2" is never closed.
                """
                  [1, 2  """
                MESSAGE,
        ];
    }

    #[DataProvider('provideFindBracketsThrowsOnAMismatchedCloserCases')]
    public function testFindBracketsThrowsOnAMismatchedCloser(string $yaml, string $expectedMessage): void
    {
        $scanner = new class {
            use FlowCollectionParserTrait;

            /**
             * @return array{0: int, 1: int}
             */
            public function brackets(YamlReference $yaml): array
            {
                return $this->findBrackets($yaml);
            }
        };
        $this->expectException(ParserException::class);
        $this->expectExceptionMessageIs($expectedMessage);

        $scanner->brackets($this->createYaml($yaml, setLength: true));
    }

    /**
     * @return iterable<string, array{yaml: string, expectedMessage: string}>
     */
    public static function provideFindBracketsThrowsOnAMismatchedCloserCases(): iterable
    {
        yield 'a sequence closed by a brace' => [
            'yaml' => '[1, 2}',
            'expectedMessage' => <<<'MESSAGE'
                Can not parse flow collection. "[" is closed with a "}".
                """
                [1, 2}"""
                MESSAGE,
        ];

        yield 'a mapping closed by a bracket' => [
            'yaml' => '{a: b]',
            'expectedMessage' => <<<'MESSAGE'
                Can not parse flow collection. "{" is closed with a "]".
                """
                {a: b]"""
                MESSAGE,
        ];

        yield 'a nested collection closed by the wrong bracket' => [
            'yaml' => '[{a: b], 2]',
            'expectedMessage' => <<<'MESSAGE'
                Can not parse flow collection. "{" is closed with a "]".
                """
                [{a: b], 2]"""
                MESSAGE,
        ];

        yield 'the innermost mismatch is the one reported' => [
            'yaml' => '[{a], b}]',
            'expectedMessage' => <<<'MESSAGE'
                Can not parse flow collection. "{" is closed with a "]".
                """
                [{a], b}]"""
                MESSAGE,
        ];

        yield 'a bracket inside a quoted scalar closes nothing' => [
            'yaml' => '{a: "b}"]',
            'expectedMessage' => <<<'MESSAGE'
                Can not parse flow collection. "{" is closed with a "]".
                """
                {a: "b}"]"""
                MESSAGE,
        ];
    }

    /**
     * @param string[] $expectedEntries
     */
    #[DataProvider('provideSplitEntriesCases')]
    public function testSplitEntries(
        string $yaml,
        array $expectedEntries,
        bool $expectedTrailingComma,
        string $expectedPadding,
    ): void {
        $scanner = new class {
            use FlowCollectionParserTrait;

            /**
             * @return array{0: list<YamlReference>, 1: bool, 2: YamlReference}
             */
            public function split(YamlReference $interior): array
            {
                return $this->splitEntries($interior);
            }
        };
        [$entries, $hasTrailingComma, $padding] = $scanner->split(
            $this->createYaml($yaml, setLength: true),
        );

        $this->assertSame(
            $expectedEntries,
            array_map(static fn (YamlReference $entry): string => (string) $entry, $entries),
            'The entries should be cut at the commas that separate them.',
        );
        $this->assertSame(
            $expectedTrailingComma,
            $hasTrailingComma,
            'A last entry without content is the spelling of a trailing comma.',
        );
        $this->assertSame(
            $expectedPadding,
            (string) $padding,
            'What follows the last separator is the padding in front of the closer.',
        );
    }

    /**
     * @return iterable<string, array{
     *     yaml: string,
     *     expectedEntries: string[],
     *     expectedTrailingComma: bool,
     *     expectedPadding: string,
     * }>
     */
    public static function provideSplitEntriesCases(): iterable
    {
        yield 'two entries' => [
            'yaml' => '1, 2',
            'expectedEntries' => ['1', ' 2'],
            'expectedTrailingComma' => false,
            'expectedPadding' => '',
        ];

        yield 'a bracket behind a plain scalar opens no nested collection' => [
            'yaml' => 'a [b, c',
            'expectedEntries' => ['a [b', ' c'],
            'expectedTrailingComma' => false,
            'expectedPadding' => '',
        ];

        yield 'the inside of the empty collection' => [
            'yaml' => '',
            'expectedEntries' => [],
            'expectedTrailingComma' => false,
            'expectedPadding' => '',
        ];

        yield 'the inside of an empty collection with padding' => [
            'yaml' => '   ',
            'expectedEntries' => [],
            'expectedTrailingComma' => false,
            'expectedPadding' => '   ',
        ];

        yield 'a trailing comma' => [
            'yaml' => '1, 2, ',
            'expectedEntries' => ['1', ' 2'],
            'expectedTrailingComma' => true,
            'expectedPadding' => ' ',
        ];

        yield 'a lone comma is one empty entry' => [
            'yaml' => ',',
            'expectedEntries' => [''],
            'expectedTrailingComma' => true,
            'expectedPadding' => '',
        ];

        yield 'a comma too many is an empty entry as well' => [
            'yaml' => '1,,2',
            'expectedEntries' => ['1', '', '2'],
            'expectedTrailingComma' => false,
            'expectedPadding' => '',
        ];

        yield 'a comma inside a collection glued to the colon of a plain key is no separator' => [
            'yaml' => 'a:[1, 2], b:{c: 1, d: 2}',
            'expectedEntries' => ['a:[1, 2]', ' b:{c: 1, d: 2}'],
            'expectedTrailingComma' => false,
            'expectedPadding' => '',
        ];

        yield 'a bracket inside a plain value opens nothing, so its comma still separates' => [
            'yaml' => 'a: b[c, d], e: f',
            'expectedEntries' => ['a: b[c', ' d]', ' e: f'],
            'expectedTrailingComma' => false,
            'expectedPadding' => '',
        ];

        yield 'a comma inside a double quoted scalar is no separator' => [
            'yaml' => '"x, y", z',
            'expectedEntries' => ['"x, y"', ' z'],
            'expectedTrailingComma' => false,
            'expectedPadding' => '',
        ];

        yield 'a comma inside a single quoted scalar is no separator' => [
            'yaml' => "'z, w', y",
            'expectedEntries' => ["'z, w'", ' y'],
            'expectedTrailingComma' => false,
            'expectedPadding' => '',
        ];

        yield 'a doubled quote does not close the scalar around it' => [
            'yaml' => "'it''s, mine', y",
            'expectedEntries' => ["'it''s, mine'", ' y'],
            'expectedTrailingComma' => false,
            'expectedPadding' => '',
        ];

        yield 'a backslash escapes the quote of a double quoted scalar' => [
            'yaml' => '"a \", b", y',
            'expectedEntries' => ['"a \", b"', ' y'],
            'expectedTrailingComma' => false,
            'expectedPadding' => '',
        ];

        yield 'a quote that does not open an entry is an ordinary character' => [
            'yaml' => "a'b, c",
            'expectedEntries' => ["a'b", ' c'],
            'expectedTrailingComma' => false,
            'expectedPadding' => '',
        ];

        yield 'a quote behind a space is one too' => [
            'yaml' => "a 'b, c'",
            'expectedEntries' => ["a 'b", " c'"],
            'expectedTrailingComma' => false,
            'expectedPadding' => '',
        ];

        yield 'a comma nested inside another collection is no separator' => [
            'yaml' => '[1, 2], 3',
            'expectedEntries' => ['[1, 2]', ' 3'],
            'expectedTrailingComma' => false,
            'expectedPadding' => '',
        ];

        yield 'a comma inside a collection behind a tag is no separator' => [
            'yaml' => '!t [1, 2], 3',
            'expectedEntries' => ['!t [1, 2]', ' 3'],
            'expectedTrailingComma' => false,
            'expectedPadding' => '',
        ];

        yield 'a comma inside a collection behind an anchor is no separator' => [
            'yaml' => '&x {a: 1, b: 2}, 3',
            'expectedEntries' => ['&x {a: 1, b: 2}', ' 3'],
            'expectedTrailingComma' => false,
            'expectedPadding' => '',
        ];

        yield 'a comma inside a collection glued to an anchor behind a colon is no separator' => [
            'yaml' => 'a: &x[1, 2], b',
            'expectedEntries' => ['a: &x[1, 2]', ' b'],
            'expectedTrailingComma' => false,
            'expectedPadding' => '',
        ];

        yield 'a comma inside a quoted scalar behind an anchor and a tag is no separator' => [
            'yaml' => '&x !t "a, b", c',
            'expectedEntries' => ['&x !t "a, b"', ' c'],
            'expectedTrailingComma' => false,
            'expectedPadding' => '',
        ];

        yield 'an ampersand that does not start a node is an ordinary character' => [
            'yaml' => 'a &x [b, c',
            'expectedEntries' => ['a &x [b', ' c'],
            'expectedTrailingComma' => false,
            'expectedPadding' => '',
        ];

        yield 'an exclamation mark that does not start a node is one too' => [
            'yaml' => 'a!t "b, c"',
            'expectedEntries' => ['a!t "b', ' c"'],
            'expectedTrailingComma' => false,
            'expectedPadding' => '',
        ];

        yield 'a number sign behind a comma opens a comment' => [
            'yaml' => "1, # c, still the comment\n2",
            'expectedEntries' => ['1', " # c, still the comment\n2"],
            'expectedTrailingComma' => false,
            'expectedPadding' => '',
        ];

        yield 'a number sign glued to a scalar does not' => [
            'yaml' => 'a#b, c',
            'expectedEntries' => ['a#b', ' c'],
            'expectedTrailingComma' => false,
            'expectedPadding' => '',
        ];

        yield 'a comment only entry is the padding' => [
            'yaml' => "1, # done\n",
            'expectedEntries' => ['1'],
            'expectedTrailingComma' => true,
            'expectedPadding' => " # done\n",
        ];

        yield 'a collection spanning lines' => [
            'yaml' => "\n  1,\n",
            'expectedEntries' => ["\n  1"],
            'expectedTrailingComma' => true,
            'expectedPadding' => "\n",
        ];
    }

    #[DataProvider('provideFindContentEndCases')]
    public function testFindContentEnd(string $yaml, int $expectedContentEnd): void
    {
        $scanner = new class {
            use FlowCollectionParserTrait;

            public function contentEnd(YamlReference $yaml): int
            {
                return $this->findContentEnd($yaml);
            }
        };
        $this->assertSame(
            2 + $expectedContentEnd,
            $scanner->contentEnd($this->createYaml('[ '.$yaml, setLength: true)->newFromSelf(2, \strlen($yaml))),
            'The offset behind the last content should count from the start of the YAML.',
        );
    }

    /**
     * @return iterable<string, array{yaml: string, expectedContentEnd: int}>
     */
    public static function provideFindContentEndCases(): iterable
    {
        yield 'no content' => [
            'yaml' => "\n# c\n",
            'expectedContentEnd' => 0,
        ];

        yield 'a plain scalar in front of a comment' => [
            'yaml' => '1  # c',
            'expectedContentEnd' => 1,
        ];

        yield 'a quoted scalar holding a comment' => [
            'yaml' => "'a # b'\n# c",
            'expectedContentEnd' => 7,
        ];

        yield 'a quoted scalar spanning lines' => [
            'yaml' => "'a\n# b'\n# c",
            'expectedContentEnd' => 7,
        ];

        yield 'an escaped quote' => [
            'yaml' => '"a\"" # c',
            'expectedContentEnd' => 5,
        ];

        yield 'an anchor on a line of its own' => [
            'yaml' => "\n  &x\n  # c",
            'expectedContentEnd' => 5,
        ];

        yield 'a nested collection' => [
            'yaml' => '[1, 2] # c',
            'expectedContentEnd' => 6,
        ];
    }

    #[DataProvider('provideFindPairColonCases')]
    public function testFindPairColon(string $yaml, ?int $expectedColon): void
    {
        $scanner = new class {
            use FlowCollectionParserTrait;

            public function pairColon(YamlReference $entry): ?int
            {
                return $this->findPairColon($entry);
            }
        };
        $this->assertSame(
            $expectedColon,
            $scanner->pairColon($this->createYaml($yaml, setLength: true)),
            'A colon only separates a key from its value where it may.',
        );
    }

    /**
     * @return iterable<string, array{yaml: string, expectedColon: null|int}>
     */
    public static function provideFindPairColonCases(): iterable
    {
        yield 'a space behind the colon' => [
            'yaml' => 'a: b',
            'expectedColon' => 1,
        ];

        yield 'the region ends behind the colon' => [
            'yaml' => 'a:',
            'expectedColon' => 1,
        ];

        yield 'a space in front of the colon as well' => [
            'yaml' => 'a : b',
            'expectedColon' => 2,
        ];

        yield 'a glued colon behind a double quoted key' => [
            'yaml' => '"a":1',
            'expectedColon' => 3,
        ];

        yield 'a glued colon behind a single quoted key' => [
            'yaml' => "'a':1",
            'expectedColon' => 3,
        ];

        yield 'a glued colon behind a quoted key and a space' => [
            'yaml' => '"a" :1',
            'expectedColon' => 4,
        ];

        yield 'a glued colon behind a quoted key and two spaces' => [
            'yaml' => '"a"  :1',
            'expectedColon' => 5,
        ];

        yield 'a glued colon behind a quoted key and a line break' => [
            'yaml' => "\"a\"\n:1",
            'expectedColon' => 4,
        ];

        yield 'a glued colon behind a quoted scalar and more text' => [
            'yaml' => '"a" x:1',
            'expectedColon' => null,
        ];

        yield 'a glued colon behind a plain key is part of the scalar' => [
            'yaml' => 'x:y',
            'expectedColon' => null,
        ];

        yield 'a colon glued to a bracket' => [
            'yaml' => 'a:[1]',
            'expectedColon' => 1,
        ];

        yield 'a colon glued to a brace' => [
            'yaml' => 'a:{b: 1}',
            'expectedColon' => 1,
        ];

        yield 'no colon at all' => [
            'yaml' => 'x',
            'expectedColon' => null,
        ];

        yield 'the empty entry' => [
            'yaml' => '',
            'expectedColon' => null,
        ];

        yield 'a colon nested inside a collection is not the pair colon' => [
            'yaml' => '[a: 1]',
            'expectedColon' => null,
        ];

        yield 'a colon inside a quoted scalar is not either' => [
            'yaml' => '"a: b"',
            'expectedColon' => null,
        ];

        yield 'the first qualifying colon wins' => [
            'yaml' => 'a: b: c',
            'expectedColon' => 1,
        ];

        yield 'a colon in front of a nested collection' => [
            'yaml' => 'a: [1]',
            'expectedColon' => 1,
        ];

        yield 'a colon nested inside a collection behind a tag is not the pair colon' => [
            'yaml' => '!t {a: b}',
            'expectedColon' => null,
        ];

        yield 'a colon behind an anchored key' => [
            'yaml' => '&x a: b',
            'expectedColon' => 4,
        ];

        yield 'a colon at the end of an anchor name separates' => [
            'yaml' => '&x: b',
            'expectedColon' => 2,
        ];

        yield 'only the last of two colons at the end of an anchor name separates' => [
            'yaml' => '&x:: b',
            'expectedColon' => 3,
        ];
    }

    #[DataProvider('provideSplitClosingPaddingCases')]
    public function testSplitClosingPadding(
        string $yaml,
        string $expectedBefore,
        ?string $expectedComment,
        string $expectedAfter,
    ): void {
        $scanner = new class {
            use FlowCollectionParserTrait;

            /**
             * @return array{0: string, 1: null|YamlReference, 2: string}
             */
            public function padding(YamlReference $padding): array
            {
                return $this->splitClosingPadding($padding);
            }
        };
        [$before, $comment, $after] = $scanner->padding($this->createYaml($yaml, setLength: true));

        $this->assertSame(
            $expectedBefore,
            $before,
            'The whitespace in front of the closing comment should be cut off first.',
        );
        $this->assertSame(
            $expectedComment,
            $comment === null ? null : (string) $comment,
            'The comment lines themselves should be handed over as a region of their own.',
        );
        $this->assertSame($expectedAfter, $after, 'What follows them is the padding in front of the closer.');
    }

    /**
     * @return iterable<string, array{
     *     yaml: string,
     *     expectedBefore: string,
     *     expectedComment: null|string,
     *     expectedAfter: string,
     * }>
     */
    public static function provideSplitClosingPaddingCases(): iterable
    {
        yield 'no comment at all' => [
            'yaml' => '   ',
            'expectedBefore' => '',
            'expectedComment' => null,
            'expectedAfter' => '   ',
        ];

        yield 'no padding at all' => [
            'yaml' => '',
            'expectedBefore' => '',
            'expectedComment' => null,
            'expectedAfter' => '',
        ];

        yield 'a comment trailing the last entry line' => [
            'yaml' => " # c\n",
            'expectedBefore' => '',
            'expectedComment' => " # c\n",
            'expectedAfter' => '',
        ];

        yield 'a comment on a line of its own' => [
            'yaml' => "\n  # c\n  ",
            'expectedBefore' => "\n",
            'expectedComment' => "  # c\n",
            'expectedAfter' => '  ',
        ];

        yield 'a run of comment lines' => [
            'yaml' => "\n # a\n # b\n  ",
            'expectedBefore' => "\n",
            'expectedComment' => " # a\n # b\n",
            'expectedAfter' => '  ',
        ];

        yield 'several blank lines in front of the comment' => [
            'yaml' => "\n\n  # c\n",
            'expectedBefore' => "\n\n",
            'expectedComment' => "  # c\n",
            'expectedAfter' => '',
        ];

        yield 'several blank lines behind the comment' => [
            'yaml' => "\n # c\n\n  ",
            'expectedBefore' => "\n",
            'expectedComment' => " # c\n",
            'expectedAfter' => "\n  ",
        ];

        yield 'a blank line inside the comment run belongs to it' => [
            'yaml' => "\n # a\n\n # b\n",
            'expectedBefore' => "\n",
            'expectedComment' => " # a\n\n # b\n",
            'expectedAfter' => '',
        ];
    }

    #[DataProvider('provideHasContentCases')]
    public function testHasContent(string $yaml, bool $expectedHasContent): void
    {
        $scanner = new class {
            use FlowCollectionParserTrait;

            public function content(YamlReference $yaml): bool
            {
                return $this->hasContent($yaml);
            }
        };
        $this->assertSame(
            $expectedHasContent,
            $scanner->content($this->createYaml($yaml, setLength: true)),
            'Whitespace and comments are no content.',
        );
    }

    /**
     * @return iterable<string, array{yaml: string, expectedHasContent: bool}>
     */
    public static function provideHasContentCases(): iterable
    {
        yield 'an entry' => [
            'yaml' => '1',
            'expectedHasContent' => true,
        ];

        yield 'nothing at all' => [
            'yaml' => '',
            'expectedHasContent' => false,
        ];

        yield 'whitespace only' => [
            'yaml' => " \n  ",
            'expectedHasContent' => false,
        ];

        yield 'a comment only' => [
            'yaml' => " # c\n",
            'expectedHasContent' => false,
        ];

        yield 'a comment behind an entry' => [
            'yaml' => '1 # c',
            'expectedHasContent' => true,
        ];
    }

    public function testGuardNothingFollowsCloserAcceptsWhitespaceAndComments(): void
    {
        $scanner = new class {
            use FlowCollectionParserTrait;

            public function guard(YamlReference $behind, YamlReference $yaml): void
            {
                $this->guardNothingFollowsCloser($behind, $yaml);
            }
        };
        $yaml = $this->createYaml(" # c\n", setLength: true);

        $scanner->guard($yaml, $yaml);

        $this->expectNotToPerformAssertions();
    }

    public function testGuardNothingFollowsCloserThrowsOnAnythingElse(): void
    {
        $scanner = new class {
            use FlowCollectionParserTrait;

            public function guard(YamlReference $behind, YamlReference $yaml): void
            {
                $this->guardNothingFollowsCloser($behind, $yaml);
            }
        };
        $yaml = $this->createYaml(' junk', setLength: true);

        $this->expectException(ParserException::class);
        $this->expectExceptionMessageIs(<<<'MESSAGE'
            Can not parse flow collection. "junk" follows its closing bracket.
            """
             junk"""
            MESSAGE);

        $scanner->guard($yaml, $yaml);
    }

    #[DataProvider('provideColumnOfCases')]
    public function testColumnOf(
        string $yaml,
        int $offset,
        int $firstLineColumn,
        int $expectedColumn,
        int $start = 0,
    ): void {
        $scanner = new class {
            use FlowCollectionParserTrait;

            public function column(YamlReference $yaml, int $offset, int $firstLineColumn): int
            {
                return $this->columnOf($yaml, $offset, $firstLineColumn);
            }
        };
        $this->assertSame(
            $expectedColumn,
            $scanner->column(
                new YamlReference(new YamlDataHolder($yaml), $start, \strlen($yaml) - $start),
                $offset,
                $firstLineColumn,
            ),
            'An offset on the first line counts from where that line begins, every other one from its own.',
        );
    }

    /**
     * @return iterable<string, array{
     *     yaml: string,
     *     offset: int,
     *     firstLineColumn: int,
     *     expectedColumn: int,
     *     start?: int,
     * }>
     */
    public static function provideColumnOfCases(): iterable
    {
        yield 'the beginning of a region that starts a line' => [
            'yaml' => '[1, 2]',
            'offset' => 0,
            'firstLineColumn' => 0,
            'expectedColumn' => 0,
        ];

        yield 'a region that starts behind a key' => [
            'yaml' => '[1, 2]',
            'offset' => 4,
            'firstLineColumn' => 3,
            'expectedColumn' => 7,
        ];

        yield 'an offset on a later line counts from that line' => [
            'yaml' => "[\n  1,\n]",
            'offset' => 4,
            'firstLineColumn' => 3,
            'expectedColumn' => 2,
        ];

        yield 'a region that is a window into a longer document' => [
            'yaml' => 'k: [1, 2]',
            'offset' => 7,
            'firstLineColumn' => 3,
            'expectedColumn' => 7,
            'start' => 3,
        ];
    }
}
