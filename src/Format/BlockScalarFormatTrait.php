<?php

declare(strict_types=1);

namespace YamlSurgeon\Format;

use YamlSurgeon\Enum\StringType;

trait BlockScalarFormatTrait
{
    /**
     * The block scalar the value is written as below its tag, as `!!float |` over `  1.5`. Null for a value written on
     * one line. The node sets it to null when it loses the tag of its type or moves into a flow collection, because a
     * block scalar reads as something else there.
     */
    public private(set) ?StringFormat $blockScalar = null;

    /**
     * @throws \InvalidArgumentException When the format is no block scalar.
     */
    public function withBlockScalar(?StringFormat $blockScalar): self
    {
        if (
            $blockScalar !== null
            && $blockScalar->type !== StringType::LITERAL
            && $blockScalar->type !== StringType::FOLDED
        ) {
            throw new \InvalidArgumentException(\sprintf(
                '%s $blockScalar must be a StringFormat of type LITERAL or FOLDED.',
                new \ReflectionClass($this)->getShortName(),
            ));
        }

        return clone ($this, ['blockScalar' => $blockScalar]);
    }
}
