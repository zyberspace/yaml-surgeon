<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeParser;

use YamlSurgeon\Enum\ChompingIndicator;
use YamlSurgeon\Enum\StringType;
use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Format\StringFormat;
use YamlSurgeon\Node\Comment;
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
     * A scalar that is nothing but one quoted scalar, escapes included. Its possible colons (":") belong to the
     * scalar.
     *
     * {@see YamlMappingKeyValuePairParser::QUOTED_KEY_PATTERN} is the same shape, but opened up with `^\s*` and left
     * unanchored at the end, because a mapping key only ever starts its line. {@see YamlMappingParser::supports()}
     * reuses this one as is, to decline the very scalars it claims here.
     *
     * The "s" modifier is what lets a backslash escape the line break behind it, which is how a double-quoted
     * scalar spells a line continuation. Without it `"foo \<newline>  bar"` would be no quoted scalar at all.
     *
     * Easier to read variant: /^(?:"(?:[^"\\]|\\.)*"|'(?:[^']|'')*')$/s
     */
    public const string QUOTED_SCALAR_PATTERN = '/^(?:"(?:[^"\\\]|\\\.)*"|\'(?:[^\']|\'\')*\')$/s';

    /**
     * Option for {@see self::parse()} carrying the indentation of the node the scalar hangs under. A block scalar's
     * indentation indicator is relative to it, so `b: |2` two levels deep starts its body at column four.
     *
     * Set by {@see YamlMappingParser} and {@see YamlSequenceParser} from the indentation of the block the scalar
     * belongs to, and relayed unchanged by the key/value pair and sequence item parsers.
     */
    public const string OPTION_PARENT_INDENT = 'parentIndent';

    /**
     * Option for {@see self::parse()} to read a region that can not be a block scalar as a plain scalar, header
     * indicators and all.
     *
     * Set by {@see YamlMappingKeyValuePairParser} for a mapping key: a block scalar can never be one, so `|: v` keeps
     * the key "|" instead of resolving to a literal block scalar with an empty body.
     */
    public const string OPTION_NO_BLOCK_SCALAR = 'noBlockScalar';

    /**
     * The whole header line of a block scalar, without its trailing comment: the style indicator, then an optional
     * indentation indicator and an optional chomping indicator in either order. The same set of modifiers Symfony
     * accepts, so `|10` and `|0` are headers here as well, even though the spec spells the indicator as a single
     * digit from 1 to 9.
     *
     * A first line that opens with "|" or ">" and does not match this is invalid YAML: neither indicator can start a
     * plain scalar.
     */
    private const string BLOCK_SCALAR_HEADER_PATTERN = '/^(?<style>[|>])(?<modifiers>\d+[+-]?|[+-]\d*)?$/';

    /**
     * Escape sequence matcher for a double-quoted scalar, per YAML 1.2.2 section 5.7.
     *
     * Easier to read variant: /\\(x[0-9a-fA-F]{2}|u[0-9a-fA-F]{4}|U[0-9a-fA-F]{8}|.)/u
     *
     * @see https://yaml.org/spec/1.2.2/#57-escaped-characters
     */
    private const string ESCAPE_SEQUENCE_PATTERN = '/\\\(x[0-9a-fA-F]{2}|u[0-9a-fA-F]{4}|U[0-9a-fA-F]{8}|.)/u';

    public function getPriority(): int
    {
        return DefaultPriority::STRING_PARSER;
    }

    public function supports(YamlReference $yaml): bool
    {
        $firstLine = trim($yaml->firstLine ?? '');

        // General:
        // This parser is the catch-all and is asked last, so every parser above it has already declined the line. The
        // YamlNumberParser among them, which is why there is no number check here.

        // Check quoted and unquoted strings via their own regex patterns (easier to maintain & debug)
        if (preg_match(self::QUOTED_SCALAR_PATTERN, $firstLine) === 1) {
            return true;
        }

        // Any run of characters in which no colon is followed by whitespace or the end of the line, except for one
        // that opens the line: a key is missing in front of it, so `:` and `: v` are the scalars Symfony reads there.
        // Routing a mapping line is the YamlMappingParser's own business, but a line that carries a mapping colon
        // anywhere else and is claimed by nobody is a structure we don't support yet (`{a: b}`, `[a: b]`). Swallowing
        // those as plain strings would lose them silently, so this parser declines them and lets the parse fail
        // loudly. The empty string is declined as well, which is what leaves it to the YamlNullParser alone.
        return preg_match('/^(?!-\s|\? )(?::(?=\s|$)|[^:]|:(?!\s|$))(?:[^:]|:(?!\s|$))*$/', $firstLine) === 1;
    }

    /**
     * @return string[]
     */
    public function getTags(): array
    {
        return ['!!str', '!!binary'];
    }

    public function willReturn(): string
    {
        return YamlString::class;
    }

    /**
     * @param array<string, mixed> $options {@see self::OPTION_PARENT_INDENT}, {@see self::OPTION_NO_BLOCK_SCALAR}
     *
     * @throws ParserException On an unparsable block scalar, an unknown escape sequence, or an option of the wrong
     *                         type.
     */
    public function parse(YamlReference $yaml, ?YamlNode $parent = null, array $options = []): YamlNode
    {
        [$contentYaml, $lineComment] = $this->stripLineComments($yaml);

        // Block scalars ("|" or ">") are parsed via a separate method. The option is read first on purpose: it guards
        // its own type, and short-circuiting it behind the indicator test would leave that guard untested.
        if (
            !$this->readNoBlockScalarOption($options)
            && \in_array(substr(trim($contentYaml->firstLine ?? ''), 0, 1), ['|', '>'], true)
        ) {
            return $this->parseBlockScalar($yaml, $contentYaml, $parent, $lineComment, $options);
        }

        [$sourceYaml, $trailingComment] = $this->stripScalarComment(
            $contentYaml,
            $this->readFirstLineColumnOption($options),
        );

        // Only a scalar that is quoted from end to end gets unquoted. One that merely starts and ends with a quote
        // (`"a" "b"`) is a plain scalar and keeps every byte it was written with.
        $string = trim((string) $sourceYaml);
        $type = match (true) {
            preg_match(self::QUOTED_SCALAR_PATTERN, $string) !== 1 => StringType::PLAIN,
            $string[0] === '\'' => StringType::SINGLE_QUOTED,
            default => StringType::DOUBLE_QUOTED,
        };

        [$string, $continuationIndent] = $this->foldScalarLines(
            $string,
            $type,
            $this->readParentIndentOption($options),
            $yaml,
        );

        if ($type !== StringType::PLAIN) {
            $content = substr($string, 1, -1);

            // A single quoted scalar knows exactly one escape: A doubled single quote. A backslash is not special in
            // it and escapes nothing (YAML 1.2.2 section 7.3.2).
            $string = $type === StringType::SINGLE_QUOTED
                ? str_replace('\'\'', '\'', $content)
                : $this->unescapeDoubleQuoted($content);
        }

        return new YamlString(
            new StringFormat($type, null, null, null, null, $continuationIndent),
            $string,
            $parent,
            $yaml,
            $lineComment,
            $trailingComment,
        );
    }

    /**
     * Folds a scalar that spans lines into the one line it means, and reports the indentation its continuation lines
     * were written with. A scalar that stays on one line comes back out unchanged, without an indentation to record.
     *
     * The line break between two lines becomes a space, a blank line becomes a line break of its own — so a run of
     * `n` breaks means `n - 1` of them — and a line ending in a backslash joins the next one with nothing in
     * between. A plain scalar loses the white space around each of its lines, while a quoted one keeps everything
     * inside its quotes apart from the indentation of its continuation lines. All of it is Symfony's reading (see
     * Parser::lexInlineQuotedString() and the multi-line branch of Parser::parse()).
     *
     * @return array{0: string, 1: null|int} The folded scalar, and the indentation of its first continuation line,
     *                                       counted from the node it hangs under the way a block scalar's body
     *                                       indentation is. Null for a scalar that stays on one line.
     *
     * @throws ParserException When a plain scalar's continuation line carries a mapping colon, which Symfony rejects
     *                         as well.
     */
    private function foldScalarLines(string $scalar, StringType $type, int $parentIndent, YamlReference $yaml): array
    {
        $isPlain = $type === StringType::PLAIN;
        $continuationIndent = null;
        $folded = '';
        // The first line opens the scalar, so nothing is folded in front of it
        $foldsWithoutSpace = true;

        foreach (explode("\n", $scalar) as $index => $line) {
            $line = rtrim($line, "\r");
            $isBlank = trim($line) === '';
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

        return [$folded, $continuationIndent];
    }

    /**
     * Whether the line escapes the break behind it and so joins the next line without a fold.
     *
     * Only a double quoted scalar escapes anything, and it writes its own backslash as `\\`, so only an odd run of
     * them continues the line. In every other style a backslash is an ordinary character (YAML 1.2.2 section 7.3),
     * which is where Symfony's whole-document fallback disagrees with its own reading of a mapping value.
     */
    private function endsWithLineContinuation(string $line, StringType $type): bool
    {
        return $type === StringType::DOUBLE_QUOTED && strspn(strrev($line), '\\') % 2 === 1;
    }

    /**
     * Reads a literal (`|`) or folded (`>`) block scalar: its header, and the body below it with the body's own
     * indentation taken off. The node's data is the resolved text, while its reference keeps covering the header and
     * the body as they were written.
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
        ?Comment $lineComment,
        array $options,
    ): YamlString {
        // The trailing comment is cut from the header line alone. stripTrailingComment() shortens the reference to
        // end at the comment, which would drop the body, and its multi-line continuation would claim the body lines
        // whose "#" sign happens to sit in the header comment's column.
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

        // A zero indicator is no indicator: Symfony reads "|0" as "detect the indentation", and so do we.
        $indentation = $indentationIndicator !== null && $indentationIndicator > 0
            ? $parentIndent + $indentationIndicator
            : null;

        [$bodyLines, $endsWithLineBreak, $bodyIndentation] = $this->readBlockScalarBody(
            $yaml,
            $contentYaml,
            $indentation,
        );

        $text = $type === StringType::LITERAL
            ? implode("\n", $bodyLines)
            : $this->foldBlockScalarLines($bodyLines);
        if ($endsWithLineBreak) {
            $text .= "\n";
        }

        return new YamlString(
            new StringFormat(
                $type,
                $chomping,
                $indentationIndicator,
                $chompingBeforeIndentation,
                // The indicator counts from the parent node, so the body's indentation is recorded the same way
                $bodyIndentation === null ? null : $bodyIndentation - $parentIndent,
                // A block scalar's body is no continuation of its header line
                null,
            ),
            $this->chomp($text, $chomping),
            $parent,
            $yaml,
            $lineComment,
            $trailingComment,
        );
    }

    /**
     * Reads the header line of a block scalar: `|`, `>-`, `|2`, `>+2` and the like, without its trailing comment.
     *
     * @return array{0: StringType, 1: ChompingIndicator, 2: null|int, 3: null|bool} The style, the chomping behavior,
     *                                                                               the indentation indicator and the
     *                                                                               order the two were written in.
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
            $chomping !== ChompingIndicator::CLIP && $indentationIndicator !== null
                ? !ctype_digit($modifiers[0])
                : null,
        ];
    }

    /**
     * The body lines of a block scalar with their common indentation taken off, whether the last of them ended with a
     * line break, and the indentation that was taken off. A CRLF line ending resolves to a plain "\n", same as in
     * Symfony.
     *
     * @param null|int $indentation The indentation the header's indicator asks for, or null to take it from the first
     *                              body line that is not blank.
     *
     * @return array{0: list<string>, 1: bool, 2: null|int} The third value stays null for a body without a single
     *                                                      line to take an indentation from.
     *
     * @throws ParserException When a body line is indented less than the block scalar body is.
     */
    private function readBlockScalarBody(YamlReference $yaml, YamlReference $contentYaml, ?int $indentation): array
    {
        $bodyLines = [];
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
        }

        return [$bodyLines, $endsWithLineBreak, $indentation];
    }

    /**
     * Folds the body lines of a `>` block scalar: a line break between two equally indented lines becomes a space,
     * while a blank line and a line that is indented deeper than the body keep theirs (YAML 1.2.2 section 8.1.3).
     *
     * @param list<string> $bodyLines
     */
    private function foldBlockScalarLines(array $bodyLines): string
    {
        // A body of nothing but blank lines has no content for them to separate, so it resolves the same as the
        // literal style, so one line break between the lines instead of one per line.
        if (implode('', $bodyLines) === '') {
            return implode("\n", $bodyLines);
        }

        $text = '';
        $previousLineIsIndented = false;
        // The first line is treated as if a blank one preceded it, so that it opens the text without a fold
        $previousLineIsBlank = true;

        foreach ($bodyLines as $bodyLine) {
            $isBlank = $bodyLine === '';
            $isIndented = !$isBlank && $bodyLine[0] === ' ';

            $text .= match (true) {
                $isBlank => "\n",
                $isIndented, $previousLineIsIndented => "\n".$bodyLine,
                $previousLineIsBlank => $bodyLine,
                default => ' '.$bodyLine,
            };

            $previousLineIsIndented = $isIndented;
            $previousLineIsBlank = $isBlank;
        }

        return $text;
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
     * anything outside of it, e.g. `\'` and C style octal among them, is an error. Same behavior as symfony/yaml.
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

        // The pattern is applied in UTF-8 mode, so a scalar holding invalid UTF-8 fails the match outright. The
        // offending bytes are deliberately kept out of the message, as they would travel straight into a log.
        if ($unescaped === null) {
            throw new ParserException('Can not parse string. It is not valid UTF-8.');
        }

        return $unescaped;
    }

    /**
     * Turns the hexadecimal body of a `\xNN`, `\uNNNN` or `\UNNNNNNNN` escape into its PHP equivalent UTF-8 encoding.
     */
    private function yamlCodePointToPHPUtf8(string $escapeSequence): string
    {
        $codePoint = \intval(substr($escapeSequence, 1), 16);

        // A lone surrogate (U+D800 to U+DFFF) and anything past U+10FFFF have no UTF-8 encoding. symfony/yaml wraps
        // those around with `% 0x200000` and emits byte sequences that are not valid UTF-8, so refusing them is a
        // deliberate divergence from it.
        if ($codePoint > 0x10FFFF || ($codePoint >= 0xD800 && $codePoint <= 0xDFFF)) {
            throw new ParserException(
                'Can not parse string. Escape sequence "\\'.$escapeSequence.'" is not a valid unicode code point.',
            );
        }

        return mb_chr($codePoint, 'UTF-8');
    }
}
