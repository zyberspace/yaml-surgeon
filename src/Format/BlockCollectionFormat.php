<?php

declare(strict_types=1);

namespace YamlSurgeon\Format;

use YamlSurgeon\Node\YamlMapping;
use YamlSurgeon\Node\YamlSequence;

/**
 * Records how a block collection was indented, so that an edited {@see YamlMapping} or {@see YamlSequence} dumps back
 * the way it was written.
 *
 * The whitespace in front of an entry belongs to the entry. This DTO records the rest, which is the indentation of the
 * entries.
 */
class BlockCollectionFormat
{
    /**
     * The number of columns the entries sit to the right of the key or the "-" that holds the collection, such as the 4
     * of `a:` over `    b: 1` or the 2 of `- b: 1`. A sequence in the column of its key has 0, as in `a:` over `- b`. A
     * root collection and a collection without entries have nothing to count from, so they keep the default.
     */
    public private(set) int $indentation = 2;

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
     * @throws \InvalidArgumentException On an invalid value. See the withX() methods above.
     */
    private function guard(): void
    {
        if ($this->indentation < 0) {
            throw new \InvalidArgumentException('BlockCollectionFormat $indentation must not be negative.');
        }
    }
}
