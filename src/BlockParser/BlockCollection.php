<?php

declare(strict_types=1);

namespace YamlSurgeon\BlockParser;

/**
 * @implements \ArrayAccess<int, Block>
 * @implements \SeekableIterator<int, Block>
 */
class BlockCollection implements \ArrayAccess, \Countable, \SeekableIterator
{
    /**
     * @var Block[]
     */
    private array $blocks = [];

    private int $currentPosition = 0;

    private int $lastIndex = -1;

    public Block $last {
        get {
            if ($this->lastIndex < 0) {
                throw new BlockCollectionException('No blocks in collection');
            }

            return $this->blocks[$this->lastIndex];
        }
    }

    public int $start {
        get {
            if ($this->lastIndex < 0) {
                throw new BlockCollectionException('No blocks in collection');
            }

            return $this->blocks[0]->start;
        }
    }

    public int $length {
        get {
            if ($this->lastIndex < 0) {
                throw new BlockCollectionException('No blocks in collection');
            }

            $end = $this->blocks[$this->lastIndex]->start + $this->blocks[$this->lastIndex]->length;

            return $end - $this->blocks[0]->start;
        }
    }

    public function add(Block $block): void
    {
        $this->blocks[] = $block;
        $this->lastIndex++;
    }

    public function read(?int $limit = null): string
    {
        $bytesRead = 0;
        $content = '';
        foreach ($this->blocks as $block) {
            $content .= $block->read();
            $bytesRead += $block->length;

            if ($limit !== null && $bytesRead >= $limit) {
                if ($bytesRead > $limit) {
                    $content = substr($content, 0, $limit);
                }

                break;
            }
        }

        return $content;
    }

    public function offsetExists(mixed $offset): bool
    {
        return isset($this->blocks[$offset]);
    }

    /**
     * @throws BlockCollectionException If the provided offset is invalid.
     */
    public function offsetGet(mixed $offset): Block
    {
        if (!isset($this->blocks[$offset])) {
            throw new BlockCollectionException('Invalid offset');
        }

        return $this->blocks[$offset];
    }

    public function offsetSet(mixed $offset, mixed $value): void
    {
        throw new \RuntimeException('offsetSet is not supported. Use add() instead.');
    }

    public function offsetUnset(mixed $offset): void
    {
        throw new \RuntimeException('offsetUnset is not supported. Added blocks cannot be removed.');
    }

    public function count(): int
    {
        return $this->lastIndex + 1;
    }

    /**
     * @throws BlockCollectionException If the provided offset is invalid.
     */
    public function seek(int $offset): void
    {
        if (!isset($this->blocks[$offset])) {
            throw new BlockCollectionException('Invalid offset');
        }

        $this->currentPosition = $offset;
    }

    /**
     * @throws BlockCollectionException If the current position is invalid. Use {@see valid()} to check.
     */
    public function current(): Block
    {
        if (!$this->valid()) {
            throw new BlockCollectionException('Invalid position');
        }

        return $this->blocks[$this->currentPosition];
    }

    public function next(): void
    {
        $this->currentPosition++;
    }

    public function key(): int
    {
        return $this->currentPosition;
    }

    public function valid(): bool
    {
        return isset($this->blocks[$this->currentPosition]);
    }

    public function rewind(): void
    {
        $this->currentPosition = 0;
    }
}
