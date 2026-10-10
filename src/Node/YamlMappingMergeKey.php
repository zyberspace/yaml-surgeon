<?php

declare(strict_types=1);

namespace YamlSurgeon\Node;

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
        ?YamlMapping $parent,
        ?YamlReference $yaml = null,
        ?Comment $lineComment = null,
        ?Comment $trailingComment = null,
    ) {
        parent::__construct($value, $parent, $yaml, $lineComment, $trailingComment);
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
}
