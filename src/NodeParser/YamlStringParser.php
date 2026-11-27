<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeParser;

use YamlSurgeon\Enum\ChompingIndicator;
use YamlSurgeon\Enum\StringType;
use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Format\BlockCollectionFormat;
use YamlSurgeon\Format\StringFormat;
use YamlSurgeon\Node\LineComment;
use YamlSurgeon\Node\Tag;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlString;
use YamlSurgeon\YamlReference;

/**
 * @template-implements NodeParserInterface<YamlString>
 */
class YamlStringParser implements NodeParserInterface
{
    use CommentParserTrait;

    /**
     * Matches a line that holds exactly one quoted scalar, escapes included. Any colon (":") in it belongs to the
     * scalar.
     *
     * {@see YamlMappingKeyValuePairParser::QUOTED_KEY_PATTERN} has the same shape. It allows leading whitespace and
     * is not anchored at the end, because a mapping key only ever starts its line. {@see YamlMappingParser::supports()}
     * reuses this pattern to decline the scalars this parser claims.
     *
     * The "s" modifier lets a backslash escape the line break behind it, which is how a double-quoted scalar
     * continues a line. Without it `"foo \<newline>  bar"` would not match.
     *
     * Easier to read variant: /^(?:"[^"\\]*+(?:\\.[^"\\]*+)*+"|'[^']*+(?:''[^']*+)*+')$/s
     */
    public const string QUOTED_SCALAR_PATTERN = '/^(?:"[^"\\\]*+(?:\\\.[^"\\\]*+)*+"|\'[^\']*+(?:\'\'[^\']*+)*+\')$/s';

    /**
     * Holds the indentation of the block that the scalar belongs to, for {@see self::parse()}. The indentation
     * indicator of a block scalar counts from it, so `b: |2` at column two starts its body at column four.
     *
     * {@see YamlMappingParser} and {@see YamlSequenceParser} set it from that block. The key/value pair parser and
     * the sequence item parser give it to the value without a change. A block collection as the value counts its
     * {@see BlockCollectionFormat::$indentation} from it.
     */
    public const string OPTION_PARENT_INDENT = 'parentIndent';

    /**
     * Tells {@see self::parse()} to read the YAML string as a plain scalar, even when it opens with a block scalar
     * header.
     *
     * {@see YamlMappingKeyValuePairParser} sets it for a mapping key. A block scalar can never be a key, so `|: v`
     * keeps the key "|" and does not resolve to a literal block scalar with an empty body.
     */
    public const string OPTION_NO_BLOCK_SCALAR = 'noBlockScalar';

    /**
     * The line break columns the parser can guess, in the order it tries them.
     */
    public const array LINE_BREAK_COLUMNS = [80, 120];

    /**
     * Matches the whole header line of a block scalar without its trailing comment. The header holds the style
     * indicator, then an optional indentation indicator and an optional chomping indicator in either order. It
     * accepts the same modifiers Symfony does, so `|10` and `|0` are headers here too, although the spec allows only
     * a single digit from 1 to 9.
     *
     * A first line that opens with "|" or ">" and does not match is invalid YAML, because neither indicator can start
     * a plain scalar.
     */
    private const string BLOCK_SCALAR_HEADER_PATTERN = '/^(?<style>[|>])(?<modifiers>\d+[+-]?|[+-]\d*)?$/';

    /**
     * Matches an escape sequence in a double-quoted scalar, per YAML 1.2.2 section 5.7.
     *
     * A `\u` escape for a high surrogate directly followed by one for a low surrogate is one match, because together
     * they encode one character. That is how JSON writes a character past U+FFFF.
     *
     * Easier to read variant:
     * /\\(x[0-9a-fA-F]{2}|u[dD][89abAB][0-9a-fA-F]{2}\\u[dD][c-fC-F][0-9a-fA-F]{2}|u[0-9a-fA-F]{4}|U[0-9a-fA-F]{8}|.)/u
     *
     * @see https://yaml.org/spec/1.2.2/#57-escaped-characters
     */
    private const string ESCAPE_SEQUENCE_PATTERN = '/\\\(x[0-9a-fA-F]{2}'
        .'|u[dD][89abAB][0-9a-fA-F]{2}\\\u[dD][c-fC-F][0-9a-fA-F]{2}'
        .'|u[0-9a-fA-F]{4}|U[0-9a-fA-F]{8}|.)/u';

    public function getPriority(): int
    {
        return DefaultPriority::STRING_PARSER;
    }

