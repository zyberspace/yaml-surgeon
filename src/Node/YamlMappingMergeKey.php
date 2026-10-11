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
 * @template-extends YamlNode<YamlNode<mixed>>
 *
 * @property ?YamlMapping $parent
 */
class YamlMappingMergeKey extends YamlNode
{
    use MergeKeyTrait;

    public MappingKeyValuePairFormat $format {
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
        YamlNode $value,
        MappingKeyValuePairFormat $format = new MappingKeyValuePairFormat(),
        ?Comment $lineComment = null,
        ?Comment $trailingComment = null,
        ?YamlMapping $parent = null,
        ?YamlReference $yaml = null,
    ) {
        $this->guardFormat($format);

        // Set the initial format without marking the node as changed
        new \ReflectionClass($this)->getProperty('format')->setRawValue($this, $format);

        parent::__construct($value, $lineComment, $trailingComment, $parent, $yaml);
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
     * @throws \InvalidArgumentException If the key type is not plain. A quoted `"<<"` is an ordinary key.
     */
    private function guardFormat(MappingKeyValuePairFormat $format): void
    {
        if ($format->keyType !== StringType::PLAIN) {
            throw new \InvalidArgumentException(\sprintf(
                'YamlMappingMergeKey format must have the key type PLAIN, %s given. A quoted "<<" is an ordinary key.',
                $format->keyType->name,
            ));
        }
    }
}
