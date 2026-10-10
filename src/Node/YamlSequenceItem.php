<?php

declare(strict_types=1);

namespace YamlSurgeon\Node;

use YamlSurgeon\YamlReference;

/**
 * @template-extends YamlNode<YamlNode<mixed>>
 *
 * @property ?YamlSequence $parent
 */
class YamlSequenceItem extends YamlNode
{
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
        YamlNode $value,
        ?YamlSequence $parent,
        ?YamlReference $yaml = null,
        ?Comment $lineComment = null,
        ?Comment $trailingComment = null,
    ) {
        parent::__construct($value, $parent, $yaml, $lineComment, $trailingComment);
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