    public function supports(YamlReference $yaml): bool
    {
        $firstLine = trim($yaml->firstLine ?? '');

        // YamlNullParser takes the empty string first, so this parser only gets it behind an unclaimed tag (`!Foo`)
        if ($firstLine === '') {
            return true;
        }

        // This parser is the catch-all and is asked last, so every parser above it has already declined the line.
        // YamlNumberParser is one of them, which is why there is no number check here.

        // Quoted and unquoted strings each get their own pattern, which keeps both easier to maintain and debug
        if (preg_match(self::QUOTED_SCALAR_PATTERN, $firstLine) === 1) {
            return true;
        }

        // A quote that does not close on the line holds the rest of it, colons included
        if (preg_match(self::QUOTED_SCALAR_START_PATTERN, $firstLine, $matches) === 1 && isset($matches['unclosed'])) {
            return true;
        }

        // Matches any run of characters in which no colon is followed by whitespace or the line end. A colon that
        // opens the line is the exception, because no key stands in front of it, so `:` and `: v` are the scalars
        // Symfony reads. YamlMappingParser routes mapping lines itself. A line that carries a mapping colon anywhere
        // else and that nobody claims is a structure we don't support yet (`{a: b}`, `[a: b]`). Reading it as a plain
        // string would lose it silently, so this parser declines it and the parse fails loudly.
        return preg_match('/^(?!-\s|\? )[\s\S][^:]*+(?::(?!\s|$)[^:]*+)*+$/', $firstLine) === 1;
    }

    /**
     * @return string[]
     */
    public function getTags(): array
    {
        return ['!!str', '!!binary'];
    }

    public function parsesUnclaimedTags(): bool
    {
        return true;
    }

    public function willReturn(): string
    {
        return YamlString::class;
    }

    /**
     * @param array<string, mixed> $options {@see self::OPTION_PARENT_INDENT}, {@see self::OPTION_NO_BLOCK_SCALAR}
     *
     * @throws ParserException On an unparsable block scalar, a quoted scalar that is not quoted from end to end, an
     *                         unknown escape sequence, a plain scalar that starts with a reserved indicator, or an
     *                         option of the wrong type.
     */
    public function parse(YamlReference $yaml, ?YamlNode $parent = null, array $options = []): YamlNode
    {
        [$contentYaml, $lineComment] = $this->stripLineComments($yaml, true);

        // A separate method parses block scalars ("|" or ">"). The option is read first on purpose. Its reader guards
        // the option's type, and putting it behind the indicator test would leave that guard untested.
        if (
            !$this->readNoBlockScalarOption($options)
            && \in_array(substr(trim($contentYaml->firstLine ?? ''), 0, 1), ['|', '>'], true)
        ) {
            return $this->parseBlockScalar($yaml, $contentYaml, $parent, $lineComment, $options);
        }

        $firstLineColumn = $this->readFirstLineColumnOption($options);
        [$sourceYaml, $trailingComment] = $this->stripScalarComment($contentYaml, $firstLineColumn);

        $string = trim((string) $sourceYaml);
        $type = match (true) {
            preg_match(self::QUOTED_SCALAR_PATTERN, $string) !== 1 => StringType::PLAIN,
            $string[0] === '\'' => StringType::SINGLE_QUOTED,
            default => StringType::DOUBLE_QUOTED,
        };

        // A plain scalar can not start with a quote, so this is a quoted scalar that is not quoted from end to end
        if ($type === StringType::PLAIN && \in_array(substr($string, 0, 1), ['\'', '"'], true)) {
            preg_match(self::MULTI_LINE_QUOTED_SCALAR_PATTERN, $string, $matches);

            throw new ParserException(
                isset($matches['unclosed'])
                    ? 'Can not parse quoted scalar. Its closing quote is missing.'
                    : 'Can not parse quoted scalar. Only a comment can follow its closing quote.',
                $yaml,
            );
        }

        // Symfony accepts a reserved indicator behind "!!str", because it reads the tag and the scalar as one string
        $tag = $options[AbstractNodeParser::OPTION_TAG] ?? null;
        if (
            $type === StringType::PLAIN
            && \in_array(substr($string, 0, 1), ['@', '`', '%'], true)
            && !($tag instanceof Tag && $tag->resolvedName() === '!!str')
        ) {
            throw new ParserException(
                'Can not parse plain scalar. The reserved indicator "'.$string[0].'" can not start it. Quote the '
                .'scalar instead.',
                $yaml,
            );
        }

        [$string, $continuationIndent, $lineBreakColumn] = $this->foldScalarLines(
            $string,
            $type,
            $this->readParentIndentOption($options),
            $firstLineColumn + strspn((string) $sourceYaml, ' '),
            $yaml,
        );

        if ($type !== StringType::PLAIN) {
            $content = substr($string, 1, -1);

            // A single-quoted scalar knows exactly one escape, the doubled single quote. A backslash escapes nothing
            // in it (YAML 1.2.2 section 7.3.2).
            if ($type === StringType::SINGLE_QUOTED) {
                $string = str_replace('\'\'', '\'', $content);
            } else {
                $string = $this->unescapeDoubleQuoted($content);
            }
        }

        $format = match ($type) {
            StringType::PLAIN => new StringFormat()->asPlain(),
            StringType::SINGLE_QUOTED => new StringFormat()->asSingleQuoted(),
            StringType::DOUBLE_QUOTED => new StringFormat()->asDoubleQuoted(),
        };

        return new YamlString(
            $string,
            format: $format->withContinuationIndent($continuationIndent)->withLineBreakColumn($lineBreakColumn),
            lineComment: $lineComment,
            trailingComment: $trailingComment,
            parent: $parent,
            yaml: $yaml,
        );
    }

