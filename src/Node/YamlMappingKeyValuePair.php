<?php

declare(strict_types=1);

namespace YamlSurgeon\Node;

use YamlSurgeon\YamlReference;

/**
 * @template-extends YamlNode<array{0: int|string, 1: YamlNode<mixed>}>
 *
 * @property ?YamlMapping $parent
 */
class YamlMappingKeyValuePair extends YamlNode
{
    /**
     * @var array{0: int|string, 1: YamlNode<int|mixed|string>}
     */
    public mixed $data {
        set(mixed $newData) {
            $previousKey = $this->data[0];

            // @phpstan-ignore-next-line
            if (!\is_array($newData) || !array_is_list($newData) || \count($newData) !== 2) {
                throw new \InvalidArgumentException(
                    'YamlMappingKeyValuePair data must be an array with the key at index 0 and the value at index 1.',
                );
            }

            $newKey = $newData[0];
            // @phpstan-ignore function.alreadyNarrowedType,  booleanAnd.alwaysFalse
            if (!\is_int($newKey) && !\is_string($newKey)) {
                throw new \InvalidArgumentException('YamlMappingKeyValuePair key must be either an integer or a string.');
            }

            $newValue = $newData[1];
            // @phpstan-ignore instanceof.alwaysTrue
            if (!$newValue instanceof YamlNode) {
                throw new \InvalidArgumentException('YamlMappingKeyValuePair value must be a YamlNode.');
            }

            $this->data = [$newKey, $newValue];

            $this->markAsChanged();

            // If key changed, force a rebuild of the key to index map on the next access
            if ($newKey !== $previousKey) {
                $this->parent?->markKeyToIndexMapAsOutdated();
            }
        }
    }

    public int|string $key {
        get {
            return $this->data[0];
        }
        set(int|string $key) {
            $this->data = [$key, $this->value];
        }
    }

    /**
     * @var YamlNode<int|mixed|string>
     */
    public YamlNode $value {
        get {
            return $this->data[1];
        }
        set {
            $this->data = [$this->key, $value];
        }
    }

    /**
     * @param YamlNode<int|mixed|string> $value
     */
    public function __construct(int|string $key, YamlNode $value, ?YamlMapping $parent, ?YamlReference $yaml = null)
    {
        parent::__construct([$key, $value], $parent, $yaml);
    }
}
