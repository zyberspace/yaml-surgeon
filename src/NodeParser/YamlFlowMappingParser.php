<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeParser;

use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Format\FlowCollectionFormat;
use YamlSurgeon\Node\Comment;
use YamlSurgeon\Node\YamlFlowMapping;
use YamlSurgeon\Node\YamlFlowMappingKeyValuePair;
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
        if ($this->nodeParsers === null) {
            throw new ParserException('YamlFlowMappingParser requires the node parser collection to be set.');
        }

        $pairParser = $this->nodeParsers->getParser(YamlFlowMappingKeyValuePair::class);

        [$contentYaml, $lineComment] = $this->stripLineComments($yaml);
        // The cut comment lines ended with their line break, so the rest starts a line of its own
        $firstLineColumn = $contentYaml->start === $yaml->start ? $this->readFirstLineColumnOption($options) : 0;

        if ($this->readBracelessOption($options)) {
            return $this->createMapping(
                $pairParser,
                [$contentYaml],
                new FlowCollectionFormat(false, false, '', ''),
                $contentYaml,
                $firstLineColumn,
                $this->readResolvedPossibleAnchorsOption($options),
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
        [$paddingBeforeClosingComment, $commentRun, $paddingBeforeCloser] = $this->splitClosingPadding($padding);

        return $this->createMapping(
            $pairParser,
            // `{b: c,,d: e}` and `{,}` hold a comma too many, which makes no pair, while `[1,,2]` holds a null entry
            array_filter($entryYamls, $this->hasContent(...)),
            new FlowCollectionFormat(true, $hasTrailingComma, $paddingBeforeClosingComment, $paddingBeforeCloser),
            $contentYaml,
            $firstLineColumn,
            $this->readResolvedPossibleAnchorsOption($options),
            $parent,
            $yaml,
            $lineComment,
            $trailingComment,
            $commentRun === null ? null : $this->stripLineComments($commentRun)[1],
        );
    }

    /**
     * @param NodeParserInterface<YamlNode<mixed>> $pairParser
     * @param array<int, YamlReference>            $entryYamls
     * @param string[]                             $possibleAnchors
     * @param null|YamlNode<mixed>                 $parent
     */
    private function createMapping(
        NodeParserInterface $pairParser,
        array $entryYamls,
        FlowCollectionFormat $format,
        YamlReference $contentYaml,
        int $firstLineColumn,
        array $possibleAnchors,
        ?YamlNode $parent,
        YamlReference $yaml,
        ?Comment $lineComment,
        ?Comment $trailingComment = null,
        ?Comment $closingComment = null,
    ): YamlFlowMapping {
        $keyValuePairs = [];
        $setParentCallbacks = [];
        foreach ($entryYamls as $entryYaml) {
            /** @var YamlFlowMappingKeyValuePair $keyValuePair */
            [$keyValuePair, $setParent] = $this->createLazyYamlNode(
                $entryYaml,
                $pairParser,
                [
                    self::OPTION_FIRST_LINE_COLUMN => $this->columnOf(
                        $contentYaml,
                        $entryYaml->start,
                        $firstLineColumn,
                    ),
                    self::OPTION_RESOLVED_POSSIBLE_ANCHORS => $possibleAnchors,
                ],
            );

            $keyValuePairs[] = $keyValuePair;
            $setParentCallbacks[] = $setParent;
        }

        $mapping = new YamlFlowMapping(
            $format,
            $keyValuePairs,
            $parent,
            $yaml,
            $lineComment,
            $trailingComment,
            $closingComment,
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
}
