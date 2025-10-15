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

    public function __construct(mixed $data, ?YamlMapping $parent, ?YamlReference $yaml = null)
    {
        // @phpstan-ignore-next-line
        if (!\is_array($data) || !array_is_list($data) || \count($data) !== 2) {
            throw new \InvalidArgumentException(
                'YamlMappingKeyValuePair data must be an array with the key at index 0 and the value at index 1.',
            );
        }

        // @phpstan-ignore booleanNot.alwaysFalse,  booleanAnd.alwaysFalse
        if (!\is_int($data[0]) && !\is_string($data[0])) {
            throw new \InvalidArgumentException('YamlMappingKeyValuePair key must be either an integer or a string.');
        }

        // @phpstan-ignore instanceof.alwaysTrue
        if (!$data[1] instanceof YamlNode) {
            throw new \InvalidArgumentException('YamlMappingKeyValuePair value must be a YamlNode.');
        }

        parent::__construct($data, $parent, $yaml);
    }

    public function getKey(): int|string
    {
        return $this->data[0];
    }

    public function setKey(int|string $key): static
    {
        $this->data = [$key, $this->data[1]];

        return $this;
    }

    /**
     * @return YamlNode<mixed>
     */
    public function getValue(): YamlNode
    {
        return $this->data[1];
    }

    /**
     * @param YamlNode<mixed> $value
     */
    public function setValue(YamlNode $value): static
    {
        $this->data = [$this->data[0], $value];

        return $this;
    }
}
