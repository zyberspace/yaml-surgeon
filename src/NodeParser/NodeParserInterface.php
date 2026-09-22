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
     *         return DefaultPriority::STRING_PARSER + 10;
     *     }
     */
    public function getPriority(): int;

    public function supports(YamlReference $yaml): bool;

    /**
     * Returns the tags this parser answers to, as written, with the leading '!'.
     *
     * A tag routes a YAML string straight to a parser, so the {@see self::supports()} detection loop does not pick
     * one. That makes `!!str 1` a string and not a number.
     *
     * Two parsers may claim the same tag, because `!!seq` has a block and a flow spelling. Then the
     * {@see self::supports()} methods of the parsers registered for the tag decide between them. A newly registered
     * parser goes in front of every parser that already claims the same tag, so a custom parser overrides a built-in
     * claim.
     *
     * @return string[]
     */
    public function getTags(): array;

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
