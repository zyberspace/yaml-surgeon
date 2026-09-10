<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeParser;

use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Node\Comment;
use YamlSurgeon\YamlReference;

/**
 * Cuts the comments off a selected YAML string. Every method hands back the YAML without the comment it took, so they
 * can be chained. First the comment lines in front of the selected YAML, then the trailing comment — of the first
 * content line, or, for a scalar that may span lines, of the line the scalar ends on.
 */
trait CommentParserTrait
{
    /**
     * The column its first line begins at, for a region that starts behind a key or a sequence indicator instead of
     * at the beginning of its line. Only a multi-line trailing comment needs it, to compare number sign columns.
     */
    public const string OPTION_FIRST_LINE_COLUMN = 'firstLineColumn';

    /**
     * A leading quoted string, escapes included, unanchored at the end. Everything up to the closing quote belongs to
     * the string, so the "#" of `"a # b"` is no comment. A quote that never closes is caught by the `unclosed` group
     * instead.
     *
     * Easier to read variant: /^\s*(?:"(?:[^"\\]|\\.)*"|'(?:[^']|'')*'|(?<unclosed>['"]))/
     */
    protected const string QUOTED_SCALAR_START_PATTERN = '/^\s*(?:"(?:[^"\\\]|\\\.)*"|\'(?:[^\']|\'\')*\'|(?<unclosed>[\'"]))/';

    /**
     * {@see self::QUOTED_SCALAR_START_PATTERN} in multi-line mode, so that the closing quote of a scalar spanning
     * lines is found. Everything in front of it belongs to the scalar, a "#" sign included.
     */
    private const string MULTI_LINE_QUOTED_SCALAR_PATTERN = self::QUOTED_SCALAR_START_PATTERN.'s';

    /**
     * Cuts the blank and comment-only lines off the front of the selected YAML.
     *
     * Blank lines are skipped but not part of the resulting comment. The node the comment belongs to should track
     * them.
     *
     * @return array{0: YamlReference, 1: null|Comment} The cut-off YAML from its first content line on, and the
     *                                                  comment lines that were cut off in front of it (if any). Save
     *                                                  to node property `$lineComment`.
     */
    protected function stripLineComments(YamlReference $yaml): array
    {
        $contentStart = $yaml->start;
        $comments = [];
        $firstCommentLine = null;

        foreach ($yaml->lines() as $line) {
            if (trim($line) !== '') {
                $indent = strspn($line, ' ');
                if ($line[$indent] !== '#') {
                    break;
                }

                $firstCommentLine ??= $line;
                $comments[] = trim(substr($line, $indent + 1));
            }

            $contentStart += \strlen($line);
        }

        if ($contentStart === $yaml->start) {
            return [$yaml, null];
        }

        $comment = null;
        if ($firstCommentLine !== null) {
            $spacesBefore = strspn($firstCommentLine, ' ');
            $comment = new Comment(
                implode("\n", $comments),
                $spacesBefore,
                strspn($firstCommentLine, ' ', $spacesBefore + 1),
            );
        }

        return [
            $yaml->newFromSelf(
                start: $contentStart,
                length: $yaml->length === null ? null : $yaml->length - ($contentStart - $yaml->start),
            ),
            $comment,
        ];
    }

    /**
     * Cuts the trailing comment off a scalar that may span lines.
     *
     * A scalar quoted from its first character owns every byte up to its closing quote, a "#" sign included, so only
     * what follows that quote is searched. A plain scalar ends at the first line that carries a comment, which is why
     * every one of its lines is searched in turn: `a: foo\n  bar # c` is the scalar "foo bar", and so is
     * `a: foo\n  bar\n  # c`.
     *
     * @return array{0: YamlReference, 1: null|Comment} The YAML of the scalar itself, and the comment behind it
     */
    protected function stripScalarComment(YamlReference $yaml, int $firstLineColumn): array
    {
        $text = (string) $yaml;
        $textLength = \strlen($text);

        // Null for a scalar that is not quoted, which leaves every one of its lines to be searched from its own start
        $searchStart = null;
        if (preg_match(self::MULTI_LINE_QUOTED_SCALAR_PATTERN, $text, $matches) === 1) {
            // A quote that never closes leaves no room for a comment either, so the scalar is the whole region
            $searchStart = isset($matches['unclosed']) ? $textLength : \strlen($matches[0]);
        }

        $lineStart = 0;
        foreach ($yaml->lines() as $line) {
            $currentLineStart = $lineStart;
            $lineStart += \strlen($line);
            $start = $searchStart === null ? $currentLineStart : max($currentLineStart, $searchStart);
            if ($start >= $lineStart) {
                continue;
            }

            $lineYaml = $yaml->newFromSelf($yaml->start + $start, $textLength - $start);

            // A line of the scalar that is nothing but a comment ends it, and the comment run from there on is what
            // trails it. Only stripLineComments() finds one whose "#" needs no space in front of it.
            if ($start === $currentLineStart && ($line[strspn($line, ' ')] ?? '') === '#') {
                [, $comment] = $this->stripLineComments($lineYaml);

                return [$yaml->newFromSelf($yaml->start, $start), $comment];
            }

            [$scalarYaml, $comment] = $this->stripTrailingComment(
                $lineYaml,
                $start - $currentLineStart + ($currentLineStart === 0 ? $firstLineColumn : 0),
            );

            if ($comment !== null) {
                return [$yaml->newFromSelf($yaml->start, $start + \strlen((string) $scalarYaml)), $comment];
            }
        }

        return [$yaml, null];
    }

