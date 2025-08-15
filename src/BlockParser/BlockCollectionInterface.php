<?php

declare(strict_types=1);

namespace YamlSurgeon\BlockParser;

/**
 * @extends \ArrayAccess<int, BlockInterface>
 * @extends \SeekableIterator<int, BlockInterface>
 */
interface BlockCollectionInterface extends \ArrayAccess, \Countable, \SeekableIterator
{
    public BlockInterface $last {
        get;
    }

    public int $start {
        get;
    }

    public int $length {
        get;
    }

    public function add(BlockInterface $block): void;

    public function read(?int $limit = null): string;

    /**
     * @throws BlockCollectionException If the provided offset is invalid.
     */
    public function offsetGet(mixed $offset): BlockInterface;

    /**
     * @throws BlockCollectionException If the current position is invalid. Use {@see valid()} to check.
     */
    public function current(): BlockInterface;
}
