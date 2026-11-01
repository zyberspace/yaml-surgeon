<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeParser;

use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Node\LineComment;
use YamlSurgeon\Node\TrailingComment;
use YamlSurgeon\YamlReference;

/**
 * Cuts the comments off a selected YAML string. Every method hands back the YAML without the comment it took, so the
 * methods chain. The first cut takes the comment lines in front of the selected YAML. The second takes the trailing
 * comment of the first content line, or, for a scalar that may span lines, of the line the scalar ends on.
 */
trait CommentParserTrait
{
    /**
     * Holds the column where the first line starts, for a YAML string that starts after a key, a sequence indicator
     * or a document marker and not at the start of its line. Only a trailing comment over more than one line needs
     * it, to compare the columns of its '#' signs.
     */
    public const string OPTION_FIRST_LINE_COLUMN = 'firstLineColumn';

    /**
     * Matches a leading quoted string, escapes included, and is not anchored at the end. Everything up to the closing
     * quote belongs to the string, so the '#' sign of `"a # b"` opens no comment. The `unclosed` group catches a quote
     * that never closes.
     *
     * Easier to read variant: /^\s*(?:"[^"\\]*+(?:\\.[^"\\]*+)*+"|'[^']*+(?:''[^']*+)*+'|(?<unclosed>['"]))/
     */
    protected const string QUOTED_SCALAR_START_PATTERN = '/^\s*(?:"[^"\\\]*+(?:\\\.[^"\\\]*+)*+"|\'[^\']*+(?:\'\'[^\']*+)*+\'|(?<unclosed>[\'"]))/';

    /**
     * Runs {@see self::QUOTED_SCALAR_START_PATTERN} in multi-line mode, so that it finds the closing quote of a scalar
     * spanning lines. Everything in front of that quote belongs to the scalar, a '#' sign included.
     */
    private const string MULTI_LINE_QUOTED_SCALAR_PATTERN = self::QUOTED_SCALAR_START_PATTERN.'s';

