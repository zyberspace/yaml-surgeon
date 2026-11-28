<?php

declare(strict_types=1);

namespace YamlSurgeon\Node;

use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Format\FlowCollectionFormat;
use YamlSurgeon\YamlReference;

/**
 * Holds a mapping written inline, as `{a: b}`. It is a separate node type from {@see YamlMapping} on purpose. The two
 * layouts share nothing but their data, so merging them would force two spellings through one dump path.
 *
 * Its entries are key/value pairs and merge keys (`{<<: *base}`). Array access, iteration and {@see self::count()} see
 * the keys a merge key adds as well. Setting or unsetting such a key changes the collection the merge key takes it
 * from, the way an alias hands on to its anchored node.
 *
 * @template-extends YamlNode<list<YamlFlowMappingKeyValuePair|YamlFlowMappingMergeKey>, FlowCollectionFormat>
 *
 * @template-implements \ArrayAccess<int|string, YamlNode<mixed>>
 * @template-implements \IteratorAggregate<int|string, YamlNode<mixed>>
 */
class YamlFlowMapping extends YamlNode implements \ArrayAccess, \Countable, \IteratorAggregate, PossibleAnchorsInterface
{
    /**
     * @var string[]
     */
    public array $possibleAnchors = [];

    /**
     * Holds the comment lines above the closer, such as `# done` of `{a: b` over `# done` over `}`. A comment
     * behind the last comma belongs to the pair in front of it, so `{a: b, # done` over `}` has none. Neither of the
     * two comment properties every node has can hold these lines. {@see YamlNode::$lineComment} holds the lines in
     * front of a node, and {@see YamlNode::$trailingComment} the comment behind its closer.
     */
    public ?LineComment $closingComment {
        set {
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

    private bool $hasAliasKey = false;

    private bool $isReadingEntries = false;

    /**
     * @param list<YamlFlowMappingKeyValuePair|YamlFlowMappingMergeKey> $entries
     * @param null|YamlNode<mixed>                                      $parent
     */
    public function __construct(
        array $entries = [],
        FlowCollectionFormat $format = new FlowCollectionFormat(),
        ?LineComment $lineComment = null,
        ?TrailingComment $trailingComment = null,
        ?LineComment $closingComment = null,
        ?YamlNode $parent = null,
        ?YamlReference $yaml = null,
    ) {
        // Set the initial closing comment without marking the node as changed
        $reflection = new \ReflectionClass($this);
        $reflection->getProperty('closingComment')->setRawValue($this, $closingComment);

        parent::__construct($entries, $format, $lineComment, $trailingComment, $parent, $yaml);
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
            throw new \InvalidArgumentException($this->createUnknownKeyMessage($offset));
        }

        return $entries[$offset];
    }

    /**
     * @param YamlNode<mixed> $value
     */
    public function offsetSet(mixed $offset, mixed $value): void
    {
        if ($offset === null) {
            throw new \InvalidArgumentException(
                'YamlFlowMapping requires setting a key when adding new key value pairs.',
            );
        }

        // @phpstan-ignore instanceof.alwaysTrue
        if (!$value instanceof YamlNode) {
            throw new \InvalidArgumentException('YamlFlowMapping only allows YamlNodes as value.');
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

        // A new key gets a new entry in the plainest spelling, so `{a: 1, b: 2}`
        $data = $this->data;
        $pair = new YamlFlowMappingKeyValuePair(
            $offset,
            $value,
            parent: $this,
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
            throw new \InvalidArgumentException($this->createUnknownKeyMessage($offset));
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
            /** @var list<YamlFlowMappingKeyValuePair> $pairs (Without a merge key the data holds only pairs) */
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
                    if ($entry instanceof YamlFlowMappingKeyValuePair) {
                        return true;
                    }

                    if ($entry instanceof YamlFlowMappingMergeKey) {
                        return true;
                    }

                    return false;
                },
            )
        ) {
            throw new \InvalidArgumentException(
                'YamlFlowMapping data must be a non-associative array of YamlFlowMappingKeyValuePair and '
                .'YamlFlowMappingMergeKey elements.',
            );
        }
    }

