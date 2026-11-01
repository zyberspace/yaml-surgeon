<?php

declare(strict_types=1);

namespace YamlSurgeon\Node;

use YamlSurgeon\Enum\StringType;
use YamlSurgeon\Format\FlowMappingKeyValuePairFormat;
use YamlSurgeon\Format\StringFormat;
use YamlSurgeon\YamlReference;

/**
 * @template-extends YamlNode<array{0: int|string, 1: YamlNode<mixed>}, FlowMappingKeyValuePairFormat>
 *
 * @property ?YamlFlowMapping $parent
 */
class YamlFlowMappingKeyValuePair extends YamlNode
{
    /**
     * Holds the tag (`!!str`, `!Foo`) written in front of this pair's key, if any. A key is no node of its own, so it
     * can not carry a tag the way {@see YamlNode::$tag} does.
     */
    public ?Tag $keyTag {
        set {
            $this->keyTag = $value;

            // Without its tag, the key `!!str 404` would read as an integer
            $format = $this->format->withKeyType($this->findFittingKeyType($this->key));
            new \ReflectionProperty($this, 'format')->setRawValue($this, $format);

            $this->markAsChanged();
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
     * @var array<int|string, mixed>
     */
    public array $dataOnly {
        get => [$this->key => $this->value->dataOnly];
    }

    /**
     * @param YamlNode<int|mixed|string> $value
     */
    public function __construct(
        int|string $key,
        YamlNode $value,
        FlowMappingKeyValuePairFormat $format = new FlowMappingKeyValuePairFormat(),
        ?LineComment $lineComment = null,
        ?TrailingComment $trailingComment = null,
        ?Tag $keyTag = null,
        ?YamlFlowMapping $parent = null,
        ?YamlReference $yaml = null,
    ) {
        // Set the initial key tag without marking the node as changed
        $reflection = new \ReflectionClass($this);
        $reflection->getProperty('keyTag')->setRawValue($this, $keyTag);

        parent::__construct([$key, $value], $format, $lineComment, $trailingComment, $parent, $yaml);
    }

    protected function guardData(mixed $data): void
    {
        if (!\is_array($data) || !array_is_list($data) || \count($data) !== 2) {
            throw new \InvalidArgumentException(
                'YamlFlowMappingKeyValuePair data must be an array with the key at index 0 and the value at index 1.',
            );
        }

        $newKey = $data[0];
        if (!\is_int($newKey) && !\is_string($newKey)) {
            throw new \InvalidArgumentException(
                'YamlFlowMappingKeyValuePair key must be either an integer or a string.',
            );
        }

        $newValue = $data[1];
        if (!$newValue instanceof YamlNode) {
            throw new \InvalidArgumentException('YamlFlowMappingKeyValuePair value must be a YamlNode.');
        }

        // A block mapping without source is what the parser builds for a tag without content, as in `{a: !!map }`
        if ($newValue instanceof YamlMapping && $newValue->yaml?->length !== 0) {
            throw new \InvalidArgumentException(
                'YamlFlowMappingKeyValuePair can not hold a YamlMapping. '
                .'Convert it with NodeConverter::blockMappingToFlowMapping() first.',
            );
        }

        // A block sequence without source is what the parser builds for a tag without content, as in `{a: !!seq }`
        if ($newValue instanceof YamlSequence && $newValue->yaml?->length !== 0) {
            throw new \InvalidArgumentException(
                'YamlFlowMappingKeyValuePair can not hold a YamlSequence. '
                .'Convert it with NodeConverter::blockSequenceToFlowSequence() first.',
            );
        }
    }

    protected function guardFormat(object $format): void
    {
        if (!$format instanceof FlowMappingKeyValuePairFormat) {
            throw new \InvalidArgumentException(
                'YamlFlowMappingKeyValuePair format must be a FlowMappingKeyValuePairFormat.',
            );
        }
    }

    /**
     * @param null|array{0: int|string, 1: YamlNode<mixed>} $oldData
     * @param array{0: int|string, 1: YamlNode<mixed>}      $newData
     */
    protected function fitFormatToData(mixed $oldData, mixed $newData): void
    {
        // Only a new key gets a new key type. The setter of the key tag fits it for a new tag.
        if ($oldData === null || $oldData[0] !== $newData[0]) {
            $format = $this->format->withKeyType($this->findFittingKeyType($newData[0]));
            new \ReflectionProperty($this, 'format')->setRawValue($this, $format);
        }
    }

    /**
     * @param array{0: int|string, 1: YamlNode<mixed>} $oldData
     * @param array{0: int|string, 1: YamlNode<mixed>} $newData
     */
    protected function onDataChanged(mixed $oldData, mixed $newData): void
    {
        // If key changed, force a rebuild of the key to index map on the next access
        if ($oldData[0] !== $newData[0]) {
            $this->parent?->markKeyToIndexMapAsOutdated();
        }

        // A new key alone leaves the value where it is, and reading a value that was not read yet would parse it
        if ($oldData[1] !== $newData[1]) {
            $this->adoptChild($newData[1]);
        }
    }

    /**
     * Returns the quoting the key needs. A key is quoted the way a string value in a flow collection is, so `true` and
     * `a, b` stay strings, and the quoting is never lowered again.
     */
    private function findFittingKeyType(int|string $key): StringType
    {
        if (\is_int($key)) {
            return StringType::PLAIN;
        }

        // Below this pair, the string follows the rules of a flow collection
        $keyFormat = match ($this->format->keyType) {
            StringType::PLAIN => new StringFormat()->asPlain(),
            StringType::SINGLE_QUOTED => new StringFormat()->asSingleQuoted(),
            // A key is never a block scalar
            default => new StringFormat()->asDoubleQuoted(),
        };
        $keyNode = new YamlString($key, format: $keyFormat, parent: $this);

        // A plain "<<" is a merge key
        if ($key === '<<' && $keyNode->format->type === StringType::PLAIN) {
            return StringType::SINGLE_QUOTED;
        }

        return $keyNode->format->type;
    }
}
