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
    /**
     * Returns the priority of the parser. Higher priority parsers are called first.
     *
     * This allows lower priority parser to skip certain checks because they would have already been handled by a
     * higher priority parser.
     *
     * The default parsers go in increments of 100, giving you enough buffer to add your own parsers in between. Use
     * the {@see DefaultPriority} constants if you want your parser to be called before or after a certain default
     * parser.
     *
     * Negative values are supported.
     *
     *     public function getPriority(): int
     *     {
     *         // Call before the default string parser
     *         return DefaultPriority::STRING_PARSER - 10;
     *     }
     */
    public function getPriority(): int;

    public function supports(YamlReference $yaml): bool;

    /**
     * @return class-string<T>
     */
    public function willReturn(): string;

    /**
     * @param null|YamlNode<mixed> $parent
     * @param array<string, mixed> $options
     *
     * @return T
     *
     * @throws ParserException
     */
    public function parse(YamlReference $yaml, ?YamlNode $parent = null, array $options = []): YamlNode;
}
