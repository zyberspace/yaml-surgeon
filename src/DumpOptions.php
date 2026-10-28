<?php

declare(strict_types=1);

namespace YamlSurgeon;

/**
 * Holds the options of one dump, which {@see Dumper} hands to every node dumper.
 */
readonly class DumpOptions
{
    /**
     * @param bool $withDirectives Write the directives.
     * @param bool $forceRecreate  Regenerate every node, even an unchanged one that is otherwise copied from its
     *                             source.
     */
    public function __construct(
        public bool $withDirectives = true,
        public bool $forceRecreate = false,
    ) {
    }
}
