<?php

declare(strict_types=1);

namespace YamlSurgeon\Node;

use YamlSurgeon\Enum\StringType;
use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Format\FlowCollectionFormat;
use YamlSurgeon\Format\FlowMappingKeyValuePairFormat;
use YamlSurgeon\YamlReference;

/**
 * Holds a mapping written inline, as `{a: b}`. It is a separate node type from {@see YamlMapping} on purpose. The two
 * layouts share nothing but their data, so merging them would force two spellings through one dump path.
 *
 * @template-extends YamlNode<YamlFlowMappingKeyValuePair[]>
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

    public FlowCollectionFormat $format {
        set {
            $this->format = $value;

            $this->markAsChanged();
        }
    }

    /**
     * Holds a comment behind the last pair, as in `{a: b, # done` on one line and `}` on the next. Neither of the two
     * comment properties every node has can hold it. {@see YamlNode::$lineComment} is the run in front of a node, and
     * {@see YamlNode::$trailingComment} is the comment behind its closer. Without this property the comment would
     * survive only as bytes.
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
     * @param YamlFlowMappingKeyValuePair[] $keyValuePairs
     * @param null|YamlNode<mixed>          $parent
     */
    public function __construct(
        FlowCollectionFormat $format,
        array $keyValuePairs,
        ?YamlNode $parent,
        ?YamlReference $yaml = null,
        ?Comment $lineComment = null,
        ?Comment $trailingComment = null,
        ?Comment $closingComment = null,
    ) {
        parent::__construct($keyValuePairs, $parent, $yaml, $lineComment, $trailingComment);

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
            throw new \InvalidArgumentException($this->createUnknownKeyMessage($offset));
        }

        return $this->data[$this->getKeyToIndexMap()[$offset]]->value;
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

        // Update existing key value pair?
        if ($this->offsetExists($offset)) {
            $keyValuePair = $this->data[$this->getKeyToIndexMap()[$offset]];
            $keyValuePair->value = $value;

            return;
        }

        // A new key gets a new entry in the plainest spelling, so `{a: 1, b: 2}`
        $data = $this->data;
        $data[] = new YamlFlowMappingKeyValuePair(
            new FlowMappingKeyValuePairFormat(StringType::PLAIN, $data === [] ? '' : ' ', '', ' ', ''),
            $offset,
            $value,
            $this,
        );
        $this->data = $data;
    }

    public function offsetUnset(mixed $offset): void
    {
        if (!$this->offsetExists($offset)) {
            throw new \InvalidArgumentException($this->createUnknownKeyMessage($offset));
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
            || !array_all($data, static fn (mixed $pair) => $pair instanceof YamlFlowMappingKeyValuePair)
        ) {
            throw new \InvalidArgumentException(
                'YamlFlowMapping data must be a non-associative array of YamlFlowMappingKeyValuePair elements.',
            );
        }
    }

    /**
     * @param YamlFlowMappingKeyValuePair[] $oldData
     * @param YamlFlowMappingKeyValuePair[] $newData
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
            throw new \InvalidArgumentException('YamlFlowMapping keys have to be either integers or strings.');
        }
    }

    private function createUnknownKeyMessage(int|string $offset): string
    {
        return \sprintf(
            'Unknown key "%s" in YamlFlowMapping with keys %s.',
            $offset,
            implode(', ', array_keys($this->getKeyToIndexMap())),
        );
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
