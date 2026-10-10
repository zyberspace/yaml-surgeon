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
 * @template-extends YamlNode<YamlNode<mixed>>
 *
 * @property ?YamlFlowMapping $parent
 */
class YamlFlowMappingMergeKey extends YamlNode
{
    use MergeKeyTrait;

    public FlowMappingKeyValuePairFormat $format {
        set {
            $this->guardFormat($value);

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

    /**
     * @param YamlNode<mixed> $value
     */
    public function __construct(
        FlowMappingKeyValuePairFormat $format,
        YamlNode $value,
        ?YamlFlowMapping $parent,
        ?YamlReference $yaml = null,
        ?Comment $lineComment = null,
        ?Comment $trailingComment = null,
    ) {
        $this->guardFormat($format);

        parent::__construct($value, $parent, $yaml, $lineComment, $trailingComment);

        // Set the initial format without marking the node as changed
        new \ReflectionClass($this)->getProperty('format')->setRawValue($this, $format);
    }

    protected function guardData(mixed $data): void
    {
        if (!$data instanceof YamlNode) {
            throw new \InvalidArgumentException('YamlFlowMappingMergeKey data must be a YamlNode.');
        }

        // TODO: Convert a block mapping to a flow mapping instead of refusing it
        // A block mapping without source is what the parser builds for a tag without content, as in `{<<: !!map }`
        if ($data instanceof YamlMapping && $data->yaml?->length !== 0) {
            throw new \InvalidArgumentException(
                'YamlFlowMappingMergeKey can not hold a YamlMapping. Build a YamlFlowMapping from its data instead.',
            );
        }

        // TODO: Convert a block sequence to a flow sequence instead of refusing it
        // A block sequence without source is what the parser builds for a tag without content, as in `{<<: !!seq }`
        if ($data instanceof YamlSequence && $data->yaml?->length !== 0) {
            throw new \InvalidArgumentException(
                'YamlFlowMappingMergeKey can not hold a YamlSequence. Build a YamlFlowSequence from its data instead.',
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
     * @throws \InvalidArgumentException If the key type is not plain. A quoted `"<<"` is an ordinary key.
     */
    private function guardFormat(FlowMappingKeyValuePairFormat $format): void
    {
        if ($format->keyType !== StringType::PLAIN) {
            throw new \InvalidArgumentException(\sprintf(
                'YamlFlowMappingMergeKey format must have the key type PLAIN, %s given. A quoted "<<" is an ordinary '
                .'key.',
                $format->keyType->name,
            ));
        }
    }
}