    /**
     * Folds a scalar that spans lines into the one line it means, and reports the indentation its continuation lines
     * were written with and the column its lines were broken at. A scalar on one line comes back unchanged, with
     * nothing to record.
     *
     * A line break between two lines becomes a space. A blank line becomes a line break, so a run of `n`
     * breaks yields `n - 1`. A line that ends in a backslash joins the next one with nothing in between. Each line
     * loses the spaces around it, except an escaped space (YAML 1.2.2 section 7.3).
     *
     * @param int $firstLineColumn The column the scalar starts at in its line, which the end of its first line counts
     *                             from.
     *
     * @return array{0: string, 1: null|int, 2: null|int} The folded scalar, the indentation of its first continuation
     *                                                    line and the guessed line break column. The indentation
     *                                                    counts from the node the scalar hangs under, the way a block
     *                                                    scalar's body indentation does. The indentation and the
     *                                                    column are null for a scalar that stays on one line.
     *
     * @throws ParserException When a plain scalar's continuation line carries a mapping colon, which Symfony rejects
     *                         as well.
     */
    private function foldScalarLines(
        string $scalar,
        StringType $type,
        int $parentIndent,
        int $firstLineColumn,
        YamlReference $yaml,
    ): array {
        $isPlain = $type === StringType::PLAIN;
        $continuationIndent = null;
        $lineEnds = [];
        $folded = '';

        // The first line opens the scalar, so nothing is folded in front of it
        $foldsWithoutSpace = true;

        foreach (explode("\n", $scalar) as $index => $line) {
            $line = rtrim($line, "\r");
            $isBlank = trim($line) === '';
            $lineEnds[] = ($index === 0 ? $firstLineColumn : 0) + mb_strlen(rtrim($line));
            $continuesLine = !$isBlank && $this->endsWithLineContinuation($line, $type);

            $content = $line;
            if ($index > 0) {
                // Symfony rejects a mapping colon in a plain scalar spanning lines, and so do we
                if ($isPlain && preg_match('/:(?:\s|$)/', $line) === 1) {
                    throw new ParserException(
                        'Can not parse plain multi-line scalar. A colon can not be used in it.',
                        $yaml,
                    );
                }

                if (!$isBlank) {
                    $continuationIndent ??= strspn($line, ' ') - $parentIndent;
                }

                $content = ltrim($line, ' ');
            }

            if ($continuesLine) {
                $content = substr($content, 0, -1);
            } elseif ($isPlain) {
                $content = rtrim($content);
            } else {
                $content = rtrim($content, ' ');

                // A backslash in front of the spaces escapes the first of them
                if ($this->endsWithLineContinuation($content, $type)) {
                    $content .= ' ';
                }
            }

            $folded .= match (true) {
                // A blank line folds to a line break only between two content lines. A scalar that holds nothing at
                // all is the empty string, which is what a "!!str" over an empty YAML string resolves to.
                $isBlank && $index > 0 => "\n",
                $foldsWithoutSpace => $content,
                default => ' '.$content,
            };

            $foldsWithoutSpace = $isBlank || $continuesLine;
        }

        return [
            $folded,
            $continuationIndent,
            str_contains($scalar, "\n") ? $this->guessLineBreakColumn($lineEnds) : null,
        ];
    }

