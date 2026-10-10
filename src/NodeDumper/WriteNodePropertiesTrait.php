<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeDumper;

use YamlSurgeon\Node\YamlNode;

/**
 * Writes the anchor and the tag of a node. Their bytes belong to the entry or the document that holds the node, so its
 * dumper writes them.
 */
trait WriteNodePropertiesTrait
{
    /**
     * Returns the anchor and the tag of the node in the order they were written, as in `&base !Foo`, and the whitespace
     * behind the last of them. Only the caller knows whether the node starts on the line of its properties or on the
     * next one, so the caller writes that whitespace itself.
     *
     * @param YamlNode<mixed> $node
     * @param int             $shift The number of columns the nearest block collection moved. A property on the line
     *                               below the first one moves by the same number.
     *
     * @return array{0: string, 1: string} The properties, and the whitespace behind the last of them
     */
    protected function writeNodeProperties(YamlNode $node, int $shift): array
    {
        $properties = [];
        if ($node->anchor !== null) {
            $properties[] = ['&'.$node->anchor->name, $node->anchor->whitespaceAfter];
        }

        if ($node->tag !== null) {
            $tag = [$node->tag->name, $node->tag->whitespaceAfter];
            if ($node->anchor !== null && $node->tag->start < $node->anchor->start) {
                array_unshift($properties, $tag);
            } else {
                $properties[] = $tag;
            }
        }

        $written = '';
        $whitespace = '';
        foreach ($properties as [$name, $whitespaceAfter]) {
            $written .= $this->moveIndentation($whitespace, $shift).$name;
            $whitespace = $whitespaceAfter;
        }

        return [$written, $whitespace];
    }

    abstract protected function moveIndentation(string $whitespace, int $shift): string;
}
