<?php

declare(strict_types=1);

namespace YamlSurgeon\Format;

use YamlSurgeon\Node\YamlSequenceItem;

/**
 * Records how one entry of a block sequence was spaced, so that an edited {@see YamlSequenceItem} dumps back the way it
 * was written. `-   a` stays `-   a` and does not become `- a`.
 */
readonly class SequenceItemFormat
{
    /**
     * @param string $blankLinesBefore         The blank lines in front of the entry, ahead of its comment lines, such
     *                                         as the "\n" of `- a` over a blank line over `- b`. It is empty when the
     *                                         entry follows the line above directly.
     * @param string $whitespaceAfterIndicator The whitespace between the "-" and the value or its properties, such as
     *                                         the "   " of `-   a`. When the value starts on a line below the "-", it
     *                                         holds the line break and the indentation of that line, as in `-` over
     *                                         `  [1, 2]`. It is empty when a comment follows the "-", when the value
     *                                         is a block collection on a line below and when there is no value.
     */
    public function __construct(
        public string $blankLinesBefore,
        public string $whitespaceAfterIndicator,
    ) {
        $this->guard();
    }

    /**
     * @throws \InvalidArgumentException When the value holds anything besides whitespace, or is not empty and does
     *                                   not end in a line break.
     */
    public function withBlankLinesBefore(string $blankLinesBefore): self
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

    /**
     * @throws \InvalidArgumentException On an invalid combination. See the withX() methods above.
     */
    private function guard(): void
    {
        if (trim($this->blankLinesBefore) !== '') {
            throw new \InvalidArgumentException('SequenceItemFormat $blankLinesBefore must be whitespace only.');
        }

        // The spaces in front of the comment lines or the "-" belong to their line
        if ($this->blankLinesBefore !== '' && !str_ends_with($this->blankLinesBefore, "\n")) {
            throw new \InvalidArgumentException(
                'SequenceItemFormat $blankLinesBefore must end in a line break when it is not empty.',
            );
        }

        if (trim($this->whitespaceAfterIndicator) !== '') {
            throw new \InvalidArgumentException(
                'SequenceItemFormat $whitespaceAfterIndicator must be whitespace only.',
            );
        }
    }
}
