<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeParser;

use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Format\FlowSequenceItemFormat;
use YamlSurgeon\Node\YamlFlowMapping;
use YamlSurgeon\Node\YamlFlowSequence;
use YamlSurgeon\Node\YamlFlowSequenceItem;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlString;
use YamlSurgeon\YamlReference;

/**
 * @template-implements NodeParserInterface<YamlFlowSequenceItem>
 */
class YamlFlowSequenceItemParser extends AbstractNodeParser implements NodeParserInterface
{
    use FlowCollectionParserTrait;

    public function getPriority(): int
    {
        return DefaultPriority::FLOW_SEQUENCE_ITEM_PARSER;
    }

    public function supports(YamlReference $yaml): false
    {
        // This parser can only be used in conjunction with the YamlFlowSequence parser. It is never selected
        // automatically.
        return false;
    }

    public function willReturn(): string
    {
        return YamlFlowSequenceItem::class;
    }

    public function parse(YamlReference $yaml, ?YamlNode $parent = null, array $options = []): YamlNode
    {
        if ($yaml->length === null) {
            throw new \InvalidArgumentException(
                'YamlFlowSequenceItemParser requires the length of yaml reference to be set.',
            );
        }
        if (!$parent instanceof YamlFlowSequence) {
            throw new \InvalidArgumentException(
                'YamlFlowSequenceItemParser can only be parsed with a parent of type YamlFlowSequence.',
            );
        }
        if ($this->nodeParsers === null) {
            throw new ParserException('YamlFlowSequenceItemParser requires the node parser collection to be set.');
        }

        [$contentYaml, $lineComment] = $this->stripLineComments($yaml);
        // Only a comment run is cut off the front. A blank line in front of an entry is the entry's own spacing,
        // unlike in block style, where the block splitter hands it to the block that follows.
        $entryYaml = $lineComment === null ? $yaml : $contentYaml;
        // The comment lines that were cut off ended with their line break, so what is left starts a line of its own
        $firstLineColumn = $entryYaml->start === $yaml->start ? $this->readFirstLineColumnOption($options) : 0;

        // An entry has no indicator of its own, so what surrounds its value is nothing but whitespace
        $text = (string) $entryYaml;
        $valueText = trim($text);
        $whitespaceBefore = substr($text, 0, \strlen($text) - \strlen(ltrim($text)));
        $whitespaceAfter = substr($text, \strlen($whitespaceBefore) + \strlen($valueText));

        $valueStart = $entryYaml->start + \strlen($whitespaceBefore);
        $valueYaml = $entryYaml->newFromSelf($valueStart, \strlen($valueText));

        $valueParser = $this->resolveValueParser($valueYaml, $valueText);
        $valueOptions = [
            self::OPTION_FIRST_LINE_COLUMN => $this->columnOf($entryYaml, $valueStart, $firstLineColumn),
            self::OPTION_RESOLVED_POSSIBLE_ANCHORS => $options[self::OPTION_RESOLVED_POSSIBLE_ANCHORS] ?? [],
            self::OPTION_CAN_CONTAIN_ANCHOR => true,
            self::OPTION_CAN_CONTAIN_TAG => true,
        ];
        if ($valueParser?->willReturn() === YamlFlowMapping::class) {
            $valueOptions[YamlFlowMappingParser::OPTION_BRACELESS] = true;
        }

        [$value, $setValueParent] = $this->createLazyYamlNode($valueYaml, $valueParser, $valueOptions);

        $item = new YamlFlowSequenceItem(
            new FlowSequenceItemFormat($whitespaceBefore, $whitespaceAfter),
            $value,
            $parent,
            $yaml,
            $lineComment,
        );
        $setValueParent($item);

        return $item;
    }

    /**
     * Null means "detect it", which is what every ordinary entry gets. The three cases below are the ones detection
     * can not decide, because it never sees that the region is a flow entry.
     *
     * @return null|NodeParserInterface<YamlNode<mixed>>
     */
    private function resolveValueParser(YamlReference $valueYaml, string $valueText): ?NodeParserInterface
    {
        if ($valueText === '' || $this->nodeParsers === null) {
            return null;
        }

        if ($valueText[0] === '|' || $valueText[0] === '>') {
            throw new ParserException(
                'Can not parse flow collection. A block scalar can not be written in flow style.',
                $valueYaml,
            );
        }

        // `[a: b]` is a mapping of a single pair, written without braces of its own
        if ($this->findPairColon($valueYaml) !== null) {
            return $this->nodeParsers->getParser(YamlFlowMapping::class);
        }

        // In flow style neither indicator starts anything, so `[- x]` and `[? x]` are the plain scalars they look like
        $firstLine = $valueYaml->firstLine ?? '';
        if (
            preg_match(YamlSequenceParser::SEQUENCE_ENTRY_PATTERN, $firstLine) === 1
            || preg_match(YamlMappingParser::EXPLICIT_KEY_PATTERN, $firstLine) === 1
        ) {
            return $this->nodeParsers->getParser(YamlString::class);
        }

        return null;
    }
}
