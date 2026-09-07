<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeParser;

use YamlSurgeon\BlockParser\BlockParser;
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

    /**
     * Option for {@see self::parse()} to override the detected intentation for the first line.
     * Set by {@see YamlSequenceItemParser} when the value of a sequence entry is a mapping, because it hands that
     * value over with the "- " indicator cut off, so its first line starts in the middle of its line in the file.
     *
     * {@see BlockParser::parseBlocks()}
     */
    public const string OPTION_FIRST_LINE_INDENT = 'firstLineIndent';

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
        // The explicit key indicator (`? ...`) is read off the untrimmed line, because the space behind the question
        // mark is what separates it from the plain scalar `?`, and trimming takes exactly that space off a bare
        // `? ` line. Symfony tests the same two characters (see Parser::parse()).
        if (preg_match('/^ *\? /', $yaml->firstLine ?? '') === 1) {
            return true;
        }

        $firstLine = trim($yaml->firstLine ?? '');

        // A scalar that is quoted from end to end is a scalar, its colons included, so `"a: b"` opens no mapping. The
        // pattern below is not quote-aware and would claim it, which is why this check comes first. A quote that only
        // opens the line is a mapping key (`"a: b": c`) and stays with the pattern.
        if (preg_match(YamlStringParser::QUOTED_SCALAR_PATTERN, $firstLine) === 1) {
            return false;
        }

        // Match a key of any shape followed by a colon and whitespace / the line end.
        return preg_match('/^(?!-\s|[{\[]).+?:(?:\s|$)/', $firstLine) === 1;
    }

    /**
     * @return string[]
     */
    public function getTags(): array
    {
        return ['!!map'];
    }

    public function willReturn(): string
    {
        return YamlMapping::class;
    }

    /**
     * @param array<string, mixed> $options {@see self::OPTION_FIRST_LINE_INDENT}
     *
     * @throws ParserException If the node parsers are not set, a block is a complex mapping, or an option has the
     *                         wrong type.
     */
    public function parse(YamlReference $yaml, ?YamlNode $parent = null, array $options = []): YamlNode
    {
        if ($this->nodeParsers === null) {
            throw new ParserException('YamlMappingParser requires the node parser collection to be set.');
        }

        $firstLineIndentOption = $this->readFirstLineIndentOption($options);

        $keyValuePairs = [];
        $setParentCallbacks = [];
        foreach ($this->blockParser->parseBlocks($yaml, $firstLineIndentOption) as $block) {
            $blockYaml = $yaml->newFromSelf(start: $block->start, length: $block->length);

            // Throw on explicit keys (`? ...`), we don't support them (same as symfony)
            [$contentYaml] = $this->stripLineComments($blockYaml);
            if (preg_match(self::EXPLICIT_KEY_PATTERN, $contentYaml->firstLine ?? '') === 1) {
                throw new ParserException('Complex mappings are not supported.', $blockYaml);
            }

            /** @var YamlMappingKeyValuePair $keyValuePair */
            [$keyValuePair, $setParent] = $this->createLazyYamlNode(
                $blockYaml,
                $this->nodeParsers->getParser(YamlMappingKeyValuePair::class),
                [
                    YamlStringParser::OPTION_PARENT_INDENT => $block->indent,
                    self::OPTION_RESOLVED_POSSIBLE_ANCHORS => $block->possibleAnchors,
                ],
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

    /**
     * @param array<string, mixed> $options
     *
     * @throws ParserException If the option is set but not an integer.
     */
    private function readFirstLineIndentOption(array $options): int
    {
        // A region that starts at the beginning of its line carries no extra indentation
        $firstLineIndent = $options[self::OPTION_FIRST_LINE_INDENT] ?? 0;

        if (!\is_int($firstLineIndent)) {
            throw new ParserException(\sprintf(
                'Option "%s" of the YamlMappingParser has to be an integer, %s given.',
                self::OPTION_FIRST_LINE_INDENT,
                get_debug_type($firstLineIndent),
            ));
        }

        return $firstLineIndent;
    }
}
