<?php

declare(strict_types=1);

namespace YamlSurgeon\Format;

use YamlSurgeon\Node\YamlMapping;
use YamlSurgeon\Node\YamlSequence;

/**
 * Records how a block collection was spaced, so that an edited {@see YamlMapping} or {@see YamlSequence} dumps back the
 * way it was written.
 *
 * The whitespace in front of an entry belongs to the entry. This DTO records the rest, which is the blank lines behind
 * the last entry.
 */
readonly class BlockCollectionFormat
{
    /**
     * @param string $blankLinesBehindLastEntry The blank lines behind the last entry, in front of the closing comment,
     *                                          such as the "\n" of `a: 1` over a blank line over `# end`. Only the root
     *                                          collection of a document has them, because anywhere else they belong to
     *                                          the entry that follows. It is empty when the last entry ends the
     *                                          collection, or when the closing comment follows it directly.
     */
    public function __construct(
        public string $blankLinesBehindLastEntry,
    ) {
        $this->guard();
    }

    /**
     * @throws \InvalidArgumentException When the value holds anything besides whitespace, or is not empty and does
     *                                   not end in a line break.
     */
    public function withBlankLinesBehindLastEntry(string $blankLinesBehindLastEntry): self
    {
        $format = clone ($this, ['blankLinesBehindLastEntry' => $blankLinesBehindLastEntry]);
        $format->guard();

        return $format;
    }

    /**
     * @throws \InvalidArgumentException On an invalid value. See the withX() method above.
     */
    private function guard(): void
    {
        if (trim($this->blankLinesBehindLastEntry) !== '') {
            throw new \InvalidArgumentException(
                'BlockCollectionFormat $blankLinesBehindLastEntry must be whitespace only.',
            );
        }

        // The spaces in front of the closing comment belong to its line
        if ($this->blankLinesBehindLastEntry !== '' && !str_ends_with($this->blankLinesBehindLastEntry, "\n")) {
            throw new \InvalidArgumentException(
                'BlockCollectionFormat $blankLinesBehindLastEntry must end in a line break when it is not empty.',
            );
        }
    }
}
