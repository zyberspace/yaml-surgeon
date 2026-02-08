<?php

declare(strict_types=1);

namespace YamlSurgeon\Node;

/**
 * @template-extends YamlNode<int|float>
 */
class YamlNumber extends YamlNode
{
    protected function guardData(mixed $data): void
    {
        if (!\is_int($data) && !\is_float($data)) {
            throw new \InvalidArgumentException('YamlNumber data must be an integer or a float');
        }
    }
}
