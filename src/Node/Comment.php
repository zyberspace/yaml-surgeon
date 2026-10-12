<?php

declare(strict_types=1);

namespace YamlSurgeon\Node;

/**
 * Records a comment written in the YAML, such as `# shown in the page title` in `name: Acme Shop # shown in the page
 * title`.
 */
readonly class Comment
{
    /**
     * @param string             $comment       The comment text without the '#' sign and the spaces behind it, as in
     *                                          `foo` for `# foo`. The lines of a comment spanning lines are joined
     *                                          with a "\n" line break, and each line keeps the spaces it has beyond
     *                                          {@see $leadingSpaces}, as in "a\n  b" for `# a` over `#   b`.
     * @param int                $spacesBefore  The spaces in front of the '#' sign, as in 1 for `a: 1 # c`, 0 for
     *                                          `# c` at the start of a line, and 2 for `  # c`.
     * @param int                $leadingSpaces The spaces between the '#' sign and the comment text, as in 1 for
     *                                          `# c` and 0 for `#c`. On a comment spanning lines, it counts them on
     *                                          the line with the fewest, leaving out the lines without text.
     * @param array<int, string> $blankLines    The blank lines in front of a line of the comment, keyed by the index
     *                                          of that line, as in `[1 => "\n"]` for `# a` over a blank line over
     *                                          `# b`. The blank lines behind the last line are keyed by the number of
     *                                          lines. Only a comment on lines of its own has blank lines.
     */
    public function __construct(
        public string $comment,
        public int $spacesBefore = 1,
        public int $leadingSpaces = 1,
        public array $blankLines = [],
    ) {
    }

    public function withComment(string $comment): self
    {
        return clone ($this, ['comment' => $comment]);
    }

    public function withSpacesBefore(int $spacesBefore): self
    {
        return clone ($this, ['spacesBefore' => $spacesBefore]);
    }

    public function withLeadingSpaces(int $leadingSpaces): self
    {
        return clone ($this, ['leadingSpaces' => $leadingSpaces]);
    }

    /**
     * @param array<int, string> $blankLines
     */
    public function withBlankLines(array $blankLines): self
    {
        return clone ($this, ['blankLines' => $blankLines]);
    }
}
