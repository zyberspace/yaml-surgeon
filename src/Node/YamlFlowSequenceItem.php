<?php

declare(strict_types=1);

namespace YamlSurgeon\Node;

use YamlSurgeon\Format\FlowSequenceItemFormat;
use YamlSurgeon\YamlReference;

/**
 * @template-extends YamlNode<YamlNode<mixed>>
 *
 * @property ?YamlFlowSequence $parent
 */
class YamlFlowSequenceItem extends YamlNode
{
    public FlowSequenceItemFormat $format {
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
        FlowSequenceItemFormat $format,
        YamlNode $value,
        ?YamlFlowSequence $parent,
        ?YamlReference $yaml = null,
        ?Comment $lineComment = null,
        ?Comment $trailingComment = null,
    ) {
        parent::__construct($value, $parent, $yaml, $lineComment, $trailingComment);

        // Set the initial format without marking the node as changed
        $reflection = new \ReflectionClass($this);
        $reflection->getProperty('format')->setRawValue($this, $format);
    }

    protected function guardData(mixed $data): void
    {
        if (!$data instanceof YamlNode) {
            throw new \InvalidArgumentException('YamlFlowSequenceItem data must be a YamlNode.');
        }

        // TODO: Convert a block mapping to a flow mapping instead of refusing it
        // A block mapping without source is what the parser builds for a tag without content, as in `[!!map ]`
        if ($data instanceof YamlMapping && $data->yaml?->length !== 0) {
            throw new \InvalidArgumentException(
                'YamlFlowSequenceItem can not hold a YamlMapping. Build a YamlFlowMapping from its data instead.',
            );
        }

        // TODO: Convert a block sequence to a flow sequence instead of refusing it
        // A block sequence without source is what the parser builds for a tag without content, as in `[!!seq ]`
        if ($data instanceof YamlSequence && $data->yaml?->length !== 0) {
            throw new \InvalidArgumentException(
                'YamlFlowSequenceItem can not hold a YamlSequence. Build a YamlFlowSequence from its data instead.',
            );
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
