<?php

declare(strict_types=1);

namespace YamlSurgeon\Node;

use YamlSurgeon\YamlReference;

/**
 * @template T
 */
abstract class YamlStructure
{
    /**
     * @var T
     */
    public mixed $data {
        set {
            $this->data = $value;

            $this->markAsChanged();
        }
    }

    public private(set) bool $wasChanged = false;

    /**
     * @param T $data
     * @param YamlStructure<mixed>|null $parent
     */
    public function __construct(
        public readonly YamlReference $yaml,
        mixed $data,
        public readonly ?YamlStructure $parent,
    ) {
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
