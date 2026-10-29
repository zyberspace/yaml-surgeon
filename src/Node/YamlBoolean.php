<?php

declare(strict_types=1);

namespace YamlSurgeon\Node;

use YamlSurgeon\Format\BooleanFormat;
use YamlSurgeon\YamlReference;

/**
 * @template-extends YamlNode<bool, BooleanFormat>
 */
class YamlBoolean extends YamlNode
{
    public bool $dataOnly {
        get => $this->data;
    }

    public function __construct(
        bool $data,
        BooleanFormat $format = new BooleanFormat(),
        ?LineComment $lineComment = null,
        ?TrailingComment $trailingComment = null,
        ?YamlNode $parent = null,
        ?YamlReference $yaml = null,
    ) {
        parent::__construct($data, $format, $lineComment, $trailingComment, $parent, $yaml);
    }

    protected function guardData(mixed $data): void
    {
        if (!\is_bool($data)) {
            throw new \InvalidArgumentException('YamlBoolean data must be a boolean.');
        }
    }

    protected function guardFormat(object $format): void
    {
        if (!$format instanceof BooleanFormat) {
            throw new \InvalidArgumentException('YamlBoolean format must be a BooleanFormat.');
        }
    }
}
