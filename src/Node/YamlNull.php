<?php

declare(strict_types=1);

namespace YamlSurgeon\Node;

use YamlSurgeon\Enum\NullType;
use YamlSurgeon\Format\NullFormat;
use YamlSurgeon\YamlReference;

/**
 * @template-extends YamlNode<null, NullFormat>
 */
class YamlNull extends YamlNode
{
    public null $dataOnly {
        get => $this->data;
    }

    public function __construct(
        null $data = null,
        NullFormat $format = new NullFormat(),
        ?LineComment $lineComment = null,
        ?TrailingComment $trailingComment = null,
        ?YamlNode $parent = null,
        ?YamlReference $yaml = null,
    ) {
        parent::__construct($data, $format, $lineComment, $trailingComment, $parent, $yaml);
    }

    protected function guardData(mixed $data): void
    {
        if ($data !== null) {
            throw new \InvalidArgumentException('YamlNull data must be null.');
        }
    }

    protected function guardFormat(object $format): void
    {
        if (!$format instanceof NullFormat) {
            throw new \InvalidArgumentException('YamlNull format must be a NullFormat.');
        }
    }

    /**
     * Drops the block scalar in a flow collection, which can not hold one.
     */
    protected function onParentChanged(): void
    {
        // `[a, ]` reads back as `[a]`. This forces `[a, null]`.
        if ($this->format->type === NullType::EMPTY && $this->parent instanceof YamlFlowSequenceItem) {
            $this->format = $this->format->asWord();
        }

        if (
            $this->format->blockScalar !== null
            && ($this->parent instanceof YamlFlowSequenceItem || $this->parent instanceof YamlFlowMappingKeyValuePair)
        ) {
            $this->format = $this->format->withBlockScalar(null);
        }
    }

    /**
     * Drops the block scalar when the null loses its tag, because a block scalar without it reads as a string.
     */
    protected function onTagChanged(): void
    {
        if ($this->tag?->resolvedName() !== '!!null') {
            $this->format = $this->format->withBlockScalar(null);
        }
    }
}
