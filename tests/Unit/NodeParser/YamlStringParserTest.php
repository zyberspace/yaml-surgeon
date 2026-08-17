<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\NodeParser;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Node\Comment;
use YamlSurgeon\Node\YamlString;
use YamlSurgeon\NodeParser\DefaultPriority;
use YamlSurgeon\NodeParser\NodeParserInterface;
use YamlSurgeon\NodeParser\YamlStringParser;
use YamlSurgeon\YamlDataHolder;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversClass(YamlStringParser::class)]
#[UsesClass(Comment::class)]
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

        $this->assertFalse(
            $parser->supports($this->createYaml('')),
            'An empty value should not be interpreted as a string.',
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
    }

    public function testSupportsDoesNotExhaustTheBacktrackLimit(): void
    {
        $parser = new YamlStringParser();

        // A mapping line is the worst case for this parser: it has to reject it, and an earlier pattern took
        // exponential time doing so, aborting on pcre.backtrack_limit from a key length of 13 onwards. preg_match()
        // returns false in that case, which `=== 1` silently reads as "not a string".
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

    public function testWillReturn(): void
    {
        $this->assertSame(YamlString::class, new YamlStringParser()->willReturn());
    }

    #[DataProvider('provideParseCases')]
    public function testParse(string $yaml, string $expectedData, bool $notImplementedYet = false): void
    {
        $parser = new YamlStringParser();

        if ($notImplementedYet) {
            $this->markTestIncomplete();
        }

        $yamlReference = $this->createYaml($yaml);
        $this->assertTrue($parser->supports($yamlReference), 'String parser should support the given YAML.');

        $stringNode = $parser->parse($yamlReference);

        $this->assertInstanceOf(YamlString::class, $stringNode);
        $this->assertSame($expectedData, $stringNode->data, 'String parser should parse the yaml correctly.');
    }

    /**
     * @return iterable<array{yaml: string, expectedData: string, notImplementedYet?: bool}>
     */
    public static function provideParseCases(): iterable
    {
        yield [
            'yaml' => 'foo',
            'expectedData' => 'foo',
        ];

        yield [
            'yaml' => "This is a multiline string\nwith a newline\n",
            'expectedData' => "This is a multiline string\nwith a newline",
        ];

        yield [
            'yaml' => '\'String with non-matching quotes."',
            'expectedData' => '\'String with non-matching quotes."',
        ];

        yield [
            'yaml' => '"String with non-matching quotes.\'',
            'expectedData' => '"String with non-matching quotes.\'',
        ];

        yield [
            'yaml' => '"foo"',
            'expectedData' => 'foo',
        ];

        yield [
            'yaml' => "\"foo\"\n",
            'expectedData' => 'foo',
        ];

        yield [
            'yaml' => '"This is a multiline string\nwith a newline"',
            'expectedData' => "This is a multiline string\nwith a newline",
        ];

        yield [
            'yaml' => "'foo'",
            'expectedData' => 'foo',
        ];

        yield [
            'yaml' => "'foo'\n",
            'expectedData' => 'foo',
        ];

        yield [
            'yaml' => "'foo\\\\'bar'",
            'expectedData' => "'foo\\\\'bar'",
        ];

        yield [
            'yaml' => "'foo\\'bar'",
            'expectedData' => "'foo\\'bar'",
        ];

        yield [
            'yaml' => "'This is a multiline string\\nwith a newline'",
            'expectedData' => 'This is a multiline string\nwith a newline',
        ];

        yield [
            'yaml' => "'it''s'",
            'expectedData' => "it's",
        ];

        yield [
            'yaml' => "''''",
            'expectedData' => "'",
        ];

        yield [
            'yaml' => "''",
            'expectedData' => '',
        ];

        yield [
            'yaml' => "'C:\\path\\to'",
            'expectedData' => 'C:\path\to',
        ];

        yield [
            'yaml' => "'a\\\\b'",
            'expectedData' => 'a\\\b',
        ];

        yield [
            'yaml' => '"a\0b"',
            'expectedData' => "a\0b",
        ];

        yield [
            'yaml' => '"a\ab"',
            'expectedData' => "a\x07b",
        ];

        yield [
            'yaml' => '"a\bb"',
            'expectedData' => "a\x08b",
        ];

        yield [
            'yaml' => '"a\tb"',
            'expectedData' => "a\tb",
        ];

        yield [
            'yaml' => "\"a\\\tb\"",
            'expectedData' => "a\tb",
        ];

        yield [
            'yaml' => '"a\nb"',
            'expectedData' => "a\nb",
        ];

        yield [
            'yaml' => '"a\vb"',
            'expectedData' => "a\x0Bb",
        ];

        yield [
            'yaml' => '"a\fb"',
            'expectedData' => "a\x0Cb",
        ];

        yield [
            'yaml' => '"a\rb"',
            'expectedData' => "a\rb",
        ];

        yield [
            'yaml' => '"a\eb"',
            'expectedData' => "a\x1Bb",
        ];

        yield [
            'yaml' => '"a\ b"',
            'expectedData' => 'a b',
        ];

        yield [
            'yaml' => '"a\"b"',
            'expectedData' => 'a"b',
        ];

        yield [
            'yaml' => '"a\/b"',
            'expectedData' => 'a/b',
        ];

        yield [
            'yaml' => '"a\\\b"',
            'expectedData' => 'a\b',
        ];

        yield [
            'yaml' => '"a\Nb"',
            'expectedData' => "a\u{0085}b",
        ];

        yield [
            'yaml' => '"a\_b"',
            'expectedData' => "a\u{00A0}b",
        ];

        yield [
            'yaml' => '"a\Lb"',
            'expectedData' => "a\u{2028}b",
        ];

        yield [
            'yaml' => '"a\Pb"',
            'expectedData' => "a\u{2029}b",
        ];

        yield [
            'yaml' => '"a\x41b"',
            'expectedData' => 'aAb',
        ];

        yield [
            'yaml' => '"a\u00e4b"',
            'expectedData' => "a\u{00E4}b",
        ];

        yield [
            'yaml' => '"aäb"',
            'expectedData' => "a\u{00E4}b",
        ];

        yield [
            'yaml' => '"a\U0001F600b"',
            'expectedData' => "a\u{1F600}b",
        ];

        yield [
            'yaml' => '"a\uD7FFb"',
            'expectedData' => "a\u{D7FF}b",
        ];

        yield [
            'yaml' => '"a\uE000b"',
            'expectedData' => "a\u{E000}b",
        ];

        yield [
            'yaml' => '"a\U0010FFFFb"',
            'expectedData' => "a\u{10FFFF}b",
        ];

        yield [
            'yaml' => '"a" "b"',
            'expectedData' => '"a" "b"',
        ];

        yield [
            'yaml' => "'a' 'b'",
            'expectedData' => "'a' 'b'",
        ];

        yield [
            'yaml' => '"unclosed',
            'expectedData' => '"unclosed',
        ];

        yield [
            'yaml' => '"a\"',
            'expectedData' => '"a\"',
        ];

        yield [
            'yaml' => ">\nThis is a multiline string\nwith a newline",
            'expectedData' => "This is a multiline string with a newline\n",
            'notImplementedYet' => true,
        ];

        yield [
            'yaml' => ">-\nThis is a multiline string\nwith a newline",
            'expectedData' => 'This is a multiline string with a newline',
            'notImplementedYet' => true,
        ];

        yield [
            'yaml' => "|\nThis is a multiline string\nwith a newline",
            'expectedData' => "This is a multiline string\nwith a newline\n",
            'notImplementedYet' => true,
        ];

        yield [
            'yaml' => "|-\nThis is a multiline string\nwith a newline\n",
            'expectedData' => "This is a multiline\nstring with a newline",
            'notImplementedYet' => true,
        ];
    }

    #[DataProvider('provideParseThrowsOnUnusableEscapeSequenceCases')]
    public function testParseThrowsOnUnusableEscapeSequence(string $yaml, string $expectedMessage): void
    {
        $parser = new YamlStringParser();

        $this->expectException(ParserException::class);
        $this->expectExceptionMessage($expectedMessage);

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

    /**
     * @param array{comment: string, spacesBefore: int, leadingSpaces: int} $expectedLineComment
     * @param array{comment: string, spacesBefore: int, leadingSpaces: int} $expectedTrailingComment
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
     *     expectedLineComment: null|array{comment: string, spacesBefore: int, leadingSpaces: int},
     *     expectedTrailingComment: null|array{comment: string, spacesBefore: int, leadingSpaces: int},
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
            'expectedLineComment' => ['comment' => 'A comment', 'spacesBefore' => 0, 'leadingSpaces' => 1],
            'expectedTrailingComment' => null,
        ];

        yield 'a trailing comment' => [
            'yaml' => "foo # A comment\n",
            'expectedData' => 'foo',
            'expectedLineComment' => null,
            'expectedTrailingComment' => ['comment' => 'A comment', 'spacesBefore' => 1, 'leadingSpaces' => 1],
        ];

        yield 'both comments' => [
            'yaml' => <<<'YAML'
                # Above
                foo  # Behind

                YAML,
            'expectedData' => 'foo',
            'expectedLineComment' => ['comment' => 'Above', 'spacesBefore' => 0, 'leadingSpaces' => 1],
            'expectedTrailingComment' => ['comment' => 'Behind', 'spacesBefore' => 2, 'leadingSpaces' => 1],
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
            'expectedTrailingComment' => ['comment' => 'A comment', 'spacesBefore' => 1, 'leadingSpaces' => 1],
        ];
    }

    /**
     * @return null|array{comment: string, spacesBefore: int, leadingSpaces: int}
     */
    private function readComment(?Comment $comment): ?array
    {
        if ($comment === null) {
            return null;
        }

        return [
            'comment' => $comment->comment,
            'spacesBefore' => $comment->spacesBefore,
            'leadingSpaces' => $comment->leadingSpaces,
        ];
    }
}
