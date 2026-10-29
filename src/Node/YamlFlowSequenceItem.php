<?php

declare(strict_types=1);

namespace YamlSurgeon\Node;

use YamlSurgeon\Format\FlowSequenceItemFormat;
use YamlSurgeon\YamlReference;

/**
 * @template-extends YamlNode<YamlNode<mixed>, FlowSequenceItemFormat>
 *
 * @property ?YamlFlowSequence $parent
 */
class YamlFlowSequenceItem extends YamlNode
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
        FlowSequenceItemFormat $format = new FlowSequenceItemFormat(),
        ?LineComment $lineComment = null,
        ?TrailingComment $trailingComment = null,
        ?YamlFlowSequence $parent = null,
        ?YamlReference $yaml = null,
    ) {
        parent::__construct($value, $format, $lineComment, $trailingComment, $parent, $yaml);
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

    protected function guardFormat(object $format): void
    {
        if (!$format instanceof FlowSequenceItemFormat) {
            throw new \InvalidArgumentException('YamlFlowSequenceItem format must be a FlowSequenceItemFormat.');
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
