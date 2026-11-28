<?php

declare(strict_types=1);

namespace YamlSurgeon\Format;

use YamlSurgeon\Enum\LetterCase;
use YamlSurgeon\Node\YamlBoolean;

/**
 * Records how a boolean was spelled in the source, so that an edited {@see YamlBoolean} dumps back in its original
 * style. `True` stays `True`, and becomes `False` when the value changes.
 */
class BooleanFormat implements BlockScalarFormatInterface
{
    use BlockScalarFormatTrait;

    /**
     * The casing of the word, as in `true`, `True` or `TRUE`.
     */
    public private(set) LetterCase $letterCase = LetterCase::LOWERCASE;

    public function withLetterCase(LetterCase $letterCase): self
    {
        return clone ($this, ['letterCase' => $letterCase]);
    }
}
