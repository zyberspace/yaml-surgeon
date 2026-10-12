<?php

declare(strict_types=1);

namespace YamlSurgeon\Format;

use YamlSurgeon\Node\YamlAlias;

/**
 * Records how a {@see YamlAlias} was written. It is empty, because `*name` is the only way to write an alias and the
 * name is in {@see YamlAlias::$name}.
 */
readonly class AliasFormat
{
}
