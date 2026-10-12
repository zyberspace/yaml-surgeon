<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeParser;

use YamlSurgeon\BlockParser\BlockParser;
use YamlSurgeon\BlockParser\BlockParserInterface;
use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Format\BlockCollectionFormat;
use YamlSurgeon\Node\YamlMapping;
use YamlSurgeon\Node\YamlMappingKeyValuePair;
use YamlSurgeon\Node\YamlMappingMergeKey;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\YamlReference;

/**
 * @template-implements NodeParserInterface<YamlMapping>
 */
class YamlMappingParser extends AbstractNodeParser implements NodeParserInterface
{
    public const string EXPLICIT_KEY_PATTERN = '/^ *\? [^:]*+(?::(?!\s|$)[^:]*+)*+$/';

    /**
     * Overrides the indentation {@see self::parse()} detects for the first line. {@see YamlSequenceItemParser} sets it
     * when the value of a sequence entry is a mapping. The item parser hands that value over with the "- " indicator
     * cut off, so its first line starts in the middle of its line in the file.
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
        // The explicit key indicator (`? ...`) is read off the untrimmed line. The space behind the question mark
        // separates it from the plain scalar `?`, and trimming a bare `? ` line takes exactly that space off. Symfony
        // tests the same two characters (see Parser::parse()).
        if (preg_match('/^ *\? /', $yaml->firstLine ?? '') === 1) {
            return true;
        }

        $firstLine = trim($yaml->firstLine ?? '');

        // A scalar quoted from end to end is a scalar, colons included, so `"a: b"` opens no mapping. The pattern
        // below ignores quotes and would claim it, so this check comes first. A quote that only opens the line starts
        // a mapping key (`"a: b": c`), which the pattern handles.
        if (preg_match(YamlStringParser::QUOTED_SCALAR_PATTERN, $firstLine) === 1) {
            return false;
        }

        // A quote that does not close on the line opens a scalar spanning lines, colons included. A key never spans
        // lines.
        if (preg_match(self::QUOTED_SCALAR_START_PATTERN, $firstLine, $matches) === 1 && isset($matches['unclosed'])) {
            return false;
        }

        // Matches a key of any shape, followed by a colon and whitespace or the line end
        return preg_match('/^(?!-\s|[{\[]).[^:\n]*+(?::(?!\s|$)[^:\n]*+)*+:(?:\s|$)/', $firstLine) === 1;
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
     * @param array<string, mixed> $options {@see self::OPTION_FIRST_LINE_INDENT},
     *                                      {@see YamlStringParser::OPTION_PARENT_INDENT}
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
        $parentIndent = $this->readParentIndentOption($options);

        $entries = [];
        $setParentCallbacks = [];
        $blocksEnd = $yaml->start;
        $firstBlockIndent = null;
        foreach ($this->blockParser->parseBlocks($yaml, $firstLineIndentOption) as $block) {
            $blocksEnd = $block->start + $block->length;
            $firstBlockIndent ??= $block->indent;

            $blockYaml = $yaml->newFromSelf(start: $block->start, length: $block->length);

            // Explicit keys (`? ...`) are not supported, as in Symfony
            [$contentYaml] = $this->stripLineComments($blockYaml);
            if (preg_match(self::EXPLICIT_KEY_PATTERN, $contentYaml->firstLine ?? '') === 1) {
                throw new ParserException('Complex mappings are not supported.', $blockYaml);
            }

            $entryClass = YamlMappingKeyValuePair::class;
            if (preg_match(YamlMappingMergeKeyParser::MERGE_KEY_PATTERN, $contentYaml->firstLine ?? '') === 1) {
                $entryClass = YamlMappingMergeKey::class;
            }

            /** @var YamlMappingKeyValuePair|YamlMappingMergeKey $entry */
            [$entry, $setParent] = $this->createLazyYamlNode(
                $blockYaml,
                $this->nodeParsers->getParser($entryClass),
                [
                    // Only the first pair can start behind an indicator, as in `- k: v`
                    self::OPTION_FIRST_LINE_COLUMN => $block->start === $yaml->start ? $firstLineIndentOption : 0,
                    YamlStringParser::OPTION_PARENT_INDENT => $block->indent,
                    self::OPTION_RESOLVED_POSSIBLE_ANCHORS => $block->possibleAnchors,
                ],
            );

            $entries[] = $entry;
            $setParentCallbacks[] = $setParent;
        }

        // The blank and comment lines behind the last entry are in no block, because no entry follows them
        $closingYaml = $yaml->newFromSelf(
            $blocksEnd,
            $yaml->length === null ? null : $yaml->start + $yaml->length - $blocksEnd,
        );
        [, $closingComment] = $this->stripLineComments($closingYaml);

        // A root collection and a collection without entries have no key or "-" to count from
        $format = new BlockCollectionFormat()
            ->withBlankLinesBehindLastEntry($this->readBlankLinesInFront($closingYaml))
        ;
        if ($parentIndent !== null && $firstBlockIndent !== null) {
            $format = $format->withIndentation($firstBlockIndent - $parentIndent);
        }

        $mapping = new YamlMapping(
            $entries,
            format: $format,
            closingComment: $closingComment,
            parent: $parent,
            yaml: $yaml,
        );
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
        // A YAML string that starts at the beginning of its line carries no extra indentation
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

    /**
     * @param array<string, mixed> $options
     *
     * @throws ParserException If the option is set but not an integer.
     */
    private function readParentIndentOption(array $options): ?int
    {
        $parentIndent = $options[YamlStringParser::OPTION_PARENT_INDENT] ?? null;

        if ($parentIndent !== null && !\is_int($parentIndent)) {
            throw new ParserException(\sprintf(
                'Option "%s" of the YamlMappingParser has to be an integer, %s given.',
                YamlStringParser::OPTION_PARENT_INDENT,
                get_debug_type($parentIndent),
            ));
        }

        return $parentIndent;
    }
}
