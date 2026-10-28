<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeDumper;

use YamlSurgeon\Node\Directive;

interface DirectiveDumperInterface
{
    /**
     * Returns the directive with the blank lines and the comment lines above it and its trailing comment, ending in a
     * line break.
     */
    public function dump(Directive $directive): string;
}
