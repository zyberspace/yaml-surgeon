<?php

declare(strict_types=1);

namespace YamlSurgeon\Node;

use YamlSurgeon\Format\NumberFormat;
use YamlSurgeon\YamlReference;

/**
 * @template-extends YamlNode<int|float>
 */
class YamlNumber extends YamlNode
{
    public NumberFormat $format {
        set {
            $this->format = $value;

            $this->markAsChanged();
        }
    }

    public float|int $dataOnly {
        get => $this->data;
    }

    public function __construct(
        NumberFormat $format,
        float|int $data,
        ?YamlNode $parent,
        ?YamlReference $yaml = null,
        ?Comment $lineComment = null,
        ?Comment $trailingComment = null,
    ) {
        parent::__construct($data, $parent, $yaml, $lineComment, $trailingComment);

        // Set the initial format without marking the node as changed
        $reflection = new \ReflectionClass($this);
        $reflection->getProperty('format')->setRawValue($this, $format);
    }

    protected function guardData(mixed $data): void
    {
        if (!\is_int($data) && !\is_float($data)) {
            throw new \InvalidArgumentException('YamlNumber data must be an integer or a float');
        }
    }
}
