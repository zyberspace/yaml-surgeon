<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeParser;

use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Format\FlowCollectionFormat;
use YamlSurgeon\Node\LineComment;
use YamlSurgeon\Node\TrailingComment;
use YamlSurgeon\Node\YamlFlowMapping;
use YamlSurgeon\Node\YamlFlowMappingKeyValuePair;
use YamlSurgeon\Node\YamlFlowMappingMergeKey;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\YamlReference;

/**
 * @template-implements NodeParserInterface<YamlFlowMapping>
 */
class YamlFlowMappingParser extends AbstractNodeParser implements NodeParserInterface
{
    use FlowCollectionParserTrait;

    /**
     * Tells the parser to read a single pair written without braces. {@see YamlFlowSequenceItemParser} sets it for the
     * entry of `[a: b]`, which is a flow mapping whose brackets belong to the sequence around it.
     */
    public const string OPTION_BRACELESS = 'braceless';

    public function getPriority(): int
    {
        return DefaultPriority::FLOW_MAPPING_PARSER;
    }

    public function supports(YamlReference $yaml): bool
    {
        // One character decides, because "{" is an indicator and can never start a plain scalar.A pair without braces
        // is never detected, {@see YamlFlowSequenceItemParser} calls this parser directly for one.
        return str_starts_with(trim($yaml->firstLine ?? ''), '{');
    }

    /**
     * @return string[]
     */
    public function getTags(): array
    {
        return ['!!map'];
    }

    public function parsesUnclaimedTags(): bool
    {
        return true;
    }

    public function willReturn(): string
    {
        return YamlFlowMapping::class;
    }