    /**
     * Tells whether the line escapes the line break behind it and so joins the next line without a fold.
     *
     * Only a double-quoted scalar escapes anything. It writes a literal backslash as `\\`, so only an odd run of
     * backslashes continues the line. In every other style a backslash is an ordinary character (YAML 1.2.2 section
     * 7.3). Symfony's whole-document fallback disagrees here with its own reading of a mapping value.
     */
    private function endsWithLineContinuation(string $line, StringType $type): bool
    {
        return $type === StringType::DOUBLE_QUOTED && strspn(strrev($line), '\\') % 2 === 1;
    }

    /**
     * Reads a literal (`|`) or folded (`>`) block scalar. It reads the header and the body below it, and takes the
     * body's own indentation off. The node's data is the resolved text, while its reference still covers the header
     * and the body as they were written.
     *
     * @param null|YamlNode<mixed> $parent
     * @param array<string, mixed> $options
     *
     * @throws ParserException On a malformed header, an under-indented body line, or an option of the wrong type.
     */
    private function parseBlockScalar(
        YamlReference $yaml,
        YamlReference $contentYaml,
        ?YamlNode $parent,
        ?LineComment $lineComment,
        array $options,
    ): YamlString {
        // Only the header line gets its trailing comment cut. On the whole YAML string, stripTrailingComment() would
        // end the reference at the comment and drop the body. Its multi-line continuation would also claim every
        // body line whose '#' sign sits in the header comment's column.
        $headerLine = $contentYaml->firstLine ?? '';
        $headerYaml = $contentYaml->newFromSelf($contentYaml->start, \strlen($headerLine));
        [$headerWithoutComment, $trailingComment] = $this->stripTrailingComment(
            $headerYaml,
            $this->readFirstLineColumnOption($options),
        );

        [$type, $chomping, $indentationIndicator, $chompingBeforeIndentation] = $this->readBlockScalarHeader(
            trim((string) $headerWithoutComment),
            $yaml,
        );
        $parentIndent = $this->readParentIndentOption($options);

        // Symfony reads "|0" as "detect the indentation", so a zero indicator counts as no indicator here too
        $indentation = null;
        if ($indentationIndicator !== null && $indentationIndicator > 0) {
            $indentation = $parentIndent + $indentationIndicator;
        }

        [$bodyLines, $endsWithLineBreak, $bodyIndentation, $lineEnds] = $this->readBlockScalarBody(
            $yaml,
            $contentYaml,
            $indentation,
        );

        if ($type === StringType::LITERAL) {
            $text = implode("\n", $bodyLines);
        } else {
            $text = $this->foldBlockScalarLines($bodyLines);
        }
        if ($endsWithLineBreak) {
            $text .= "\n";
        }

        return new YamlString(
            $this->chomp($text, $chomping),
            format: ($type === StringType::LITERAL ? new StringFormat()->asLiteral() : new StringFormat()->asFolded())
                ->withChomping($chomping)
                ->withIndentationIndicator($indentationIndicator)
                ->withChompingBeforeIndentation($chompingBeforeIndentation)
                // The indicator counts from the parent node, so the body's indentation is recorded the same way
                ->withBodyIndentation($bodyIndentation === null ? null : $bodyIndentation - $parentIndent)
                ->withLineBreakColumn($type === StringType::FOLDED ? $this->guessLineBreakColumn($lineEnds) : null),
            lineComment: $lineComment,
            trailingComment: $trailingComment,
            parent: $parent,
            yaml: $yaml,
        );
    }

    /**
     * Reads the header line of a block scalar, such as `|`, `>-`, `|2` or `>+2`, without its trailing comment.
     *
     * @return array{0: StringType, 1: ChompingIndicator, 2: null|int, 3: bool} The style, the chomping behavior, the
     *                                                                          indentation indicator and the order the
     *                                                                          two indicators were written in.
     *
     * @throws ParserException When the line is no valid header.
     */
    private function readBlockScalarHeader(string $header, YamlReference $yaml): array
    {
        if (preg_match(self::BLOCK_SCALAR_HEADER_PATTERN, $header, $matches) !== 1) {
            throw new ParserException(
                'Can not parse block scalar. "'.addslashes($header).'" is not a valid header.',
                $yaml,
            );
        }

        // The pattern admits at most one sign, so looking for it is enough to tell the three behaviors apart
        $modifiers = $matches['modifiers'] ?? '';
        $chomping = match (true) {
            str_contains($modifiers, '-') => ChompingIndicator::STRIP,
            str_contains($modifiers, '+') => ChompingIndicator::KEEP,
            default => ChompingIndicator::CLIP,
        };

        $digits = trim($modifiers, '+-');
        $indentationIndicator = $digits === '' ? null : (int) $digits;

        return [
            $matches['style'] === '|' ? StringType::LITERAL : StringType::FOLDED,
            $chomping,
            $indentationIndicator,
            // A clipping block scalar writes no chomping indicator, so only "|-2" and "|2-" have an order to record
            $chomping !== ChompingIndicator::CLIP && $indentationIndicator !== null && !ctype_digit($modifiers[0]),
        ];
    }

