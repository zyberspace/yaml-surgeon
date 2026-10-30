<?php

declare(strict_types=1);

namespace YamlSurgeon\Node;

/**
 * Records a comment on lines that hold nothing else, such as the two comment lines above `name`. They are the line
 * comment of the value of `name`, and they stand at the indentation of the key, so their indentation is 0.
 *
 * ```
 * shop:
 *   # Shown in the page title
 *   # and in every email
 *   name: Acme Shop
 * ```
 */
class LineComment
{
    /**
     * Whether the '#' sign stands at the start of its line, whatever the indentation of the line below, as in
     * commented-out YAML at the start of the line over `    name: Acme Shop`.
     */
    public private(set) bool $isAtLineStart = false;

    /**
     * The spaces in front of the '#' sign, counted from the indentation of the line below the comment. It is 0 for
     * `  # c` over `  a: 1`, 2 for `    # c` over `  a: 1`, and -2 for `# c` over `  a: 1` as long as the comment is
     * not at the start of its line. The comment lines of a document and the comment lines above the closer of a
     * flow collection count from the line below them too, and from column 0 when nothing follows them.
     */
    public private(set) int $indentation = 0;

    /**
     * The spaces between the '#' sign and the comment text, as in 1 for `# c` and 0 for `#c`. On a comment spanning
     * lines, it counts them on the line with the fewest, leaving out the lines without text.
     */
    public private(set) int $leadingSpaces = 1;

    /**
     * The number of blank lines in front of a line of the comment, keyed by the index of that line, as in `[1 => 1]`
     * for `# a` over a blank line over `# b`. The blank lines behind the last line are keyed by the number of lines.
     *
     * @var array<int, int>
     */
    public private(set) array $blankLines = [];

    /**
     * @param string $text The comment text without the '#' sign and the spaces behind it, as in `foo` for `# foo`.
     *                     The lines of a comment spanning lines are joined with a "\n" line break, and each line
     *                     keeps the spaces it has beyond {@see $leadingSpaces}, as in "a\n  b" for `# a` over
     *                     `#   b`.
     */
    public function __construct(
        public private(set) string $text,
    ) {
    }

    /**
     * Writes the comment at the indentation of the line below it. Keeps {@see $indentation}.
     */
    public function asIndented(): self
    {
        return clone ($this, ['isAtLineStart' => false]);
    }

    /**
     * Writes the comment at the start of its line. Sets {@see $indentation} to 0.
     */
    public function asLineStart(): self
    {
        return clone ($this, ['isAtLineStart' => true, 'indentation' => 0]);
    }

    public function withText(string $text): self
    {
        return clone ($this, ['text' => $text]);
    }

    /**
     * @throws \InvalidArgumentException When the comment is at the start of its line.
     */
    public function withIndentation(int $indentation): self
    {
        if ($this->isAtLineStart && $indentation !== 0) {
            throw new \InvalidArgumentException('LineComment $indentation must be 0 when the comment is at the start '
                .'of its line.');
        }

        return clone ($this, ['indentation' => $indentation]);
    }

    public function withLeadingSpaces(int $leadingSpaces): self
    {
        return clone ($this, ['leadingSpaces' => $leadingSpaces]);
    }

    /**
     * @param array<int, int> $blankLines
     *
     * @throws \InvalidArgumentException When a number is negative.
     */
    public function withBlankLines(array $blankLines): self
    {
        foreach ($blankLines as $count) {
            if ($count < 0) {
                throw new \InvalidArgumentException('LineComment $blankLines must not hold a negative number.');
            }
        }

        return clone ($this, ['blankLines' => $blankLines]);
    }
}
