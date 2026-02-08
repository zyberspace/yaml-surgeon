<?php

declare(strict_types=1);

namespace YamlSurgeon\Node;

use YamlSurgeon\YamlReference;

/**
 * @template-covariant T
 *
 * @property T $data
 */
abstract class YamlNode
{
    public mixed $data {
        set {
            $this->guardData($value);

            $oldData = \is_object($this->data) ? clone $this->data : $this->data;
            $this->data = $value;

            $this->markAsChanged();
            $this->onDataChanged($oldData, $this->data);
        }
    }

    public protected(set) bool $wasChanged = false;

    /**
     * @param T                    $data
     * @param null|YamlNode<mixed> $parent
     */
    public function __construct(
        mixed $data,
        public readonly ?self $parent,
        public readonly ?YamlReference $yaml = null,
    ) {
        $this->guardData($data);

        // Set initial data without marking the node as changed
        $reflection = new \ReflectionClass($this);
        $reflection->getProperty('data')->setRawValue($this, $data);
    }

    /**
     * Gets called during node construct and data changes. Use it to make sure the data is what you expect / support in
     * your node.
     *
     * In theory, this is already covered by the generics definitions on the YamlNode class. This method is only to
     * ensure type compatibly during runtime, especially for people that don't code with an IDE.
     *
     * @param mixed $data Type is "mixed" on purpose. This method is meant to check the data type and not rely on the
     *                    generics definition.
     *
     * @throws \InvalidArgumentException On unsupported data.
     */
    abstract protected function guardData(mixed $data): void;

    final protected function markAsChanged(): void
    {
        $this->wasChanged = true;

        // If the current element has a parent, also mark the parent as changed
        $this->parent?->markAsChanged();
    }

    /**
     * Gets called every time the data is changed, after the initial construct of the node.
     *
     * Use this if you need to build some type of cache or the node has other side effects that need to be handled when
     * updating the data.
     *
     * @param T $oldData
     * @param T $newData
     */
    protected function onDataChanged(mixed $oldData, mixed $newData): void
    {
    }
}
