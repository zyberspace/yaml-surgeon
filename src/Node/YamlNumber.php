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
        ?Comment $lineComment = null,
        ?Comment $trailingComment = null,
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
            $format = $format->withType(match (true) {
                \is_int($newData) => NumberType::INTEGER,
                is_nan($newData) => NumberType::NOT_A_NUMBER,
                is_infinite($newData) => NumberType::INFINITY,
                default => NumberType::FLOAT,
            });
        }

        // Zero keeps its sign, so `-0` stays `-0`
        new \ReflectionProperty($this, 'format')->setRawValue($this, $format->withSign(match (true) {
            $newData < 0 => NumberSign::NEGATIVE,
            $newData > 0 && $format->sign === NumberSign::NEGATIVE => NumberSign::NONE,
            default => $format->sign,
        }));
    }
}