    /**
     * Cuts the blank and comment-only lines off the front of the selected YAML.
     *
     * The comment keeps the blank lines between its lines and behind its last line. The blank lines in front of its
     * first line are cut off too. By default they are no part of the comment, because an entry or a collection reads
     * them with {@see readBlankLinesInFront()}.
     *
     * The comment counts its indentation from the line below it. Without such a line in the selected YAML, it counts
     * from the spaces that end the selected YAML, which start the line below, or else from `$indentationBelow`.
     *
     * @param bool $keepBlankLinesInFront Whether the comment keeps the blank lines in front of its first line, as the
     *                                    comment lines of a value below its key or of a root node do.
     * @param int  $indentationBelow      The indentation of the line below the selected YAML.
     *
     * @return array{0: YamlReference, 1: null|LineComment} The YAML from its first content line on, and the comment
     *                                                      lines cut off in front of it, if any. Store the comment in
     *                                                      the node property `$lineComment`.
     */
    protected function stripLineComments(
        YamlReference $yaml,
        bool $keepBlankLinesInFront = false,
        int $indentationBelow = 0,
    ): array {
        $contentStart = $yaml->start;
        $comments = [];
        $blankLines = [];
        $firstCommentLine = null;
        $lastLine = '';

        foreach ($yaml->lines() as $line) {
            $lastLine = $line;
            if (trim($line) === '') {
                if (($firstCommentLine !== null || $keepBlankLinesInFront) && str_ends_with($line, "\n")) {
                    $index = \count($comments);
                    $blankLines[$index] = ($blankLines[$index] ?? 0) + 1;
                }
            } else {
                $indent = strspn($line, ' ');
                if ($line[$indent] !== '#') {
                    $indentationBelow = $indent;

                    break;
                }

                $firstCommentLine ??= $line;
                $comments[] = substr($line, $indent + 1);
            }

            $contentStart += \strlen($line);
        }

        if ($contentStart === $yaml->start) {
            return [$yaml, null];
        }

        $comment = null;
        if ($firstCommentLine !== null) {
            if (trim($lastLine) === '' && !str_ends_with($lastLine, "\n")) {
                $indentationBelow = \strlen($lastLine);
            }

            [$text, $leadingSpaces] = $this->joinCommentLines($comments);
            $comment = new LineComment($text)->withLeadingSpaces($leadingSpaces)->withBlankLines($blankLines);
            $column = strspn($firstCommentLine, ' ');
            if ($column === 0 && $indentationBelow > 0) {
                $comment = $comment->asLineStart();
            } else {
                $comment = $comment->withIndentation($column - $indentationBelow);
            }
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
     * Returns the blank lines in front of the first line that is not blank, such as the "\n" of a blank line over
     * `# c` over `a: 1`. {@see stripLineComments()} cuts them off with the comment, but they belong to the entry below
     * them.
     */
    protected function readBlankLinesInFront(YamlReference $yaml): string
    {
        $blankLines = '';
        foreach ($yaml->lines() as $line) {
            if (trim($line) !== '' || !str_ends_with($line, "\n")) {
                break;
            }

            $blankLines .= $line;
        }

        return $blankLines;
    }

    /**
     * Cuts the trailing comment off a scalar that may span lines.
     *
     * A scalar quoted from its first character owns every byte up to its closing quote, a '#' sign included, so the
     * search starts behind that quote. A plain scalar ends at the first line that carries a comment, so the search
     * visits each of its lines in turn. `a: foo\n  bar # c` is the scalar "foo bar", and so is `a: foo\n  bar\n  # c`.
     *
     * @return array{0: YamlReference, 1: null|TrailingComment} The YAML of the scalar itself, and the comment behind it
     *
     * @throws ParserException When content follows the comment.
     */
    protected function stripScalarComment(YamlReference $yaml, int $firstLineColumn): array
    {
        $text = (string) $yaml;
        $textLength = \strlen($text);

        // Stays null for a scalar that is not quoted, so each of its lines is searched from its own start
        $searchStart = null;
        if (preg_match(self::MULTI_LINE_QUOTED_SCALAR_PATTERN, $text, $matches) === 1) {
            // A quote that never closes leaves no room for a comment, so the scalar is the whole YAML string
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

            // A comment-only line ends the scalar, and the comment run from there on trails it. Only
            // stripLineComments() finds a comment whose '#' sign has no space in front of it.
            if ($start === $currentLineStart && ($line[strspn($line, ' ')] ?? '') === '#') {
                /** @var LineComment $lineComment */
                [, $lineComment] = $this->stripLineComments($lineYaml);
                $comment = new TrailingComment($lineComment->text)
                    ->withSpacesBefore(max(1, strspn($line, ' ')))
                    ->withLeadingSpaces($lineComment->leadingSpaces)
                ;
                $scalarYaml = $yaml->newFromSelf($yaml->start, $start);
            } else {
                [$lineScalarYaml, $comment] = $this->stripTrailingComment(
                    $lineYaml,
                    $start - $currentLineStart + ($currentLineStart === 0 ? $firstLineColumn : 0),
                );
                if ($comment === null) {
                    continue;
                }

                $scalarYaml = $yaml->newFromSelf($yaml->start, $start + \strlen((string) $lineScalarYaml));
            }

            // The comment ends the scalar, so a content line below it would belong to nothing and be lost
            if ($this->holdsContentBelowFirstLine($lineYaml)) {
                throw new ParserException('Can not parse scalar. A comment ends it, so no content can follow.', $yaml);
            }

            return [$scalarYaml, $comment];
        }

        return [$yaml, null];
    }

    /**
     * Cuts the trailing comment off the first line of a YAML string. A '#' sign opens a comment only behind a space,
     * so `bar#baz` and `http://example.com/#anchor` keep theirs, as in Symfony (see Inline::parseScalar()).
     *
     * @return array{0: YamlReference, 1: null|TrailingComment} The YAML without the comment, and the comment itself,
     *                                                          if any. Store the comment in the node property
     *                                                          `$trailingComment`.
     */
    protected function stripTrailingComment(YamlReference $yaml, int $firstLineColumn = 0): array
    {
        $firstLine = $yaml->firstLine ?? '';

        // A leading quoted scalar is skipped, so that its own '#' sign is not mistaken for a comment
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
            $this->createTrailingComment(
                $this->readTrailingCommentLines($yaml, $firstLine, $numberSign, $firstLineColumn),
                $numberSign - $commentStart,
            ),
        ];
    }

    /**
     * Cuts the comment behind a comma or a colon in flow style off the YAML string that follows the separator. The
     * comment describes what stands in front of the separator, but that YAML string ends at the separator and does
     * not hold the comment. So the parser that sees both sides makes the cut. That is the collection parser for a
     * comma and the pair parser for a colon.
     *
     *   {
     *     http: # Port
     *       80, # HTTP
     *     https: 443,
     *   }
     *
     * -> new TrailingComment("Port") cut off "80", and new TrailingComment("HTTP") cut off "https: 443"
     *
     * @return array{0: YamlReference, 1: null|TrailingComment} The YAML behind the comment, which starts with the line
     *                                                          break of its last line, and the comment itself, if any
     */
    protected function stripCommentBehindSeparator(YamlReference $yaml, int $firstLineColumn): array
    {
        $firstLine = $yaml->firstLine ?? '';
        $numberSign = strspn($firstLine, ' ');

        if (($firstLine[$numberSign] ?? '') !== '#') {
            return [$yaml, null];
        }

        $comments = $this->readTrailingCommentLines($yaml, $firstLine, $numberSign, $firstLineColumn);

        $commentLength = 0;
        $commentLineCount = \count($comments);
        foreach ($yaml->lines($commentLineCount) as $line) {
            $commentLineCount--;
            if ($commentLineCount === 0) {
                $line = rtrim($line, "\r\n");
            }
            $commentLength += \strlen($line);
        }

        return [
            $yaml->newFromSelf(
                start: $yaml->start + $commentLength,
                length: $yaml->length === null ? null : $yaml->length - $commentLength,
            ),
            $this->createTrailingComment($comments, max(1, $numberSign)),
        ];
    }

    /**
     * @param array<string, mixed> $options
     *
     * @throws ParserException If the option is set but not an integer.
     */
    protected function readFirstLineColumnOption(array $options): int
    {
        // A YAML string that starts at the beginning of its line begins at column zero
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
     * Tells whether anything besides blank and comment-only lines follows the first line of the selected YAML.
     *
     * A scalar written as a single token, such as a number, a boolean or `null`, can never span lines. The parsers
     * that read one therefore decline a YAML string with content below its first line. The further lines of a trailing
     * comment and a comment line below the value of a flow entry stay inside the value's YAML string, so comment-only
     * lines do not count as content.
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
     * Reads the lines of a trailing comment. A comment line whose '#' sign sits in the same column as the trailing
     * comment above continues that comment, so `k: v # first` followed by `      # second` is one comment over two
     * lines.
     *
     *   k: v # first
     *        # second
     *
     * -> [' first', ' second']
     *
     * @return list<string>
     */
    private function readTrailingCommentLines(
        YamlReference $yaml,
        string $firstLine,
        int $numberSign,
        int $firstLineColumn,
    ): array {
        $comments = [substr($firstLine, $numberSign + 1)];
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

            $comments[] = substr($line, $indent + 1);
        }

        return $comments;
    }

    /**
     * @param list<string> $lines The text behind the '#' sign of each line.
     */
    private function createTrailingComment(array $lines, int $spacesBefore): TrailingComment
    {
        [$text, $leadingSpaces] = $this->joinCommentLines($lines);

        return new TrailingComment($text)->withSpacesBefore($spacesBefore)->withLeadingSpaces($leadingSpaces);
    }

    /**
     * Joins the text behind the '#' sign of each line of a comment. The spaces that every line with text has behind
     * its '#' sign are cut off, and a line keeps the spaces it has beyond those, so a commented-out YAML string keeps
     * its indentation.
     *
     * @param list<string> $lines
     *
     * @return array{0: string, 1: int} The text, and the spaces cut off behind each '#' sign.
     */
    private function joinCommentLines(array $lines): array
    {
        $leadingSpaces = null;
        foreach ($lines as $index => $line) {
            $lines[$index] = rtrim($line);
            if ($lines[$index] !== '') {
                $leadingSpaces = min($leadingSpaces ?? PHP_INT_MAX, strspn($lines[$index], ' '));
            }
        }

        $leadingSpaces ??= 0;

        return [
            implode("\n", array_map(static fn (string $line): string => substr($line, $leadingSpaces), $lines)),
            $leadingSpaces,
        ];
    }
}
