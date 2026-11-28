<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\NodeParser;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Enum\ChompingIndicator;
use YamlSurgeon\Enum\StringType;
use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Format\StringFormat;
use YamlSurgeon\Node\LineComment;
use YamlSurgeon\Node\Tag;
use YamlSurgeon\Node\TrailingComment;
use YamlSurgeon\Node\YamlString;
use YamlSurgeon\NodeParser\AbstractNodeParser;
use YamlSurgeon\NodeParser\DefaultPriority;
use YamlSurgeon\NodeParser\NodeParserInterface;
use YamlSurgeon\NodeParser\YamlStringParser;
use YamlSurgeon\YamlDataHolder;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversClass(YamlStringParser::class)]
#[UsesClass(LineComment::class)]
#[UsesClass(TrailingComment::class)]
#[UsesClass(StringFormat::class)]
#[UsesClass(ParserException::class)]
#[UsesClass(YamlDataHolder::class)]
#[UsesClass(YamlReference::class)]
#[UsesClass(YamlString::class)]
final class YamlStringParserTest extends TestCase
{
    use CreateYamlTrait;

    public function testImplementsNodeParserInterface(): void
    {
        $parser = new YamlStringParser();

        $this->assertInstanceOf(NodeParserInterface::class, $parser);
    }

    public function testGetPriority(): void
    {
        $this->assertSame(DefaultPriority::STRING_PARSER, new YamlStringParser()->getPriority());
    }

