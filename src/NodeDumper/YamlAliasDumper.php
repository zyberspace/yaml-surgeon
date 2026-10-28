<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeDumper;

use YamlSurgeon\DumpOptions;
use YamlSurgeon\Node\YamlAlias;
use YamlSurgeon\Node\YamlNode;

/**
 * @template-implements NodeDumperInterface<YamlAlias>
 */
class YamlAliasDumper implements NodeDumperInterface
{
    use CopyFromSourceTrait;

    public function willDump(): string
    {
        return YamlAlias::class;
    }

    /**
     * @param YamlAlias $node
     */
    public function dump(
        YamlNode $node,
        DumpOptions $options,
        int $indent = 0,
        int $column = 0,
    ): iterable {
        if (!$options->forceRecreate && !$node->wasChanged && $node->yaml !== null) {
            yield from $this->copyFromSource($node, $indent, $column);

            return;
        }

        yield '*'.$node->name;
    }
}
