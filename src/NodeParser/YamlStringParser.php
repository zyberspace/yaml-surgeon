<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeParser;

use YamlSurgeon\Exception\ParserException;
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
     * Easier to read variant: /^(?:"(?:[^"\\]|\\.)*"|'(?:[^']|'')*')$/
     */
    public const string QUOTED_SCALAR_PATTERN = '/^(?:"(?:[^"\\\]|\\\.)*"|\'(?:[^\']|\'\')*\')$/';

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

        // Any run of characters in which no colon is followed by whitespace or the end of the line.
        // Routing a mapping line is the YamlMappingParser's own business, but a line that carries a mapping colon and
        // is claimed by nobody is a structure we don't support yet (`: v`, `{a: b}`, `[a: b]`). Swallowing those as
        // plain strings would lose them silently, so this parser declines them and lets the parse fail loudly.
        return preg_match('/^(?!-\s|\? )(?:[^:]|:(?!\s|$))+$/', $firstLine) === 1;
    }

    public function willReturn(): string
    {
        return YamlString::class;
    }

    public function parse(YamlReference $yaml, ?YamlNode $parent = null, array $options = []): YamlNode
    {
        [$contentYaml, $lineComment] = $this->stripLineComments($yaml);
        [$sourceYaml, $trailingComment] = $this->stripTrailingComment(
            $contentYaml,
            $this->readFirstLineColumnOption($options),
        );

        $string = trim((string) $sourceYaml);

        // Only a scalar that is quoted from end to end gets unquoted. One that merely starts and ends with a quote
        // (`"a" "b"`) is a plain scalar and keeps every byte it was written with.
        if (preg_match(self::QUOTED_SCALAR_PATTERN, $string) === 1) {
            $content = substr($string, 1, -1);

            // A single quoted scalar knows exactly one escape: A doubled single quote. A backslash is not special in
            // it and escapes nothing (YAML 1.2.2 section 7.3.2).
            $string = $string[0] === '\''
                ? str_replace('\'\'', '\'', $content)
                : $this->unescapeDoubleQuoted($content);
        }

        return new YamlString($string, $parent, $yaml, $lineComment, $trailingComment);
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
