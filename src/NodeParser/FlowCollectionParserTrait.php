<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeParser;

use YamlSurgeon\BlockParser\BlockParser;
use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Format\FlowCollectionFormat;
use YamlSurgeon\Node\TrailingComment;
use YamlSurgeon\YamlReference;

/**
 * Walks a flow collection character by character, because no pattern can read one. A comma or a bracket inside a
 * quoted scalar, a comment or a nested collection is an ordinary character, so `["]", '}']` and `["x, y", 'z, w']`
 * defeat every pattern.
 *
 * {@see BlockParser} runs the same walk line by line. It keeps a flow collection that spans lines in one block, however
 * its continuation lines are indented.
 */
trait FlowCollectionParserTrait
{
    /**
     * Holds the {@see TrailingComment} behind the comma that follows a flow entry, on the comma's own line. The two
     * flow collection parsers cut it off the next entry and give it to the entry in front of the comma, because people
     * write a comment on the line of the entry it describes.
     *
     * @see CommentParserTrait::stripCommentBehindSeparator()
     */
    public const string OPTION_COMMENT_BEHIND_COMMA = 'commentBehindComma';

    /**
     * Holds the {@see FlowCollectionFormat::$indentation} the collection parser read, for its entries. An entry on a
     * new line that sits at that indentation records its spaces as `null`.
     */
    public const string OPTION_ENTRY_INDENTATION = 'entryIndentation';

    /**
     * @param array<string, mixed> $options
     *
     * @throws ParserException If the option is set but not an integer.
     */
    protected function readEntryIndentationOption(array $options): int
    {
        // An entry parsed without its collection counts from the default indentation
        $indentation = $options[self::OPTION_ENTRY_INDENTATION] ?? 2;

        if (!\is_int($indentation)) {
            throw new ParserException(\sprintf(
                'Option "%s" has to be an integer, %s given.',
                self::OPTION_ENTRY_INDENTATION,
                get_debug_type($indentation),
            ));
        }

        return $indentation;
    }

    /**
     * Returns the offsets of the opener the selected YAML starts with and of the closer that matches it.
     *
     * @return array{0: int, 1: int}
     *
     * @throws ParserException When the collection is never closed, or closed by the wrong kind of bracket.
     */
    protected function findBrackets(YamlReference $yaml): array
    {
        $text = (string) $yaml;
        $scan = $this->walkFlow($text, stopWhenClosed: true);

        if ($scan['mismatch'] !== null) {
            throw new ParserException(\sprintf(
                'Can not parse flow collection. "%s" is closed with a "%s".',
                $scan['mismatch'][0],
                $scan['mismatch'][1],
            ), $yaml);
        }

        if ($scan['opener'] === null || $scan['closer'] === null) {
            throw new ParserException(
                'Can not parse flow collection. "'.addslashes(trim($text)).'" is never closed.',
                $yaml,
            );
        }

        return [$yaml->start + $scan['opener'], $yaml->start + $scan['closer']];
    }

    /**
     * Tells whether the selected YAML holds anything besides whitespace and comments.
     */
    protected function hasContent(YamlReference $yaml): bool
    {
        return $this->walkFlow((string) $yaml)['segmentHasContent'] !== [false];
    }

    /**
     * Tells whether the last line of the selected YAML ends in a comment.
     */
    protected function endsInComment(YamlReference $yaml): bool
    {
        return $this->walkFlow(rtrim((string) $yaml))['isInComment'];
    }

    /**
     * Only whitespace and comments may follow a flow collection's closer. So `[1, 2] junk` fails loudly and does not
     * lose the junk.
     *
     * @throws ParserException When anything else follows it.
     */
    protected function guardNothingFollowsCloser(YamlReference $behind, YamlReference $yaml): void
    {
        if (!$this->hasContent($behind)) {
            return;
        }

        throw new ParserException(
            'Can not parse flow collection. "'.addslashes(trim((string) $behind)).'" follows its closing bracket.',
            $yaml,
        );
    }

    /**
     * Returns the column of an offset inside the selected YAML, counted from the beginning of its own line.
     *
     * A flow collection and its entries start in the middle of a line, so neither can take its column from the YAML
     * string it was cut out of. Only a trailing comment spanning lines needs the column, to compare the columns of
     * its '#' signs.
     */
    protected function columnOf(YamlReference $yaml, int $offset, int $firstLineColumn): int
    {
        $before = (string) $yaml->newFromSelf($yaml->start, $offset - $yaml->start);
        $lineBreak = strrpos($before, "\n");

        if ($lineBreak === false) {
            return $firstLineColumn + \strlen($before);
        }

        return \strlen($before) - $lineBreak - 1;
    }

