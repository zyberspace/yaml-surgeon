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
            $this->data = $value;

            $this->markAsChanged();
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
        // Set initial data without marking the node as changed
        $reflection = new \ReflectionClass($this);
        $reflection->getProperty('data')->setRawValue($this, $data);
    }

    final protected function markAsChanged(): void
    {
        $this->wasChanged = true;

        // If the current element has a parent, also mark the parent as changed
        $this->parent?->markAsChanged();
    }
}
