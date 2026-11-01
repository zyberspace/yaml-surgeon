<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeParser;

use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Format\FlowCollectionFormat;
use YamlSurgeon\Node\YamlFlowSequence;
use YamlSurgeon\Node\YamlFlowSequenceItem;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\YamlReference;

/**
 * @template-implements NodeParserInterface<YamlFlowSequence>
 */
class YamlFlowSequenceParser extends AbstractNodeParser implements NodeParserInterface
{
    use FlowCollectionParserTrait;

    public function getPriority(): int
    {
        return DefaultPriority::FLOW_SEQUENCE_PARSER;
    }

    public function supports(YamlReference $yaml): bool
    {
        // One character decides, because "[" is an indicator and can never start a plain scalar. So every line that
        // opens with one is a flow sequence or invalid YAML. parse() checks whether the sequence ever closes.
        return str_starts_with(trim($yaml->firstLine ?? ''), '[');
    }

    /**
     * @return string[]
     */
    public function getTags(): array
    {
        return ['!!seq'];
    }

    public function parsesUnclaimedTags(): bool
    {
        return true;
    }

    public function willReturn(): string
    {
        return YamlFlowSequence::class;
    }

    public function parse(YamlReference $yaml, ?YamlNode $parent = null, array $options = []): YamlNode
    {
        if ($yaml->length === null) {
            throw new \InvalidArgumentException(
                'YamlFlowSequenceParser requires the length of yaml reference to be set.',
            );
        }
        if ($this->nodeParsers === null) {
            throw new ParserException('YamlFlowSequenceParser requires the node parser collection to be set.');
        }

        $itemParser = $this->nodeParsers->getParser(YamlFlowSequenceItem::class);

        [$contentYaml, $lineComment] = $this->stripLineComments($yaml, true);
        // The cut comment lines ended with their line break, so the rest starts on a new line
        $firstLineColumn = $contentYaml->start === $yaml->start ? $this->readFirstLineColumnOption($options) : 0;

        [$opener, $closer] = $this->findBrackets($contentYaml);

        $behind = $contentYaml->newFromSelf($closer + 1, $yaml->start + $yaml->length - $closer - 1);
        $this->guardNothingFollowsCloser($behind, $yaml);
        [, $trailingComment] = $this->stripTrailingComment(
            $behind,
            $this->columnOf($contentYaml, $closer + 1, $firstLineColumn),
        );

        [$entryYamls, $hasTrailingComma, $padding] = $this->splitEntries(
            $contentYaml->newFromSelf($opener + 1, $closer - $opener - 1),
        );

        // A comment on the line of a comma describes the entry in front of the comma. But splitEntries() ends that
        // entry at the comma, so the comment is at the front of the next entry, which would read it as its own line
        // comment. Only this parser sees both entries, so it cuts the comment off the next entry and gives it to the
        // entry in front. The comment then belongs to no entry's YAML string, like the comma.
        //
        //   [
        //     80, # HTTP    entry 0 is "\n  80"
        //     443,          entry 1 is " # HTTP\n  443" before the cut and "\n  443" after it
        //   ]
        //
        // An entry that ends in a comment of its own (`80 # own` over `, # HTTP`) keeps that comment. The comment
        // behind the comma then sits on a line below the entry, so it stays with the next entry.
        $commentsBehindCommas = [];
        foreach ($entryYamls as $index => $entryYaml) {
            if ($index > 0 && !$this->endsInComment($entryYamls[$index - 1])) {
                [$entryYamls[$index], $commentsBehindCommas[$index - 1]] = $this->stripCommentBehindSeparator(
                    $entryYaml,
                    $this->columnOf($contentYaml, $entryYaml->start, $firstLineColumn),
                );
            }
        }
        if ($hasTrailingComma && !$this->endsInComment($entryYamls[\count($entryYamls) - 1])) {
            [$padding, $commentsBehindCommas[\count($entryYamls) - 1]] = $this->stripCommentBehindSeparator(
                $padding,
                $this->columnOf($contentYaml, $padding->start, $firstLineColumn),
            );
        }

        // Without a trailing comma, the comment lines above the closer are at the end of the last entry. They
        // move to the padding, unless they continue the trailing comment of the value. A value without content keeps
        // them as its own comment lines.
        $lastIndex = \count($entryYamls) - 1;
        if (!$hasTrailingComma && $lastIndex >= 0) {
            $entryYaml = $entryYamls[$lastIndex];
            [$valueYaml] = $this->stripNodeProperties($entryYaml, true, true);
            if ($this->hasContent($valueYaml)) {
                $contentEnd = $this->findContentEnd($entryYaml);
                [$behindComment] = $this->stripCommentBehindSeparator(
                    $entryYaml->newFromSelf($contentEnd, $padding->start - $contentEnd),
                    $this->columnOf($contentYaml, $contentEnd, $firstLineColumn),
                );
                $behind = (string) $behindComment;
                if (str_contains($behind, '#')) {
                    $cut = $behindComment->start + strcspn($behind, "\r\n");
                    $entryYamls[$lastIndex] = $entryYaml->newFromSelf($entryYaml->start, $cut - $entryYaml->start);
                    $padding = $padding->newFromSelf($cut, $padding->start - $cut);
                }
            }
        }

        [$whitespaceInFrontOfClosingComment, $commentRun, $whitespaceInFrontOfCloser] = $this->splitClosingPadding(
            $padding,
        );

        // The gap in front of the closer starts behind the last comma, or behind the last entry without one. It
        // counts from the holder of the collection. The line break that ends the closing comment counts toward it.
        $parentIndent = $this->readParentIndentOption($options);
        $lastEntryText = $hasTrailingComma || $lastIndex < 0 ? '' : (string) $entryYamls[$lastIndex];
        if ($lastEntryText !== '') {
            // The whitespace in front of the closer belongs to the collection, so a copy of the entry leaves it out
            $entryYamls[$lastIndex] = $entryYamls[$lastIndex]->newFromSelf(
                $entryYamls[$lastIndex]->start,
                \strlen(rtrim($lastEntryText)),
            );
        }
        $closerGap = $this->readGap(
            whitespace: match (true) {
                $commentRun !== null => "\n".$whitespaceInFrontOfCloser,
                $lastEntryText === '' => $whitespaceInFrontOfCloser,
                default => substr($lastEntryText, \strlen(rtrim($lastEntryText))),
            },
            sameLineSpaces: 0,
            baseColumn: $parentIndent,
            newLineSpaces: 0,
        );
        $closingCommentLineBreaks = substr_count($whitespaceInFrontOfClosingComment, "\n");

        // The first entry that starts a line shows how far the entries sit to the right of the key or "-"
        $format = new FlowCollectionFormat()
            ->withHasTrailingComma($hasTrailingComma)
            ->withLineBreaksBeforeClosingComment($closingCommentLineBreaks)
            ->withLineBreaksBeforeCloser($closerGap[0])
            ->withSpacesBeforeCloser($closerGap[1])
        ;
        foreach ($entryYamls as $entryYaml) {
            if (preg_match('/^\s*\n( *)\S/', (string) $entryYaml, $matches) === 1) {
                $format = $format->withIndentation(max(0, \strlen($matches[1]) - $parentIndent));

                break;
            }
        }

        $items = [];
        $setParentCallbacks = [];
        foreach ($entryYamls as $index => $entryYaml) {
            /** @var YamlFlowSequenceItem $item */
            [$item, $setParent] = $this->createLazyYamlNode(
                $entryYaml,
                $itemParser,
                [
                    self::OPTION_FIRST_LINE_COLUMN => $this->columnOf(
                        $contentYaml,
                        $entryYaml->start,
                        $firstLineColumn,
                    ),
                    self::OPTION_RESOLVED_POSSIBLE_ANCHORS => $options[self::OPTION_RESOLVED_POSSIBLE_ANCHORS] ?? [],
                    self::OPTION_COMMENT_BEHIND_COMMA => $commentsBehindCommas[$index] ?? null,
                    self::OPTION_ENTRY_INDENTATION => $format->indentation,
                    YamlStringParser::OPTION_PARENT_INDENT => $parentIndent,
                ],
            );

            $items[] = $item;
            $setParentCallbacks[] = $setParent;
        }

        $closingComment = null;
        if ($commentRun !== null) {
            [, $closingComment] = $this->stripLineComments(
                $commentRun,
                indentationBelow: \strlen(array_last(explode("\n", $whitespaceInFrontOfCloser))),
            );
        }
        $sequence = new YamlFlowSequence(
            $items,
            format: $format,
            lineComment: $lineComment,
            trailingComment: $trailingComment,
            closingComment: $closingComment,
            parent: $parent,
            yaml: $yaml,
        );
        foreach ($setParentCallbacks as $setParent) {
            $setParent($sequence);
        }

        return $sequence;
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
                'Option "%s" of the YamlFlowSequenceParser has to be an integer, %s given.',
                YamlStringParser::OPTION_PARENT_INDENT,
                get_debug_type($parentIndent),
            ));
        }

        return $parentIndent;
    }
}
