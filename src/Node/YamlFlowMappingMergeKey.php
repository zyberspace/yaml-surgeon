<?php

declare(strict_types=1);

namespace YamlSurgeon\Node;

use YamlSurgeon\Enum\StringType;
use YamlSurgeon\Format\FlowMappingKeyValuePairFormat;
use YamlSurgeon\YamlReference;

/**
 * Holds a merge key of a flow mapping, as in `{<<: *base}`. {@see YamlFlowMapping} adds the entries of the merged
 * collections to its own.
 *
 * @template-extends YamlNode<YamlNode<mixed>, FlowMappingKeyValuePairFormat>
 *
 * @property ?YamlFlowMapping $parent
 */
class YamlFlowMappingMergeKey extends YamlNode
{
    use MergeKeyTrait;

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

    /**
     * @param YamlNode<mixed> $value
     */
    public function __construct(
        YamlNode $value,
        FlowMappingKeyValuePairFormat $format = new FlowMappingKeyValuePairFormat(),
        ?LineComment $lineComment = null,
        ?TrailingComment $trailingComment = null,
        ?YamlFlowMapping $parent = null,
        ?YamlReference $yaml = null,
    ) {
        parent::__construct($value, $format, $lineComment, $trailingComment, $parent, $yaml);
    }

    protected function guardData(mixed $data): void
    {
        if (!$data instanceof YamlNode) {
            throw new \InvalidArgumentException('YamlFlowMappingMergeKey data must be a YamlNode.');
        }

        // A block mapping without source is what the parser builds for a tag without content, as in `{<<: !!map }`
        if ($data instanceof YamlMapping && $data->yaml?->length !== 0) {
            throw new \InvalidArgumentException(
                'YamlFlowMappingMergeKey can not hold a YamlMapping. '
                .'Convert it with NodeConverter::blockMappingToFlowMapping() first.',
            );
        }

        // A block sequence without source is what the parser builds for a tag without content, as in `{<<: !!seq }`
        if ($data instanceof YamlSequence && $data->yaml?->length !== 0) {
            throw new \InvalidArgumentException(
                'YamlFlowMappingMergeKey can not hold a YamlSequence. '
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

    /**
     * @throws \InvalidArgumentException If the format is no {@see FlowMappingKeyValuePairFormat}, or if its key type
     *                                   is not plain. A quoted `"<<"` is an ordinary key.
     */
    protected function guardFormat(object $format): void
    {
        if (!$format instanceof FlowMappingKeyValuePairFormat) {
            throw new \InvalidArgumentException(
                'YamlFlowMappingMergeKey format must be a FlowMappingKeyValuePairFormat.',
            );
        }

        if ($format->keyType !== StringType::PLAIN) {
            throw new \InvalidArgumentException(\sprintf(
                'YamlFlowMappingMergeKey format must have the key type PLAIN, %s given. A quoted "<<" is an ordinary '
                .'key.',
                $format->keyType->name,
            ));
        }
    }
}
