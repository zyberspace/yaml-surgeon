<?php

declare(strict_types=1);

namespace YamlSurgeon\Enum;

/**
 * Records the source form of a string, following the YAML 1.2.2 spec (sections 7.3 and 8.1).
 */
enum StringType
{
    /**
     * An unquoted scalar, such as `foo`.
     */
    case PLAIN;

    /**
     * A scalar in single quotes, such as `'foo'`.
     */
    case SINGLE_QUOTED;

    /**
     * A scalar in double quotes, such as `"foo"`.
     */
    case DOUBLE_QUOTED;

    /**
     * A literal block scalar (`|`), whose line breaks are kept as they were written.
     */
    case LITERAL;

    /**
     * A folded block scalar (`>`), whose line breaks between equally indented lines become spaces.
     */
    case FOLDED;
}
