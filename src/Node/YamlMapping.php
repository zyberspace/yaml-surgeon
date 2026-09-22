<?php

declare(strict_types=1);

namespace YamlSurgeon\Node;

use YamlSurgeon\Exception\ParserException;

/**
 * @template-extends YamlNode<YamlMappingKeyValuePair[]>
 *
 * @template-implements \ArrayAccess<int|string, YamlNode<mixed>>
 * @template-implements \IteratorAggregate<int|string, YamlNode<mixed>>
 */
class YamlMapping extends YamlNode implements \ArrayAccess, \Countable, \IteratorAggregate, PossibleAnchorsInterface
{
    /**
     * @var string[]
     */
    public array $possibleAnchors = [];

    /**
     * @var iterable<int|string>
     */
    public iterable $keys {
        get {
            foreach ($this->data as $keyValuePair) {
                yield $keyValuePair->key;
            }
        }
    }

    /**
     * @var array<int|string, mixed>
     */
    public array $dataOnly {
        get {
            $data = [];
            foreach ($this as $key => $value) {
                $data[$key] = $value->dataOnly;
            }

            return $data;
        }
    }

    /**
     * @var null|array<int|string, int>
     */
    private ?array $keyToIndexMap = null;

    /**
     * @internal
     */
    public function markKeyToIndexMapAsOutdated(): void
    {
        $this->keyToIndexMap = null;
    }

    public function offsetExists(mixed $offset): bool
    {
        // @phpstan-ignore method.alreadyNarrowedType
        $this->guardOffset($offset);

        return isset($this->getKeyToIndexMap()[$offset]);
    }

    public function offsetGet(mixed $offset): YamlNode
    {
        if (!$this->offsetExists($offset)) {
            throw new \InvalidArgumentException(\sprintf(
                'Unknown key "%s" in YamlMapping with keys %s.',
                $offset,
                implode(', ', array_keys($this->getKeyToIndexMap()))
            ));
        }

        return $this->data[$this->getKeyToIndexMap()[$offset]]->value;
    }

    /**
     * @param YamlNode<mixed> $value
     */
    public function offsetSet(mixed $offset, mixed $value): void
    {
        if ($offset === null) {
            throw new \InvalidArgumentException('YamlMapping requires setting a key when adding new key value pairs.');
        }

        // @phpstan-ignore instanceof.alwaysTrue
        if (!$value instanceof YamlNode) {
            throw new \InvalidArgumentException('YamlMapping only allows YamlNodes as value.');
        }

        // Update existing key value pair?
        if ($this->offsetExists($offset)) {
            $keyValuePair = $this->data[$this->getKeyToIndexMap()[$offset]];
            $keyValuePair->value = $value;

            return;
        }

        // Else add a new entry
        $data = $this->data;
        $data[] = new YamlMappingKeyValuePair($offset, $value, $this);
        $this->data = $data;
    }

    public function offsetUnset(mixed $offset): void
    {
        if (!$this->offsetExists($offset)) {
            throw new \InvalidArgumentException(\sprintf(
                'Unknown key "%s" in YamlMapping with keys %s.',
                $offset,
                implode(', ', array_keys($this->getKeyToIndexMap()))
            ));
        }

        $data = $this->data;
        array_splice($data, $this->getKeyToIndexMap()[$offset], 1);
        $this->data = $data;
    }

    public function count(): int
    {
        return \count($this->data);
    }

    public function getIterator(): \Traversable
    {
        foreach ($this->data as $keyValuePair) {
            yield $keyValuePair->key => $keyValuePair->value;
        }
    }

    protected function guardData(mixed $data): void
    {
        if (
            !\is_array($data)
            || !array_is_list($data)
            || !array_all($data, static fn (mixed $keyValuePair) => $keyValuePair instanceof YamlMappingKeyValuePair)
        ) {
            throw new \InvalidArgumentException(
                'YamlMapping data must be a non-associative array of YamlMappingKeyValuePair elements.',
            );
        }
    }

    /**
     * @param YamlMappingKeyValuePair[] $oldData
     * @param YamlMappingKeyValuePair[] $newData
     */
    protected function onDataChanged(mixed $oldData, mixed $newData): void
    {
        $this->markKeyToIndexMapAsOutdated();
    }

    /**
     * @phpstan-assert int|string $offset
     *
     * @throws \InvalidArgumentException If the passed offset is not an integer or string.
     */
    private function guardOffset(mixed $offset): void
    {
        if (!\is_int($offset) && !\is_string($offset)) {
            throw new \InvalidArgumentException('YamlMapping keys have to be either integers or strings.');
        }
    }

    /**
     * @return array<int|string, int>
     */
    private function getKeyToIndexMap(): array
    {
        if ($this->keyToIndexMap !== null) {
            return $this->keyToIndexMap;
        }

        $this->keyToIndexMap = [];
        foreach ($this->data as $index => $keyValuePair) {
            $key = $keyValuePair->key;

            // A duplicate key would silently overwrite the entry above it, the way a PHP array does. Symfony throws on
            // one as well. offsetSet() never adds a duplicate, so only a parse can produce one.
            if (isset($this->keyToIndexMap[$key])) {
                throw new ParserException(\sprintf('Duplicate key "%s" detected.', $key), $this->yaml);
            }

            $this->keyToIndexMap[$key] = $index;
        }

        return $this->keyToIndexMap;
    }
}
