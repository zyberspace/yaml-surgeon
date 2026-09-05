<?php

declare(strict_types=1);

namespace YamlSurgeon\Node;

/**
 * @template-extends YamlNode<bool>
 */
class YamlBoolean extends YamlNode
{
    public bool $dataOnly {
        get => $this->data;
    }

    protected function guardData(mixed $data): void
    {
        if (!\is_bool($data)) {
            throw new \InvalidArgumentException('YamlBoolean data must be a boolean.');
        }
    }
}