    /**
     * Cuts the inside of a flow collection into its entries, at the commas that are not quoted, commented out or
     * nested inside another collection.
     *
     * A last entry that holds only whitespace and comments is no entry at all. It spells the trailing comma of
     * `[1, 2, ]`. A collection with nothing inside is empty, and its padding keeps `[   ]` apart from
     * `[]`.
     *
     * @return array{0: list<YamlReference>, 1: bool, 2: YamlReference} The entries, whether a trailing comma follows
     *                                                                  the last one, and the padding behind it
     */
    protected function splitEntries(YamlReference $interior): array
    {
        $text = (string) $interior;
        $scan = $this->walkFlow($text);

        $entries = [];
        $segmentStart = 0;
        $hasTrailingComma = false;
        $paddingStart = \strlen($text);
        foreach ($scan['segmentHasContent'] as $index => $hasContent) {
            $comma = $scan['commas'][$index] ?? null;
            $segmentEnd = $comma ?? \strlen($text);

            if (!$hasContent && $comma === null) {
                // The last segment holds no entry, so it is the padding in front of the closer
                $hasTrailingComma = $index > 0;
                $paddingStart = $segmentStart;

                break;
            }

            $entries[] = $interior->newFromSelf($interior->start + $segmentStart, $segmentEnd - $segmentStart);
            $segmentStart = $segmentEnd + 1;
        }

        return [
            $entries,
            $hasTrailingComma,
            $interior->newFromSelf($interior->start + $paddingStart, \strlen($text) - $paddingStart),
        ];
    }

    /**
     * Returns the offset of the colon that separates a flow mapping entry's key from its value. It returns null when
     * the entry has no such colon and is therefore a scalar.
     *
     * A colon separates only when whitespace, the entry's end or one of `,[]{}` follows it, or when it is glued to a
     * quoted key the way JSON writes `{"a":1}`. So `[x:y]` is the plain scalar `x:y`, exactly as in block style.
     */
    protected function findPairColon(YamlReference $entry): ?int
    {
        $scan = $this->walkFlow((string) $entry);

        return $scan['pairColon'] === null ? null : $entry->start + $scan['pairColon'];
    }

    /**
     * Returns the offset behind the last character of the selected YAML that is neither whitespace nor part of a
     * comment. A quoted scalar ends at its closing quote, so `'a` over `# b'` ends behind that quote.
     */
    protected function findContentEnd(YamlReference $yaml): int
    {
        return $yaml->start + $this->walkFlow((string) $yaml)['contentEnd'];
    }

    /**
     * Cuts the padding behind a flow collection's last entry into the whitespace in front of its closing comment, the
     * comment lines themselves, and the whitespace behind them.
     *
     * The padding holds only whitespace and comment lines, so every line is one or the other.
     *
     * @return array{0: string, 1: null|YamlReference, 2: string}
     */
    protected function splitClosingPadding(YamlReference $padding): array
    {
        $beforeLength = 0;
        $commentLength = 0;
        $afterLength = 0;
        $isInComment = false;

        foreach ($padding->lines() as $line) {
            $indent = strspn($line, ' ');
            $isCommentLine = ($line[$indent] ?? '') === '#';

            if ($isCommentLine) {
                $isInComment = true;
                $commentLength += \strlen($line) + $afterLength;
                $afterLength = 0;

                continue;
            }

            if ($isInComment) {
                $afterLength += \strlen($line);

                continue;
            }

            $beforeLength += \strlen($line);
        }

        if (!$isInComment) {
            return ['', null, (string) $padding];
        }

        $commentStart = $padding->start + $beforeLength;

        return [
            (string) $padding->newFromSelf($padding->start, $beforeLength),
            $padding->newFromSelf($commentStart, $commentLength),
            (string) $padding->newFromSelf($commentStart + $commentLength, $afterLength),
        ];
    }

