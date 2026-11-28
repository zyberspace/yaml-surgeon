<?php

declare(strict_types=1);

namespace YamlSurgeon\Format;

interface BlockScalarFormatInterface
{
    /**
     * The block scalar the value is written as below its tag, or null for a value on one line.
     */
    public ?StringFormat $blockScalar {
        get;
    }
}
