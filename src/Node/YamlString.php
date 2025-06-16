<?php

declare(strict_types=1);

namespace YamlSurgeon\Node;

use YamlSurgeon\YamlReference;

/**
 * @template-extends YamlNode<string>
 */
class YamlString extends YamlNode
{
    public function __construct(YamlReference $yaml, mixed $data, ?YamlNode $parent)
    {
        // @phpstan-ignore-next-line
        if (!\is_string($data)) {
            throw new \InvalidArgumentException('YamlString data must be a string');
        }

        parent::__construct($yaml, $data, $parent);
    }
}
