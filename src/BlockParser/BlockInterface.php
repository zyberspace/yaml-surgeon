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
     * Holds the anchor names the block parser saw inside this block. The list may over-approximate. A candidate that
     * turns out to be no anchor costs one unneeded parse of this block, which is still cheaper than an exact scan.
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
