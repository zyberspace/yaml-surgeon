<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeDumper;

use YamlSurgeon\Enum\LineBreak;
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
     * @param T         $node
     * @param bool      $forceRecreate Regenerates the node even when it is unchanged.
     * @param LineBreak $lineBreak     The line break of the file, written wherever the dumper generates one.
     * @param int       $indent        The column the keys or "-" indicators of the nearest block collection sit at,
     *                                 that collection being the node itself or the one it belongs to.
     * @param bool      $isMidLine     True when the caller already wrote something on the line, as in `- ` or `k: `.
     *                                 A node at the start of a line writes its own indentation.
     *
     * @return iterable<string>
     */
    public function dump(
        YamlNode $node,
        bool $forceRecreate,
        LineBreak $lineBreak = LineBreak::LF,
        int $indent = 0,
        bool $isMidLine = false,
    ): iterable;
}
