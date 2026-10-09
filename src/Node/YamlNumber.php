<?php

declare(strict_types=1);

namespace YamlSurgeon\Node;

use YamlSurgeon\Enum\NumberSign;
use YamlSurgeon\Enum\NumberType;
use YamlSurgeon\Format\NumberFormat;
use YamlSurgeon\YamlReference;

/**
 * @template-extends YamlNode<int|float>
 */
class YamlNumber extends YamlNode
{
    public NumberFormat $format {
        set {
            $this->format = $value;

            $this->markAsChanged();
        }
    }

    public float|int $dataOnly {
        get => $this->data;
    }

    public function __construct(
        NumberFormat $format,
        float|int $data,
        ?YamlNode $parent,
        ?YamlReference $yaml = null,
        ?Comment $lineComment = null,
        ?Comment $trailingComment = null,
    ) {
        parent::__construct($data, $parent, $yaml, $lineComment, $trailingComment);

        // Set the initial format without marking the node as changed
        $reflection = new \ReflectionClass($this);
        $reflection->getProperty('format')->setRawValue($this, $format);
    }

    protected function guardData(mixed $data): void
    {
        if (!\is_int($data) && !\is_float($data)) {
            throw new \InvalidArgumentException('YamlNumber data must be an integer or a float');
        }
    }

    /**
     * Switches the format to one that can write the new number. A hexadecimal can not hold `-5`, and an integer can not
     * hold `3.5`.
     *
     * @param float|int $newData
     */
    protected function onDataChanged(mixed $oldData, mixed $newData): void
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
            $format = $format->withType(match (true) {
                \is_int($newData) => NumberType::INTEGER,
                is_nan($newData) => NumberType::NOT_A_NUMBER,
                is_infinite($newData) => NumberType::INFINITY,
                default => NumberType::FLOAT,
            });
        }

        // Zero keeps its sign, so `-0` stays `-0`
        $this->format = $format->withSign(match (true) {
            $newData < 0 => NumberSign::NEGATIVE,
            $newData > 0 && $format->sign === NumberSign::NEGATIVE => NumberSign::NONE,
            default => $format->sign,
        });
    }
}
