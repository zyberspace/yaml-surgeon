<?php

declare(strict_types=1);

namespace YamlSurgeon\Node;

use YamlSurgeon\BlockParser\Block;
use YamlSurgeon\BlockParser\BlockParser;

interface PossibleAnchorsInterface
{
    /**
     * Holds the anchor names {@see BlockParser::parseBlocks()} saw inside this node's YAML string.
     *
     * @see Block::$possibleAnchors
     *
     * @var string[]
     */
    public array $possibleAnchors {
        get;
        set;
    }
}