    public function testSupports(): void
    {
        $parser = new YamlStringParser();

        $this->assertTrue(
            $parser->supports($this->createYaml('foo')),
            'Scalar value should be interpreted as string',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml("foo\n")),
            'Scalar value with an ending newline should be interpreted as string',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml('This is a string')),
            'String with spaces should be interpreted as a string',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml("This is a string\n")),
            'String with spaces and an ending newline should be interpreted as a string',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml('  This is a string')),
            'String with leading spaces should be interpreted as a string',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml('foo: bar\n')),
            'YAML `key: value` pairs should not be interpreted as strings',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml('- value')),
            'YAML sequence `- value` items should not be interpreted as strings',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml('  - value')),
            'YAML sequence `- value` items with leading space should not be interpreted as strings',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml("-\tvalue")),
            'YAML sequence items separated by a tab should not be interpreted as strings',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml('? value')),
            'An explicit key indicator opens a complex mapping and should not be interpreted as a string.',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml('  ? value')),
            'An indented explicit key indicator should not be interpreted as a string either.',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml("?\tvalue")),
            'A tab does not stand in for the space after a question mark, so this stays a string, same as symfony.',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml('?')),
            'A lone question mark is a plain scalar.',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml('?value')),
            'A question mark glued to the value is part of the string.',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml('value ? value')),
            'A question mark inside a string does not open a complex mapping.',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml('')),
            'An empty value the null parser leaves, as behind an unclaimed tag, should be a string.',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml('foo:')),
            'A key without a value should not be interpreted as a string.',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml('a:b')),
            'A colon glued to the following character does not open a mapping, so `a:b` is a string.',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml('a:b:c')),
            'Any number of glued colons stays a string.',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml('http://example.com')),
            'A URL is a string, not a mapping.',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml('"foo: bar"')),
            'A fully double quoted line is a string, even though it contains `key: value`.',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml("'foo: bar'")),
            'A fully single quoted line is a string, even though it contains `key: value`.',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml('"foo: \" bar"')),
            'An escaped double quote does not end a double quoted string.',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml("'foo: '' bar'")),
            'An escaped single quote does not end a single quoted string.',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml('"foo: bar" baz: qux')),
            'A quoted key followed by more content is a mapping, not a string.',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml('"foo: bar')),
            'A double quote that does not close on the line holds the rest of it, its colon included.',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml("'foo:")),
            'A single quote that does not close on the line holds the rest of it, its colon included.',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml('"foo\": bar')),
            'An escaped double quote closes nothing, so the colon behind it stays inside the scalar.',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml("'foo'': bar")),
            'A doubled single quote closes nothing, so the colon behind it stays inside the scalar.',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml(':')),
            'A colon with no key in front of it is the scalar ":".',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml(': v')),
            'A missing key leaves the scalar ": v".',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml('::')),
            'Only the colon that opens the line belongs to the scalar, so a second one is a mapping colon.',
        );

        $this->assertFalse(
            $parser->supports($this->createYaml(':: v')),
            'The second colon is a mapping colon here as well, which makes the line a mapping.',
        );

        $this->assertTrue(
            $parser->supports($this->createYaml(':a')),
            'A colon that is followed by content is an ordinary character.',
        );
    }

    public function testSupportsDoesNotExhaustTheBacktrackLimit(): void
    {
        $parser = new YamlStringParser();

        // A mapping line is the worst case for this parser, because the parser has to reject it. An earlier pattern
        // took exponential time doing so and aborted on pcre.backtrack_limit from a key length of 13 onwards.
        // preg_match() returns false then, which `=== 1` silently reads as "not a string".
        $this->assertFalse(
            $parser->supports($this->createYaml(str_repeat('a', 1000).': value')),
            'A long mapping line should not be interpreted as a string.',
        );

        $this->assertSame(
            PREG_NO_ERROR,
            preg_last_error(),
            'Detecting a long mapping line should not run into a PCRE error.',
        );
    }

    #[DataProvider('provideSupportsALongLineCases')]
    public function testSupportsALongLine(string $yaml): void
    {
        $this->assertTrue(
            new YamlStringParser()->supports($this->createYaml($yaml)),
            'A long line should be interpreted as a string.',
        );
        $this->assertSame(PREG_NO_ERROR, preg_last_error(), 'Detecting a long line should not run into a PCRE error.');
    }

    /**
     * @return iterable<string, array{yaml: string}>
     */
    public static function provideSupportsALongLineCases(): iterable
    {
        yield 'a plain scalar' => [
            'yaml' => str_repeat('a', 100_000),
        ];

        yield 'a plain scalar with colons' => [
            'yaml' => str_repeat('a:b ', 25_000),
        ];

        yield 'a double-quoted scalar with escapes' => [
            'yaml' => '"'.str_repeat('a\"', 50_000).'"',
        ];

        yield 'a single-quoted scalar with escapes' => [
            'yaml' => "'".str_repeat("a''", 50_000)."'",
        ];
    }

    public function testWillReturn(): void
    {
        $this->assertSame(YamlString::class, new YamlStringParser()->willReturn());
    }

    public function testParsesUnclaimedTags(): void
    {
        $this->assertTrue(
            new YamlStringParser()->parsesUnclaimedTags(),
            'A scalar behind an unclaimed tag should be read as a string.',
        );
    }

    #[DataProvider('provideParseCases')]
    public function testParse(string $yaml, string $expectedData): void
    {
        $parser = new YamlStringParser();

        $yamlReference = $this->createYaml($yaml);
        $this->assertTrue($parser->supports($yamlReference), 'String parser should support the given YAML.');

        $stringNode = $parser->parse($yamlReference);

        $this->assertInstanceOf(YamlString::class, $stringNode);
        $this->assertSame($expectedData, $stringNode->data, 'String parser should parse the yaml correctly.');
    }

    /**
     * @return iterable<string, array{yaml: string, expectedData: string}>
     */
    public static function provideParseCases(): iterable
    {
        yield 'plain scalar' => [
            'yaml' => 'foo',
            'expectedData' => 'foo',
        ];

        yield 'plain scalar spanning lines' => [
            'yaml' => "This is a multiline string\nwith a newline\n",
            'expectedData' => 'This is a multiline string with a newline',
        ];

        yield 'double-quoted scalar' => [
            'yaml' => '"foo"',
            'expectedData' => 'foo',
        ];

        yield 'double-quoted scalar with a line break behind it' => [
            'yaml' => "\"foo\"\n",
            'expectedData' => 'foo',
        ];

        yield 'double-quoted scalar with an escaped line feed between two words' => [
            'yaml' => '"This is a multiline string\nwith a newline"',
            'expectedData' => "This is a multiline string\nwith a newline",
        ];

        yield 'single-quoted scalar' => [
            'yaml' => "'foo'",
            'expectedData' => 'foo',
        ];

        yield 'single-quoted scalar with a line break behind it' => [
            'yaml' => "'foo'\n",
            'expectedData' => 'foo',
        ];

        yield 'backslash and n in a single-quoted scalar' => [
            'yaml' => "'This is a multiline string\\nwith a newline'",
            'expectedData' => 'This is a multiline string\nwith a newline',
        ];

        yield 'two single quotes inside a single-quoted scalar' => [
            'yaml' => "'it''s'",
            'expectedData' => "it's",
        ];

        yield 'single-quoted scalar holding one single quote' => [
            'yaml' => "''''",
            'expectedData' => "'",
        ];

        yield 'empty single-quoted scalar' => [
            'yaml' => "''",
            'expectedData' => '',
        ];

        yield 'backslashes in a single-quoted scalar' => [
            'yaml' => "'C:\\path\\to'",
            'expectedData' => 'C:\path\to',
        ];

        yield 'two backslashes in a row in a single-quoted scalar' => [
            'yaml' => "'a\\\\b'",
            'expectedData' => 'a\\\b',
        ];

        yield 'escaped null' => [
            'yaml' => '"a\0b"',
            'expectedData' => "a\0b",
        ];

        yield 'escaped bell' => [
            'yaml' => '"a\ab"',
            'expectedData' => "a\x07b",
        ];

        yield 'escaped backspace' => [
            'yaml' => '"a\bb"',
            'expectedData' => "a\x08b",
        ];

        yield 'escaped tab' => [
            'yaml' => '"a\tb"',
            'expectedData' => "a\tb",
        ];

        yield 'backslash in front of a tab character' => [
            'yaml' => "\"a\\\tb\"",
            'expectedData' => "a\tb",
        ];

        yield 'escaped line feed' => [
            'yaml' => '"a\nb"',
            'expectedData' => "a\nb",
        ];

        yield 'escaped vertical tab' => [
            'yaml' => '"a\vb"',
            'expectedData' => "a\x0Bb",
        ];

        yield 'escaped form feed' => [
            'yaml' => '"a\fb"',
            'expectedData' => "a\x0Cb",
        ];

        yield 'escaped carriage return' => [
            'yaml' => '"a\rb"',
            'expectedData' => "a\rb",
        ];

        yield 'escaped escape character' => [
            'yaml' => '"a\eb"',
            'expectedData' => "a\x1Bb",
        ];

        yield 'escaped space' => [
            'yaml' => '"a\ b"',
            'expectedData' => 'a b',
        ];

        yield 'escaped double quote' => [
            'yaml' => '"a\"b"',
            'expectedData' => 'a"b',
        ];

        yield 'escaped slash' => [
            'yaml' => '"a\/b"',
            'expectedData' => 'a/b',
        ];

        yield 'escaped backslash' => [
            'yaml' => '"a\\\b"',
            'expectedData' => 'a\b',
        ];

        yield 'escaped next line' => [
            'yaml' => '"a\Nb"',
            'expectedData' => "a\u{0085}b",
        ];

        yield 'escaped non-breaking space' => [
            'yaml' => '"a\_b"',
            'expectedData' => "a\u{00A0}b",
        ];

        yield 'escaped line separator' => [
            'yaml' => '"a\Lb"',
            'expectedData' => "a\u{2028}b",
        ];

        yield 'escaped paragraph separator' => [
            'yaml' => '"a\Pb"',
            'expectedData' => "a\u{2029}b",
        ];

        yield 'escaped 8-bit character' => [
            'yaml' => '"a\x41b"',
            'expectedData' => 'aAb',
        ];

        yield 'escaped 16-bit character' => [
            'yaml' => '"a\u00e4b"',
            'expectedData' => "a\u{00E4}b",
        ];

        yield 'character outside ASCII without an escape' => [
            'yaml' => '"aäb"',
            'expectedData' => "a\u{00E4}b",
        ];

        yield 'escaped 32-bit character' => [
            'yaml' => '"a\U0001F600b"',
            'expectedData' => "a\u{1F600}b",
        ];

        yield 'last character in front of the surrogates' => [
            'yaml' => '"a\uD7FFb"',
            'expectedData' => "a\u{D7FF}b",
        ];

        yield 'first character behind the surrogates' => [
            'yaml' => '"a\uE000b"',
            'expectedData' => "a\u{E000}b",
        ];

        yield 'last character of unicode' => [
            'yaml' => '"a\U0010FFFFb"',
            'expectedData' => "a\u{10FFFF}b",
        ];

        yield 'surrogate pair' => [
            'yaml' => '"a\ud83d\ude00b"',
            'expectedData' => "a\u{1F600}b",
        ];

        yield 'first surrogate pair' => [
            'yaml' => '"a\uD800\uDC00b"',
            'expectedData' => "a\u{10000}b",
        ];

        yield 'last surrogate pair' => [
            'yaml' => '"a\uDBFF\uDFFFb"',
            'expectedData' => "a\u{10FFFF}b",
        ];

        yield 'surrogate pair in mixed case' => [
            'yaml' => '"a\uD83D\ude00b"',
            'expectedData' => "a\u{1F600}b",
        ];

        yield 'plain scalar ending in a block scalar indicator' => [
            'yaml' => 'b |',
            'expectedData' => 'b |',
        ];

        yield 'plain scalar holding quotes' => [
            'yaml' => 'a\'b"',
            'expectedData' => 'a\'b"',
        ];
    }

    #[DataProvider('provideParseThrowsOnUnusableEscapeSequenceCases')]
    public function testParseThrowsOnUnusableEscapeSequence(string $yaml, string $expectedMessage): void
    {
        $parser = new YamlStringParser();

        $this->expectException(ParserException::class);
        $this->expectExceptionMessageIs($expectedMessage);

        $parser->parse($this->createYaml($yaml));
    }

    /**
     * @return iterable<string, array{yaml: string, expectedMessage: string}>
     */
    public static function provideParseThrowsOnUnusableEscapeSequenceCases(): iterable
    {
        yield 'unknown escape character' => [
            'yaml' => '"a\qb"',
            'expectedMessage' => 'Can not parse string. Found unknown escape character "\q".',
        ];

        // `\'` is an escape in neither quoting style, however common the habit is
        yield 'escaped single quote' => [
            'yaml' => '"a\\\'b"',
            'expectedMessage' => 'Can not parse string. Found unknown escape character "\\\'".',
        ];

        // C has octal escapes, YAML does not, so only the leading `\1` is read as a sequence
        yield 'c style octal escape' => [
            'yaml' => '"a\101b"',
            'expectedMessage' => 'Can not parse string. Found unknown escape character "\1".',
        ];

        yield 'first surrogate' => [
            'yaml' => '"a\uD800b"',
            'expectedMessage' => 'Can not parse string. Escape sequence "\uD800" is not a valid unicode code point.',
        ];

        yield 'last surrogate' => [
            'yaml' => '"a\uDFFFb"',
            'expectedMessage' => 'Can not parse string. Escape sequence "\uDFFF" is not a valid unicode code point.',
        ];

        yield 'high surrogate alone' => [
            'yaml' => '"a\uDBFFb"',
            'expectedMessage' => 'Can not parse string. Escape sequence "\uDBFF" is not a valid unicode code point.',
        ];

        yield 'low surrogate alone' => [
            'yaml' => '"a\uDC00b"',
            'expectedMessage' => 'Can not parse string. Escape sequence "\uDC00" is not a valid unicode code point.',
        ];

        yield 'low surrogate in front of a high surrogate' => [
            'yaml' => '"a\uDE00\uD83Db"',
            'expectedMessage' => 'Can not parse string. Escape sequence "\uDE00" is not a valid unicode code point.',
        ];

        yield 'high surrogate in front of a high surrogate' => [
            'yaml' => '"a\uD83D\uDBFFb"',
            'expectedMessage' => 'Can not parse string. Escape sequence "\uD83D" is not a valid unicode code point.',
        ];

        yield 'high surrogate in front of a code point outside the surrogates' => [
            'yaml' => '"a\uD83D\u0041b"',
            'expectedMessage' => 'Can not parse string. Escape sequence "\uD83D" is not a valid unicode code point.',
        ];

        yield 'high surrogate in front of a low surrogate written as \U' => [
            'yaml' => '"a\uD83D\U0000DE00b"',
            'expectedMessage' => 'Can not parse string. Escape sequence "\uD83D" is not a valid unicode code point.',
        ];

        yield 'high surrogate at the end of the scalar' => [
            'yaml' => '"a\uD83D"',
            'expectedMessage' => 'Can not parse string. Escape sequence "\uD83D" is not a valid unicode code point.',
        ];

        yield 'first code point past U+10FFFF' => [
            'yaml' => '"a\U00110000b"',
            'expectedMessage' => 'Can not parse string.'
                .' Escape sequence "\U00110000" is not a valid unicode code point.',
        ];

        yield 'invalid utf-8 in the scalar' => [
            'yaml' => "\"a\xFFb\"",
            'expectedMessage' => 'Can not parse string. It is not valid UTF-8.',
        ];
    }

    public function testParseKeepsTheBlankLinesInFrontOfItsCommentLines(): void
    {
        $stringNode = new YamlStringParser()->parse($this->createYaml("\n# c\nfoo\n", setLength: true));

        $this->assertInstanceOf(YamlString::class, $stringNode);
        $this->assertSame(
            [0 => 1],
            $stringNode->lineComment?->blankLines,
            'The comment lines the scalar reads itself should keep the blank line in front of them.',
        );
    }

    /**
     * @param array{text: string, indentation: int, leadingSpaces: int}  $expectedLineComment
     * @param array{text: string, spacesBefore: int, leadingSpaces: int} $expectedTrailingComment
     */
    #[DataProvider('provideParseReadsTheCommentsCases')]
    public function testParseReadsTheComments(
        string $yaml,
        string $expectedData,
        ?array $expectedLineComment,
        ?array $expectedTrailingComment,
    ): void {
        $stringNode = new YamlStringParser()->parse($this->createYaml($yaml, setLength: true));

        $this->assertInstanceOf(YamlString::class, $stringNode);
        $this->assertSame($expectedData, $stringNode->data, 'The comments should not end up in the value.');
        $this->assertSame(
            $expectedLineComment,
            $this->readComment($stringNode->lineComment),
            'The comment lines in front of the scalar should be read.',
        );
        $this->assertSame(
            $expectedTrailingComment,
            $this->readComment($stringNode->trailingComment),
            'The comment behind the scalar should be read.',
        );
    }

    /**
     * @return iterable<string, array{
     *     yaml: string,
     *     expectedData: string,
     *     expectedLineComment: null|array{text: string, indentation: int, leadingSpaces: int},
     *     expectedTrailingComment: null|array{text: string, spacesBefore: int, leadingSpaces: int},
     * }>
     */
    public static function provideParseReadsTheCommentsCases(): iterable
    {
        yield 'no comments' => [
            'yaml' => 'foo',
            'expectedData' => 'foo',
            'expectedLineComment' => null,
            'expectedTrailingComment' => null,
        ];

        yield 'a line comment' => [
            'yaml' => <<<'YAML'
                # A comment
                foo

                YAML,
            'expectedData' => 'foo',
            'expectedLineComment' => ['text' => 'A comment', 'indentation' => 0, 'leadingSpaces' => 1],
            'expectedTrailingComment' => null,
        ];

        yield 'a trailing comment' => [
            'yaml' => "foo # A comment\n",
            'expectedData' => 'foo',
            'expectedLineComment' => null,
            'expectedTrailingComment' => ['text' => 'A comment', 'spacesBefore' => 1, 'leadingSpaces' => 1],
        ];

        yield 'both comments' => [
            'yaml' => <<<'YAML'
                # Above
                foo  # Behind

                YAML,
            'expectedData' => 'foo',
            'expectedLineComment' => ['text' => 'Above', 'indentation' => 0, 'leadingSpaces' => 1],
            'expectedTrailingComment' => ['text' => 'Behind', 'spacesBefore' => 2, 'leadingSpaces' => 1],
        ];

        yield 'a comment line below the scalar, which trails it with one space' => [
            'yaml' => <<<'YAML'
                foo
                # Below

                YAML,
            'expectedData' => 'foo',
            'expectedLineComment' => null,
            'expectedTrailingComment' => ['text' => 'Below', 'spacesBefore' => 1, 'leadingSpaces' => 1],
        ];

        yield 'a quoted scalar keeps its number sign' => [
            'yaml' => '"a # b"',
            'expectedData' => 'a # b',
            'expectedLineComment' => null,
            'expectedTrailingComment' => null,
        ];

        yield 'a quoted scalar with a comment behind it' => [
            'yaml' => '"a # b" # A comment',
            'expectedData' => 'a # b',
            'expectedLineComment' => null,
            'expectedTrailingComment' => ['text' => 'A comment', 'spacesBefore' => 1, 'leadingSpaces' => 1],
        ];

        yield 'a long double-quoted scalar with a comment behind it' => [
            'yaml' => '"'.str_repeat('a # \"', 20_000).'" # A comment',
            'expectedData' => str_repeat('a # "', 20_000),
            'expectedLineComment' => null,
            'expectedTrailingComment' => ['text' => 'A comment', 'spacesBefore' => 1, 'leadingSpaces' => 1],
        ];

        yield 'a long single-quoted scalar with a comment behind it' => [
            'yaml' => "'".str_repeat("a # ''", 20_000)."' # A comment",
            'expectedData' => str_repeat("a # '", 20_000),
            'expectedLineComment' => null,
            'expectedTrailingComment' => ['text' => 'A comment', 'spacesBefore' => 1, 'leadingSpaces' => 1],
        ];
    }

    #[DataProvider('provideParseReadsABlockScalarCases')]
    public function testParseReadsABlockScalar(string $yaml, string $expectedData): void
    {
        $stringNode = new YamlStringParser()->parse($this->createYaml($yaml, setLength: true));

        $this->assertInstanceOf(YamlString::class, $stringNode);
        $this->assertSame($expectedData, $stringNode->data, 'The block scalar should resolve to its body text.');
    }

    /**
     * @return iterable<string, array{yaml: string, expectedData: string}>
     */
    public static function provideParseReadsABlockScalarCases(): iterable
    {
        yield 'literal keeps its line breaks' => [
            'yaml' => <<<'YAML'
                |
                  line1
                  line2

                YAML,
            'expectedData' => "line1\nline2\n",
        ];

        yield 'folded turns its line breaks into spaces' => [
            'yaml' => <<<'YAML'
                >
                  line1
                  line2

                YAML,
            'expectedData' => "line1 line2\n",
        ];

        yield 'literal that strips' => [
            'yaml' => "|-\n  x\n",
            'expectedData' => 'x',
        ];

        yield 'literal that keeps' => [
            'yaml' => "|+\n  x\n\n",
            'expectedData' => "x\n\n",
        ];

        yield 'folded that strips' => [
            'yaml' => ">-\n  x\n  y\n",
            'expectedData' => 'x y',
        ];

        yield 'folded that keeps' => [
            'yaml' => ">+\n  x\n\n",
            'expectedData' => "x\n\n",
        ];

        yield 'clipping drops all but one trailing line break' => [
            'yaml' => "|\n  x\n\n\n",
            'expectedData' => "x\n",
        ];

        yield 'an indentation indicator keeps the spaces beyond it' => [
            'yaml' => "|2\n   x\n",
            'expectedData' => " x\n",
        ];

        yield 'indentation indicator ahead of the chomping indicator' => [
            'yaml' => "|2-\n   x\n",
            'expectedData' => ' x',
        ];

        yield 'chomping indicator ahead of the indentation indicator' => [
            'yaml' => "|-2\n   x\n",
            'expectedData' => ' x',
        ];

        yield 'a zero indentation indicator detects the indentation, same as Symfony' => [
            'yaml' => "|0\n  x\n",
            'expectedData' => "x\n",
        ];

        yield 'an empty body' => [
            'yaml' => "|\n",
            'expectedData' => '',
        ];

        yield 'a header without a line break behind it' => [
            'yaml' => '|',
            'expectedData' => '',
        ];

        yield 'a body without a line break behind it' => [
            'yaml' => "|\n  x",
            'expectedData' => 'x',
        ];

        yield 'a blank line inside the body' => [
            'yaml' => "|\n  x\n\n  y\n",
            'expectedData' => "x\n\ny\n",
        ];

        yield 'a blank line ahead of the first body line' => [
            'yaml' => "|\n\n  x\n",
            'expectedData' => "\nx\n",
        ];

        yield 'a blank line longer than the indentation keeps the spaces beyond it' => [
            'yaml' => "|\n  x\n    \n  y\n",
            'expectedData' => "x\n  \ny\n",
        ];

        yield 'a deeper indented body line keeps its extra indentation' => [
            'yaml' => "|\n  x\n    y\n",
            'expectedData' => "x\n  y\n",
        ];

        yield 'a body line that looks like a comment is body text' => [
            'yaml' => "|\n  # not a comment\n  x\n",
            'expectedData' => "# not a comment\nx\n",
        ];

        yield 'folded keeps the line break of a deeper indented line' => [
            'yaml' => ">\n  x\n   y\n  z\n",
            'expectedData' => "x\n y\nz\n",
        ];

        yield 'folded keeps the line break of a deeper indented line in front of a blank line' => [
            'yaml' => ">\n  x\n   y\n\n  z\n",
            'expectedData' => "x\n y\n\nz\n",
        ];

        yield 'folded starts with a deeper indented first line' => [
            'yaml' => ">2\n   x\n  y\n",
            'expectedData' => " x\ny\n",
        ];

        yield 'folded starts with a blank line in front of a deeper indented first line' => [
            'yaml' => ">2\n\n   x\n",
            'expectedData' => "\n x\n",
        ];

        yield 'a line of spaces longer than the indentation indicator is body text' => [
            'yaml' => "|2\n   \n  x\n",
            'expectedData' => " \nx\n",
        ];

        yield 'a folded line of spaces longer than the indentation indicator is body text' => [
            'yaml' => ">2\n   \n  x\n",
            'expectedData' => " \nx\n",
        ];

        yield 'folded turns a blank line into a line break' => [
            'yaml' => ">\n  x\n\n  y\n",
            'expectedData' => "x\ny\n",
        ];

        yield 'a folded empty body reads like a literal one' => [
            'yaml' => ">\n",
            'expectedData' => '',
        ];

        yield 'a folded empty body gains no line break from keeping them' => [
            'yaml' => ">+\n",
            'expectedData' => '',
        ];

        yield 'a folded body of nothing but blank lines breaks between them, not per line' => [
            'yaml' => ">+\n\n\n",
            'expectedData' => "\n\n",
        ];

        yield 'a header behind its own indentation' => [
            'yaml' => "  |\n  x\n",
            'expectedData' => "x\n",
        ];

        yield 'a body line of fewer spaces than the indentation is a blank line' => [
            'yaml' => "|\n  x\n \n  y\n",
            'expectedData' => "x\n\ny\n",
        ];

        yield 'a CRLF line ending resolves to a plain line break' => [
            'yaml' => "|\r\n  x\r\n",
            'expectedData' => "x\n",
        ];
    }

    /**
     * @param array{text: string, spacesBefore: int, leadingSpaces: int} $expectedTrailingComment
     */
    #[DataProvider('provideParseReadsTheHeaderCommentOfABlockScalarCases')]
    public function testParseReadsTheHeaderCommentOfABlockScalar(
        string $yaml,
        string $expectedData,
        array $expectedTrailingComment,
    ): void {
        $stringNode = new YamlStringParser()->parse($this->createYaml($yaml, setLength: true));

        $this->assertInstanceOf(YamlString::class, $stringNode);
        $this->assertSame($expectedData, $stringNode->data, 'The header comment should not end up in the value.');
        $this->assertSame(
            $expectedTrailingComment,
            $this->readComment($stringNode->trailingComment),
            'The comment behind the header should be read.',
        );
    }

    /**
     * @return iterable<string, array{
     *     yaml: string,
     *     expectedData: string,
     *     expectedTrailingComment: array{text: string, spacesBefore: int, leadingSpaces: int}
     * }>
     */
    public static function provideParseReadsTheHeaderCommentOfABlockScalarCases(): iterable
    {
        yield 'a comment behind the header' => [
            'yaml' => "| # A comment\n  x\n",
            'expectedData' => "x\n",
            'expectedTrailingComment' => ['text' => 'A comment', 'spacesBefore' => 1, 'leadingSpaces' => 1],
        ];

        yield 'a body line whose number sign sits in the header comment column stays body text' => [
            'yaml' => "|   # A comment\n       # body\n",
            'expectedData' => "# body\n",
            'expectedTrailingComment' => ['text' => 'A comment', 'spacesBefore' => 3, 'leadingSpaces' => 1],
        ];
    }

    #[DataProvider('provideParseRecordsTheBlockScalarHeaderCases')]
    public function testParseRecordsTheBlockScalarHeader(
        string $yaml,
        StringType $expectedType,
        ?ChompingIndicator $expectedChomping,
        ?int $expectedIndentationIndicator,
        bool $expectedChompingBeforeIndentation,
        ?int $expectedBodyIndentation,
    ): void {
        $stringNode = new YamlStringParser()->parse($this->createYaml($yaml, setLength: true));

        $this->assertInstanceOf(YamlString::class, $stringNode);
        $this->assertSame($expectedType, $stringNode->format->type, 'The style should be recorded.');
        $this->assertSame(
            $expectedChomping,
            $stringNode->format->chomping,
            'The chomping indicator should be recorded.',
        );
        $this->assertSame(
            $expectedIndentationIndicator,
            $stringNode->format->indentationIndicator,
            'The indentation indicator should be recorded.',
        );
        $this->assertSame(
            $expectedChompingBeforeIndentation,
            $stringNode->format->chompingBeforeIndentation,
            'The order the two indicators were written in should be recorded.',
        );
        $this->assertSame(
            $expectedBodyIndentation,
            $stringNode->format->bodyIndentation,
            'The indentation the body was written with should be recorded.',
        );
        $this->assertFalse($stringNode->wasChanged, 'A freshly parsed string is not changed.');
    }

    /**
     * @return iterable<string, array{
     *     yaml: string,
     *     expectedType: StringType,
     *     expectedChomping: null|ChompingIndicator,
     *     expectedIndentationIndicator: null|int,
     *     expectedChompingBeforeIndentation: bool,
     *     expectedBodyIndentation: null|int
     * }>
     */
    public static function provideParseRecordsTheBlockScalarHeaderCases(): iterable
    {
        yield 'plain' => [
            'yaml' => 'foo',
            'expectedType' => StringType::PLAIN,
            'expectedChomping' => null,
            'expectedIndentationIndicator' => null,
            'expectedChompingBeforeIndentation' => false,
            'expectedBodyIndentation' => null,
        ];

        yield 'single quoted' => [
            'yaml' => "'foo'",
            'expectedType' => StringType::SINGLE_QUOTED,
            'expectedChomping' => null,
            'expectedIndentationIndicator' => null,
            'expectedChompingBeforeIndentation' => false,
            'expectedBodyIndentation' => null,
        ];

        yield 'double quoted' => [
            'yaml' => '"foo"',
            'expectedType' => StringType::DOUBLE_QUOTED,
            'expectedChomping' => null,
            'expectedIndentationIndicator' => null,
            'expectedChompingBeforeIndentation' => false,
            'expectedBodyIndentation' => null,
        ];

        yield 'a plain scalar that merely ends in an indicator' => [
            'yaml' => 'b |',
            'expectedType' => StringType::PLAIN,
            'expectedChomping' => null,
            'expectedIndentationIndicator' => null,
            'expectedChompingBeforeIndentation' => false,
            'expectedBodyIndentation' => null,
        ];

        yield 'literal' => [
            'yaml' => "|\n  x\n",
            'expectedType' => StringType::LITERAL,
            'expectedChomping' => ChompingIndicator::CLIP,
            'expectedIndentationIndicator' => null,
            'expectedChompingBeforeIndentation' => false,
            'expectedBodyIndentation' => 2,
        ];

        yield 'folded that strips' => [
            'yaml' => ">-\n  x\n",
            'expectedType' => StringType::FOLDED,
            'expectedChomping' => ChompingIndicator::STRIP,
            'expectedIndentationIndicator' => null,
            'expectedChompingBeforeIndentation' => false,
            'expectedBodyIndentation' => 2,
        ];

        yield 'literal that keeps' => [
            'yaml' => "|+\n  x\n",
            'expectedType' => StringType::LITERAL,
            'expectedChomping' => ChompingIndicator::KEEP,
            'expectedIndentationIndicator' => null,
            'expectedChompingBeforeIndentation' => false,
            'expectedBodyIndentation' => 2,
        ];

        yield 'an indentation indicator alone writes no order' => [
            'yaml' => "|2\n   x\n",
            'expectedType' => StringType::LITERAL,
            'expectedChomping' => ChompingIndicator::CLIP,
            'expectedIndentationIndicator' => 2,
            'expectedChompingBeforeIndentation' => false,
            'expectedBodyIndentation' => 2,
        ];

        yield 'a zero indentation indicator is recorded as written' => [
            'yaml' => "|0\n  x\n",
            'expectedType' => StringType::LITERAL,
            'expectedChomping' => ChompingIndicator::CLIP,
            'expectedIndentationIndicator' => 0,
            'expectedChompingBeforeIndentation' => false,
            'expectedBodyIndentation' => 2,
        ];

        yield 'a two digit indentation indicator, same as Symfony' => [
            'yaml' => "|10\n           x\n",
            'expectedType' => StringType::LITERAL,
            'expectedChomping' => ChompingIndicator::CLIP,
            'expectedIndentationIndicator' => 10,
            'expectedChompingBeforeIndentation' => false,
            'expectedBodyIndentation' => 10,
        ];

        yield 'indentation indicator first' => [
            'yaml' => "|2-\n   x\n",
            'expectedType' => StringType::LITERAL,
            'expectedChomping' => ChompingIndicator::STRIP,
            'expectedIndentationIndicator' => 2,
            'expectedChompingBeforeIndentation' => false,
            'expectedBodyIndentation' => 2,
        ];

        yield 'chomping indicator first' => [
            'yaml' => ">+2\n   x\n",
            'expectedType' => StringType::FOLDED,
            'expectedChomping' => ChompingIndicator::KEEP,
            'expectedIndentationIndicator' => 2,
            'expectedChompingBeforeIndentation' => true,
            'expectedBodyIndentation' => 2,
        ];

        yield 'a body indented deeper than the block scalar needs' => [
            'yaml' => "|\n      x\n",
            'expectedType' => StringType::LITERAL,
            'expectedChomping' => ChompingIndicator::CLIP,
            'expectedIndentationIndicator' => null,
            'expectedChompingBeforeIndentation' => false,
            'expectedBodyIndentation' => 6,
        ];

        yield 'a body without a single line has no indentation to record' => [
            'yaml' => "|+\n",
            'expectedType' => StringType::LITERAL,
            'expectedChomping' => ChompingIndicator::KEEP,
            'expectedIndentationIndicator' => null,
            'expectedChompingBeforeIndentation' => false,
            'expectedBodyIndentation' => null,
        ];
    }

    #[DataProvider('provideParseThrowsOnAnUnparsableBlockScalarCases')]
    public function testParseThrowsOnAnUnparsableBlockScalar(string $yaml, string $expectedMessage): void
    {
        $parser = new YamlStringParser();

        $this->expectException(ParserException::class);
        $this->expectExceptionMessageIs($expectedMessage);

        $parser->parse($this->createYaml($yaml, setLength: true));
    }

    /**
     * @return iterable<string, array{yaml: string, expectedMessage: string}>
     */
    public static function provideParseThrowsOnAnUnparsableBlockScalarCases(): iterable
    {
        yield 'a header with a trailing character' => [
            'yaml' => "|x\n  y\n",
            'expectedMessage' => <<<'MESSAGE'
                Can not parse block scalar. "|x" is not a valid header.
                """
                |x
                  y
                """
                MESSAGE,
        ];

        yield 'a header with a value behind it' => [
            'yaml' => "| x\n",
            'expectedMessage' => <<<'MESSAGE'
                Can not parse block scalar. "| x" is not a valid header.
                """
                | x
                """
                MESSAGE,
        ];

        yield 'a folded header with a value behind it' => [
            'yaml' => ">foo\n",
            'expectedMessage' => <<<'MESSAGE'
                Can not parse block scalar. ">foo" is not a valid header.
                """
                >foo
                """
                MESSAGE,
        ];

        yield 'two chomping indicators' => [
            'yaml' => "|--\n  x\n",
            'expectedMessage' => <<<'MESSAGE'
                Can not parse block scalar. "|--" is not a valid header.
                """
                |--
                  x
                """
                MESSAGE,
        ];

        yield 'a comment without a space ahead of its number sign belongs to the header' => [
            'yaml' => "|#c\n  x\n",
            'expectedMessage' => <<<'MESSAGE'
                Can not parse block scalar. "|#c" is not a valid header.
                """
                |#c
                  x
                """
                MESSAGE,
        ];

        yield 'a body line indented less than the body' => [
            'yaml' => "|\n    x\n  y\n",
            'expectedMessage' => <<<'MESSAGE'
                Can not parse block scalar. Its body line "  y" is indented with less than 4 spaces.
                """
                |
                    x
                  y
                """
                MESSAGE,
        ];

        yield 'an indentation indicator larger than the body is indented' => [
            'yaml' => "|4\n  x\n",
            'expectedMessage' => <<<'MESSAGE'
                Can not parse block scalar. Its body line "  x" is indented with less than 4 spaces.
                """
                |4
                  x
                """
                MESSAGE,
        ];
    }

    /**
     * @param array<string, mixed> $options
     */
    #[DataProvider('provideParseFoldsAScalarSpanningLinesCases')]
    public function testParseFoldsAScalarSpanningLines(
        string $yaml,
        array $options,
        string $expectedData,
        ?int $expectedContinuationIndent,
    ): void {
        $stringNode = new YamlStringParser()->parse($this->createYaml($yaml, setLength: true), null, $options);

        $this->assertInstanceOf(YamlString::class, $stringNode);
        $this->assertSame($expectedData, $stringNode->data, 'The scalar should be folded into the line it means.');
        $this->assertSame(
            $expectedContinuationIndent,
            $stringNode->format->continuationIndent,
            'The indentation of the first continuation line should be recorded.',
        );
    }

    /**
     * @return iterable<string, array{
     *     yaml: string,
     *     options: array<string, mixed>,
     *     expectedData: string,
     *     expectedContinuationIndent: null|int
     * }>
     */
    public static function provideParseFoldsAScalarSpanningLinesCases(): iterable
    {
        yield 'a scalar on one line keeps a trailing backslash' => [
            'yaml' => "foo\\\n",
            'options' => [],
            'expectedData' => 'foo\\',
            'expectedContinuationIndent' => null,
        ];

        yield 'a scalar on one line is no continuation' => [
            'yaml' => "foo\n",
            'options' => [],
            'expectedData' => 'foo',
            'expectedContinuationIndent' => null,
        ];

        yield 'a plain scalar loses the white space around each of its lines' => [
            'yaml' => "foo   \n  bar  \n",
            'options' => [],
            'expectedData' => 'foo bar',
            'expectedContinuationIndent' => 2,
        ];

        yield 'a quoted scalar loses the spaces around each line it folds' => [
            'yaml' => "\"foo   \n   bar\"\n",
            'options' => [],
            'expectedData' => 'foo bar',
            'expectedContinuationIndent' => 3,
        ];

        yield 'an escaped space at the end of a line stays' => [
            'yaml' => "\"foo\\ \n  bar\"\n",
            'options' => [],
            'expectedData' => 'foo  bar',
            'expectedContinuationIndent' => 2,
        ];

        yield 'a backslash in a single-quoted scalar escapes no space' => [
            'yaml' => "'a\\  \n  b'\n",
            'options' => [],
            'expectedData' => 'a\ b',
            'expectedContinuationIndent' => 2,
        ];

        yield 'a quoted scalar loses the spaces in front of a blank line' => [
            'yaml' => "'a  \n\n  b'\n",
            'options' => [],
            'expectedData' => "a\nb",
            'expectedContinuationIndent' => 2,
        ];

        yield 'a quoted scalar keeps the spaces at the end of its last line' => [
            'yaml' => "\"foo\n  bar  \"\n",
            'options' => [],
            'expectedData' => 'foo bar  ',
            'expectedContinuationIndent' => 2,
        ];

        yield 'a blank line becomes a line break of its own' => [
            'yaml' => "'foo\n\n  bar'\n",
            'options' => [],
            'expectedData' => "foo\nbar",
            'expectedContinuationIndent' => 2,
        ];

        yield 'a plain scalar folds a blank line the same way a quoted one does' => [
            'yaml' => "foo\n\n  bar\n",
            'options' => [],
            'expectedData' => "foo\nbar",
            'expectedContinuationIndent' => 2,
        ];

        yield 'a plain scalar keeps both of two blank lines' => [
            'yaml' => "foo\n\n\n  bar\n",
            'options' => [],
            'expectedData' => "foo\n\nbar",
            'expectedContinuationIndent' => 2,
        ];

        yield 'two blank lines become two of them' => [
            'yaml' => "\"foo\n\n\n  bar\"\n",
            'options' => [],
            'expectedData' => "foo\n\nbar",
            'expectedContinuationIndent' => 2,
        ];

        yield 'a backslash escapes the line break behind it' => [
            'yaml' => "\"foo \\\n  bar\"\n",
            'options' => [],
            'expectedData' => 'foo bar',
            'expectedContinuationIndent' => 2,
        ];

        yield 'an even run of backslashes is an escaped backslash and folds' => [
            'yaml' => "\"foo\\\\\n  bar\"\n",
            'options' => [],
            'expectedData' => 'foo\ bar',
            'expectedContinuationIndent' => 2,
        ];

        yield 'a single quoted scalar spells no line continuation' => [
            'yaml' => "'foo\\\n  bar'\n",
            'options' => [],
            'expectedData' => 'foo\ bar',
            'expectedContinuationIndent' => 2,
        ];

        yield 'the continuation indent counts from the node the scalar hangs under' => [
            'yaml' => "foo\n    bar\n",
            'options' => [YamlStringParser::OPTION_PARENT_INDENT => 2],
            'expectedData' => 'foo bar',
            'expectedContinuationIndent' => 2,
        ];

        yield 'a comment on a continuation line ends the scalar' => [
            'yaml' => "foo\n  bar # c\n",
            'options' => [],
            'expectedData' => 'foo bar',
            'expectedContinuationIndent' => 2,
        ];

        yield 'a continuation line that is nothing but a comment ends it as well' => [
            'yaml' => "foo\n# c\n",
            'options' => [],
            'expectedData' => 'foo',
            'expectedContinuationIndent' => null,
        ];

        yield 'a "#" sign inside a quoted scalar spanning lines is no comment' => [
            'yaml' => "\"foo # x\n  bar\"\n",
            'options' => [],
            'expectedData' => 'foo # x bar',
            'expectedContinuationIndent' => 2,
        ];

        yield 'a comment behind the closing quote ends the scalar' => [
            'yaml' => "\"foo\n  bar\" # c\n",
            'options' => [],
            'expectedData' => 'foo bar',
            'expectedContinuationIndent' => 2,
        ];

        yield 'a colon may be used in a quoted scalar spanning lines' => [
            'yaml' => "\"foo\n  bar: baz\"\n",
            'options' => [],
            'expectedData' => 'foo bar: baz',
            'expectedContinuationIndent' => 2,
        ];

        yield 'a CRLF line ending folds like any other' => [
            'yaml' => "\"foo\r\n  bar\"\r\n",
            'options' => [],
            'expectedData' => 'foo bar',
            'expectedContinuationIndent' => 2,
        ];

        yield 'a line of nothing but white space is a blank line' => [
            'yaml' => "\"foo\n   \n  bar\"\n",
            'options' => [],
            'expectedData' => "foo\nbar",
            'expectedContinuationIndent' => 2,
        ];

        yield 'the indent is taken from the first continuation line' => [
            'yaml' => "\"foo\n  bar\n      baz\"\n",
            'options' => [],
            'expectedData' => 'foo bar baz',
            'expectedContinuationIndent' => 2,
        ];

        yield 'a backslash escapes nothing in a plain scalar' => [
            'yaml' => "foo\\\n  bar\n",
            'options' => [],
            'expectedData' => 'foo\ bar',
            'expectedContinuationIndent' => 2,
        ];

        yield 'three backslashes are an escaped one and a continuation' => [
            'yaml' => "\"foo\\\\\\\n  bar\"\n",
            'options' => [],
            'expectedData' => 'foo\bar',
            'expectedContinuationIndent' => 2,
        ];
    }

    /**
     * @param array<string, mixed> $options
     */
    #[DataProvider('provideParseGuessesTheLineBreakColumnCases')]
    public function testParseGuessesTheLineBreakColumn(string $yaml, array $options, ?int $expectedColumn): void
    {
        $stringNode = new YamlStringParser()->parse($this->createYaml($yaml, setLength: true), null, $options);

        $this->assertInstanceOf(YamlString::class, $stringNode);
        $this->assertSame(
            $expectedColumn,
            $stringNode->format->lineBreakColumn,
            'The line break column should be the first one the longest line fits into.',
        );
    }

    /**
     * @return iterable<string, array{yaml: string, options: array<string, mixed>, expectedColumn: null|int}>
     */
    public static function provideParseGuessesTheLineBreakColumnCases(): iterable
    {
        yield 'a scalar on one line keeps its line' => [
            'yaml' => str_repeat('x', 100)."\n",
            'options' => [],
            'expectedColumn' => null,
        ];

        yield 'a continuation line that ends at column 80' => [
            'yaml' => "foo\n  ".str_repeat('x', 78)."\n",
            'options' => [],
            'expectedColumn' => 80,
        ];

        yield 'a continuation line that ends at column 81' => [
            'yaml' => "foo\n  ".str_repeat('x', 79)."\n",
            'options' => [],
            'expectedColumn' => 120,
        ];

        yield 'a line longer than every column' => [
            'yaml' => "'foo\n  ".str_repeat('x', 130)."'\n",
            'options' => [],
            'expectedColumn' => 120,
        ];

        yield 'the first line counts from the column it starts at' => [
            'yaml' => str_repeat('x', 70)."\n  foo\n",
            'options' => [YamlStringParser::OPTION_FIRST_LINE_COLUMN => 11],
            'expectedColumn' => 120,
        ];

        yield 'the first line ends at column 80 behind its first line column' => [
            'yaml' => str_repeat('x', 70)."\n  foo\n",
            'options' => [YamlStringParser::OPTION_FIRST_LINE_COLUMN => 10],
            'expectedColumn' => 80,
        ];

        yield 'the first line counts the spaces in front of it' => [
            'yaml' => '  '.str_repeat('x', 79)."\n  foo\n",
            'options' => [],
            'expectedColumn' => 120,
        ];

        yield 'a continuation line counts from the start of its line' => [
            'yaml' => "foo\n  ".str_repeat('x', 78)."\n",
            'options' => [YamlStringParser::OPTION_FIRST_LINE_COLUMN => 50],
            'expectedColumn' => 80,
        ];

        yield 'a character counts once, whatever its bytes' => [
            'yaml' => "\"foo\n  ".str_repeat('ä', 77)."\"\n",
            'options' => [],
            'expectedColumn' => 80,
        ];

        yield 'spaces at the end of a line do not count' => [
            'yaml' => "foo\n  ".str_repeat('x', 78)."   \n  bar\n",
            'options' => [],
            'expectedColumn' => 80,
        ];

        yield 'a CRLF line break does not count' => [
            'yaml' => "foo\r\n  ".str_repeat('x', 78)."\r\n",
            'options' => [],
            'expectedColumn' => 80,
        ];

        yield 'the trailing comment does not count' => [
            'yaml' => "foo\n  ".str_repeat('x', 78)." # A comment\n",
            'options' => [],
            'expectedColumn' => 80,
        ];

        yield 'a folded body line that ends at column 80' => [
            'yaml' => ">\n  ".str_repeat('x', 78)."\n",
            'options' => [],
            'expectedColumn' => 80,
        ];

        yield 'a folded body line that ends at column 81' => [
            'yaml' => ">-\n  foo\n  ".str_repeat('x', 79)."\n",
            'options' => [],
            'expectedColumn' => 120,
        ];

        yield 'a character in a folded body counts once, whatever its bytes' => [
            'yaml' => ">\n  ".str_repeat('ä', 78)."\n",
            'options' => [],
            'expectedColumn' => 80,
        ];

        yield 'a folded body line indented deeper counts too' => [
            'yaml' => ">\n  foo\n    ".str_repeat('x', 77)."\n",
            'options' => [],
            'expectedColumn' => 120,
        ];

        yield 'a folded scalar on one line breaks at the first column' => [
            'yaml' => ">\n  foo\n",
            'options' => [],
            'expectedColumn' => 80,
        ];

        yield 'a folded scalar without a body breaks at the first column' => [
            'yaml' => ">\n",
            'options' => [],
            'expectedColumn' => 80,
        ];

        yield 'a literal scalar keeps its own line breaks' => [
            'yaml' => "|\n  ".str_repeat('x', 100)."\n",
            'options' => [],
            'expectedColumn' => null,
        ];
    }

    public function testParseReadsATrailingCommentThatContinuesBelowAValueOnItsKeysLine(): void
    {
        // The scalar starts at column three, like the value of `k: v # first`
        $stringNode = new YamlStringParser()->parse(
            $this->createYaml("v # first\n     # second\n", setLength: true),
            null,
            [YamlStringParser::OPTION_FIRST_LINE_COLUMN => 3],
        );

        $this->assertInstanceOf(YamlString::class, $stringNode);
        $this->assertSame('v', $stringNode->data, 'The comment should not end up in the value.');
        $this->assertSame(
            "first\nsecond",
            $stringNode->trailingComment?->text,
            'The column the region starts at decides which comment lines below it continue the comment.',
        );
    }

    public function testParseReadsATrailingCommentThatContinuesBelowAQuotedValueOnItsKeysLine(): void
    {
        $yaml = <<<'YAML'
            'v' # first
                   # second

            YAML;

        $stringNode = new YamlStringParser()->parse(
            $this->createYaml($yaml, setLength: true),
            null,
            [YamlStringParser::OPTION_FIRST_LINE_COLUMN => 3],
        );

        $this->assertInstanceOf(YamlString::class, $stringNode);
        $this->assertSame('v', $stringNode->data, 'The comment should not end up in the value.');
        $this->assertSame(
            "first\nsecond",
            $stringNode->trailingComment?->text,
            'The column the region starts at is counted in front of a quoted scalar as well.',
        );
    }

    public function testParseReadsATrailingCommentThatContinuesBelowTheClosingLineOfAQuotedScalarSpanningLines(): void
    {
        $yaml = <<<'YAML'
            'foo
              bar' # first
                   # second

            YAML;

        $stringNode = new YamlStringParser()->parse(
            $this->createYaml($yaml, setLength: true),
            null,
            [YamlStringParser::OPTION_FIRST_LINE_COLUMN => 3],
        );

        $this->assertInstanceOf(YamlString::class, $stringNode);
        $this->assertSame('foo bar', $stringNode->data, 'The comment should not end up in the value.');
        $this->assertSame(
            "first\nsecond",
            $stringNode->trailingComment?->text,
            'The column the region starts at only applies to its first line, not to the line the scalar closes on.',
        );
    }

    public function testParseReadsATrailingCommentThatContinuesBelowAContinuationLine(): void
    {
        $stringNode = new YamlStringParser()->parse(
            $this->createYaml("foo\n  bar # first\n      # second\n", setLength: true),
        );

        $this->assertInstanceOf(YamlString::class, $stringNode);
        $this->assertSame('foo bar', $stringNode->data, 'The comment should end the scalar and stay out of it.');
        $this->assertSame(
            "first\nsecond",
            $stringNode->trailingComment?->text,
            'A comment on a continuation line is continued by the line below it, same as on the first line.',
        );
    }

    public function testParseReadsATrailingCommentNoFurtherThanItsOwnRegion(): void
    {
        // The comment continues below the YAML string. Those lines belong to whatever follows the scalar.
        $yaml = new YamlReference(new YamlDataHolder("foo\n  bar # first\n      # second\n"), length: 18);

        $stringNode = new YamlStringParser()->parse($yaml);

        $this->assertInstanceOf(YamlString::class, $stringNode);
        $this->assertSame(
            'first',
            $stringNode->trailingComment?->text,
            'A comment line outside the scalar\'s own region does not continue its comment.',
        );
    }

    public function testParseThrowsOnAMappingColonInAPlainScalarSpanningLines(): void
    {
        $parser = new YamlStringParser();
        $yaml = $this->createYaml("foo\n  bar: baz\n", setLength: true);

        $this->expectException(ParserException::class);
        $this->expectExceptionMessageIs(<<<'MESSAGE'
            Can not parse plain multi-line scalar. A colon can not be used in it.
            """
            foo
              bar: baz
            """
            MESSAGE);

        $parser->parse($yaml);
    }

    #[DataProvider('provideParseThrowsOnContentBelowACommentCases')]
    public function testParseThrowsOnContentBelowAComment(string $yaml, string $expectedMessage): void
    {
        $parser = new YamlStringParser();

        $this->expectException(ParserException::class);
        $this->expectExceptionMessageIs($expectedMessage);

        $parser->parse($this->createYaml($yaml, setLength: true));
    }

    /**
     * @return iterable<string, array{yaml: string, expectedMessage: string}>
     */
    public static function provideParseThrowsOnContentBelowACommentCases(): iterable
    {
        yield 'plain scalar' => [
            'yaml' => <<<'YAML'
                foo # a
                  bar

                YAML,
            'expectedMessage' => <<<'MESSAGE'
                Can not parse scalar. A comment ends it, so no content can follow.
                """
                foo # a
                  bar
                """
                MESSAGE,
        ];

        yield 'quoted scalar' => [
            'yaml' => <<<'YAML'
                'foo' # a
                  bar

                YAML,
            'expectedMessage' => <<<'MESSAGE'
                Can not parse scalar. A comment ends it, so no content can follow.
                """
                'foo' # a
                  bar
                """
                MESSAGE,
        ];

        yield 'quoted scalar spanning lines' => [
            'yaml' => <<<'YAML'
                "foo
                  bar" # a
                  baz

                YAML,
            'expectedMessage' => <<<'MESSAGE'
                Can not parse scalar. A comment ends it, so no content can follow.
                """
                "foo
                  bar" # a
                  baz
                """
                MESSAGE,
        ];

        yield 'comment behind a continuation line' => [
            'yaml' => <<<'YAML'
                foo
                  bar # a
                  baz

                YAML,
            'expectedMessage' => <<<'MESSAGE'
                Can not parse scalar. A comment ends it, so no content can follow.
                """
                foo
                  bar # a
                  baz
                """
                MESSAGE,
        ];

        yield 'comment-only line' => [
            'yaml' => <<<'YAML'
                foo
                  # a
                  bar

                YAML,
            'expectedMessage' => <<<'MESSAGE'
                Can not parse scalar. A comment ends it, so no content can follow.
                """
                foo
                  # a
                  bar
                """
                MESSAGE,
        ];

        yield 'content over a blank line' => [
            'yaml' => <<<'YAML'
                foo # a

                  bar

                YAML,
            'expectedMessage' => <<<'MESSAGE'
                Can not parse scalar. A comment ends it, so no content can follow.
                """
                foo # a

                  bar
                """
                MESSAGE,
        ];

        yield 'content below a comment spanning lines' => [
            'yaml' => <<<'YAML'
                foo # a
                    # b
                  bar

                YAML,
            'expectedMessage' => <<<'MESSAGE'
                Can not parse scalar. A comment ends it, so no content can follow.
                """
                foo # a
                    # b
                  bar
                """
                MESSAGE,
        ];
    }

    #[DataProvider('provideParseThrowsOnAQuotedScalarThatIsNotQuotedFromEndToEndCases')]
    public function testParseThrowsOnAQuotedScalarThatIsNotQuotedFromEndToEnd(
        string $yaml,
        string $expectedMessage,
    ): void {
        $parser = new YamlStringParser();

        $this->expectException(ParserException::class);
        $this->expectExceptionMessageIs($expectedMessage);

        $parser->parse($this->createYaml($yaml, setLength: true));
    }

    /**
     * @return iterable<string, array{yaml: string, expectedMessage: string}>
     */
    public static function provideParseThrowsOnAQuotedScalarThatIsNotQuotedFromEndToEndCases(): iterable
    {
        yield 'unclosed double quote' => [
            'yaml' => '"unclosed',
            'expectedMessage' => <<<'MESSAGE'
                Can not parse quoted scalar. Its closing quote is missing.
                """
                "unclosed"""
                MESSAGE,
        ];

        yield 'unclosed single quote' => [
            'yaml' => "'unclosed",
            'expectedMessage' => <<<'MESSAGE'
                Can not parse quoted scalar. Its closing quote is missing.
                """
                'unclosed"""
                MESSAGE,
        ];

        yield 'lone quote' => [
            'yaml' => '"',
            'expectedMessage' => <<<'MESSAGE'
                Can not parse quoted scalar. Its closing quote is missing.
                """
                """"
                MESSAGE,
        ];

        yield 'single quote closed by a double quote' => [
            'yaml' => '\'a"',
            'expectedMessage' => <<<'MESSAGE'
                Can not parse quoted scalar. Its closing quote is missing.
                """
                'a""""
                MESSAGE,
        ];

        yield 'double quote closed by a single quote' => [
            'yaml' => '"a\'',
            'expectedMessage' => <<<'MESSAGE'
                Can not parse quoted scalar. Its closing quote is missing.
                """
                "a'"""
                MESSAGE,
        ];

        yield 'escaped closing quote' => [
            'yaml' => '"a\"',
            'expectedMessage' => <<<'MESSAGE'
                Can not parse quoted scalar. Its closing quote is missing.
                """
                "a\""""
                MESSAGE,
        ];

        yield 'doubled closing quote' => [
            'yaml' => "'a''",
            'expectedMessage' => <<<'MESSAGE'
                Can not parse quoted scalar. Its closing quote is missing.
                """
                'a''"""
                MESSAGE,
        ];

        yield 'unclosed quote in front of a comment' => [
            'yaml' => "\"a # c\n",
            'expectedMessage' => <<<'MESSAGE'
                Can not parse quoted scalar. Its closing quote is missing.
                """
                "a # c
                """
                MESSAGE,
        ];

        yield 'unclosed quote spanning lines' => [
            'yaml' => <<<'YAML'
                "a
                  b

                YAML,
            'expectedMessage' => <<<'MESSAGE'
                Can not parse quoted scalar. Its closing quote is missing.
                """
                "a
                  b
                """
                MESSAGE,
        ];

        yield 'second double-quoted scalar' => [
            'yaml' => '"a" "b"',
            'expectedMessage' => <<<'MESSAGE'
                Can not parse quoted scalar. Only a comment can follow its closing quote.
                """
                "a" "b""""
                MESSAGE,
        ];

        yield 'second single-quoted scalar' => [
            'yaml' => "'a' 'b'",
            'expectedMessage' => <<<'MESSAGE'
                Can not parse quoted scalar. Only a comment can follow its closing quote.
                """
                'a' 'b'"""
                MESSAGE,
        ];

        yield 'content glued to the closing quote' => [
            'yaml' => '"a"b',
            'expectedMessage' => <<<'MESSAGE'
                Can not parse quoted scalar. Only a comment can follow its closing quote.
                """
                "a"b"""
                MESSAGE,
        ];

        yield 'backslash in front of a single quote' => [
            'yaml' => "'a\\'b'",
            'expectedMessage' => <<<'MESSAGE'
                Can not parse quoted scalar. Only a comment can follow its closing quote.
                """
                'a\'b'"""
                MESSAGE,
        ];

        yield 'content on the line below' => [
            'yaml' => <<<'YAML'
                'a'
                  b

                YAML,
            'expectedMessage' => <<<'MESSAGE'
                Can not parse quoted scalar. Only a comment can follow its closing quote.
                """
                'a'
                  b
                """
                MESSAGE,
        ];

        yield 'content behind a quoted scalar spanning lines' => [
            'yaml' => <<<'YAML'
                'a
                  b' c

                YAML,
            'expectedMessage' => <<<'MESSAGE'
                Can not parse quoted scalar. Only a comment can follow its closing quote.
                """
                'a
                  b' c
                """
                MESSAGE,
        ];
    }

    #[DataProvider('provideParseThrowsOnAPlainScalarThatStartsWithAReservedIndicatorCases')]
    public function testParseThrowsOnAPlainScalarThatStartsWithAReservedIndicator(
        string $yaml,
        ?string $tagName,
        string $expectedMessage,
    ): void {
        $options = [];
        if ($tagName !== null) {
            $tag = $this->createStub(Tag::class);
            $tag->method('resolvedName')->willReturn($tagName);
            $options[AbstractNodeParser::OPTION_TAG] = $tag;
        }

        $parser = new YamlStringParser();

        $this->expectException(ParserException::class);
        $this->expectExceptionMessageIs($expectedMessage);

        $parser->parse($this->createYaml($yaml, setLength: true), null, $options);
    }

    /**
     * @return iterable<string, array{yaml: string, tagName: null|string, expectedMessage: string}>
     */
    public static function provideParseThrowsOnAPlainScalarThatStartsWithAReservedIndicatorCases(): iterable
    {
        yield 'at sign' => [
            'yaml' => '@b',
            'tagName' => null,
            'expectedMessage' => <<<'MESSAGE'
                Can not parse plain scalar. The reserved indicator "@" can not start it. Quote the scalar instead.
                """
                @b"""
                MESSAGE,
        ];

        yield 'backtick' => [
            'yaml' => '`b',
            'tagName' => null,
            'expectedMessage' => <<<'MESSAGE'
                Can not parse plain scalar. The reserved indicator "`" can not start it. Quote the scalar instead.
                """
                `b"""
                MESSAGE,
        ];

        yield 'percent sign' => [
            'yaml' => '%b',
            'tagName' => null,
            'expectedMessage' => <<<'MESSAGE'
                Can not parse plain scalar. The reserved indicator "%" can not start it. Quote the scalar instead.
                """
                %b"""
                MESSAGE,
        ];

        yield 'lone indicator' => [
            'yaml' => '@',
            'tagName' => null,
            'expectedMessage' => <<<'MESSAGE'
                Can not parse plain scalar. The reserved indicator "@" can not start it. Quote the scalar instead.
                """
                @"""
                MESSAGE,
        ];

        yield 'indicator behind comment lines' => [
            'yaml' => <<<'YAML'
                # c
                @b

                YAML,
            'tagName' => null,
            'expectedMessage' => <<<'MESSAGE'
                Can not parse plain scalar. The reserved indicator "@" can not start it. Quote the scalar instead.
                """
                # c
                @b
                """
                MESSAGE,
        ];

        yield 'scalar spanning lines' => [
            'yaml' => <<<'YAML'
                @b
                  c

                YAML,
            'tagName' => null,
            'expectedMessage' => <<<'MESSAGE'
                Can not parse plain scalar. The reserved indicator "@" can not start it. Quote the scalar instead.
                """
                @b
                  c
                """
                MESSAGE,
        ];

        yield 'behind the binary tag' => [
            'yaml' => '@b',
            'tagName' => '!!binary',
            'expectedMessage' => <<<'MESSAGE'
                Can not parse plain scalar. The reserved indicator "@" can not start it. Quote the scalar instead.
                """
                @b"""
                MESSAGE,
        ];

        yield 'behind a custom tag' => [
            'yaml' => '@b',
            'tagName' => '!Foo',
            'expectedMessage' => <<<'MESSAGE'
                Can not parse plain scalar. The reserved indicator "@" can not start it. Quote the scalar instead.
                """
                @b"""
                MESSAGE,
        ];
    }

    #[DataProvider('provideParseAcceptsAReservedIndicatorThatStartsNoPlainScalarCases')]
    public function testParseAcceptsAReservedIndicatorThatStartsNoPlainScalar(
        string $yaml,
        ?string $tagName,
        string $expectedData,
    ): void {
        $options = [];
        if ($tagName !== null) {
            $tag = $this->createStub(Tag::class);
            $tag->method('resolvedName')->willReturn($tagName);
            $options[AbstractNodeParser::OPTION_TAG] = $tag;
        }

        $node = new YamlStringParser()->parse($this->createYaml($yaml, setLength: true), null, $options);

        $this->assertSame($expectedData, $node->data, 'The reserved indicator should stay part of the string.');
    }

    /**
     * @return iterable<string, array{yaml: string, tagName: null|string, expectedData: string}>
     */
    public static function provideParseAcceptsAReservedIndicatorThatStartsNoPlainScalarCases(): iterable
    {
        yield 'single-quoted' => [
            'yaml' => '\'@b\'',
            'tagName' => null,
            'expectedData' => '@b',
        ];

        yield 'double-quoted' => [
            'yaml' => '"`b"',
            'tagName' => null,
            'expectedData' => '`b',
        ];

        yield 'inside a plain scalar' => [
            'yaml' => 'b @c',
            'tagName' => null,
            'expectedData' => 'b @c',
        ];

        yield 'on a continuation line' => [
            'yaml' => <<<'YAML'
                b
                  %c

                YAML,
            'tagName' => null,
            'expectedData' => 'b %c',
        ];

        yield 'behind the string tag' => [
            'yaml' => '@b',
            'tagName' => '!!str',
            'expectedData' => '@b',
        ];
    }

    public function testParseResolvesTheIndentationIndicatorAgainstTheParentIndent(): void
    {
        $stringNode = new YamlStringParser()->parse(
            $this->createYaml("|2\n     x\n", setLength: true),
            null,
            [YamlStringParser::OPTION_PARENT_INDENT => 2],
        );

        $this->assertInstanceOf(YamlString::class, $stringNode);
        $this->assertSame(
            " x\n",
            $stringNode->data,
            'The indentation indicator counts from the indentation of the node the scalar hangs under.',
        );
        $this->assertSame(
            2,
            $stringNode->format->bodyIndentation,
            'The body indentation is the one the indicator asked for.',
        );
    }

    public function testParseRecordsADetectedBodyIndentationRelativeToTheParentIndent(): void
    {
        $stringNode = new YamlStringParser()->parse(
            $this->createYaml("|\n     x\n", setLength: true),
            null,
            [YamlStringParser::OPTION_PARENT_INDENT => 2],
        );

        $this->assertInstanceOf(YamlString::class, $stringNode);
        $this->assertSame("x\n", $stringNode->data, 'The whole detected indentation is taken off the body.');
        $this->assertSame(
            3,
            $stringNode->format->bodyIndentation,
            'The body indentation is recorded the way the indicator counts, from the node the scalar hangs under.',
        );
    }

    public function testParseReadsAHeaderAsAPlainScalarWhenBlockScalarsAreRuledOut(): void
    {
        $stringNode = new YamlStringParser()->parse(
            $this->createYaml('|', setLength: true),
            null,
            [YamlStringParser::OPTION_NO_BLOCK_SCALAR => true],
        );

        $this->assertInstanceOf(YamlString::class, $stringNode);
        $this->assertSame('|', $stringNode->data, 'A region that can not be a block scalar keeps its indicator.');
        $this->assertSame(StringType::PLAIN, $stringNode->format->type, 'It should be recorded as a plain scalar.');
    }

    public function testParseThrowsOnAParentIndentOptionThatIsNoInteger(): void
    {
        $parser = new YamlStringParser();

        $this->expectException(ParserException::class);
        $this->expectExceptionMessageIs(
            'Option "parentIndent" of the YamlStringParser has to be an integer, string given.',
        );

        $parser->parse($this->createYaml("|2\n   x\n", setLength: true), null, [
            YamlStringParser::OPTION_PARENT_INDENT => 'two',
        ]);
    }

    public function testParseThrowsOnANoBlockScalarOptionThatIsNoBoolean(): void
    {
        $parser = new YamlStringParser();

        $this->expectException(ParserException::class);
        $this->expectExceptionMessageIs(
            'Option "noBlockScalar" of the YamlStringParser has to be a boolean, string given.',
        );

        $parser->parse($this->createYaml('foo', setLength: true), null, [
            YamlStringParser::OPTION_NO_BLOCK_SCALAR => 'yes',
        ]);
    }

    public function testGetTags(): void
    {
        $parser = new YamlStringParser();

        $this->assertSame(['!!str', '!!binary'], $parser->getTags(), 'The string parser answers to the two tags whose value is text.');
    }

    public function testParseReadsAnEmptyYamlStringAsTheEmptyScalar(): void
    {
        $parser = new YamlStringParser();

        $node = $parser->parse($this->createYaml('', setLength: true));

        $this->assertSame(
            '',
            $node->data,
            'A "!!str" routes an empty YAML string here, and a scalar that holds nothing is the empty string.',
        );
    }

    /**
     * @return null|array{
     *     text: string,
     *     spacesBefore: int,
     *     leadingSpaces: int,
     * }|array{text: string, indentation: int, leadingSpaces: int}
     */
    private function readComment(LineComment|TrailingComment|null $comment): ?array
    {
        return match (true) {
            $comment === null => null,
            $comment instanceof LineComment => [
                'text' => $comment->text,
                'indentation' => $comment->indentation,
                'leadingSpaces' => $comment->leadingSpaces,
            ],
            $comment instanceof TrailingComment => [
                'text' => $comment->text,
                'spacesBefore' => $comment->spacesBefore,
                'leadingSpaces' => $comment->leadingSpaces,
            ],
        };
    }
}