    /**
     * Returns the body lines of a block scalar with their common indentation taken off, whether the last line ended
     * with a line break, the indentation that was taken off, and the column each line that is not blank ends at. A
     * CRLF line ending resolves to a plain "\n", as in Symfony.
     *
     * @param null|int $indentation The indentation the header's indicator asks for, or null to take it from the first
     *                              body line that is not blank.
     *
     * @return array{0: list<string>, 1: bool, 2: null|int, 3: list<int>} The third value stays null for a body
     *                                                                    without a single line to take an indentation
     *                                                                    from.
     *
     * @throws ParserException When a body line is indented less than the block scalar body is.
     */
    private function readBlockScalarBody(YamlReference $yaml, YamlReference $contentYaml, ?int $indentation): array
    {
        $bodyLines = [];
        $lineEnds = [];
        $endsWithLineBreak = false;
        $isHeaderLine = true;

        foreach ($contentYaml->lines() as $line) {
            if ($isHeaderLine) {
                $isHeaderLine = false;

                continue;
            }

            $content = rtrim($line, "\r\n");
            $endsWithLineBreak = $content !== $line;

            // A blank line ahead of the first content line has no indentation to go by yet. Once there is one, a run
            // of spaces longer than it keeps the spaces beyond it, same as in Symfony.
            if (trim($content) === '') {
                $bodyLines[] = $indentation === null ? '' : substr($content, $indentation);

                continue;
            }

            $lineIndentation = strspn($content, ' ');
            $indentation ??= $lineIndentation;
            if ($lineIndentation < $indentation) {
                throw new ParserException(\sprintf(
                    'Can not parse block scalar. Its body line "%s" is indented with less than %d spaces.',
                    addslashes($content),
                    $indentation,
                ), $yaml);
            }

            $bodyLines[] = substr($content, $indentation);
            $lineEnds[] = mb_strlen($content);
        }

        return [$bodyLines, $endsWithLineBreak, $indentation, $lineEnds];
    }

    /**
     * Folds the body lines of a `>` block scalar. A line break between two equally indented lines becomes a space. A
     * blank line and a line indented deeper than the body keep their line breaks (YAML 1.2.2 section 8.1.3).
     *
     * @param list<string> $bodyLines
     */
    private function foldBlockScalarLines(array $bodyLines): string
    {
        // A body of only blank lines has no content for them to separate. It resolves the way the literal style does,
        // with one line break between the lines instead of one per line.
        if (implode('', $bodyLines) === '') {
            return implode("\n", $bodyLines);
        }

        $text = '';

        // Null until the first line that is not blank. Blank lines in between do not change it.
        $previousContentLineIsIndented = null;

        foreach ($bodyLines as $index => $bodyLine) {
            $isBlank = $bodyLine === '';
            $isIndented = !$isBlank && $bodyLine[0] === ' ';

            $text .= match (true) {
                $isBlank => "\n",
                $previousContentLineIsIndented === null => $bodyLine,
                $isIndented, $previousContentLineIsIndented => "\n".$bodyLine,
                $bodyLines[$index - 1] === '' => $bodyLine,
                default => ' '.$bodyLine,
            };

            $previousContentLineIsIndented = $isBlank ? $previousContentLineIsIndented : $isIndented;
        }

        return $text;
    }

    /**
     * Returns the first column that every line ends at or before, or the last column when the lines are longer than
     * all of them.
     *
     * @param list<int> $lineEnds The column each line ends at.
     */
    private function guessLineBreakColumn(array $lineEnds): int
    {
        foreach (self::LINE_BREAK_COLUMNS as $column) {
            if (array_all($lineEnds, static fn (int $lineEnd): bool => $lineEnd <= $column)) {
                return $column;
            }
        }

        return array_last(self::LINE_BREAK_COLUMNS);
    }

