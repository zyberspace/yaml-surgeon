<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeParser;

use YamlSurgeon\BlockParser\BlockParserInterface;
use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Node\YamlMapping;
use YamlSurgeon\Node\YamlMappingKeyValuePair;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\YamlReference;

/**
 * @template-implements NodeParserInterface<YamlMapping>
 */
class YamlMappingParser extends AbstractNodeParser implements NodeParserInterface
{
    public const string EXPLICIT_KEY_PATTERN = '/^ *\? (?:[^:]|:(?!\s|$))*$/';

    public function __construct(
        private readonly BlockParserInterface $blockParser,
    ) {
    }

    public function getPriority(): int
    {
        return DefaultPriority::MAPPING_PARSER;
    }

    public function supports(YamlReference $yaml): bool
    {
        // A line only gets here after the number and the string parser declined it, and the string parser declines
        // exactly the lines whose colon opens a mapping. All that is left to reject are the two shapes that look like
        // `key: value` but are not: A block sequence entry and a flow collection.
        // Regex: An explicit key indicator (`? ...`), or a key of any shape followed by a colon and whitespace / the
        // line end.
        return preg_match('/^(?:\? |(?!-\s|[{\[]).+?:(?:\s|$))/', trim($yaml->firstLine ?? '')) === 1;
    }

    public function willReturn(): string
    {
        return YamlMapping::class;
    }

    public function parse(YamlReference $yaml, ?YamlNode $parent = null, array $options = []): YamlNode
    {
        if ($this->nodeParsers === null) {
            throw new ParserException('YamlMappingParser requires the node parser collection to be set.');
        }

        $keyValuePairs = [];
        $setParentCallbacks = [];
        foreach ($this->blockParser->parseBlocks($yaml) as $block) {
            $blockYaml = $yaml->newFromSelf(start: $block->start, length: $block->length);

            // Throw on explicit keys (`? ...`), we don't support them (same as symfony)
            if (preg_match(self::EXPLICIT_KEY_PATTERN, $blockYaml->firstLine ?? '') === 1) {
                throw new ParserException('Complex mappings are not supported.', $blockYaml);
            }

            /** @var YamlMappingKeyValuePair $keyValuePair */
            [$keyValuePair, $setParent] = $this->createLazyYamlNode(
                $blockYaml,
                $this->nodeParsers->getParser(YamlMappingKeyValuePair::class),
            );

            $keyValuePairs[] = $keyValuePair;
            $setParentCallbacks[] = $setParent;
        }

        $mapping = new YamlMapping($keyValuePairs, $parent, $yaml);
        foreach ($setParentCallbacks as $setParent) {
            $setParent($mapping);
        }

        return $mapping;
    }
}
