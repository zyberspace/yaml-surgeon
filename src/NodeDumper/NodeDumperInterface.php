<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeDumper;

use YamlSurgeon\Node\YamlNode;

/**
 * @template T of YamlNode<mixed>
 */
interface NodeDumperInterface
{
    /**
     * @return class-string<T>
     */
    public function willDump(): string;

    /**
     * Yields the YAML of the node in chunks, so a large file is never held in memory as a whole.
     *
     * An unchanged node is copied from its source. Any other node is regenerated from its data and formats.
     *
     * @param T    $node
     * @param bool $forceRecreate Regenerates the node even when it is unchanged.
     *
     * @return iterable<string>
     */
    public function dump(YamlNode $node, bool $forceRecreate): iterable;
}
