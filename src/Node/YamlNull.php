<?php

declare(strict_types=1);

namespace YamlSurgeon\Node;

/**
 * @template-extends YamlNode<null>
 */
class YamlNull extends YamlNode
{
    protected function guardData(mixed $data): void
    {
        if ($data !== null) {
            throw new \InvalidArgumentException('YamlNull data must be null.');
        }
    }
}
