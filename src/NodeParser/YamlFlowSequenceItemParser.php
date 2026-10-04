<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeParser;

use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Format\FlowSequenceItemFormat;
use YamlSurgeon\Node\Comment;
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

        // Only a comment run is cut off the front. A blank line in front of an entry is the entry's own spacing. In
        // block style the block splitter hands such a line to the block that follows.
        $entryYaml = $lineComment === null ? $yaml : $contentYaml;

        // The cut comment lines ended with their line break, so the rest starts a line of its own
        $firstLineColumn = $entryYaml->start === $yaml->start ? $this->readFirstLineColumnOption($options) : 0;

        // An entry has no indicator of its own, so only whitespace surrounds its value
        $text = (string) $entryYaml;
        $valueText = trim($text);
        $whitespaceBefore = substr($text, 0, \strlen($text) - \strlen(ltrim($text)));
        $whitespaceAfter = substr($text, \strlen($whitespaceBefore) + \strlen($valueText));

        $valueStart = $entryYaml->start + \strlen($whitespaceBefore);
        $valueYaml = $entryYaml->newFromSelf($valueStart, \strlen($valueText));

        $valueParser = $this->resolveValueParser($valueYaml, $valueText);

        // The comment lines in front of the entry belong to the value. The value can also have its own comment lines,
        // behind its anchor or tag. In that case the item keeps the comment lines in front of the entry.
        [$nodeYaml] = $this->stripNodeProperties($valueYaml, true, true);
        [, $ownLineComment] = $this->stripLineComments($nodeYaml);
        $valueLineComment = $ownLineComment === null ? $lineComment : null;

        // The comment behind the comma describes this entry, but the YAML string of this entry ends at the comma
        // and does not hold it. So the sequence parser cuts it off the next entry and passes it in. It belongs to the
        // value, unless the value ends in a trailing comment of its own. A node holds only one trailing comment, so
        // in that case the item keeps the comment behind the comma.
        //
        //   80, # HTTP    the value gets "HTTP"
        //
        //   80 # own      the value keeps "own"
        //   , # HTTP      the item gets "HTTP"
        $commentBehindComma = $options[self::OPTION_COMMENT_BEHIND_COMMA] ?? null;
        $commentBehindComma = $commentBehindComma instanceof Comment ? $commentBehindComma : null;
        $valueTrailingComment = $this->endsInComment($valueYaml) ? null : $commentBehindComma;

        $valueOptions = [
            self::OPTION_FIRST_LINE_COLUMN => $this->columnOf($entryYaml, $valueStart, $firstLineColumn),
            self::OPTION_RESOLVED_POSSIBLE_ANCHORS => $options[self::OPTION_RESOLVED_POSSIBLE_ANCHORS] ?? [],
            self::OPTION_CAN_CONTAIN_ANCHOR => true,
            self::OPTION_CAN_CONTAIN_TAG => true,
            self::OPTION_LINE_COMMENT => $valueLineComment,
            self::OPTION_TRAILING_COMMENT => $valueTrailingComment,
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
            $valueLineComment === null ? $lineComment : null,
            $valueTrailingComment === null ? $commentBehindComma : null,
        );
        $setValueParent($item);

        return $item;
    }

    /**
     * Returns null to let detection pick the parser, which is what every ordinary entry gets. Detection can not decide
     * the three cases below, because it never sees that the YAML string is a flow entry.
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

        // `[a: b]` holds a mapping of a single pair, written without braces of its own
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
