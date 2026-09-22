<?php

declare(strict_types=1);

namespace YamlSurgeon\Enum;

/**
 * Records the sign a number carries in the source, so that it can be dumped back the way it was written.
 */
enum NumberSign
{
    /**
     * The number has no sign character, as in `1`.
     */
    case NONE;

    /**
     * The number has a leading `+`, as in `+1`.
     */
    case POSITIVE;

    /**
     * The number has a leading `-`, as in `-1`.
     */
    case NEGATIVE;
}
