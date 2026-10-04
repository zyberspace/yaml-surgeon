<?php

declare(strict_types=1);

namespace YamlSurgeon\Node;

/**
 * Forwards array access to the child in `$data`, which has to be a {@see YamlMapping}, {@see YamlSequence},
 * {@see YamlFlowMapping} or {@see YamlFlowSequence}.
 */
trait ForwardingArrayAccessTrait
{
    public function offsetExists(mixed $offset): bool
    {
        return $this->data instanceof \ArrayAccess && isset($this->data[$offset]);
    }

    public function offsetGet(mixed $offset): YamlNode
    {
        $this->guardArrayAccess($this->data);

        // @phpstan-ignore return.type (The collections throw on an unknown key instead of returning null)
        return $this->data[$offset];
    }

    /**
     * @param null|int|string $offset
     * @param YamlNode<mixed> $value
     */
    public function offsetSet(mixed $offset, mixed $value): void
    {
        $this->guardArrayAccess($this->data);

        $this->data[$offset] = $value;
    }

    public function offsetUnset(mixed $offset): void
    {
        $this->guardArrayAccess($this->data);

        unset($this->data[$offset]);
    }

    /**
     * @param YamlNode<mixed> $data
     *
     * @phpstan-assert \ArrayAccess<int|string, YamlNode<mixed>> $data
     *
     * @throws \LogicException If the data is no mapping or sequence.
     */
    private function guardArrayAccess(YamlNode $data): void
    {
        if (!$data instanceof \ArrayAccess) {
            throw new \LogicException(\sprintf(
                '%s can only be used as an array when its data is a mapping or a sequence.',
                new \ReflectionClass($this)->getShortName(),
            ));
        }
    }
}
