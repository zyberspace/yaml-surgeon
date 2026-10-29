<?php

declare(strict_types=1);

namespace YamlSurgeon\Node;

use YamlSurgeon\Format\SequenceItemFormat;
use YamlSurgeon\YamlReference;

/**
 * @template-extends YamlNode<YamlNode<mixed>, SequenceItemFormat>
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
        SequenceItemFormat $format = new SequenceItemFormat(),
        ?LineComment $lineComment = null,
        ?TrailingComment $trailingComment = null,
        ?YamlSequence $parent = null,
        ?YamlReference $yaml = null,
    ) {
        parent::__construct($value, $format, $lineComment, $trailingComment, $parent, $yaml);
    }

    protected function guardData(mixed $data): void
    {
        if (!$data instanceof YamlNode) {
            throw new \InvalidArgumentException('YamlSequenceItem data must be a YamlNode.');
        }
    }

    protected function guardFormat(object $format): void
    {
        if (!$format instanceof SequenceItemFormat) {
            throw new \InvalidArgumentException('YamlSequenceItem format must be a SequenceItemFormat.');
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
