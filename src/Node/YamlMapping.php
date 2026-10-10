<?php

declare(strict_types=1);

namespace YamlSurgeon\Node;

use YamlSurgeon\Enum\StringType;
use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Format\BlockCollectionFormat;
use YamlSurgeon\Format\MappingKeyValuePairFormat;
use YamlSurgeon\YamlReference;

/**
 * @template-extends YamlNode<list<YamlMappingKeyValuePair|YamlMappingMergeKey>>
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

    public BlockCollectionFormat $format {
        set {
            $this->format = $value;

            $this->markAsChanged();
        }
    }

    /**
     * Holds the comment lines behind the last entry, which no entry reads. They only occur at the end of a document,
     * because anywhere else they belong to the entry that follows them.
     */
    public ?Comment $closingComment {
        set {
            if ($value !== null) {
                $value->parent = $this;
            }

            $this->closingComment = $value;

            $this->markAsChanged();
        }
    }

    /**
     * @var iterable<int|string>
     */
    public iterable $keys {
        get {
            foreach ($this as $key => $value) {
                yield $key;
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
     * Is null until {@see self::guardUniqueKeys()} has run.
     */
    private ?bool $hasMergeKey = null;

    private bool $isReadingEntries = false;

    /**
     * @param list<YamlMappingKeyValuePair|YamlMappingMergeKey> $data
     * @param null|YamlNode<mixed>                              $parent
     */
    public function __construct(
        BlockCollectionFormat $format,
        mixed $data,
        ?YamlNode $parent,
        ?YamlReference $yaml = null,
        ?Comment $lineComment = null,
        ?Comment $trailingComment = null,
        ?Comment $closingComment = null,
    ) {
        parent::__construct($data, $parent, $yaml, $lineComment, $trailingComment);

        // Set the initial format and closing comment without marking the node as changed
        $reflection = new \ReflectionClass($this);
        $reflection->getProperty('format')->setRawValue($this, $format);
        $reflection->getProperty('closingComment')->setRawValue($this, $closingComment);

        if ($closingComment !== null) {
            $closingComment->parent = $this;
        }
    }

    /**
     * @internal
     */
    public function markKeyToIndexMapAsOutdated(): void
    {
        $this->keyToIndexMap = null;
        $this->hasMergeKey = null;
    }

    public function offsetExists(mixed $offset): bool
    {
        // @phpstan-ignore method.alreadyNarrowedType
        $this->guardOffset($offset);

        if (isset($this->getKeyToIndexMap()[$offset])) {
            return true;
        }

        return $this->hasMergeKey && isset($this->getResolvedEntries()[$offset]);
    }

    public function offsetGet(mixed $offset): YamlNode
    {
        // @phpstan-ignore method.alreadyNarrowedType
        $this->guardOffset($offset);

        $keyToIndexMap = $this->getKeyToIndexMap();
        if (isset($keyToIndexMap[$offset])) {
            return $this->data[$keyToIndexMap[$offset]]->value;
        }

        $entries = $this->getResolvedEntries();
        if (!isset($entries[$offset])) {
            throw new \InvalidArgumentException(\sprintf(
                'Unknown key "%s" in YamlMapping with keys %s.',
                $offset,
                implode(', ', array_keys($entries)),
            ));
        }

        return $entries[$offset];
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

        // @phpstan-ignore method.alreadyNarrowedType
        $this->guardOffset($offset);

        // Update existing key value pair?
        $keyToIndexMap = $this->getKeyToIndexMap();
        if (isset($keyToIndexMap[$offset])) {
            $keyValuePair = $this->data[$keyToIndexMap[$offset]];
            $keyValuePair->value = $value;

            return;
        }

        // A merged key is updated where it is defined, so every mapping that merges it sees the change
        $mergedCollection = $this->findMergedCollection($offset);
        if ($mergedCollection !== null) {
            // @phpstan-ignore offsetAssign.dimType (A sequence is only returned for an integer key)
            $mergedCollection[$offset] = $value;

            return;
        }

        // Else add a new entry
        $data = $this->data;
        $pair = new YamlMappingKeyValuePair(
            new MappingKeyValuePairFormat(StringType::PLAIN, '', '', ' '),
            $offset,
            $value,
            $this,
        );
        $pair->adoptChild($value);
        $data[] = $pair;
        $this->data = $data;
    }

    public function offsetUnset(mixed $offset): void
    {
        // @phpstan-ignore method.alreadyNarrowedType
        $this->guardOffset($offset);

        $keyToIndexMap = $this->getKeyToIndexMap();
        if (isset($keyToIndexMap[$offset])) {
            $data = $this->data;
            array_splice($data, $keyToIndexMap[$offset], 1);
            $this->data = $data;

            return;
        }

        $mergedCollection = $this->findMergedCollection($offset);
        if ($mergedCollection === null) {
            throw new \InvalidArgumentException(\sprintf(
                'Unknown key "%s" in YamlMapping with keys %s.',
                $offset,
                implode(', ', array_keys($this->getResolvedEntries())),
            ));
        }

        unset($mergedCollection[$offset]);
    }

    public function count(): int
    {
        $this->guardUniqueKeys();
        if (!$this->hasMergeKey) {
            return \count($this->data);
        }

        return \count($this->getResolvedEntries());
    }

    public function getIterator(): \Traversable
    {
        $this->guardUniqueKeys();
        if (!$this->hasMergeKey) {
            /** @var list<YamlMappingKeyValuePair> $pairs (Without a merge key the data holds only pairs) */
            $pairs = $this->data;
            foreach ($pairs as $pair) {
                yield $pair->key => $pair->value;
            }

            return;
        }

        yield from $this->getResolvedEntries();
    }

    protected function guardData(mixed $data): void
    {
        if (
            !\is_array($data)
            || !array_is_list($data)
            || !array_all(
                $data,
                static function (mixed $entry): bool {
                    if ($entry instanceof YamlMappingKeyValuePair) {
                        return true;
                    }

                    if ($entry instanceof YamlMappingMergeKey) {
                        return true;
                    }

                    return false;
                },
            )
        ) {
            throw new \InvalidArgumentException(
                'YamlMapping data must be a non-associative array of YamlMappingKeyValuePair and YamlMappingMergeKey '
                .'elements.',
            );
        }
    }

    /**
     * @param list<YamlMappingKeyValuePair|YamlMappingMergeKey> $oldData
     * @param list<YamlMappingKeyValuePair|YamlMappingMergeKey> $newData
     */
    protected function onDataChanged(mixed $oldData, mixed $newData): void
    {
        $this->markKeyToIndexMapAsOutdated();

        foreach ($newData as $entry) {
            $this->adoptChild($entry);
        }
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
     * Maps the keys of the pairs to their index in the data. Merged keys are not in it.
     *
     * @return array<int|string, int>
     */
    private function getKeyToIndexMap(): array
    {
        if ($this->keyToIndexMap !== null) {
            return $this->keyToIndexMap;
        }

        $this->guardUniqueKeys();

        $this->keyToIndexMap = [];
        foreach ($this->data as $index => $entry) {
            if ($entry instanceof YamlMappingMergeKey) {
                continue;
            }

            $this->keyToIndexMap[$entry->key] = $index;
        }

        return $this->keyToIndexMap;
    }

    /**
     * @throws ParserException On a duplicate key or a second merge key.
     */
    private function guardUniqueKeys(): void
    {
        // This method is the only one filling the hasMergeKey flag. If it's not null, the current entry list was
        // already checked. Reset by markKeyToIndexMapAsOutdated(), which gets called everytime the key map changes.
        if ($this->hasMergeKey !== null) {
            return;
        }

        $keys = [];
        $hasMergeKey = false;
        foreach ($this->data as $entry) {
            if ($entry instanceof YamlMappingMergeKey) {
                if ($hasMergeKey) {
                    throw new ParserException(
                        'A mapping can hold only one merge key. Use a sequence to merge more than one collection, '
                        .'as in `<<: [*a, *b]`.',
                        $this->yaml,
                    );
                }

                $hasMergeKey = true;

                continue;
            }

            $key = $entry->key;
            if (isset($keys[$key])) {
                throw new ParserException(\sprintf('Duplicate key "%s" detected.', $key), $this->yaml);
            }

            $keys[$key] = true;
        }

        $this->hasMergeKey = $hasMergeKey;
    }

    /**
     * Returns every key with its value, merged keys included. An own key always wins over a merged key. Each key sits
     * where it is first written, which is the order Symfony returns. So an own key behind the merge key takes the
     * place of the merged key it overrides.
     *
     * @return array<int|string, YamlNode<mixed>>
     *
     * @throws ParserException If the mapping merges itself.
     */
    private function getResolvedEntries(): array
    {
        if ($this->isReadingEntries) {
            throw new ParserException('Circular reference detected. The mapping merges itself.', $this->yaml);
        }

        $this->isReadingEntries = true;

        try {
            $entries = [];
            foreach ($this->data as $entry) {
                if ($entry instanceof YamlMappingMergeKey) {
                    foreach ($entry->mergedCollections as $collection) {
                        foreach ($collection as $key => $value) {
                            // Only set if key doesn't already exist. Per spec, the local key always wins, no matter
                            // where the merge key sits in the mapping.
                            $entries[$key] ??= $value;
                        }
                    }

                    continue;
                }

                $entries[$entry->key] = $entry->value;
            }

            return $entries;
        } finally {
            $this->isReadingEntries = false;
        }
    }

    /**
     * Returns the collection the merge key takes the key from, or null when it does not add it.
     */
    private function findMergedCollection(
        int|string $key,
    ): self|YamlFlowMapping|YamlFlowSequence|YamlSequence|null {
        foreach ($this->data as $entry) {
            if (!$entry instanceof YamlMappingMergeKey) {
                continue;
            }

            foreach ($entry->mergedCollections as $collection) {
                // A sequence throws on a key that is not an integer
                $isSequence = $collection instanceof YamlSequence || $collection instanceof YamlFlowSequence;
                if ((\is_int($key) || !$isSequence) && isset($collection[$key])) {
                    return $collection;
                }
            }
        }

        return null;
    }
}
