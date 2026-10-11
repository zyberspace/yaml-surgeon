<?php

declare(strict_types=1);

namespace YamlSurgeon\Format;

use YamlSurgeon\Node\YamlMapping;
use YamlSurgeon\Node\YamlSequence;

/**
 * Records how a block collection was indented and spaced, so that an edited {@see YamlMapping} or {@see YamlSequence}
 * dumps back the way it was written.
 *
 * The whitespace in front of an entry belongs to the entry. This DTO records the rest, which is the indentation of the
 * entries and the blank lines behind the last entry.
 */
readonly class BlockCollectionFormat
{
    /**
     * @param int    $indentation               The number of columns the entries sit to the right of the key or the
     *                                          "-" that holds the collection, such as the 4 of `a:` over `    b: 1`
     *                                          or the 2 of `- b: 1`. A sequence in the column of its key has 0, as in
     *                                          `a:` over `- b`. A root collection and a collection without entries
     *                                          have nothing to count from, so they keep the default.
     * @param string $blankLinesBehindLastEntry The blank lines behind the last entry, in front of the closing comment,
     *                                          such as the "\n" of `a: 1` over a blank line over `# end`. Only the root
     *                                          collection of a document has them, because anywhere else they belong to
     *                                          the entry that follows. It is empty when the last entry ends the
     *                                          collection, or when the closing comment follows it directly.
     */
    public function __construct(
        public int $indentation = 2,
        public string $blankLinesBehindLastEntry = '',
    ) {
        $this->guard();
    }

    /**
     * @throws \InvalidArgumentException When the value is negative.
     */
    public function withIndentation(int $indentation): self
    {
        $format = clone ($this, ['indentation' => $indentation]);
        $format->guard();

        return $format;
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
     * @throws \InvalidArgumentException On an invalid value. See the withX() methods above.
     */
    private function guard(): void
    {
        if ($this->indentation < 0) {
            throw new \InvalidArgumentException('BlockCollectionFormat $indentation must not be negative.');
        }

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
