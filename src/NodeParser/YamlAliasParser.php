<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeParser;

use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Node\YamlAlias;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\YamlReference;

/**
 * @template-implements NodeParserInterface<YamlAlias>
 */
class YamlAliasParser extends AbstractNodeParser implements NodeParserInterface
{
    /**
     * Matches the '*' indicator followed by an anchor name. The name ends at the first whitespace or at one of the five
     * characters the spec keeps out of a name (YAML 1.2.2 section 6.9.2).
     */
    public const string ALIAS_PATTERN = '/^\*[^\s\[\]{},]+/';

    public function getPriority(): int
    {
        return DefaultPriority::ALIAS_PARSER;
    }

    public function supports(YamlReference $yaml): bool
    {
        // An alias is one token and can never span lines
        if ($this->holdsContentBelowFirstLine($yaml)) {
            return false;
        }

        return preg_match(self::ALIAS_PATTERN, trim($yaml->firstLine ?? '')) === 1;
    }

    public function parsesUnclaimedTags(): bool
    {
        return true;
    }

    public function willReturn(): string
    {
        return YamlAlias::class;
    }

    /**
     * @throws ParserException If anything but a name follows the indicator.
     */
    public function parse(YamlReference $yaml, ?YamlNode $parent = null, array $options = []): YamlNode
    {
        [$contentYaml, $lineComment] = $this->stripLineComments($yaml, true);
        [$aliasYaml, $trailingComment] = $this->stripScalarComment(
            $contentYaml,
            $this->readFirstLineColumnOption($options),
        );

        $alias = trim((string) $aliasYaml);
        if (preg_match(self::ALIAS_PATTERN, $alias, $matches) !== 1 || $matches[0] !== $alias) {
            throw new ParserException('Can not parse alias "'.addslashes($alias).'". Not valid YAML.', $yaml);
        }

        // The node looks up the anchor this name refers to on the first read of its data
        return new YamlAlias(
            substr($alias, 1),
            lineComment: $lineComment,
            trailingComment: $trailingComment,
            parent: $parent,
            yaml: $yaml,
        );
    }
}
