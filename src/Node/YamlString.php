<?php

declare(strict_types=1);

namespace YamlSurgeon\Node;

/**
 * @template-extends YamlNode<string>
 */
class YamlString extends YamlNode
{
    protected function guardData(mixed $data): void
    {
        if (!\is_string($data)) {
            throw new \InvalidArgumentException('YamlString data must be a string');
        }
    }
}
