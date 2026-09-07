<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeParser;

use YamlSurgeon\Exception\ParserException;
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

    public function willReturn(): string
    {
        return YamlSequenceItem::class;
    }

    public function parse(YamlReference $yaml, ?YamlNode $parent = null, array $options = []): YamlNode
    {
        if ($yaml->length === null) {
            // YamlSequence will always pass the yaml reference with a defined length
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
        $firstLine = $contentYaml->firstLine ?? '';
        $firstLineLength = \strlen($firstLine);

        // The indicator is the first character of the line. Everything the block parser hands over starts with one,
        // except for a line that is no entry at all, like the "b: 2" of "- a\nb: 2".
        $indicatorPosition = strspn($firstLine, ' ');
        if (($firstLine[$indicatorPosition] ?? '') !== '-') {
            throw new ParserException(
                'Can not parse sequence item "'.addslashes($firstLine).'". It has to start with a "-" indicator.',
                $yaml,
            );
        }

        // Skip the whitespace between the indicator and its value. Walking past the end of the first line is
        // intentional: for "-\n  foo: bar" the value starts on the next line, and for a lone "-" there is no value
        // at all, which leaves an empty region for the YamlNullParser to claim.
        $valuePosition = $indicatorPosition + 1;
        while ($valuePosition < $firstLineLength && ctype_space($firstLine[$valuePosition])) {
            $valuePosition++;
        }

        // A value on the indicator's line begins in the middle of that line, so its indentation can not be read from
        // the value region itself anymore and has to be passed on. A value on one of the following lines starts at
        // the beginning of its line and keeps its indentation.
        $isOnIndicatorLine = $valuePosition < $firstLineLength;
        $firstLineIndent = $isOnIndicatorLine ? $valuePosition : 0;

        $valueStart = $contentYaml->start + $valuePosition;
        $valueYaml = $contentYaml->newFromSelf($valueStart, $yaml->start + $yaml->length - $valueStart);

        // A `? ` that opens a line is a complex mapping, while `- ? ` is the plain scalar "?" in Symfony. Detection
        // never sees where a region starts, so the one spelling that is no line start picks its parser here, the way
        // YamlMappingKeyValuePairParser does for `k: ? a`.
        $valueParser = $isOnIndicatorLine && trim($valueYaml->firstLine ?? '') === '?'
            ? $this->nodeParsers->getParser(YamlString::class)
            : $this->findParserForYaml($valueYaml, $isOnIndicatorLine, true);
        // An anchor or a tag in front of the value moves the node further right on the indicator's line, or onto the
        // next one, which is where a block-splitting parser has to count its first line's indentation from
        [$nodeYaml] = $this->stripNodeProperties($valueYaml, $isOnIndicatorLine, true);
        $nodeIndent = $this->shiftColumnPastNodeProperties($firstLineIndent, $valueYaml->start, $nodeYaml);

        $valueParserOptions = array_merge(
            [
                self::OPTION_FIRST_LINE_COLUMN => $firstLineIndent,
                self::OPTION_CAN_CONTAIN_ANCHOR => $isOnIndicatorLine,
                self::OPTION_CAN_CONTAIN_TAG => true,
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

        $sequenceItem = new YamlSequenceItem($value, $parent, $yaml, $lineComment);
        $setValueParent($sequenceItem);

        return $sequenceItem;
    }
}
