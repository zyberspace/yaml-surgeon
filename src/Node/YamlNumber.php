<?php

declare(strict_types=1);

namespace YamlSurgeon\Node;

use YamlSurgeon\YamlReference;

/**
 * @template-extends YamlNode<int|float>
 */
class YamlNumber extends YamlNode
{
    public function __construct(mixed $data, ?YamlNode $parent, ?YamlReference $yaml = null)
    {
        // @phpstan-ignore-next-line
        if (!\is_int($data) && !\is_float($data)) {
            throw new \InvalidArgumentException('YamlNumber data must be an integer or a float');
        }

        parent::__construct($data, $parent, $yaml);
    }
}
