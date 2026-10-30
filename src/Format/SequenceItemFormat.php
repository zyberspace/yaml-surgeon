<?php

declare(strict_types=1);

namespace YamlSurgeon\Format;

use YamlSurgeon\Node\YamlSequenceItem;

/**
 * Records how one entry of a block sequence was spaced, so that an edited {@see YamlSequenceItem} dumps back the way it
 * was written. `-   a` stays `-   a` and does not become `- a`.
 */
class SequenceItemFormat
{
    /**
     * The number of blank lines in front of the entry, ahead of its comment lines, such as 1 for `- a` over a blank
     * line over `- b`. It is 0 when the entry follows the line above directly.
     */
    public private(set) int $blankLinesBefore = 0;

    /**
     * The whitespace between the "-" and the value, its properties or its comment lines, such as the "   " of `-   a`.
     * When they start on a line below the "-", it holds the line breaks and the indentation of that line, as in `-`
     * over `  [1, 2]`. A comment behind the "-" ends its line, so the whitespace then starts behind that comment, as
     * the "\n  " of `- # c` over `  !t b`. In front of comment lines it ends with the line break, because a comment
     * line holds its own indentation. When properties follow the comment lines, the indentation of the properties' line
     * follows that line break, as the "\n  " of `-` over `  # c` over `  !t b`. It is empty for a block collection on a
     * line below without properties and when there is no value.
     */
    public private(set) string $whitespaceAfterIndicator = ' ';

    /**
     * Whether the comment lines of the value stand between the "-" and the value, as the `# c` of `- !t # c` over `
     * b`, or of `-` over `  # c` over `  b`. Otherwise they stand in front of the "-", as in `# c` over `- b`.
     */
    public private(set) bool $isValueCommentBehindIndicator = false;

    /**
     * Whether the comment lines of the value stand between the "-" and the properties, as the `# c` of `-` over `  # c`
     * over `  !t b`. Otherwise they stand behind the properties, as in `- !t # c` over `  b`.
     */
    public private(set) bool $isValueCommentInFrontOfProperties = false;

    /**
     * Whether the trailing comment of a block collection or an empty value stands behind the "-", as the `# c` of `- #
     * c` over `  !t` over `  a: 1`. Otherwise it stands behind the properties, as in `-` over `  !t # c` over `  a: 1`.
     * When the properties stand on the line of the "-", the comment always stands behind them.
     */
    public private(set) bool $isValueTrailingCommentBehindIndicator = false;

    /**
     * The whitespace in front of a value that starts on a new line below its properties or its comment lines, such
     * as the "  " of `- !t` over `  b`. Below the properties it holds the blank lines too, as the "\n  " of `- !t` over
     * a blank line over `  b`. Comment lines keep the blank lines behind them. It is empty when the value follows on
     * the line of its properties, and for a block collection, whose format holds its indentation.
     */
    public private(set) string $whitespaceBeforeValue = '';

    /**
     * @throws \InvalidArgumentException When the value is negative.
     */
    public function withBlankLinesBefore(int $blankLinesBefore): self
    {
        $format = clone ($this, ['blankLinesBefore' => $blankLinesBefore]);
        $format->guard();

        return $format;
    }

    /**
     * @throws \InvalidArgumentException When the value holds anything besides whitespace.
     */
    public function withWhitespaceAfterIndicator(string $whitespaceAfterIndicator): self
    {
        $format = clone ($this, ['whitespaceAfterIndicator' => $whitespaceAfterIndicator]);
        $format->guard();

        return $format;
    }

    public function withIsValueCommentBehindIndicator(bool $isValueCommentBehindIndicator): self
    {
        return clone ($this, ['isValueCommentBehindIndicator' => $isValueCommentBehindIndicator]);
    }

    public function withIsValueCommentInFrontOfProperties(bool $isValueCommentInFrontOfProperties): self
    {
        return clone ($this, ['isValueCommentInFrontOfProperties' => $isValueCommentInFrontOfProperties]);
    }

    public function withIsValueTrailingCommentBehindIndicator(bool $isValueTrailingCommentBehindIndicator): self
    {
        return clone ($this, ['isValueTrailingCommentBehindIndicator' => $isValueTrailingCommentBehindIndicator]);
    }

    /**
     * @throws \InvalidArgumentException When the value holds anything besides whitespace.
     */
    public function withWhitespaceBeforeValue(string $whitespaceBeforeValue): self
    {
        $format = clone ($this, ['whitespaceBeforeValue' => $whitespaceBeforeValue]);
        $format->guard();

        return $format;
    }

    /**
     * @throws \InvalidArgumentException On an invalid combination. See the withX() methods above.
     */
    private function guard(): void
    {
        if ($this->blankLinesBefore < 0) {
            throw new \InvalidArgumentException('SequenceItemFormat $blankLinesBefore must not be negative.');
        }

        if (trim($this->whitespaceAfterIndicator) !== '') {
            throw new \InvalidArgumentException(
                'SequenceItemFormat $whitespaceAfterIndicator must be whitespace only.',
            );
        }

        if (trim($this->whitespaceBeforeValue) !== '') {
            throw new \InvalidArgumentException('SequenceItemFormat $whitespaceBeforeValue must be whitespace only.');
        }
    }
}
