<?php

declare(strict_types=1);

namespace YamlSurgeon\BlockParser;

use YamlSurgeon\YamlReference;

interface BlockParserInterface
{
    public function parseBlocks(YamlReference $yaml): BlockCollectionInterface;
}
