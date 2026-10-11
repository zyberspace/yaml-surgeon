<?php

declare(strict_types=1);

namespace YamlSurgeon\Enum;

/**
 * Records the source form of a null, following the YAML 1.2.2 core schema (spec section 10.3.2).
 */
enum NullType
{
    /**
     * Nothing is written, as in `a:` or an empty document.
     */
    case EMPTY;

    /**
     * A tilde, written as `~`.
     */
    case TILDE;

    /**
     * The word `null`, in combination with a {@see LetterCase}.
     */
    case WORD;
}
