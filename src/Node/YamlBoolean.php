<?php

declare(strict_types=1);

namespace YamlSurgeon\Node;

use YamlSurgeon\Format\BooleanFormat;
use YamlSurgeon\YamlReference;

/**
 * @template-extends YamlNode<bool>
 */
class YamlBoolean extends YamlNode
{
    public BooleanFormat $format {
        set {
            $this->format = $value;

            $this->markAsChanged();
        }
    }

    public bool $dataOnly {
        get => $this->data;
    }

    public function __construct(
        bool $data,
        BooleanFormat $format = new BooleanFormat(),
        ?Comment $lineComment = null,
        ?Comment $trailingComment = null,
        ?YamlNode $parent = null,
        ?YamlReference $yaml = null,
    ) {
        // Set the initial format without marking the node as changed
        $reflection = new \ReflectionClass($this);
        $reflection->getProperty('format')->setRawValue($this, $format);

        parent::__construct($data, $lineComment, $trailingComment, $parent, $yaml);
    }

    protected function guardData(mixed $data): void
    {
        if (!\is_bool($data)) {
            throw new \InvalidArgumentException('YamlBoolean data must be a boolean.');
        }
    }
}
