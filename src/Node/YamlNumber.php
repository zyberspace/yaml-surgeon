<?php

declare(strict_types=1);

namespace YamlSurgeon\Node;

use YamlSurgeon\Enum\NumberSign;
use YamlSurgeon\Enum\NumberType;
use YamlSurgeon\Format\NumberFormat;
use YamlSurgeon\YamlReference;

/**
 * @template-extends YamlNode<int|float, NumberFormat>
 */
class YamlNumber extends YamlNode
{
    public float|int $dataOnly {
        get => $this->data;
    }

    public function __construct(
        float|int $data,
        NumberFormat $format = new NumberFormat(),
        ?LineComment $lineComment = null,
        ?TrailingComment $trailingComment = null,
        ?YamlNode $parent = null,
        ?YamlReference $yaml = null,
    ) {
        parent::__construct($data, $format, $lineComment, $trailingComment, $parent, $yaml);
    }

    protected function guardData(mixed $data): void
    {
        if (!\is_int($data) && !\is_float($data)) {
            throw new \InvalidArgumentException('YamlNumber data must be an integer or a float');
        }
    }

    protected function guardFormat(object $format): void
    {
        if (!$format instanceof NumberFormat) {
            throw new \InvalidArgumentException('YamlNumber format must be a NumberFormat.');
        }
    }

    /**
     * Switches the format when the number loses its float tag. Without its tag, `!!float 80` would read as an integer.
     * Drops the block scalar when the number loses the tag of its type, because a block scalar without it reads as a
     * string.
     */
    protected function onTagChanged(): void
    {
        if ($this->tag?->resolvedName() !== '!!float') {
            $this->fitFormatToData($this->data, $this->data);
        }

        if (!\in_array($this->tag?->resolvedName(), ['!!int', '!!float'], true)) {
            $this->format = $this->format->withBlockScalar(null);
        }
    }

    /**
     * Drops the block scalar in a flow collection, which can not hold one.
     */
    protected function onParentChanged(): void
    {
        if (
            $this->format->blockScalar !== null
            && ($this->parent instanceof YamlFlowSequenceItem || $this->parent instanceof YamlFlowMappingKeyValuePair)
        ) {
            $this->format = $this->format->withBlockScalar(null);
        }
    }

    /**
     * Switches the format to one that can write the new number. A hexadecimal can not hold `-5`, and an integer can not
     * hold `3.5`.
     *
     * @param float|int $newData
     */
    protected function fitFormatToData(mixed $oldData, mixed $newData): void
    {
        $format = $this->format;

        $fitsType = match ($format->type) {
            NumberType::INTEGER => \is_int($newData),
            NumberType::OCTAL, NumberType::HEXADECIMAL => \is_int($newData) && $newData >= 0,
            NumberType::FLOAT, NumberType::EXPONENTIAL => \is_float($newData) && is_finite($newData),
            NumberType::INFINITY => is_infinite($newData),
            NumberType::NOT_A_NUMBER => is_nan($newData),
        };
        if (!$fitsType) {
            $format = match (true) {
                \is_int($newData) => $format->asInteger(),
                is_nan($newData) => $format->asNotANumber(),
                is_infinite($newData) => $format->asInfinity(),
                default => $format->asFloat(),
            };
        }

        // Zero keeps its sign, so `-0` stays `-0`
        new \ReflectionProperty($this, 'format')->setRawValue($this, $format->withSign(match (true) {
            $newData < 0 => NumberSign::NEGATIVE,
            $newData > 0 && $format->sign === NumberSign::NEGATIVE => NumberSign::NONE,
            default => $format->sign,
        }));
    }
}
