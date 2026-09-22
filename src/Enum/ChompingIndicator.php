<?php

declare(strict_types=1);

namespace YamlSurgeon\Enum;

/**
 * Says what a block scalar does with the line breaks that trail its body (YAML 1.2.2 section 8.1.1.2).
 */
enum ChompingIndicator
{
    /**
     * Without an indicator, a single trailing line break is kept and the rest are dropped.
     */
    case CLIP;

    /**
     * `-` drops every trailing line break.
     */
    case STRIP;

    /**
     * `+` keeps every trailing line break.
     */
    case KEEP;
}
