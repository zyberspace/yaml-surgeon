<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeDumper;

use YamlSurgeon\Node\Anchor;
use YamlSurgeon\Node\Tag;

/**
 * Writes the anchor and the tag of a node or a key. Their bytes belong to the entry or the document that holds the
 * node, so its dumper writes them.
 */
trait WriteNodePropertiesTrait
{
    /**
     * Returns the anchor and the tag in the order they were written, with the gap between them, as in `&base !Foo`.
     * The caller writes the gaps around them from its own format.
     */
    protected function writeNodeProperties(?Anchor $anchor, ?Tag $tag, string $gapBetween): string
    {
        if ($anchor === null && $tag === null) {
            return '';
        }

        if ($tag === null) {
            return '&'.$anchor->name;
        }

        if ($anchor === null) {
            return $tag->name;
        }

        if ($tag->isInFrontOfAnchor) {
            return $tag->name.$gapBetween.'&'.$anchor->name;
        }

        return '&'.$anchor->name.$gapBetween.$tag->name;
    }
}
