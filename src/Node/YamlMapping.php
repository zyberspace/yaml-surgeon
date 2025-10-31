<?php

declare(strict_types=1);

namespace YamlSurgeon\Node;

use YamlSurgeon\YamlReference;

/**
 * @template-extends YamlNode<YamlMappingKeyValuePair[]>
 *
 * @template-implements \ArrayAccess<int|string, YamlNode<mixed>>
 */
class YamlMapping extends YamlNode implements \ArrayAccess, \Countable
{
    /**
     * @var YamlMappingKeyValuePair[]
     */
    public mixed $data {
        set {
            if (
                !array_is_list($value)
                || !array_all(
                    $value,
                    // @phpstan-ignore instanceof.alwaysTrue
                    static fn (mixed $keyValuePair) => $keyValuePair instanceof YamlMappingKeyValuePair,
                )
            ) {
                throw new \InvalidArgumentException(
                    'YamlMapping data must be an array of YamlMappingKeyValuePair elements',
                );
            }

            $this->data = $value;

            $this->markAsChanged();
            $this->markKeyToIndexMapAsOutdated();
        }
    }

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
     * @var null|array<int|string, int>
     */
    private ?array $keyToIndexMap = null;

    /**
     * @param YamlMappingKeyValuePair[] $data
     */
    public function __construct(array $data, ?YamlNode $parent, ?YamlReference $yaml = null)
    {
        if (
            !array_is_list($data)
            // @phpstan-ignore instanceof.alwaysTrue
            || !array_all($data, static fn (mixed $keyValuePair) => $keyValuePair instanceof YamlMappingKeyValuePair)
        ) {
            throw new \InvalidArgumentException(
                'YamlMapping data must be an array of YamlMappingKeyValuePair elements.',
            );
        }

        parent::__construct($data, $parent, $yaml);
    }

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
            $this->keyToIndexMap[$keyValuePair->key] = $index;
        }

        return $this->keyToIndexMap;
    }
}