    protected function guardFormat(object $format): void
    {
        if (!$format instanceof FlowCollectionFormat) {
            throw new \InvalidArgumentException('YamlFlowMapping format must be a FlowCollectionFormat.');
        }
    }

    /**
     * @param list<YamlFlowMappingKeyValuePair|YamlFlowMappingMergeKey> $newData
     */
    protected function fitFormatToData(mixed $oldData, mixed $newData): void
    {
        // Without braces, `[a: b, c: d]` would read back as two mappings and `[]` as no mapping at all
        if (!$this->format->hasBraces && \count($newData) !== 1) {
            new \ReflectionProperty($this, 'format')->setRawValue($this, $this->format->asBraced());
        }
    }

    /**
     * @param list<YamlFlowMappingKeyValuePair|YamlFlowMappingMergeKey> $oldData
     * @param list<YamlFlowMappingKeyValuePair|YamlFlowMappingMergeKey> $newData
     */
    protected function onDataChanged(mixed $oldData, mixed $newData): void
    {
        $this->markKeyToIndexMapAsOutdated();

        $oldFirst = array_first($oldData);
        $oldLast = array_last($oldData);
        $lastIndex = array_key_last($newData);
        foreach ($newData as $index => $entry) {
            $this->adoptChild($entry);

            // A copied entry keeps the gaps of its place in the source, and those differ next to a brace. So an entry
            // that moves next to a brace or away from one is written again.
            if (($entry === $oldFirst) !== ($index === 0) || ($entry === $oldLast) !== ($index === $lastIndex)) {
                $entry->markAsChanged();
            }
        }
    }

    protected function onParentChanged(): void
    {
        // Only an entry of a flow sequence can hold a mapping without braces, as in `[a: b]`
        if (!$this->format->hasBraces && !$this->parent instanceof YamlFlowSequenceItem) {
            $this->format = $this->format->asBraced();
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
            throw new \InvalidArgumentException('YamlFlowMapping keys have to be either integers or strings.');
        }
    }

    private function createUnknownKeyMessage(int|string $offset): string
    {
        return \sprintf(
            'Unknown key "%s" in YamlFlowMapping with keys %s.',
            $offset,
            implode(', ', array_keys($this->getResolvedEntries())),
        );
    }

    /**
     * Maps the keys of the pairs to their index in the data. Merged keys are not in it.
     *
     * @return array<int|string, int>
     */
    private function getKeyToIndexMap(): array
    {
        $this->guardUniqueKeys();
        if ($this->keyToIndexMap !== null) {
            return $this->keyToIndexMap;
        }

        $this->keyToIndexMap = [];
        foreach ($this->data as $index => $entry) {
            if ($entry instanceof YamlFlowMappingMergeKey) {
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
        // already checked. Reset by markKeyToIndexMapAsOutdated(), which gets called everytime the key map changes. An
        // alias as key reads the node of its anchor, which an edit anywhere in the document can change.
        if ($this->hasMergeKey !== null && !$this->hasAliasKey) {
            return;
        }

        $this->keyToIndexMap = null;
        $keys = [];
        $hasMergeKey = false;
        $hasAliasKey = false;
        foreach ($this->data as $entry) {
            if ($entry instanceof YamlFlowMappingMergeKey) {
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
            if ($entry->keyAlias !== null) {
                $hasAliasKey = true;
            }
        }

        $this->hasMergeKey = $hasMergeKey;
        $this->hasAliasKey = $hasAliasKey;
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
                if ($entry instanceof YamlFlowMappingMergeKey) {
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
    ): self|YamlFlowSequence|YamlMapping|YamlSequence|null {
        foreach ($this->data as $entry) {
            if (!$entry instanceof YamlFlowMappingMergeKey) {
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
