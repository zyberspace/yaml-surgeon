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
     * The tags this parser answers to, as they are written, the leading '!' included.
     *
     * A tag routes a YAML string to a specific parser, instead of finding the correct one via the
     * {@see self::supports()) detection loop. So `!!str 1` becomes a string and not a number.
     *
     * Two parsers may claim the same tag — `!!seq` has a block and a flow spelling. In this case the parser is decided
     * between all for this tag registed parsers by calling their {@see self::supports()} method. Registering a parser
     * that claims a tag another one already claims puts it in front of that one, so a custom parser overrides a
     * built-in claim.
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
