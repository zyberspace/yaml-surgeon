<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeParser;

use YamlSurgeon\Enum\LineCommentPlacement;
use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Format\FlowSequenceItemFormat;
use YamlSurgeon\Node\TrailingComment;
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

    public function parsesUnclaimedTags(): bool
    {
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

        // The cut comment lines ended with their line break, so the rest starts on a new line
        $firstLineColumn = $entryYaml->start === $yaml->start ? $this->readFirstLineColumnOption($options) : 0;

        $whitespaceInFrontOfComment = $lineComment === null ? '' : $this->readBlankLinesInFront($yaml);

        // An entry has no indicator of its own, so only whitespace surrounds its value
        $text = (string) $entryYaml;
        $valueText = trim($text);
        $whitespaceInFront = substr($text, 0, \strlen($text) - \strlen(ltrim($text)));
        $whitespaceBeforeComma = substr($text, \strlen($whitespaceInFront) + \strlen($valueText));

        $valueStart = $entryYaml->start + \strlen($whitespaceInFront);
        $valueYaml = $entryYaml->newFromSelf($valueStart, \strlen($valueText));

        [
            $nodeYaml,
            $anchor,
            $tag,
            ,
            $whitespaceBetweenProperties,
            $whitespaceBehindProperties,
        ] = $this->stripNodeProperties($valueYaml, true, true);
        $valueParser = $this->resolveValueParser($nodeYaml);

        // The comment lines in front of the entry belong to the value. The value can also have its own comment lines,
        // behind its anchor or tag. In that case the item keeps the comment lines in front of the entry.
        [$valueContentYaml, $ownLineComment] = $this->stripLineComments($nodeYaml);
        $valueLineComment = $ownLineComment === null ? $lineComment : null;

        // A value below its properties or its comment lines keeps the whitespace in front of it. The whitespace in
        // front of any other value is part of $whitespaceInFront, so this whitespace is empty.
        $valueLine = $valueContentYaml->firstLine ?? '';
        $whitespaceInFrontOfValue = str_repeat(' ', strspn($valueLine, ' '));
        if ($ownLineComment === null) {
            $whitespaceInFrontOfValue = $nodeYaml->newFromSelf(
                $nodeYaml->start,
                $valueContentYaml->start - $nodeYaml->start,
            )->read().$whitespaceInFrontOfValue;
        }

        // The comment behind the comma describes this entry, but the YAML string of this entry ends at the comma
        // and does not hold it. So the sequence parser cuts it off the next entry and passes it in for the value.
        $commentBehindComma = $options[self::OPTION_COMMENT_BEHIND_COMMA] ?? null;
        $valueTrailingComment = $commentBehindComma instanceof TrailingComment ? $commentBehindComma : null;

        $valueOptions = [
            self::OPTION_FIRST_LINE_COLUMN => $this->columnOf($entryYaml, $valueStart, $firstLineColumn),
            self::OPTION_RESOLVED_POSSIBLE_ANCHORS => $options[self::OPTION_RESOLVED_POSSIBLE_ANCHORS] ?? [],
            self::OPTION_CAN_CONTAIN_ANCHOR => true,
            self::OPTION_CAN_CONTAIN_TAG => true,
            self::OPTION_LINE_COMMENT => $valueLineComment,
            self::OPTION_TRAILING_COMMENT => $valueTrailingComment,
            YamlStringParser::OPTION_PARENT_INDENT => $options[YamlStringParser::OPTION_PARENT_INDENT] ?? 0,
        ];
        if ($valueParser?->willReturn() === YamlFlowMapping::class) {
            $valueOptions[YamlFlowMappingParser::OPTION_BRACELESS] = true;
        }

        [$value, $setValueParent] = $this->createLazyYamlNode($valueYaml, $valueParser, $valueOptions);

        // The gaps in front of the entry and its comma count from the holder of the sequence, and the gaps behind the
        // properties from the column of the entry. Comment lines hold the blank lines around them, so what follows
        // them takes the indentation of its line.
        $holderColumn = $this->readParentIndentOption($options);
        $entryIndentation = $this->readEntryIndentationOption($options);
        $entryColumn = $this->columnOf($entryYaml, $valueStart, $firstLineColumn);
        $isBehindOpener = $yaml->start === 0
            || \in_array($yaml->newFromSelf($yaml->start - 1, 1)->read(), ['[', '{'], true);
        $beforeGap = $this->readGap(
            whitespace: $whitespaceInFront,
            sameLineSpaces: $isBehindOpener ? 0 : 1,
            baseColumn: $holderColumn,
            newLineSpaces: $entryIndentation,
        );
        if ($lineComment !== null) {
            $spaces = \strlen($whitespaceInFront) - $holderColumn;
            $beforeGap = [
                substr_count($whitespaceInFrontOfComment, "\n"),
                $spaces === $entryIndentation ? null : $spaces,
            ];
        }
        $hasProperties = $anchor !== null || $tag !== null;
        $betweenGap = [0, null];
        if ($anchor !== null && $tag !== null) {
            $betweenGap = $this->readGap(
                whitespace: $whitespaceBetweenProperties,
                sameLineSpaces: 1,
                baseColumn: $entryColumn,
                newLineSpaces: 2,
            );
        }
        $valueGap = [0, null];
        if ($ownLineComment !== null) {
            $spaces = \strlen($whitespaceInFrontOfValue) - $entryColumn;
            $valueGap = [str_contains($whitespaceBehindProperties, "\n") ? 1 : 0, $spaces === 2 ? null : $spaces];
        } elseif ($hasProperties) {
            $valueGap = $this->readGap(
                whitespace: $whitespaceBehindProperties.$whitespaceInFrontOfValue,
                sameLineSpaces: 1,
                baseColumn: $entryColumn,
                newLineSpaces: 2,
            );
        }
        $isFollowedByComma = $yaml->newFromSelf($yaml->start + $yaml->length, 1)->read() === ',';
        $commaGap = [0, null];
        if ($isFollowedByComma) {
            $commaGap = $this->readGap(
                whitespace: $whitespaceBeforeComma,
                sameLineSpaces: 0,
                baseColumn: $holderColumn,
                newLineSpaces: 0,
            );
        }

        $item = new YamlFlowSequenceItem(
            $value,
            format: new FlowSequenceItemFormat()
                ->withLineBreaksBefore($beforeGap[0])
                ->withSpacesBefore($beforeGap[1])
                ->withLineBreaksBetweenProperties($betweenGap[0])
                ->withSpacesBetweenProperties($betweenGap[1])
                ->withLineBreaksBeforeValue($valueGap[0])
                ->withSpacesBeforeValue($valueGap[1])
                ->withLineBreaksBeforeComma($commaGap[0])
                ->withSpacesBeforeComma($commaGap[1])
                ->withValueCommentPlacement(
                    $ownLineComment === null
                        ? LineCommentPlacement::IN_FRONT_OF_ENTRY
                        : LineCommentPlacement::BEHIND_PROPERTIES,
                ),
            lineComment: $valueLineComment === null ? $lineComment : null,
            parent: $parent,
            yaml: $yaml,
        );
        $setValueParent($item);

        return $item;
    }

    /**
     * @param array<string, mixed> $options
     *
     * @throws ParserException If the option is set but not an integer.
     */
    private function readParentIndentOption(array $options): int
    {
        // A root collection counts from the start of the line
        $parentIndent = $options[YamlStringParser::OPTION_PARENT_INDENT] ?? 0;

        if (!\is_int($parentIndent)) {
            throw new ParserException(\sprintf(
                'Option "%s" of the YamlFlowSequenceItemParser has to be an integer, %s given.',
                YamlStringParser::OPTION_PARENT_INDENT,
                get_debug_type($parentIndent),
            ));
        }

        return $parentIndent;
    }

    /**
     * Returns null to let detection pick the parser, which is what every ordinary entry gets. Detection can not decide
     * the three cases below, because it never sees that the YAML string is a flow entry.
     *
     * @return null|NodeParserInterface<YamlNode<mixed>>
     */
    private function resolveValueParser(YamlReference $nodeYaml): ?NodeParserInterface
    {
        $nodeText = (string) $nodeYaml;
        if ($nodeText === '' || $this->nodeParsers === null) {
            return null;
        }

        if ($nodeText[0] === '|' || $nodeText[0] === '>') {
            throw new ParserException(
                'Can not parse flow collection. A block scalar can not be written in flow style.',
                $nodeYaml,
            );
        }

        // `[a: b]` holds a mapping of a single pair, written without braces of its own
        if ($this->findPairColon($nodeYaml) !== null) {
            return $this->nodeParsers->getParser(YamlFlowMapping::class);
        }

        // In flow style neither indicator starts anything, so `[- x]` and `[? x]` are the plain scalars they look like
        $firstLine = $nodeYaml->firstLine ?? '';
        if (
            preg_match(YamlSequenceParser::SEQUENCE_ENTRY_PATTERN, $firstLine) === 1
            || preg_match(YamlMappingParser::EXPLICIT_KEY_PATTERN, $firstLine) === 1
        ) {
            return $this->nodeParsers->getParser(YamlString::class);
        }

        return null;
    }
}
