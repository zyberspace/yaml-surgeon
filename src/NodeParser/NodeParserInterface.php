<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeParser;

use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\YamlReference;

/**
 * @template T of YamlNode
 */
interface NodeParserInterface
{
    public function supports(YamlReference $yaml): bool;

    /**
     * @return class-string<T>
     */
    public function willReturn(): string;

    /**
     * @param null|YamlNode<mixed> $parent
     *
     * @return T
     *
     * @throws ParserException
     */
    public function parse(YamlReference $yaml, ?YamlNode $parent = null): YamlNode;
}
