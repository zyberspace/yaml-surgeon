<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeParser;

use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Node\Comment;
use YamlSurgeon\YamlReference;

/**
 * Cuts the comments off a selected YAML string. Both methods hand back the YAML without the comment they took, so
 * they can be chained. First the comment lines in front of the selected YAML, then the trailing comment of its first
 * content line.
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