    /**
     * Applies the header's chomping indicator to the line breaks trailing the resolved text.
     */
    private function chomp(string $text, ChompingIndicator $chomping): string
    {
        return match ($chomping) {
            ChompingIndicator::CLIP => str_ends_with($text, "\n") ? rtrim($text, "\n")."\n" : $text,
            ChompingIndicator::STRIP => rtrim($text, "\n"),
            ChompingIndicator::KEEP => $text,
        };
    }

    /**
     * @param array<string, mixed> $options
     *
     * @throws ParserException If the option is set but not an integer.
     */
    private function readParentIndentOption(array $options): int
    {
        // A node that is not told otherwise hangs under the document, which carries no indentation
        $parentIndent = $options[self::OPTION_PARENT_INDENT] ?? 0;

        if (!\is_int($parentIndent)) {
            throw new ParserException(\sprintf(
                'Option "%s" of the YamlStringParser has to be an integer, %s given.',
                self::OPTION_PARENT_INDENT,
                get_debug_type($parentIndent),
            ));
        }

        return $parentIndent;
    }

    /**
     * @param array<string, mixed> $options
     *
     * @throws ParserException If the option is set but not a boolean.
     */
    private function readNoBlockScalarOption(array $options): bool
    {
        $noBlockScalar = $options[self::OPTION_NO_BLOCK_SCALAR] ?? false;

        if (!\is_bool($noBlockScalar)) {
            throw new ParserException(\sprintf(
                'Option "%s" of the YamlStringParser has to be a boolean, %s given.',
                self::OPTION_NO_BLOCK_SCALAR,
                get_debug_type($noBlockScalar),
            ));
        }

        return $noBlockScalar;
    }

    /**
     * Resolves the escape sequences of a double-quoted scalar, per YAML 1.2.2 section 5.7. The set is closed, so
     * anything outside it is an error, `\'` and C-style octal included. Symfony behaves the same.
     *
     * @see https://yaml.org/spec/1.2.2/#57-escaped-characters
     */
    private function unescapeDoubleQuoted(string $string): string
    {
        $unescaped = preg_replace_callback(
            self::ESCAPE_SEQUENCE_PATTERN,
            fn (array $matches): string => match ($matches[1][0]) {
                '0' => "\0",
                'a' => "\x07",
                'b' => "\x08",
                't', "\t" => "\t",
                'n' => "\n",
                'v' => "\x0B",
                'f' => "\x0C",
                'r' => "\r",
                'e' => "\x1B",
                ' ' => ' ',
                '"' => '"',
                '/' => '/',
                '\\' => '\\',
                'N' => "\u{0085}",
                '_' => "\u{00A0}",
                'L' => "\u{2028}",
                'P' => "\u{2029}",
                'x', 'u', 'U' => $this->yamlCodePointToPHPUtf8($matches[1]),
                default => throw new ParserException(
                    'Can not parse string. Found unknown escape character "\\'.$matches[1].'".',
                ),
            },
            $string,
        );

        // The pattern runs in UTF-8 mode, so a scalar holding invalid UTF-8 fails the match outright. The message
        // leaves the offending bytes out on purpose, because they would travel straight into a log.
        if ($unescaped === null) {
            throw new ParserException('Can not parse string. It is not valid UTF-8.');
        }

        return $unescaped;
    }

    /**
     * Turns the hexadecimal body of a `\xNN`, `\uNNNN` or `\UNNNNNNNN` escape, or of a surrogate pair
     * `\uNNNN\uNNNN`, into its PHP equivalent UTF-8 encoding.
     */
    private function yamlCodePointToPHPUtf8(string $escapeSequence): string
    {
        $codePoint = \intval(substr($escapeSequence, 1), 16);

        // For a surrogate pair `intval()` stops at the second backslash, so it read the high surrogate only.
        if (\strlen($escapeSequence) === 11) {
            $codePoint = 0x10000 + (($codePoint - 0xD800) << 10) + \intval(substr($escapeSequence, 7), 16) - 0xDC00;
        }

        // A surrogate (U+D800 to U+DFFF) outside a pair and anything past U+10FFFF have no UTF-8 encoding. Symfony
        // wraps them with `% 0x200000` and emits bytes that are not valid UTF-8, so we diverge on purpose and refuse
        // them.
        if ($codePoint > 0x10FFFF || ($codePoint >= 0xD800 && $codePoint <= 0xDFFF)) {
            throw new ParserException(
                'Can not parse string. Escape sequence "\\'.$escapeSequence.'" is not a valid unicode code point.',
            );
        }

        return mb_chr($codePoint, 'UTF-8');
    }
}