    /**
     * Cuts the trailing comment off the first line of a YAML string. A "#" only opens one when a space precedes it, so
     * `bar#baz` and `http://example.com/#anchor` keep theirs, same as Symfony (see Inline::parseScalar()).
     *
     * @return array{0: YamlReference, 1: null|Comment} The cut-off YAML without the comment. And the comment itself
     *                                                  (if any). Save to node property `$trailingComment`.
     */
    protected function stripTrailingComment(YamlReference $yaml, int $firstLineColumn = 0): array
    {
        $firstLine = $yaml->firstLine ?? '';

        // Skip a leading quoted scalar, so its own "#" is not mistaken for a comment
        $offset = 0;
        if (
            preg_match(self::QUOTED_SCALAR_START_PATTERN, $firstLine, $quoted) === 1
            && !isset($quoted['unclosed'])
        ) {
            $offset = \strlen($quoted[0]);
        }

        if (preg_match('/ +#/', $firstLine, $matches, PREG_OFFSET_CAPTURE, $offset) !== 1) {
            return [$yaml, null];
        }

        $commentStart = $matches[0][1];
        $numberSign = $commentStart + \strlen($matches[0][0]) - 1;

        return [
            $yaml->newFromSelf(start: $yaml->start, length: $commentStart),
            new Comment(
                implode("\n", $this->readTrailingCommentLines($yaml, $firstLine, $numberSign, $firstLineColumn)),
                $numberSign - $commentStart,
                strspn($firstLine, ' ', $numberSign + 1),
            ),
        ];
    }

    /**
     * @param array<string, mixed> $options
     *
     * @throws ParserException If the option is set but not an integer.
     */
    protected function readFirstLineColumnOption(array $options): int
    {
        // A region that starts at the beginning of its line begins at column zero
        $firstLineColumn = $options[self::OPTION_FIRST_LINE_COLUMN] ?? 0;

        if (!\is_int($firstLineColumn)) {
            throw new ParserException(\sprintf(
                'Option "%s" has to be an integer, %s given.',
                self::OPTION_FIRST_LINE_COLUMN,
                get_debug_type($firstLineColumn),
            ));
        }

        return $firstLineColumn;
    }

    /**
     * Whether anything but blank and comment-only lines follows the first line of the selected YAML.
     *
     * A scalar written as a single token — a number, a boolean, `null` — can never span lines, so the parsers that
     * read one decline a region that carries content below its first line. The comment run that trails the last
     * value of a file stays inside that value's region, which is why comment-only lines do not count as content.
     */
    protected function holdsContentBelowFirstLine(YamlReference $yaml): bool
    {
        $isFirstLine = true;
        foreach ($yaml->lines() as $line) {
            if ($isFirstLine) {
                $isFirstLine = false;

                continue;
            }

            if (trim($line) === '') {
                continue;
            }

            if ($line[strspn($line, ' ')] !== '#') {
                return true;
            }
        }

        return false;
    }

    /**
     * A comment line whose '#' sign sits in the same column as the trailing comment above it continues that comment,
     * so `k: v # first` with a following `      # second` is one comment over two lines.
     *
     *   k: v # first
     *        # second
     *
     * -> new Comment("first\nsecond");
     *
     * @return string[]
     */
    private function readTrailingCommentLines(
        YamlReference $yaml,
        string $firstLine,
        int $numberSign,
        int $firstLineColumn,
    ): array {
        $comments = [trim(substr($firstLine, $numberSign + 1))];
        $numberSignColumn = $numberSign + $firstLineColumn;

        $isFirstLine = true;
        foreach ($yaml->lines() as $line) {
            if ($isFirstLine) {
                $isFirstLine = false;

                continue;
            }

            $indent = strspn($line, ' ');
            if ($indent !== $numberSignColumn || ($line[$indent] ?? '') !== '#') {
                break;
            }

            $comments[] = trim(substr($line, $indent + 1));
        }

        return $comments;
    }
}
