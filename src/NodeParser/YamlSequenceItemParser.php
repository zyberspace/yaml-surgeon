<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeParser;

use YamlSurgeon\Enum\LineCommentPlacement;
use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Format\SequenceItemFormat;
use YamlSurgeon\Node\TrailingComment;
use YamlSurgeon\Node\YamlMapping;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlSequence;
use YamlSurgeon\Node\YamlSequenceItem;
use YamlSurgeon\Node\YamlString;
use YamlSurgeon\YamlReference;

/**
 * @template-implements NodeParserInterface<YamlSequenceItem>
 */
class YamlSequenceItemParser extends AbstractNodeParser implements NodeParserInterface
{
    public function getPriority(): int
    {
        return DefaultPriority::SEQUENCE_ITEM_PARSER;
    }

    public function supports(YamlReference $yaml): false
    {
        // This parser can only be used in conjunction with the YamlSequence parser. It is never selected
        // automatically.
        return false;
    }

    public function parsesUnclaimedTags(): bool
    {
        return false;
    }

    public function willReturn(): string
    {
        return YamlSequenceItem::class;
    }

    public function parse(YamlReference $yaml, ?YamlNode $parent = null, array $options = []): YamlNode
    {
        if ($yaml->length === null) {
            // YamlSequenceParser will always passe the YAML reference with a defined length
            throw new \InvalidArgumentException(
                'YamlSequenceItemParser requires the length of yaml reference to be set.',
            );
        }

        if (!$parent instanceof YamlSequence) {
            throw new \InvalidArgumentException(
                'YamlSequenceItemParser can only be parsed with a parent of type YamlSequence.',
            );
        }

        if ($this->nodeParsers === null) {
            throw new ParserException('YamlSequenceItemParser requires the node parser collection to be set.');
        }

        [$contentYaml, $lineComment] = $this->stripLineComments($yaml);
        $blankLinesBefore = substr_count($this->readBlankLinesInFront($yaml), "\n");
        $firstLine = $contentYaml->firstLine ?? '';
        $firstLineLength = \strlen($firstLine);

        // The cut comment lines ended with their line break, so the rest starts on a new line
        $firstLineColumn = $contentYaml->start === $yaml->start ? $this->readFirstLineColumnOption($options) : 0;

        // The indicator is the first character behind the indentation. Everything the block parser hands over starts
        // with one, except a line that is no entry at all, such as the "b: 2" of "- a\nb: 2".
        $indicatorPosition = strspn($firstLine, ' ');
        if (($firstLine[$indicatorPosition] ?? '') !== '-') {
            throw new ParserException(
                'Can not parse sequence item "'.addslashes($firstLine).'". It has to start with a "-" indicator.',
                $yaml,
            );
        }

        // The whitespace between the indicator and its value is skipped, past the end of the first line on purpose.
        // For "-\n  foo: bar" the value starts on the next line. A lone "-" has no value at all, which leaves an empty
        // YAML string for YamlNullParser to claim.
        $valuePosition = $indicatorPosition + 1;
        while ($valuePosition < $firstLineLength && ctype_space($firstLine[$valuePosition])) {
            $valuePosition++;
        }

        // A comment behind the indicator (`- # c`) ends the indicator's line, so the value starts on a later line. The
        // comment continues on each line below that has its '#' sign in the same column.
        $indicatorLineComment = null;
        if ($valuePosition < $firstLineLength && $firstLine[$valuePosition] === '#') {
            $behindIndicatorStart = $contentYaml->start + $indicatorPosition + 1;
            [, $indicatorLineComment] = $this->stripTrailingComment(
                $contentYaml->newFromSelf($behindIndicatorStart, $yaml->start + $yaml->length - $behindIndicatorStart),
                $firstLineColumn + $indicatorPosition + 1,
            );

            /** @var TrailingComment $indicatorLineComment */
            $commentLineCount = substr_count($indicatorLineComment->text, "\n") + 1;
            $valuePosition = 0;
            foreach ($contentYaml->lines() as $line) {
                $valuePosition += \strlen($line);
                if (--$commentLineCount === 0) {
                    break;
                }
            }
        }

        // A value on the indicator's line begins in the middle of that line. Its YAML string no longer shows the
        // indentation, so the indentation is passed on. A value on a following line starts at the beginning of its
        // line and keeps its indentation.
        $isOnIndicatorLine = $valuePosition < $firstLineLength;
        $firstLineIndent = $isOnIndicatorLine ? $firstLineColumn + $valuePosition : 0;

        $valueStart = $contentYaml->start + $valuePosition;
        $valueYaml = $contentYaml->newFromSelf($valueStart, $yaml->start + $yaml->length - $valueStart);

        // A `? ` that opens a line is a complex mapping, while Symfony reads `- ? ` as the plain scalar "?". Detection
        // never sees where a YAML string starts, so this parser picks the parser for that spelling itself, the way
        // YamlMappingKeyValuePairParser does for `k: ? a`.
        if ($isOnIndicatorLine && trim($valueYaml->firstLine ?? '') === '?') {
            $valueParser = $this->nodeParsers->getParser(YamlString::class);
        } else {
            $valueParser = $this->findParserForYaml($valueYaml, $isOnIndicatorLine, true);
        }

        // An anchor or a tag in front of the value moves the node further right on the indicator's line, or onto the
        // next line. A block-splitting parser has to count its first line's indentation from there.
        [
            $nodeYaml,
            $anchor,
            $tag,
            $propertiesComment,
            $whitespaceBetweenProperties,
            $whitespaceBehindProperties,
        ] = $this->stripNodeProperties(
            $valueYaml,
            $isOnIndicatorLine,
            true,
        );
        $nodeIndent = $this->shiftColumnPastNodeProperties($firstLineIndent, $valueYaml->start, $nodeYaml);

        $isBlockCollection = \in_array($valueParser->willReturn(), [YamlMapping::class, YamlSequence::class], true);

        // The comment lines above the indicator belong to the value. A block mapping or block sequence never reads
        // comment lines itself, because its first entry does. Any other value on a later line can start with its own
        // comment lines. In that case the item keeps the comment lines above the indicator. The item also keeps them
        // when comment lines stand in front of the properties.
        [$valueContentYaml, $ownLineComment] = $this->stripLineComments($nodeYaml);
        $valueLineComment = $propertiesComment
            ?? ($isBlockCollection || $ownLineComment === null ? $lineComment : null);

        // The comment behind the indicator belongs to a block mapping, a block sequence or an empty value, because
        // those never read a trailing comment themselves. Any other value can have its own trailing comment. In that
        // case the item keeps the comment behind the indicator.
        $hasNoValue = trim($valueContentYaml->firstLine ?? '') === '';
        $valueTrailingComment = $isBlockCollection || $hasNoValue ? $indicatorLineComment : null;

        // A value or properties on a line below the indicator keep the line breaks and the indentation in front of
        // them. A comment line of the value keeps its own indentation.
        $hasProperties = $anchor !== null || $tag !== null;
        if ($isOnIndicatorLine) {
            $whitespaceBehindIndicator = str_repeat(' ', $valuePosition - $indicatorPosition - 1);
        } else {
            $whitespaceBehindIndicator = "\n";
            $blankLines = '';
            foreach ($valueYaml->lines() as $line) {
                // The comment in front of the properties holds the blank lines around it
                $indentation = strspn($line, ' ');
                if (trim($line) === '' || ($propertiesComment !== null && $line[$indentation] === '#')) {
                    $blankLines .= $propertiesComment === null ? $line : '';

                    continue;
                }

                if ($line[$indentation] !== '#') {
                    $whitespaceBehindIndicator .= $blankLines.str_repeat(' ', $indentation);
                }

                break;
            }
        }

        // The comment lines the value reads itself stand behind the indicator, and so does a value below them or below
        // its properties
        $isValueCommentBehindIndicator = (!$isBlockCollection && !$hasNoValue && $ownLineComment !== null)
            || $propertiesComment !== null;
        $valueLine = $valueContentYaml->firstLine ?? '';
        $whitespaceInFrontOfValue = str_repeat(' ', strspn($valueLine, ' '));
        if ($ownLineComment === null) {
            $whitespaceInFrontOfValue = $nodeYaml->newFromSelf(
                $nodeYaml->start,
                $valueContentYaml->start - $nodeYaml->start,
            )->read().$whitespaceInFrontOfValue;
        }

        // Each gap counts from the "-". On a new line, its spaces count from the column of the "-". Comment lines hold
        // the blank lines around them, so the value below them takes the indentation of its line.
        $indicatorColumn = $firstLineColumn + $indicatorPosition;
        $propertiesGap = [0, null];
        if ($hasProperties) {
            $propertiesGap = $this->readGap(
                whitespace: $whitespaceBehindIndicator,
                sameLineSpaces: 1,
                baseColumn: $indicatorColumn,
                newLineSpaces: 2,
            );
        }
        $betweenGap = [0, null];
        if ($anchor !== null && $tag !== null) {
            $betweenGap = $this->readGap(
                whitespace: $whitespaceBetweenProperties,
                sameLineSpaces: 1,
                baseColumn: $indicatorColumn,
                newLineSpaces: 2,
            );
        }
        $lastWhitespace = !$hasProperties ? $whitespaceBehindIndicator : $whitespaceBehindProperties;
        $spacesInFrontOfValue = \strlen($whitespaceInFrontOfValue) - $indicatorColumn;
        $valueGap = match (true) {
            $isBlockCollection => [0, null],
            $hasNoValue => [0, null],
            $ownLineComment !== null => [
                !$hasProperties || str_contains($lastWhitespace, "\n") ? 1 : 0,
                $spacesInFrontOfValue === 2 ? null : $spacesInFrontOfValue,
            ],
            !$hasProperties => $this->readGap(
                whitespace: $whitespaceBehindIndicator,
                sameLineSpaces: 1,
                baseColumn: $indicatorColumn,
                newLineSpaces: 2,
            ),
            default => $this->readGap(
                whitespace: $lastWhitespace.$whitespaceInFrontOfValue,
                sameLineSpaces: 1,
                baseColumn: $indicatorColumn,
                newLineSpaces: 2,
            ),
        };

        $valueParserOptions = array_merge(
            [
                self::OPTION_FIRST_LINE_COLUMN => $firstLineIndent,
                self::OPTION_CAN_CONTAIN_ANCHOR => $isOnIndicatorLine,
                self::OPTION_CAN_CONTAIN_TAG => true,
                self::OPTION_LINE_COMMENT => $valueLineComment,
                self::OPTION_TRAILING_COMMENT => $valueTrailingComment,
                YamlStringParser::OPTION_PARENT_INDENT => $options[YamlStringParser::OPTION_PARENT_INDENT] ?? 0,
                self::OPTION_RESOLVED_POSSIBLE_ANCHORS => $options[self::OPTION_RESOLVED_POSSIBLE_ANCHORS] ?? [],
            ],
            match ($valueParser->willReturn()) {
                YamlMapping::class => [
                    YamlMappingParser::OPTION_FIRST_LINE_INDENT => $nodeIndent,
                ],
                YamlSequence::class => [
                    YamlSequenceParser::OPTION_FIRST_LINE_INDENT => $nodeIndent,
                ],
                default => [],
            },
        );

        [$value, $setValueParent] = $this->createLazyYamlNode($valueYaml, $valueParser, $valueParserOptions);

        $sequenceItem = new YamlSequenceItem(
            $value,
            format: new SequenceItemFormat()
                ->withBlankLinesBefore($blankLinesBefore)
                ->withLineBreaksBeforeProperties($propertiesGap[0])
                ->withSpacesBeforeProperties($propertiesGap[1])
                ->withLineBreaksBetweenProperties($betweenGap[0])
                ->withSpacesBetweenProperties($betweenGap[1])
                ->withLineBreaksBeforeValue($valueGap[0])
                ->withSpacesBeforeValue($valueGap[1])
                ->withValueCommentPlacement(match (true) {
                    $propertiesComment !== null,
                    $isValueCommentBehindIndicator && !$hasProperties => LineCommentPlacement::IN_FRONT_OF_PROPERTIES,
                    $isValueCommentBehindIndicator => LineCommentPlacement::BEHIND_PROPERTIES,
                    default => LineCommentPlacement::IN_FRONT_OF_ENTRY,
                })
                ->withIsValueTrailingCommentBehindIndicator($valueTrailingComment !== null),
            lineComment: $valueLineComment === $lineComment ? null : $lineComment,
            trailingComment: $valueTrailingComment === null ? $indicatorLineComment : null,
            parent: $parent,
            yaml: $yaml,
        );
        $setValueParent($sequenceItem);

        return $sequenceItem;
    }
}
