<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeDumper;

use YamlSurgeon\Exception\DumperException;
use YamlSurgeon\Node\YamlDocumentCollection;
use YamlSurgeon\Node\YamlNode;

/**
 * @template-implements NodeDumperInterface<YamlDocumentCollection>
 */
class YamlDocumentCollectionDumper implements NodeDumperInterface
{
    public function willDump(): string
    {
        return YamlDocumentCollection::class;
    }

    /**
     * @param YamlDocumentCollection $node
     */
    public function dump(YamlNode $node, bool $forceRecreate): iterable
    {
        if (!$forceRecreate && !$node->wasChanged && $node->yaml !== null) {
            yield from $node->yaml->lines();

            return;
        }

        throw new DumperException('Not implemented.');
    }
}
