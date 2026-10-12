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
        YamlNode $value,
        FlowSequenceItemFormat $format = new FlowSequenceItemFormat(),
        ?Comment $lineComment = null,
        ?Comment $trailingComment = null,
        ?YamlFlowSequence $parent = null,
        ?YamlReference $yaml = null,
    ) {
        // Set the initial format without marking the node as changed
        $reflection = new \ReflectionClass($this);
        $reflection->getProperty('format')->setRawValue($this, $format);

        parent::__construct($value, $lineComment, $trailingComment, $parent, $yaml);
    }

    protected function guardData(mixed $data): void
    {
        if (!$data instanceof YamlNode) {
            throw new \InvalidArgumentException('YamlFlowSequenceItem data must be a YamlNode.');
        }

        // A block mapping without source is what the parser builds for a tag without content, as in `[!!map ]`
        if ($data instanceof YamlMapping && $data->yaml?->length !== 0) {
            throw new \InvalidArgumentException(
                'YamlFlowSequenceItem can not hold a YamlMapping. '
                .'Convert it with NodeConverter::blockMappingToFlowMapping() first.',
            );
        }

        // A block sequence without source is what the parser builds for a tag without content, as in `[!!seq ]`
        if ($data instanceof YamlSequence && $data->yaml?->length !== 0) {
            throw new \InvalidArgumentException(
                'YamlFlowSequenceItem can not hold a YamlSequence. '
                .'Convert it with NodeConverter::blockSequenceToFlowSequence() first.',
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
