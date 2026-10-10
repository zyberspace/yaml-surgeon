<?php

declare(strict_types=1);

namespace YamlSurgeon\Node;

use YamlSurgeon\Format\SequenceItemFormat;
use YamlSurgeon\YamlReference;

/**
 * @template-extends YamlNode<YamlNode<mixed>>
 *
 * @property ?YamlSequence $parent
 */
class YamlSequenceItem extends YamlNode
{
    public SequenceItemFormat $format {
        set {
            $this->format = $value;

            $this->markAsChanged();
        }
    }

    /**
     * @var YamlNode<mixed>
     */
    public YamlNode $value {
        get {
            return $this->data;
        }
        set {
            $this->data = $value;
        }
    }

    public mixed $dataOnly {
        get => $this->value->dataOnly;
    }

    /**
     * @param YamlNode<mixed> $value
     */
    public function __construct(
        SequenceItemFormat $format,
        YamlNode $value,
        ?YamlSequence $parent,
        ?YamlReference $yaml = null,
        ?Comment $lineComment = null,
        ?Comment $trailingComment = null,
    ) {
        parent::__construct($value, $parent, $yaml, $lineComment, $trailingComment);

        // Set the initial format without marking the node as changed
        new \ReflectionClass($this)->getProperty('format')->setRawValue($this, $format);
    }

    protected function guardData(mixed $data): void
    {
        if (!$data instanceof YamlNode) {
            throw new \InvalidArgumentException('YamlSequenceItem data must be a YamlNode.');
        }
    }

    /**
     * @param YamlNode<mixed> $oldData
     * @param YamlNode<mixed> $newData
     */
    protected function onDataChanged(mixed $oldData, mixed $newData): void
    {
        $this->adoptChild($newData);
    }
}
