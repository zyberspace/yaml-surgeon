<?php

declare(strict_types=1);

namespace YamlSurgeon\Node;

use YamlSurgeon\Format\StringFormat;
use YamlSurgeon\YamlReference;

/**
 * @template-extends YamlNode<string>
 */
class YamlString extends YamlNode
{
    public StringFormat $format {
        set {
            $this->format = $value;

            $this->markAsChanged();
        }
    }

    public string $dataOnly {
        get => $this->data;
    }

    public function __construct(
        StringFormat $format,
        string $data,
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
        if (!\is_string($data)) {
            throw new \InvalidArgumentException('YamlString data must be a string');
        }
    }
}
