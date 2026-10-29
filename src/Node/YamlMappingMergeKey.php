<?php

declare(strict_types=1);

namespace YamlSurgeon\Node;

use YamlSurgeon\Enum\StringType;
use YamlSurgeon\Format\MappingKeyValuePairFormat;
use YamlSurgeon\YamlReference;

/**
 * Holds a merge key of a block mapping, as in `<<: *base`. {@see YamlMapping} adds the entries of the merged
 * collections to its own.
 *
 * @template-extends YamlNode<YamlNode<mixed>, MappingKeyValuePairFormat>
 *
 * @property ?YamlMapping $parent
 */
class YamlMappingMergeKey extends YamlNode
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
        MappingKeyValuePairFormat $format = new MappingKeyValuePairFormat(),
        ?LineComment $lineComment = null,
        ?TrailingComment $trailingComment = null,
        ?YamlMapping $parent = null,
        ?YamlReference $yaml = null,
    ) {
        parent::__construct($value, $format, $lineComment, $trailingComment, $parent, $yaml);
    }

    protected function guardData(mixed $data): void
    {
        if (!$data instanceof YamlNode) {
            throw new \InvalidArgumentException('YamlMappingMergeKey data must be a YamlNode.');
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
     * @throws \InvalidArgumentException If the format is no {@see MappingKeyValuePairFormat}, or if its key type is not
     *                                   plain. A quoted `"<<"` is an ordinary key.
     */
    protected function guardFormat(object $format): void
    {
        if (!$format instanceof MappingKeyValuePairFormat) {
            throw new \InvalidArgumentException('YamlMappingMergeKey format must be a MappingKeyValuePairFormat.');
        }

        if ($format->keyType !== StringType::PLAIN) {
            throw new \InvalidArgumentException(\sprintf(
                'YamlMappingMergeKey format must have the key type PLAIN, %s given. A quoted "<<" is an ordinary key.',
                $format->keyType->name,
            ));
        }
    }
}
