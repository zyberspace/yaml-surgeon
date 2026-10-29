<?php

declare(strict_types=1);

namespace YamlSurgeon\Node;

/**
 * Records a comment behind content on the same line, such as the comment behind `Acme Shop`. It is the trailing
 * comment of the value of `name`, and it has three spaces in front of its '#' sign. The line below continues it,
 * because its '#' sign stands in the same column.
 *
 * ```
 * shop:
 *   name: Acme Shop   # Shown in the page title
 *                     # and in every email
 * ```
 */
class TrailingComment
{
    /**
     * The spaces between the content and the '#' sign, as in 1 for `a: 1 # c` and 3 for `a: 1   # c`. Without a space
     * in front of it, a '#' sign opens no comment.
     */
    public private(set) int $spacesBefore = 1;

    /**
     * The spaces between the '#' sign and the comment text, as in 1 for `# c` and 0 for `#c`. On a comment spanning
     * lines, it counts them on the line with the fewest, leaving out the lines without text.
     */
    public private(set) int $leadingSpaces = 1;

    /**
     * @param string $text The comment text without the '#' sign and the spaces behind it, as in `foo` for `# foo`.
     *                     A comment spanning lines continues on the lines below with its '#' sign below the first
     *                     one. Its lines are joined with a "\n" line break, and each line keeps the spaces it has
     *                     beyond {@see $leadingSpaces}.
     */
    public function __construct(
        public private(set) string $text,
    ) {
    }

    public function withText(string $text): self
    {
        return clone ($this, ['text' => $text]);
    }

    /**
     * @throws \InvalidArgumentException When the value is less than 1.
     */
    public function withSpacesBefore(int $spacesBefore): self
    {
        if ($spacesBefore < 1) {
            throw new \InvalidArgumentException('TrailingComment $spacesBefore must be at least 1.');
        }

        return clone ($this, ['spacesBefore' => $spacesBefore]);
    }

    public function withLeadingSpaces(int $leadingSpaces): self
    {
        return clone ($this, ['leadingSpaces' => $leadingSpaces]);
    }
}
