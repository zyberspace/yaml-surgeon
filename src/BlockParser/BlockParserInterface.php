<?php

declare(strict_types=1);

namespace YamlSurgeon\BlockParser;

use YamlSurgeon\YamlReference;

interface BlockParserInterface
{
    /**
     * @param int $firstLineIndent Override indention detection for the first line.
     *                             See {@see BlockParser::parseBlocks()}.
     */
    public function parseBlocks(YamlReference $yaml, int $firstLineIndent = 0): BlockCollectionInterface;
}