    /**
     * Runs the character walk that every method above shares.
     *
     * @param bool $stopWhenClosed Stops at the closer that brings the depth back to zero, for a walk that starts on
     *                             an opener
     *
     * @return array{
     *     commas: list<int>,
     *     segmentHasContent: list<bool>,
     *     opener: null|int,
     *     closer: null|int,
     *     pairColon: null|int,
     *     mismatch: null|array{0: string, 1: string},
     *     isInComment: bool,
     *     contentEnd: int,
     * }
     */
    private function walkFlow(string $yaml, bool $stopWhenClosed = false): array
    {
        $depth = 0;
        $quote = null;
        $commas = [];
        $segmentHasContent = [];
        $hasContent = false;
        $opener = null;
        $closer = null;
        $pairColon = null;
        $expectedClosers = [];
        $mismatch = null;
        $quoteEnd = null;
        $isInComment = false;
        $contentEnd = 0;
        $previousCharacter = '';
        $previousNonSpace = '';
        $length = \strlen($yaml);

        for ($i = 0; $i < $length; $i++) {
            $character = $yaml[$i];

            if ($isInComment) {
                if ($character === "\n" || $character === "\r") {
                    $isInComment = false;
                    $previousCharacter = $character;
                }

                continue;
            }

            if ($quote !== null) {
                if ($character === '\\' && $quote === '"') {
                    // A double-quoted scalar escapes with a backslash, so both characters are skipped
                    $i++;
                } elseif ($character === $quote) {
                    // A single-quoted scalar escapes its quote by doubling it, so both characters are skipped
                    if ($quote === '\'' && ($yaml[$i + 1] ?? '') === '\'') {
                        $i++;
                    } else {
                        $quote = null;
                        $quoteEnd = $i + 1;
                        $contentEnd = $i + 1;
                        $previousCharacter = $character;
                        $previousNonSpace = $character;
                    }
                }

                continue;
            }

            if ($character === '#' && $this->opensComment($previousCharacter)) {
                $isInComment = true;
                $previousCharacter = $character;

                continue;
            }

            if (ctype_space($character)) {
                if ($quoteEnd === $i) {
                    $quoteEnd++;
                }

                $previousCharacter = $character;

                continue;
            }

            if ($character === ',' && $depth === 0) {
                $commas[] = $i;
                $segmentHasContent[] = $hasContent;
                $hasContent = false;
                $previousCharacter = $character;
                $previousNonSpace = $character;

                continue;
            }

            $hasContent = true;

            if (($character === '&' || $character === '!') && $this->opensQuotedScalar($previousNonSpace)) {
                // An anchor or a tag stands in front of a node, so whatever follows one still starts a node. A colon
                // at the end of its name separates a pair, so `{&x: b}` keeps the key `&x`.
                $i += strcspn($yaml, " \r\n[]{},", $i + 1);
                if ($yaml[$i] === ':') {
                    $i--;
                }

                $contentEnd = $i + 1;
                $previousNonSpace = '';

                continue;
            }

            if (($character === '"' || $character === '\'') && $this->opensQuotedScalar($previousNonSpace)) {
                $quote = $character;
            } elseif ($character === '[' || $character === '{') {
                if ($depth > 0 || $this->opensFlowCollection($previousCharacter, $previousNonSpace)) {
                    $depth++;
                    $expectedClosers[] = $character === '[' ? ']' : '}';

                    if ($depth === 1) {
                        $opener = $i;
                    }
                }
            } elseif (($character === ']' || $character === '}') && $depth > 0) {
                $depth--;

                // Only the innermost mismatch is kept, because that is the one the writer made
                $expectedCloser = array_pop($expectedClosers);

                if ($character !== $expectedCloser) {
                    $mismatch ??= [$expectedCloser === ']' ? '[' : '{', $character];
                }

                if ($depth === 0 && $stopWhenClosed) {
                    $closer = $i;

                    break;
                }
            } elseif ($character === ':' && $depth === 0 && $pairColon === null) {
                if ($this->separatesPair($yaml, $i, $quoteEnd)) {
                    $pairColon = $i;
                }
            }

            $contentEnd = $i + 1;
            $previousCharacter = $character;
            $previousNonSpace = $character;
        }

        $segmentHasContent[] = $hasContent;

        return [
            'commas' => $commas,
            'segmentHasContent' => $segmentHasContent,
            'opener' => $opener,
            'closer' => $closer,
            'pairColon' => $pairColon,
            'mismatch' => $mismatch,
            'isInComment' => $isInComment,
            'contentEnd' => $contentEnd,
        ];
    }

    /**
     * A comment opens behind whitespace, an opener or a comma, and at the very beginning. `[1,#c` holds a comment,
     * while `[a#b]` holds the plain scalar `a#b`.
     */
    private function opensComment(string $previousCharacter): bool
    {
        return $previousCharacter === ''
            || ctype_space($previousCharacter)
            || \in_array($previousCharacter, ['[', '{', ','], true);
    }

    /**
     * A quote only opens a quoted scalar where a node starts. Anywhere else it is an ordinary character, which is why
     * `[a'b, c]` still splits at its comma and `[a 'b']` is one plain scalar.
     */
    private function opensQuotedScalar(string $previousNonSpace): bool
    {
        return $previousNonSpace === '' || \in_array($previousNonSpace, ['[', '{', ',', ':'], true);
    }

    /**
     * A bracket opens a collection only where a node starts, so `a [b, c` splits at its comma. Behind a sequence
     * indicator the bracket also needs whitespace in between. Inside a flow collection a plain scalar can not
     * hold a bracket, so `{a:[1]}` is a pair. Every bracket nested in a collection counts.
     */
    private function opensFlowCollection(string $previousCharacter, string $previousNonSpace): bool
    {
        if (
            $previousNonSpace === ''
            || $previousCharacter === ':'
            || \in_array($previousNonSpace, ['[', '{', ','], true)
        ) {
            return true;
        }

        return \in_array($previousNonSpace, [':', '-'], true) && ctype_space($previousCharacter);
    }

    /**
     * A colon glued to a bracket separates as well, so `{a:[1]}` is a pair, as in Symfony.
     *
     * @param null|int $quoteEnd The offset behind the last closing quote and the whitespace behind it. It lets the
     *                           glued colon of `{"a":1}` and `{"a" :1}` separate while the colon of `[x:y]` does not
     */
    private function separatesPair(string $yaml, int $offset, ?int $quoteEnd): bool
    {
        $next = $yaml[$offset + 1] ?? '';

        return $next === ''
            || ctype_space($next)
            || \in_array($next, [',', '[', ']', '{', '}'], true)
            || $offset === $quoteEnd;
    }
}
