<?php

declare(strict_types=1);

namespace YamlSurgeon\Enum;

/**
 * Records the casing of the letters in a scalar, so that it can be dumped back the way it was written in the source.
 */
enum LetterCase
{
    /**
     * All letters are lowercase, as in `null`, `true`, `.inf`, `0x1a` or `1e3`.
     */
    case LOWERCASE;

    /**
     * The spelling the YAML 1.2.2 core schema lists between the lowercase and the uppercase one: `Null`, `True`,
     * `False`, `.Inf` and `.NaN`.
     */
    case CAPITALIZED;

    /**
     * All letters are uppercase, as in `NULL`, `TRUE`, `.INF`, `0x1A` or `1E3`.
     */
    case UPPERCASE;
}
