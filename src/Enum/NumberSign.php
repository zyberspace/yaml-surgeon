<?php

declare(strict_types=1);

namespace YamlSurgeon\Enum;

/**
 * The sign a number carries in the source, so that it can be dumped back the way it was written.
 */
enum NumberSign
{
    /**
     * No sign character at all, like `1`.
     */
    case NONE;

    /**
     * A leading `+`, like `+1`.
     */
    case POSITIVE;

    /**
     * A leading `-`, like `-1`.
     */
    case NEGATIVE;
}
