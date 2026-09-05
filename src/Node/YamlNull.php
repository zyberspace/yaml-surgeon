<?php

declare(strict_types=1);

namespace YamlSurgeon\Node;

/**
 * @template-extends YamlNode<null>
 */
class YamlNull extends YamlNode
{
    public null $dataOnly {
        get => $this->data;
    }

    protected function guardData(mixed $data): void
    {
        if ($data !== null) {
            throw new \InvalidArgumentException('YamlNull data must be null.');
        }
    }
}