    public function parse(YamlReference $yaml, ?YamlNode $parent = null, array $options = []): YamlNode
    {
        if ($yaml->length === null) {
            throw new \InvalidArgumentException(
                'YamlFlowMappingParser requires the length of yaml reference to be set.',
            );
        }

        [$contentYaml, $lineComment] = $this->stripLineComments($yaml, true);
        // The cut comment lines ended with their line break, so the rest starts on a new line
        $firstLineColumn = $contentYaml->start === $yaml->start ? $this->readFirstLineColumnOption($options) : 0;

        if ($this->readBracelessOption($options)) {
            return $this->createMapping(
                [$contentYaml],
                new FlowCollectionFormat()->asBraceless(),
                $contentYaml,
                $firstLineColumn,
                $options,
                $parent,
                $yaml,
                $lineComment,
            );
        }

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

        // A comment on the line of a comma describes the pair in front of the comma. But splitEntries() ends that
        // pair at the comma, so the comment is at the front of the next pair, which would read it as its own line
        // comment. Only this parser sees both pairs, so it cuts the comment off the next pair and gives it to the
        // pair in front. The comment then belongs to no pair's YAML string, like the comma.
        //
        //   {
        //     http: 80, # HTTP    pair 0 is "\n  http: 80"
        //     https: 443,         pair 1 is " # HTTP\n  https: 443" before the cut and "\n  https: 443" after it
        //   }
        //
        // A pair that ends in a comment of its own (`http: 80 # own` over `, # HTTP`) keeps that comment. The comment
        // behind the comma then sits on a line below the pair, so it stays with the next pair.
        //
        // `{b: c,,d: e}` and `{,}` hold a comma too many, which makes no pair, while `[1,,2]` holds a null entry. The
        // comment behind such a comma goes to the last pair in front of it, so the empty entries are dropped only
        // after the cut. A pair takes one comment behind a comma, and any further one stays with the next pair.
        $commentsBehindCommas = [];
        $previousIndex = null;
        foreach ($entryYamls as $index => $entryYaml) {
            if (
                $previousIndex !== null
                && !isset($commentsBehindCommas[$previousIndex])
                && !$this->endsInComment($entryYamls[$previousIndex])
            ) {
                [$entryYamls[$index], $commentsBehindCommas[$previousIndex]] = $this->stripCommentBehindSeparator(
                    $entryYaml,
                    $this->columnOf($contentYaml, $entryYaml->start, $firstLineColumn),
                );
            }
            if ($this->hasContent($entryYamls[$index])) {
                $previousIndex = $index;
            }
        }
        if (
            $hasTrailingComma
            && $previousIndex !== null
            && !isset($commentsBehindCommas[$previousIndex])
            && !$this->endsInComment($entryYamls[$previousIndex])
        ) {
            [$padding, $commentsBehindCommas[$previousIndex]] = $this->stripCommentBehindSeparator(
                $padding,
                $this->columnOf($contentYaml, $padding->start, $firstLineColumn),
            );
        }

        // Without a trailing comma, the comment lines above the closer are at the end of the last pair. They
        // move to the padding, unless they continue the trailing comment of the value. A value without content keeps
        // them as its own comment lines.
        if (!$hasTrailingComma && $previousIndex !== null) {
            $pairYaml = $entryYamls[$previousIndex];
            $colon = $this->findPairColon($pairYaml);
            [$valueYaml] = $this->stripNodeProperties(
                $colon === null ? $pairYaml : $pairYaml->newFromSelf($colon + 1, $padding->start - $colon - 1),
                true,
                true,
            );
            if ($this->hasContent($valueYaml)) {
                $contentEnd = $this->findContentEnd($pairYaml);
                [$behindComment] = $this->stripCommentBehindSeparator(
                    $pairYaml->newFromSelf($contentEnd, $padding->start - $contentEnd),
                    $this->columnOf($contentYaml, $contentEnd, $firstLineColumn),
                );
                $behind = (string) $behindComment;
                if (str_contains($behind, '#')) {
                    $cut = $behindComment->start + strcspn($behind, "\r\n");
                    $entryYamls[$previousIndex] = $pairYaml->newFromSelf($pairYaml->start, $cut - $pairYaml->start);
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
        $lastIndex = array_key_last($entryYamls);
        $lastEntryText = $hasTrailingComma || $lastIndex === null ? '' : (string) $entryYamls[$lastIndex];
        if ($lastIndex !== null && $lastEntryText !== '') {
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

        $closingComment = null;
        if ($commentRun !== null) {
            [, $closingComment] = $this->stripLineComments(
                $commentRun,
                indentationBelow: \strlen(array_last(explode("\n", $whitespaceInFrontOfCloser))),
            );
        }

        return $this->createMapping(
            array_filter($entryYamls, $this->hasContent(...)),
            $format,
            $contentYaml,
            $firstLineColumn,
            $options,
            $parent,
            $yaml,
            $lineComment,
            $trailingComment,
            $closingComment,
            $commentsBehindCommas,
        );
    }

    /**
     * @param array<int, YamlReference>        $entryYamls
     * @param array<string, mixed>             $options
     * @param null|YamlNode<mixed>             $parent
     * @param array<int, null|TrailingComment> $commentsBehindCommas
     */
    private function createMapping(
        array $entryYamls,
        FlowCollectionFormat $format,
        YamlReference $contentYaml,
        int $firstLineColumn,
        array $options,
        ?YamlNode $parent,
        YamlReference $yaml,
        ?LineComment $lineComment,
        ?TrailingComment $trailingComment = null,
        ?LineComment $closingComment = null,
        array $commentsBehindCommas = [],
    ): YamlFlowMapping {
        if ($this->nodeParsers === null) {
            throw new ParserException('YamlFlowMappingParser requires the node parser collection to be set.');
        }

        $possibleAnchors = $this->readResolvedPossibleAnchorsOption($options);
        $entries = [];
        $setParentCallbacks = [];
        foreach ($entryYamls as $index => $entryYaml) {
            [$entryContentYaml] = $this->stripLineComments($entryYaml);

            $entryClass = YamlFlowMappingKeyValuePair::class;
            if (preg_match(YamlMappingMergeKeyParser::MERGE_KEY_PATTERN, $entryContentYaml->firstLine ?? '') === 1) {
                $entryClass = YamlFlowMappingMergeKey::class;
            }

            /** @var YamlFlowMappingKeyValuePair|YamlFlowMappingMergeKey $entry */
            [$entry, $setParent] = $this->createLazyYamlNode(
                $entryYaml,
                $this->nodeParsers->getParser($entryClass),
                [
                    self::OPTION_FIRST_LINE_COLUMN => $this->columnOf(
                        $contentYaml,
                        $entryYaml->start,
                        $firstLineColumn,
                    ),
                    self::OPTION_RESOLVED_POSSIBLE_ANCHORS => $possibleAnchors,
                    self::OPTION_COMMENT_BEHIND_COMMA => $commentsBehindCommas[$index] ?? null,
                    self::OPTION_ENTRY_INDENTATION => $format->indentation,
                    YamlStringParser::OPTION_PARENT_INDENT => $options[YamlStringParser::OPTION_PARENT_INDENT] ?? 0,
                ],
            );

            $entries[] = $entry;
            $setParentCallbacks[] = $setParent;
        }

        $mapping = new YamlFlowMapping(
            $entries,
            format: $format,
            lineComment: $lineComment,
            trailingComment: $trailingComment,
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
     */
    private function readBracelessOption(array $options): bool
    {
        // A flow mapping writes its own braces unless it is told that they belong to the collection around it
        $braceless = $options[self::OPTION_BRACELESS] ?? false;

        if (!\is_bool($braceless)) {
            throw new ParserException(\sprintf(
                'Option "%s" of the YamlFlowMappingParser has to be a boolean, %s given.',
                self::OPTION_BRACELESS,
                get_debug_type($braceless),
            ));
        }

        return $braceless;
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
                'Option "%s" of the YamlFlowMappingParser has to be an integer, %s given.',
                YamlStringParser::OPTION_PARENT_INDENT,
                get_debug_type($parentIndent),
            ));
        }

        return $parentIndent;
    }
}
