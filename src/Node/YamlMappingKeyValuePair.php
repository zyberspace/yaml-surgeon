<?php

declare(strict_types=1);

namespace YamlSurgeon\Node;

use YamlSurgeon\Enum\StringType;
use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Format\MappingKeyValuePairFormat;
use YamlSurgeon\Format\StringFormat;
use YamlSurgeon\YamlReference;

/**
 * @template-extends YamlNode<array{0: int|string|YamlAlias, 1: YamlNode<mixed>}, MappingKeyValuePairFormat>
 *
 * @property ?YamlMapping $parent
 */
class YamlMappingKeyValuePair extends YamlNode
{
    /**
     * Holds the tag (`!!str`, `!Foo`) written in front of this pair's key, if any. A key is no node of its own, so it
     * can not carry a tag the way {@see YamlNode::$tag} does.
     */
    public ?Tag $keyTag {
        set {
            if ($value !== null && $this->data[0] instanceof YamlAlias) {
                throw new \InvalidArgumentException(
                    'YamlMappingKeyValuePair key can not carry a tag when it is an alias.',
                );
            }

            $this->keyTag = $value;

            // Without its tag, the key `!!str 404` would read as an integer
            $format = $this->format->withKeyType($this->findFittingKeyType($this->data[0]));
            new \ReflectionProperty($this, 'format')->setRawValue($this, $format);

            $this->markAsChanged();
        }
    }

    /**
     * Holds the key, or the data of the node its alias references when {@see self::$keyAlias} is set. Setting it
     * replaces the alias.
     *
     * @throws ParserException If the alias references anything but a string or an integer.
     */
    public int|string $key {
        get {
            $key = $this->data[0];
            if (!$key instanceof YamlAlias) {
                return $key;
            }

            $keyData = $key->dataOnly;
            if (\is_int($keyData) || \is_string($keyData)) {
                return $keyData;
            }

            throw new ParserException(
                \sprintf(
                    'Can not use alias "*%s" as a mapping key. A key has to be a string or an integer.',
                    $key->name,
                ),
                $key->yaml,
            );
        }
        set(int|string $key) {
            $this->data = [$key, $this->value];
        }
    }

    /**
     * Holds the alias written as the key, as in `*base : v`, if any. Setting it to null keeps the key it references.
     */
    public ?YamlAlias $keyAlias {
        get {
            $key = $this->data[0];

            return $key instanceof YamlAlias ? $key : null;
        }
        set(?YamlAlias $keyAlias) {
            $this->data = [$keyAlias ?? $this->key, $this->value];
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
            $this->data = [$this->data[0], $value];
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
        int|string|YamlAlias $key,
        YamlNode $value,
        MappingKeyValuePairFormat $format = new MappingKeyValuePairFormat(),
        ?LineComment $lineComment = null,
        ?TrailingComment $trailingComment = null,
        ?Tag $keyTag = null,
        ?YamlMapping $parent = null,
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
                'YamlMappingKeyValuePair data must be an array with the key at index 0 and the value at index 1.',
            );
        }

        $newKey = $data[0];
        if (!\is_int($newKey) && !\is_string($newKey) && !$newKey instanceof YamlAlias) {
            throw new \InvalidArgumentException(
                'YamlMappingKeyValuePair key must be an integer, a string or a YamlAlias.',
            );
        }

        if ($newKey instanceof YamlAlias && $this->keyTag !== null) {
            throw new \InvalidArgumentException('YamlMappingKeyValuePair key can not carry a tag when it is an alias.');
        }

        $newValue = $data[1];
        if (!$newValue instanceof YamlNode) {
            throw new \InvalidArgumentException('YamlMappingKeyValuePair value must be a YamlNode.');
        }
    }

    protected function guardFormat(object $format): void
    {
        if (!$format instanceof MappingKeyValuePairFormat) {
            throw new \InvalidArgumentException('YamlMappingKeyValuePair format must be a MappingKeyValuePairFormat.');
        }
    }

    /**
     * @param null|array{0: int|string|YamlAlias, 1: YamlNode<mixed>} $oldData
     * @param array{0: int|string|YamlAlias, 1: YamlNode<mixed>}      $newData
     */
    protected function fitFormatToData(mixed $oldData, mixed $newData): void
    {
        // Only a new key gets a new key type. The setter of the key tag fits it for a new tag.
        if ($oldData === null || $oldData[0] !== $newData[0]) {
            $format = $this->format->withKeyType($this->findFittingKeyType($newData[0]));

            // YAML 1.2.2 reads a colon right behind an alias as part of its name
            if ($newData[0] instanceof YamlAlias && $format->spacesBeforeColon === 0) {
                $format = $format->withSpacesBeforeColon(1);
            }

            new \ReflectionProperty($this, 'format')->setRawValue($this, $format);
        }
    }

    /**
     * @param array{0: int|string|YamlAlias, 1: YamlNode<mixed>} $oldData
     * @param array{0: int|string|YamlAlias, 1: YamlNode<mixed>} $newData
     */
    protected function onDataChanged(mixed $oldData, mixed $newData): void
    {
        // If key changed, force a rebuild of the key to index map on the next access
        if ($oldData[0] !== $newData[0]) {
            $this->parent?->markKeyToIndexMapAsOutdated();

            if ($newData[0] instanceof YamlAlias) {
                $this->adoptChild($newData[0]);
            }
        }

        // A new key alone leaves the value where it is, and reading a value that was not read yet would parse it
        if ($oldData[1] !== $newData[1]) {
            $this->adoptChild($newData[1]);
        }
    }

    /**
     * Returns the quoting the key needs. A key is quoted the way a string value is, so `true` and `a: b` stay strings,
     * and the quoting is never lowered again.
     */
    private function findFittingKeyType(int|string|YamlAlias $key): StringType
    {
        // An alias is written as its name
        if ($key instanceof YamlAlias) {
            return $this->format->keyType;
        }

        if (\is_int($key)) {
            return StringType::PLAIN;
        }

        $keyFormat = match ($this->format->keyType) {
            StringType::PLAIN => new StringFormat()->asPlain(),
            StringType::SINGLE_QUOTED => new StringFormat()->asSingleQuoted(),
            // A key is never a block scalar
            default => new StringFormat()->asDoubleQuoted(),
        };
        $keyNode = new YamlString($key, format: $keyFormat);

        // A plain "<<" is a merge key
        if ($key === '<<' && $keyNode->format->type === StringType::PLAIN) {
            return StringType::SINGLE_QUOTED;
        }

        return $keyNode->format->type;
    }
}
