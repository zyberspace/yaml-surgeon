<?php

declare(strict_types=1);

namespace YamlSurgeon\Node;

use YamlSurgeon\Format\FlowCollectionFormat;
use YamlSurgeon\Format\FlowSequenceItemFormat;
use YamlSurgeon\YamlReference;

/**
 * Holds a sequence written inline, as `[1, 2]`. It is a separate node type from {@see YamlSequence} on purpose. The
 * two layouts share nothing but their data, so merging them would force two spellings through one dump path.
 *
 * @template-extends YamlNode<YamlFlowSequenceItem[], FlowCollectionFormat>
 *
 * @template-implements \ArrayAccess<int, YamlNode<mixed>>
 * @template-implements \IteratorAggregate<int, YamlNode<mixed>>
 */
class YamlFlowSequence extends YamlNode implements \ArrayAccess, \Countable, \IteratorAggregate, PossibleAnchorsInterface
{
    /**
     * @var string[]
     */
    public array $possibleAnchors = [];

    /**
     * Holds a comment behind the last entry, as in `[1, 2, # done` on one line and `]` on the next. Neither of the two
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
     * @var list<mixed>
     */
    public array $dataOnly {
        get {
            $data = [];
            foreach ($this as $value) {
                $data[] = $value->dataOnly;
            }

            return $data;
        }
    }

    /**
     * @param YamlFlowSequenceItem[] $items
     * @param null|YamlNode<mixed>   $parent
     */
    public function __construct(
        array $items = [],
        FlowCollectionFormat $format = new FlowCollectionFormat(),
        ?Comment $lineComment = null,
        ?Comment $trailingComment = null,
        ?Comment $closingComment = null,
        ?YamlNode $parent = null,
        ?YamlReference $yaml = null,
    ) {
        // Set the initial closing comment without marking the node as changed
        $reflection = new \ReflectionClass($this);
        $reflection->getProperty('closingComment')->setRawValue($this, $closingComment);

        if ($closingComment !== null) {
            $closingComment->parent = $this;
        }

        parent::__construct($items, $format, $lineComment, $trailingComment, $parent, $yaml);
    }

    public function offsetExists(mixed $offset): bool
    {
        // @phpstan-ignore method.alreadyNarrowedType
        $this->guardOffset($offset);

        return isset($this->data[$offset]);
    }

    public function offsetGet(mixed $offset): YamlNode
    {
        if (!$this->offsetExists($offset)) {
            throw new \InvalidArgumentException($this->createUnknownIndexMessage($offset));
        }

        return $this->data[$offset]->value;
    }

    /**
     * @param null|int        $offset
     * @param YamlNode<mixed> $value
     */
    public function offsetSet(mixed $offset, mixed $value): void
    {
        // @phpstan-ignore instanceof.alwaysTrue
        if (!$value instanceof YamlNode) {
            throw new \InvalidArgumentException('YamlFlowSequence only allows YamlNodes as value.');
        }

        if ($offset === null) {
            $data = $this->data;

            // An appended entry has no spelling of its own yet, so it gets the plainest one, as in `[1, 2]`
            $item = new YamlFlowSequenceItem(
                $value,
                format: new FlowSequenceItemFormat(whitespaceBefore: $data === [] ? '' : ' '),
                parent: $this,
            );
            $item->adoptChild($value);
            $data[] = $item;
            $this->data = $data;

            return;
        }

        if (!$this->offsetExists($offset)) {
            throw new \InvalidArgumentException($this->createUnknownIndexMessage($offset));
        }

        $item = $this->data[$offset];
        $item->value = $value;
    }

    public function offsetUnset(mixed $offset): void
    {
        if (!$this->offsetExists($offset)) {
            throw new \InvalidArgumentException($this->createUnknownIndexMessage($offset));
        }

        $data = $this->data;
        array_splice($data, $offset, 1);
        $this->data = $data;
    }

    public function count(): int
    {
        return \count($this->data);
    }

    public function getIterator(): \Traversable
    {
        foreach ($this->data as $item) {
            yield $item->value;
        }
    }

    protected function guardData(mixed $data): void
    {
        if (
            !\is_array($data)
            || !array_is_list($data)
            || !array_all($data, static fn (mixed $item) => $item instanceof YamlFlowSequenceItem)
        ) {
            throw new \InvalidArgumentException(
                'YamlFlowSequence data must be a non-associative array of YamlFlowSequenceItem elements.',
            );
        }
    }

    protected function guardFormat(object $format): void
    {
        if (!$format instanceof FlowCollectionFormat) {
            throw new \InvalidArgumentException('YamlFlowSequence format must be a FlowCollectionFormat.');
        }
    }

    /**
     * @param list<YamlFlowSequenceItem> $newData
     */
    protected function fitFormatToData(mixed $oldData, mixed $newData): void
    {
        // A comma without an item in front of it is an item of its own, so `[,]` reads back as `[null]`
        if ($newData === [] && $this->format->hasTrailingComma) {
            new \ReflectionProperty($this, 'format')->setRawValue($this, $this->format->withHasTrailingComma(false));
        }
    }

    /**
     * @param list<YamlFlowSequenceItem> $oldData
     * @param list<YamlFlowSequenceItem> $newData
     */
    protected function onDataChanged(mixed $oldData, mixed $newData): void
    {
        foreach ($newData as $item) {
            $this->adoptChild($item);
        }
    }

    /**
     * @phpstan-assert int $offset
     *
     * @throws \InvalidArgumentException If the passed offset is not an integer.
     */
    private function guardOffset(mixed $offset): void
    {
        if (!\is_int($offset)) {
            throw new \InvalidArgumentException('YamlFlowSequence indexes have to be integers.');
        }
    }

    private function createUnknownIndexMessage(int $offset): string
    {
        return \sprintf('Unknown index %s in YamlFlowSequence with %s items.', $offset, \count($this->data));
    }
}
