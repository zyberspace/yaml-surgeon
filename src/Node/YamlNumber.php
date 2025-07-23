<?php

declare(strict_types=1);

namespace YamlSurgeon\Node;

use YamlSurgeon\YamlReference;

/**
 * @template-extends YamlNode<int|float>
 */
class YamlNumber extends YamlNode
{
    public function __construct(YamlReference $yaml, mixed $data, ?YamlNode $parent)
    {
        // @phpstan-ignore-next-line
        if (!\is_int($data) && !\is_float($data)) {
            throw new \InvalidArgumentException('YamlNumber data must be an integer or a float');
        }

        parent::__construct($yaml, $data, $parent);
    }
}
