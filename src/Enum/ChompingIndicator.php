<?php

declare(strict_types=1);

namespace YamlSurgeon\Enum;

/**
 * What a block scalar does with the line breaks that trail its body (YAML 1.2.2 section 8.1.1.2).
 */
enum ChompingIndicator
{
    /**
     * No indicator at all: a single trailing line break is kept, the rest is dropped.
     */
    case CLIP;

    /**
     * `-`: every trailing line break is dropped.
     */
    case STRIP;

    /**
     * `+`: every trailing line break is kept.
     */
    case KEEP;
}
