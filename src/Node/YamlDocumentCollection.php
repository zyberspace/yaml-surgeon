<?php

declare(strict_types=1);

namespace YamlSurgeon\Node;

use YamlSurgeon\Format\DocumentCollectionFormat;
use YamlSurgeon\YamlReference;

/**
 * @template-extends YamlNode<YamlDocument[]>
 *
 * @template-implements \ArrayAccess<int, YamlDocument>
 * @template-implements \IteratorAggregate<int, YamlDocument>
 */
class YamlDocumentCollection extends YamlNode implements \ArrayAccess, \Countable, \IteratorAggregate
{
    public DocumentCollectionFormat $format {
        set {
            $this->format = $value;

            $this->markAsChanged();
        }
    }

    /**
     * @var list<mixed>
     */
    public array $dataOnly {
        get {
            $data = [];
            foreach ($this as $document) {
                $data[] = $document->dataOnly;
            }

            return $data;
        }
    }

    /**
     * @param YamlDocument[] $data
     */
    public function __construct(
        array $data = [],
        DocumentCollectionFormat $format = new DocumentCollectionFormat(),
        ?YamlReference $yaml = null,
    ) {
        // Set the initial format without marking the node as changed
        new \ReflectionClass($this)->getProperty('format')->setRawValue($this, $format);

        // Prevent setting the parent, as the YAML document collection is the root element and has no parent element
        parent::__construct($data, yaml: $yaml);
    }

    public function offsetExists(mixed $offset): bool
    {
        // @phpstan-ignore method.alreadyNarrowedType
        $this->guardOffset($offset);

        return isset($this->data[$offset]);
    }

    public function offsetGet(mixed $offset): YamlDocument
    {
        if (!$this->offsetExists($offset)) {
            throw new \InvalidArgumentException(\sprintf(
                'Unknown offset "%s" in YamlDocumentCollection.',
                $offset,
            ));
        }

        return $this->data[$offset];
    }

    /**
     * @param YamlDocument $value
     */
    public function offsetSet(mixed $offset, mixed $value): void
    {
        if ($offset === null) {
            $offset = \count($this->data);
        }

        // @phpstan-ignore method.alreadyNarrowedType
        $this->guardOffset($offset);

        // @phpstan-ignore instanceof.alwaysTrue
        if (!$value instanceof YamlDocument) {
            throw new \InvalidArgumentException('YamlDocumentCollection only allows YamlDocuments as value.');
        }

        // Documents are an ordered list, so the only valid offsets are an existing one or the next free one. Any other
        // offset would leave a gap and turn the data into an associative array.
        if ($offset < 0 || $offset > \count($this->data)) {
            throw new \InvalidArgumentException(\sprintf(
                'Can not set offset "%d" in YamlDocumentCollection. Offsets have to be consecutive, so the highest '
                .'allowed offset is %d.',
                $offset,
                \count($this->data),
            ));
        }

        $data = $this->data;
        $data[$offset] = $value;
        $this->data = $data;
    }

    public function offsetUnset(mixed $offset): void
    {
        if (!$this->offsetExists($offset)) {
            throw new \InvalidArgumentException(\sprintf(
                'Unknown offset "%s" in YamlDocumentCollection.',
                $offset,
            ));
        }

        // array_splice() keeps the remaining documents a list without gaps, where unset() would not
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
        return new \ArrayIterator($this->data);
    }

    protected function guardData(mixed $data): void
    {
        if (
            !\is_array($data)
            || !array_is_list($data)
            || !array_all($data, static fn (mixed $document) => $document instanceof YamlDocument)
        ) {
            throw new \InvalidArgumentException(
                'YamlDocumentCollection data must be a non-associative array of YamlDocument elements.',
            );
        }
    }

    /**
     * @param list<YamlDocument> $oldData
     * @param list<YamlDocument> $newData
     */
    protected function onDataChanged(mixed $oldData, mixed $newData): void
    {
        foreach ($newData as $document) {
            $this->adoptChild($document);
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
            throw new \InvalidArgumentException('YamlDocumentCollection keys have to be integers.');
        }
    }
}
