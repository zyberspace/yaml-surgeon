<?php

declare(strict_types=1);

namespace YamlSurgeon\BlockParser;

interface BlockInterface
{
    /**
     * If the block start and length values can still be changed.
     */
    public bool $locked {
        get;
    }

    public int $start {
        get;
    }

    public int $length {
        get;
        set;
    }

    public int $indent {
        get;
        set;
    }

    /**
     * The anchor names the block parser saw inside this block. Can be over-approximated. A candidate that
     * turns out to be no actual anchor can cost a non-needed parse of this block, but it's still cheaper than having
     * a perfect .
     *
     * @var string[]
     */
    public array $possibleAnchors {
        get;
        set;
    }

    /**
     * Lock the current block.
     *
     * @see BlockInterface::$locked
     */
    public function lock(): void;

    /**
     * @param null|int $limit If not null, read bytes up to the provided limit. If not set or null, read the whole
     *                        block.
     */
    public function read(?int $limit = null): string;
}
